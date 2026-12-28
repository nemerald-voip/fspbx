<?php

namespace Tests\Unit;

use App\Services\FreeswitchEslService;
use App\Services\SipInvite\Detector;
use App\Services\SipInvite\LogFollower;
use App\Services\SipInvite\Profiles;
use DateTimeZone;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SipInviteDetectorTest extends TestCase
{
    private const NOW = 1797975766;
    private const IP = '11.22.33.44';
    private Detector $detector;
    private int $sequence = 0;

    protected function setUp(): void
    {
        $this->detector = new Detector(new DateTimeZone('UTC'), ['internal' => true, 'second' => true], []);
    }

    private function sequence(string $id, int $at, int $delay = 10, string $profile = 'internal', string $ip = self::IP): array
    {
        $uuid = sprintf('12345678-0000-aaaa-cccc-%012d', ++$this->sequence);
        $start = $uuid.gmdate(' Y-m-d H:i:s', $at - $delay).'.900000 99.0% ';
        $end = $uuid.gmdate(' Y-m-d H:i:s', $at).'.910000 99.0% ';
        $ch = "sofia/$profile/demo@example.invalid";

        return [
            $start."[INFO] sofia.c:123 $ch receiving invite from $ip:51000 version: 1.11.5 call-id: $id",
            $end."[WARNING] switch_core_state_machine.c:684 $uuid $ch Abandoned",
            $end."[NOTICE] switch_core_state_machine.c:687 Hangup $ch [CS_NEW] [WRONG_CALL_STATE]",
            $start."[DEBUG] switch_core_state_machine.c:581 ($ch) Running State Change CS_ROUTING",
            $start."[DEBUG] switch_channel.c:5 $ch Callstate Change DOWN -> ACTIVE",
        ];
    }

    private function confirm(string $id, int $offset, string $profile = 'internal', string $ip = self::IP): ?array
    {
        $now = self::NOW + $offset;
        [$start, $warning, $end] = $this->sequence($id, $now, 10, $profile, $ip);
        $this->detector->read($start, $now - 10);
        $this->detector->read($warning, $now);

        return $this->detector->read($end, $now);
    }

    public function test_three_confirmations_are_separate_by_profile_and_peer_and_duplicates_do_not_refresh(): void
    {
        foreach ([['a', 0], ['a', 1], ['b', 2], ['c', 3, 'second'], ['c', 4, 'internal', '11.22.33.45'],
            ['c', 5, 'unknown'], ['a', 599], ['d', 600]] as $args) {
            $this->assertNull($this->confirm(...$args));
        }
        $snapshot = $this->detector->checkpoint();
        $this->assertStringNotContainsString('call-id:', json_encode($snapshot));
        $this->setUp();
        $this->detector->restore($snapshot, self::NOW + 601);
        $this->assertSame(['ip' => self::IP, 'profile' => 'internal', 'time' => self::NOW + 601], $this->confirm('e', 601));
        $this->assertNull($this->confirm('f', 602));
        $this->detector->setBlocked([self::IP]);
        $this->assertNull($this->confirm('g', 603));
        $this->detector->setBlocked([]);
        $this->assertNull($this->confirm('h', 604));
        $this->detector->purge(self::NOW + 1205);
        $this->assertSame([], $this->detector->checkpoint());
    }

    public static function delays(): array
    {
        return [[7, false], [8, true], [20, true], [21, false]];
    }

    #[DataProvider('delays')]
    public function test_timeout_boundaries(int $delay, bool $accepted): void
    {
        foreach (array_slice($this->sequence('x', self::NOW, $delay), 0, 3) as $line) {
            $this->detector->read($line, self::NOW);
        }
        $this->assertSame($accepted, (bool) $this->detector->checkpoint());
    }

    public function test_missing_mismatched_and_out_of_order_records_never_confirm(): void
    {
        [$a, $w, $h, $r, $active] = $this->sequence('untrusted', self::NOW);
        foreach ([[$w, $h], [$a, $h], [$a, $r, $w, $h], [$a, $active, $w, $h], [$a, $h, $w, $h],
            [$a, str_replace('internal', 'second', $w), $h], [$a, $w, str_replace('internal', 'second', $h)],
            [$a, str_replace('12345678', '12345679', $w), $h], [$a, $w, str_replace('12345678', '12345679', $h)],
            [$a, $w, str_replace('WRONG_CALL_STATE', 'CALL_REJECTED', $h)],
            [$a, $w, str_replace(gmdate('H:i:s', self::NOW), gmdate('H:i:s', self::NOW - 1), $h)],
            [$a.str_repeat('x', 8192), $w, $h]] as $lines) {
            $this->setUp();
            foreach ($lines as $line) {
                $this->detector->read($line, self::NOW);
            }
            $this->assertSame([], $this->detector->checkpoint());
        }
        foreach ([self::NOW - 13, self::NOW + 31] as $now) {
            $this->detector->read($a, $now);
            $this->detector->read($w, self::NOW);
            $this->detector->read($h, self::NOW);
            $this->assertSame([], $this->detector->checkpoint());
        }
    }

    public function test_only_non_local_global_ipv4_can_qualify(): void
    {
        foreach (['127.0.0.1', '10.1.1.1', '172.16.0.1', '192.168.0.1', '224.0.0.1', '100.64.0.1',
            '192.0.2.1', '198.18.0.1', '::1', '::ffff:11.22.33.44', self::IP] as $ip) {
            $this->assertFalse(Detector::eligible($ip, [self::IP => true]));
        }
    }

    public function test_log_follows_rename_and_truncation_without_replaying_or_joining_files(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'invite-log');
        try {
            file_put_contents($path, "old\n");
            $reader = new LogFollower($path);
            $lines = [];
            $consume = static function ($line) use (&$lines) { $lines[] = $line; };
            file_put_contents($path, 'first', FILE_APPEND);
            $reader->pump($consume);
            file_put_contents($path, " row\npartial", FILE_APPEND);
            rename($path, "$path.1");
            $this->assertFalse($reader->pump($consume));
            file_put_contents($path, "second row\n");
            $reader->pump($consume);
            file_put_contents($path, "third\n");
            $reader->pump($consume);
            $this->assertSame(['first row', 'second row', 'third'], $lines);
        } finally {
            @unlink($path);
            @unlink("$path.1");
        }
    }

    public function test_sofia_discovers_running_profiles_and_all_transports_without_database(): void
    {
        $status = simplexml_load_string('<profiles>
            <profile><name>branch-2</name><type>profile</type><state>RUNNING (0)</state></profile>
            <profile><name>branch-2</name><type>profile</type><state>RUNNING (0) (TLS)</state></profile>
            <profile><name>restarting</name><type>profile</type><state>RUNNING</state></profile>
            <profile><name>ignored</name><type>gateway</type><state>RUNNING</state></profile>
            <profile><name>down</name><type>profile</type><state>STOPPED</state></profile></profiles>');
        $detail = simplexml_load_string('<profile><profile-info><name>branch-2</name>
            <ext-sip-ip>11.22.33.44</ext-sip-ip>
            <bind-url>sip:mod_sofia@11.22.33.44:40900;maddr=10.1.2.3;transport=udp,tcp</bind-url>
            <tls-bind-url>sips:mod_sofia@10.1.2.3:40901;transport=tls</tls-bind-url>
            <ws-bind-url>sip:mod_sofia@10.1.2.3:6000;transport=ws</ws-bind-url>
            <wss-bind-url>sips:mod_sofia@10.1.2.3:8000;transport=wss</wss-bind-url>
            </profile-info></profile>');
        $switch = $this->createMock(FreeswitchEslService::class);
        $switch->expects($this->exactly(3))->method('executeCommand')->willReturnMap([
            ['sofia xmlstatus', false, $status], ["sofia xmlstatus profile 'branch-2'", false, $detail],
            ["sofia xmlstatus profile 'restarting'", false, '-ERR Invalid Profile!'],
        ]);
        [$profiles, $local, $incomplete] = Profiles::discover($switch);
        $this->assertTrue($incomplete);
        $this->assertSame(['branch-2'], array_keys($profiles));
        $this->assertSame(['udp', 'tcp', 'tls', 'ws', 'wss'], array_column($profiles['branch-2'], 'protocol'));
        $this->assertSame([40900, 40900, 40901, 6000, 8000], array_column($profiles['branch-2'], 'port'));
        $this->assertSame('10.1.2.3', $profiles['branch-2'][0]['host']);
        $this->assertArrayHasKey(self::IP, $local);
    }
}

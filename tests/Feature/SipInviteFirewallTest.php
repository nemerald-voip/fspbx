<?php

namespace Tests\Feature;

use App\Http\Controllers\FirewallController;
use App\Models\DefaultSettings;
use App\Services\AccessControlService;
use App\Services\FreeswitchEslService;
use App\Services\Install\InstallSchema;
use App\Services\Settings\SettingsManagementService;
use App\Services\SipFirewallRules;
use App\Services\SipFirewallTrust;
use App\Services\SipInvite\Block;
use App\Services\SipInvite\Enforcer;
use App\Services\SipInvite\Settings;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class SipInviteFirewallTest extends TestCase
{
    private const IP = '11.22.33.44';
    private SipFirewallRules $rules;
    private SipFirewallTrust $trust;
    private Enforcer $guard;
    private array $snapshots = [
        'registrations as json' => ['row_count' => 0],
        'channels as json' => ['row_count' => 0],
    ];
    private array $blocks = [];
    private array $releases = [];
    private array $queries = [];

    protected function setUp(): void
    {
        parent::setUp();
        config(['cache.default' => 'array', 'database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        $schema = app(InstallSchema::class);
        $schema->ensureUsersSchema();
        $schema->ensureAccessControlsSchema();
        $schema->ensureEventGuardLogsSchema();
        $this->freezeTime();
        $socket = Mockery::mock();
        $socket->shouldReceive('api')->with('show', Mockery::type('string'))->andReturnUsing(function ($cmd, $arg) {
            $this->queries[] = $arg;
            $reply = Mockery::mock();
            $reply->shouldReceive('getBody')->andReturn(json_encode($this->snapshots[$arg]));

            return $reply;
        });
        $esl = Mockery::mock(FreeswitchEslService::class);
        $esl->shouldReceive('connection')->andReturn($socket);
        $this->trust = new SipFirewallTrust($esl, app(AccessControlService::class));
        $this->rules = Mockery::mock(SipFirewallRules::class);
        $this->rules->shouldReceive('inviteBlocks')->andReturnUsing(fn () => $this->blocks);
        $this->rules->shouldReceive('blockInvite')->andReturnUsing(function ($block) {
            $this->blocks[$block->id] = $block;
        });
        $this->rules->shouldReceive('removeInvite')->andReturnUsing(function ($block, $reason) {
            $this->releases[$block->id] = $reason;
            unset($this->blocks[$block->id]);
        });
        $this->guard = new Enforcer($this->trust, $this->rules);
    }

    private function decide(string $profile = 'first', int $lag = 0): void
    {
        $this->guard->enforce([self::IP => ['profile' => $profile, 'time' => now()->timestamp - $lag]], []);
    }

    public function test_invite_protection_observes_global_default_changes_and_preserves_them_on_upgrade(): void
    {
        app(InstallSchema::class)->ensureSettingsSchema();
        Process::fake();
        $settings = app(Settings::class);
        $manager = app(SettingsManagementService::class);
        $seeder = app(DatabaseSeeder::class);
        $this->assertTrue($settings->enabled(), 'The listener can start before the update seeds settings.');

        $seeder->createDefaultSettings(initialInstall: true);
        $query = DefaultSettings::where('default_setting_category', 'sip_firewall')
            ->where('default_setting_subcategory', 'invite_enabled');
        $row = $query->sole();
        $this->assertSame('boolean', $row->default_setting_name);
        $this->assertSame('true', $row->default_setting_value);
        $listed = $manager->defaultSettings(['search' => 'invite_enabled'])->getCollection()->sole();
        $this->assertSame('SIP Firewall', $listed['category_label']);
        $this->assertTrue($listed['enabled']);
        $this->assertTrue($settings->enabled());

        $manager->toggleDefault([$row->getKey()]);
        $this->assertFalse($settings->enabled());
        $manager->toggleDefault([$row->getKey()]);
        $this->assertTrue($settings->enabled());

        $manager->saveDefault([...$row->toArray(), 'default_setting_value' => 'false'], $row);
        $seeder->createDefaultSettings();
        $this->assertSame('false', $query->sole()->default_setting_value);
        $this->assertFalse($settings->enabled());
    }

    public function test_one_ip_wide_block_survives_restart_and_escalates_only_after_two_prior_starts(): void
    {
        foreach ([3600, 3600, 86400, 3600] as $duration) {
            $this->guard->reconcile([]);
            $this->assertSame([], $this->blocks);
            $this->decide();
            $block = reset($this->blocks);
            $this->assertSame($duration, $block->end - $block->start);
            $this->assertSame(self::IP, $block->ip);
            $this->assertSame(gmdate('Y-m-d\TH:i:s', $block->end - 1), $block->arguments()[5]);
            $this->assertNotContains('--dport', $block->arguments());
            $this->guard = new Enforcer($this->trust, $this->rules);
            $this->guard->reconcile([]);
            $this->travel($duration - 1)->seconds();
            $this->decide('other');
            $this->assertSame([$block->id], array_keys($this->blocks));
            $this->travel(1)->seconds();
        }
        $this->assertSame(['expired', 'expired', 'expired'], array_values($this->releases));
    }

    public function test_exact_day_cutoff_and_per_profile_history(): void
    {
        $now = now()->timestamp;
        Cache::put(Enforcer::cacheKey('starts:first:'.self::IP), [$now - 86400, $now - 4000]);
        Cache::put(Enforcer::cacheKey('starts:other:'.self::IP), [$now - 9000, $now - 4000]);
        $this->decide(lag: 31);
        $this->assertEmpty($this->blocks);
        $this->decide();
        $this->assertSame($now + 3600, reset($this->blocks)->end);
    }

    public function test_renewed_registration_releases_only_the_invite_action(): void
    {
        $this->decide();
        $id = array_key_first($this->blocks);
        Cache::put(SipFirewallTrust::registrationKey(self::IP), true, 86400);
        $this->guard->reconcile([]);
        $this->decide();
        $this->assertSame([], $this->blocks);
        $this->assertSame([$id => 'exempt'], $this->releases);
    }

    public function test_provider_office_web_login_registration_and_active_sip_call_exemptions(): void
    {
        $this->snapshots['registrations as json'] = ['row_count' => 1, 'rows' => [
            ['network_ip' => '::ffff:'.self::IP, 'realm' => 'other.invalid'],
        ]];
        $this->decide();
        $this->snapshots['registrations as json'] = ['row_count' => 0];
        $this->snapshots['channels as json'] = ['row_count' => 1, 'rows' => [
            ['name' => 'sofia/other/phone', 'initial_ip_addr' => self::IP, 'state' => 'CS_EXECUTE'],
        ]];
        $this->decide();
        $this->snapshots['channels as json'] = ['row_count' => 0];
        DB::table('v_user_logs')->insert([
            'user_log_uuid' => (string) Str::uuid(), 'remote_address' => '::ffff:'.self::IP,
            'result' => 'success', 'timestamp' => now()->subDays(7),
        ]);
        $this->decide();
        $this->travel(2)->days();
        DB::table('v_access_control_nodes')->insert([
            'access_control_node_uuid' => (string) Str::uuid(), 'node_type' => 'allow', 'node_cidr' => '11.22.33.0/24',
        ]);
        $this->decide();
        $this->assertSame([], $this->blocks);
        DB::table('v_access_control_nodes')->delete();
        $this->decide();
        $this->assertCount(1, $this->blocks);
    }

    public function test_known_peers_need_no_snapshots_and_mixed_batches_share_a_single_pair(): void
    {
        Cache::put(SipFirewallTrust::registrationKey(self::IP), true, 86400);
        $this->decide();
        $this->assertEmpty($this->queries);

        $ips = [self::IP, '11.22.33.45', '11.22.33.46', '11.22.33.47'];
        $this->snapshots['channels as json'] = ['row_count' => 1, 'rows' => [
            ['name' => 'sofia/other/phone', 'ip_addr' => $ips[2], 'state' => 'CS_EXECUTE'],
        ]];
        $this->guard->enforce(array_fill_keys($ips, ['profile' => 'first', 'time' => now()->timestamp]), []);
        $this->assertSame(['registrations as json', 'channels as json'], $this->queries);
        $this->assertSame([$ips[1], $ips[3]], $this->guard->blockedIps());
    }

    public function test_a_full_chain_skips_new_decisions_without_asking_freeswitch_for_snapshots(): void
    {
        $now = now()->timestamp;
        for ($i = 0; $i < Enforcer::MAX_BLOCKS; $i++) {
            $id = (string) Str::uuid();
            $ip = long2ip(ip2long('11.22.40.1') + $i);
            $this->blocks[$id] = new Block($id, $ip, 'first', $now, $now + 3600);
        }
        $this->guard->reconcile([]);
        $skipped = $this->guard->enforce([self::IP => ['profile' => 'first', 'time' => $now]], []);
        $this->assertSame(1, $skipped);
        $this->assertCount(Enforcer::MAX_BLOCKS, $this->blocks);
        $this->assertEmpty($this->queries);
    }

    public static function badSources(): array
    {
        return [
            ['registrations', ['row_count' => 2, 'rows' => [['network_ip' => self::IP]]]],
            ['registrations', ['row_count' => 1, 'rows' => [['network_ip' => 'invalid']]]],
            ['channels', ['row_count' => 1]],
            ['channels', ['row_count' => 1, 'rows' => [['name' => 'sofia/other/a']]]],
            ['channels', ['row_count' => 0, 'rows' => null]],
            ['acl', []],
        ];
    }

    #[DataProvider('badSources')]
    public function test_incomplete_safety_information_cannot_block(string $source, array $data): void
    {
        if ($source === 'acl') {
            DB::table('v_access_control_nodes')->insert([
                'access_control_node_uuid' => (string) Str::uuid(), 'node_type' => 'allow', 'node_cidr' => 'broken/16',
            ]);
        } else {
            $this->snapshots["$source as json"] = $data;
        }
        try {
            $this->decide();
            $this->fail('An incomplete decision must be rejected.');
        } catch (\RuntimeException) {
            $this->assertSame([], $this->blocks);
        }
    }

    public function test_firewall_lists_separate_actions_and_unblocks_only_the_selected_id(): void
    {
        app(InstallSchema::class)->ensureSettingsSchema();
        $this->decide();
        $block = reset($this->blocks);
        $expired = new Block((string) Str::uuid(), self::IP, 'old', now()->timestamp - 3600, now()->timestamp);
        $controller = new class extends FirewallController {
            public string $listing;
            public function getIptablesRules() { return $this->listing; }
            public function getEventGuardLogs(array $ips = [])
            {
                return [$ips[0] => (object) [
                    'event_guard_log_uuid' => (string) Str::uuid(), 'hostname' => gethostname(),
                    'log_date' => now()->subHour()->toDateTimeString(), 'log_status' => 'blocked',
                    'filter' => 'sip-auth-ip', 'extension' => '100', 'user_agent' => null,
                ]];
            }
        };
        $controller->listing = 'Chain sip-auth-ip (1 references)'."\n".'1 DROP 0 -- '.self::IP." 0.0.0.0/0\n"
            ."Chain sip-invite (1 references)\n";
        foreach ([$block, $expired] as $item) {
            $controller->listing .= '1 DROP 0 -- '.self::IP.' 0.0.0.0/0 TIME until date UTC /* '.$item->arguments()[9]." */\n";
        }
        $this->assertCount(2, $controller->builder());
        $this->assertSame([$block->id], $controller->builder(['search' => 'first'])->pluck('uuid')->all());
        $this->assertSame('sip-auth-ip', $controller->builder()->firstWhere('target', self::IP)['filter']);
        session(['permissions' => [(object) ['permission_name' => 'firewall_list_view']]]);
        $target = 'sip-invite:'.$block->id;
        request()->merge(['sort' => '-date']);
        $rows = $controller->getData(request())->items();
        $this->assertSame([$target, self::IP], array_column($rows, 'target'));
        $this->assertNotEmpty($rows[0]['expires']);
        $this->assertNull($rows[1]['expires']);
        request()->merge(['filter' => ['search' => 'first']]);
        $this->assertSame([$target], $controller->selectAll()->getData(true)['items']);
        request()->merge(['items' => [$target]]);
        $this->assertSame(200, $controller->destroy($this->rules)->getStatusCode());
        $this->assertSame([$block->id => 'unblocked'], $this->releases);
        $this->guard->reconcile([]);
        $this->decide();
        $this->assertSame(200, $controller->destroy($this->rules)->getStatusCode());
        $this->assertCount(1, $this->blocks, 'A stale selection must never remove a later block.');
    }
}

<?php

namespace Tests\Feature;

use App\Services\AccessControlService;
use App\Services\FreeswitchEslService;
use App\Services\Install\InstallSchema;
use App\Services\SipFirewall;
use App\Services\SipFirewallRules;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class SipFirewallTest extends TestCase
{
    private const IP = '192.0.2.100';

    private SipFirewall $guard;
    private SipFirewallRules $rules;
    private string $registrations = '{"row_count":0}';

    protected function setUp(): void
    {
        parent::setUp();
        config(['cache.default' => 'array', 'database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        app(InstallSchema::class)->ensureUsersSchema();
        app(InstallSchema::class)->ensureAccessControlsSchema();
        $this->freezeTime();
        $socket = Mockery::mock();
        $socket->shouldReceive('api')->with('show', 'registrations as json')->andReturnUsing(function () {
            $reply = Mockery::mock();
            $reply->shouldReceive('getBody')->andReturn($this->registrations);
            return $reply;
        });
        $esl = Mockery::mock(FreeswitchEslService::class);
        $esl->shouldReceive('connection')->andReturn($socket);
        $this->rules = Mockery::mock(SipFirewallRules::class);
        $this->guard = new SipFirewall($esl, $this->rules, app(AccessControlService::class));
    }

    private function events(int $count, array $overrides = []): void
    {
        $headers = $overrides + [
            'Event-Subclass' => 'sofia::register_failure', 'registration-type' => 'REGISTER',
            'Event-Date-Timestamp' => now()->timestamp * 1000000, 'network-ip' => self::IP,
            'to-user' => '200', 'to-host' => 'tenant.example', 'user-agent' => 'test phone',
        ];
        $event = Mockery::mock();
        $event->shouldReceive('getHeader')->andReturnUsing(fn ($name) => isset($headers[$name]) ? rawurlencode((string) $headers[$name]) : null);
        for ($i = 0; $i < $count; $i++) {
            $this->guard->handle($event);
        }
    }

    public function test_listener_requests_registration_successes_and_all_authentication_failures(): void
    {
        $listener = Mockery::mock(FreeswitchEslService::class);
        $listener->shouldReceive('connection')->once()->andReturnSelf();
        $listener->shouldReceive('subscribeToEvents')->once()
            ->with('plain', 'CUSTOM sofia::register sofia::register_failure')
            ->andReturn(false);
        $this->app->instance(FreeswitchEslService::class, $listener);
        $this->artisan('esl:listen-sip-firewall')->assertExitCode(1);
    }

    public static function authenticationMethods(): array
    {
        return ['registration' => ['REGISTER'], 'call' => ['INVITE']];
    }

    #[DataProvider('authenticationMethods')]
    public function test_five_failures_in_a_rolling_window_and_correct_rule_and_log(string $method): void
    {
        $this->rules->shouldReceive('block')->once()->withArgs(fn ($ip, $chain, $log) =>
            $ip === self::IP && $chain === 'sip-auth-fail' && $log['extension'] === '200@tenant.example'
            && $log['ip_address'] === $ip && $log['log_status'] === 'blocked');
        $headers = ['registration-type' => $method];
        $this->events(4, $headers);
        $this->travel(299)->seconds();
        $this->events(1, ['registration-type' => 'OPTIONS']);
        $this->events(1, ['Event-Subclass' => 'sofia::pre_register']);
        $this->travel(1)->seconds();
        $this->events(4, $headers);
        $this->events(5, ['Event-Date-Timestamp' => now()->subMinutes(6)->timestamp * 1000000]);
        $this->events(1, $headers);
    }

    public function test_call_and_registration_failures_share_the_source_counter(): void
    {
        $this->rules->shouldReceive('block')->once()->with(self::IP, 'sip-auth-fail', Mockery::type('array'));
        $this->events(3);
        $this->events(2, ['registration-type' => 'INVITE']);
    }

    #[DataProvider('authenticationMethods')]
    public function test_first_failure_to_a_numeric_host_blocks_the_source(string $method): void
    {
        $this->rules->shouldReceive('block')->once()->withArgs(fn ($ip, $chain, $log) =>
            $ip === self::IP && $chain === 'sip-auth-ip' && $log['filter'] === $chain
            && $log['extension'] === '200@192.0.2.1');
        $this->events(1, ['to-host' => '192.0.2.1', 'registration-type' => $method]);
    }

    public function test_old_failures_and_initial_challenges_to_an_ip_do_not_block(): void
    {
        $this->rules->shouldNotReceive('block');
        $this->events(1, ['to-host' => '192.0.2.1', 'Event-Date-Timestamp' => now()->subMinutes(6)->timestamp * 1000000]);
        $this->events(1, ['to-host' => '192.0.2.1', 'Event-Subclass' => 'sofia::pre_register', 'registration-type' => null]);
    }

    public function test_listener_start_trusts_an_office_with_an_existing_registration(): void
    {
        $this->rules->shouldReceive('prepare')->once();
        $this->rules->shouldNotReceive('block');
        $this->registrations = '{"row_count":1,"rows":[{"reg_user":"901","network_ip":"192.0.2.100"}]}';
        $this->guard->initialize();
        $this->registrations = '{"row_count":0}';
        $this->events(1, ['to-host' => '192.0.2.1', 'registration-type' => 'INVITE']);
        $this->assertTrue(Cache::has('sip-firewall:registered:'.self::IP));
    }

    #[DataProvider('authenticationMethods')]
    public function test_a_different_registered_phone_at_the_same_address_prevents_a_ban(string $method): void
    {
        $this->rules->shouldNotReceive('block');
        $this->events(4);
        $this->registrations = '{"row_count":1,"rows":[{"reg_user":"900","realm":"other.example","network_ip":"::ffff:192.0.2.100"}]}';
        $this->events(1, ['to-host' => '192.0.2.1', 'registration-type' => $method]);
        $this->registrations = '{"row_count":0}';
        $this->events(12, ['registration-type' => $method]);
    }

    public function test_success_for_shared_ip_clears_failures_and_protects_for_a_day(): void
    {
        $this->rules->shouldReceive('block')->once()->with(self::IP, 'sip-auth-fail', Mockery::type('array'));
        $this->events(4);
        $this->events(1, ['Event-Subclass' => 'sofia::register', 'expires' => '300', 'to-user' => '901']);
        $this->travel(23)->hours();
        $this->events(10, ['registration-type' => 'INVITE']);
        $this->events(1, ['to-host' => '192.0.2.1', 'registration-type' => 'INVITE']);
        $this->assertFalse(Cache::has('sip-firewall:failures:'.self::IP));
        $this->travel(2)->hours();
        $this->events(5);
    }

    public function test_all_acl_allow_lists_are_checked_again_at_decision_time(): void
    {
        foreach (['192.0.2.0/24', '198.51.100.9'] as $cidr) {
            DB::table('v_access_control_nodes')->insert([
                'access_control_node_uuid' => (string) Str::uuid(), 'access_control_uuid' => (string) Str::uuid(),
                'node_type' => 'allow', 'node_cidr' => $cidr,
            ]);
        }
        $this->rules->shouldNotReceive('block');
        $this->events(5);
        $this->events(5, ['network-ip' => '198.51.100.9']);
        $this->events(1, ['to-host' => '192.0.2.1', 'registration-type' => 'INVITE']);
        $this->events(4, ['network-ip' => '203.0.113.3']);
        DB::table('v_access_control_nodes')->insert([
            'access_control_node_uuid' => (string) Str::uuid(), 'node_type' => 'allow', 'node_cidr' => '203.0.113.0/28',
        ]);
        $this->events(1, ['network-ip' => '203.0.113.3']);
    }

    public function test_incomplete_registration_snapshot_never_authorizes_a_block(): void
    {
        $this->rules->shouldNotReceive('block');
        $this->registrations = '{"row_count":1}';
        $this->expectExceptionMessage('incomplete registration list');
        $this->events(5);
    }

    public function test_recent_successful_web_login_remains_trusted(): void
    {
        DB::table('v_user_logs')->insert([
            'user_log_uuid' => (string) Str::uuid(), 'remote_address' => self::IP,
            'result' => 'success', 'timestamp' => now()->subDays(7),
        ]);
        $this->rules->shouldNotReceive('block');
        $this->events(6);
        $this->events(1, ['to-host' => '192.0.2.1', 'registration-type' => 'INVITE']);
    }
}

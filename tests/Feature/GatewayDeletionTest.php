<?php

namespace Tests\Feature;

use App\Models\Domain;
use App\Models\User;
use App\Services\AccessControlService;
use App\Services\FreeswitchEslService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class GatewayDeletionTest extends TestCase
{
    private const DOMAIN = '10000000-0000-4000-8000-000000000001';
    private const OTHER_DOMAIN = '10000000-0000-4000-8000-000000000002';

    private array $unloads = [];

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'database.default' => 'gateway_deletion',
            'database.connections.gateway_deletion' => ['driver' => 'sqlite', 'database' => ':memory:'],
            'session.driver' => 'array',
            'cache.default' => 'array',
        ]);
        DB::statement('CREATE TABLE v_domains (domain_uuid TEXT PRIMARY KEY, domain_name TEXT)');
        DB::statement('CREATE TABLE v_gateways (gateway_uuid TEXT PRIMARY KEY, domain_uuid TEXT, profile TEXT, enabled TEXT)');
        DB::statement('CREATE TABLE v_default_settings (default_setting_category TEXT, default_setting_subcategory TEXT, default_setting_name TEXT, default_setting_value TEXT, default_setting_enabled BOOLEAN)');
        DB::table('v_domains')->insert([
            ['domain_uuid' => self::DOMAIN, 'domain_name' => 'first.invalid'],
            ['domain_uuid' => self::OTHER_DOMAIN, 'domain_name' => 'second.invalid'],
        ]);

        $esl = $this->createStub(FreeswitchEslService::class);
        $esl->method('isConnected')->willReturn(true);
        $esl->method('executeCommand')->willReturnCallback(function ($command) {
            if (str_contains($command, ' killgw ')) {
                $this->unloads[] = [DB::transactionLevel(), $command];
            }
            return $command === 'switchname' ? 'test-switch' : '+OK';
        });
        $this->app->instance(FreeswitchEslService::class, $esl);
        $this->withoutMiddleware();
        $this->actingAs((new User)->forceFill(['user_uuid' => (string) Str::uuid(), 'domain_uuid' => self::OTHER_DOMAIN]));
        Log::spy();
    }

    #[DataProvider('domainDeletionRoutes')]
    public function test_domain_deletion_unloads_only_its_gateways_after_commit(string $route): void
    {
        $first = $this->gateway(self::DOMAIN, 'carrier trunk');
        $second = $this->gateway(self::DOMAIN, null);
        $other = $this->gateway(self::OTHER_DOMAIN, 'carrier trunk');
        $global = $this->gateway(null, 'external');

        if ($route === 'api') {
            $this->deleteJson('/api/v1/domains/'.self::DOMAIN)->assertOk()->assertJsonPath('deleted', true);
        } else {
            $this->postJson(route('domains.bulk.delete'), ['items' => [self::DOMAIN]])->assertOk();
        }

        $this->assertDatabaseMissing('v_domains', ['domain_uuid' => self::DOMAIN]);
        $this->assertDatabaseMissing('v_gateways', ['domain_uuid' => self::DOMAIN]);
        $this->assertDatabaseHas('v_gateways', ['gateway_uuid' => $other]);
        $this->assertDatabaseHas('v_gateways', ['gateway_uuid' => $global]);
        $this->assertEqualsCanonicalizing([
            [0, "sofia profile 'carrier trunk' killgw {$first}"],
            [0, "sofia profile 'external' killgw {$second}"],
        ], $this->unloads);
    }

    public static function domainDeletionRoutes(): array
    {
        return [['api'], ['domains page']];
    }

    public function test_rolling_back_domain_deletion_keeps_the_gateway_running(): void
    {
        $uuid = $this->gateway(self::DOMAIN, 'external');

        DB::beginTransaction();
        Domain::findOrFail(self::DOMAIN)->delete();
        $this->assertDatabaseMissing('v_gateways', ['gateway_uuid' => $uuid]);
        DB::rollBack();

        $this->assertDatabaseHas('v_gateways', ['gateway_uuid' => $uuid]);
        $this->assertSame([], $this->unloads);
    }

    public function test_deleting_from_gateways_unloads_the_gateway_once(): void
    {
        $uuid = $this->gateway(self::DOMAIN, 'external');
        $this->withSession(['domain_uuid' => self::DOMAIN, 'permissions' => [(object) ['permission_name' => 'gateway_delete']]]);
        $this->mock(AccessControlService::class, function ($mock) {
            $mock->shouldReceive('removeGatewayProviderIps')->once();
            $mock->shouldReceive('sync')->once();
        });

        $this->postJson(route('gateways.bulk.delete'), ['items' => [$uuid]])->assertOk();

        $this->assertDatabaseMissing('v_gateways', ['gateway_uuid' => $uuid]);
        $this->assertSame([[0, "sofia profile 'external' killgw {$uuid}"]], $this->unloads);
    }

    private function gateway(?string $domainUuid, ?string $profile): string
    {
        $uuid = (string) Str::uuid();
        DB::table('v_gateways')->insert([
            'gateway_uuid' => $uuid, 'domain_uuid' => $domainUuid, 'profile' => $profile, 'enabled' => 'true',
        ]);
        return $uuid;
    }
}

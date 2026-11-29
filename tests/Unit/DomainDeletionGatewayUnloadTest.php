<?php

namespace Tests\Unit;

use App\Models\Domain;
use App\Models\FusionCache;
use App\Services\FreeswitchEslService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Mockery;
use ReflectionProperty;
use Tests\TestCase;

class DomainDeletionGatewayUnloadTest extends TestCase
{
    private array $commands = [];
    private $previousCacheType;

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:', 'cache.default' => 'array']);
        DB::purge('sqlite');
        DB::reconnect('sqlite');

        // No FusionCache backend: flushAll() returns early instead of opening its own ESL connection.
        $cacheType = new ReflectionProperty(FusionCache::class, 'cacheType');
        $this->previousCacheType = $cacheType->getValue();
        $cacheType->setValue(null, '');

        foreach ([
            'v_domains' => ['domain_uuid', 'domain_name'],
            'v_gateways' => ['gateway_uuid', 'domain_uuid', 'gateway', 'profile', 'enabled'],
            'v_default_settings' => ['default_setting_uuid', 'default_setting_category', 'default_setting_subcategory',
                'default_setting_name', 'default_setting_value', 'default_setting_enabled'],
        ] as $name => $columns) {
            Schema::create($name, function (Blueprint $table) use ($columns) {
                foreach ($columns as $column) {
                    $table->string($column)->nullable();
                }
                $table->primary($columns[0]);
            });
        }

        DB::table('v_domains')->insert([
            ['domain_uuid' => 'domain-a', 'domain_name' => 'a.test'],
            ['domain_uuid' => 'domain-b', 'domain_name' => 'b.test'],
        ]);
        DB::table('v_gateways')->insert([
            ['gateway_uuid' => 'gw-a-external', 'domain_uuid' => 'domain-a', 'gateway' => 'trunk 1', 'profile' => 'external', 'enabled' => 'true'],
            ['gateway_uuid' => 'gw-a-internal', 'domain_uuid' => 'domain-a', 'gateway' => 'trunk 2', 'profile' => 'internal', 'enabled' => 'true'],
            ['gateway_uuid' => 'gw-a-disabled', 'domain_uuid' => 'domain-a', 'gateway' => 'trunk 3', 'profile' => 'external', 'enabled' => 'false'],
            ['gateway_uuid' => 'gw-b-external', 'domain_uuid' => 'domain-b', 'gateway' => 'trunk 4', 'profile' => 'external', 'enabled' => 'true'],
        ]);
    }

    protected function tearDown(): void
    {
        while (DB::transactionLevel()) {
            DB::rollBack();
        }
        DB::purge('sqlite');
        (new ReflectionProperty(FusionCache::class, 'cacheType'))->setValue(null, $this->previousCacheType);
        parent::tearDown();
    }

    private function bindEsl(bool $connected): void
    {
        $esl = Mockery::mock(FreeswitchEslService::class);
        $esl->shouldReceive('isConnected')->andReturn($connected);
        $esl->shouldReceive('disconnect')->zeroOrMoreTimes();
        $esl->shouldReceive('executeCommand')->andReturnUsing(function ($command) {
            $this->commands[] = $command;

            return '+OK';
        });
        $this->app->instance(FreeswitchEslService::class, $esl);
    }

    public function test_deleting_a_domain_unloads_its_enabled_gateways_from_freeswitch(): void
    {
        $this->bindEsl(true);

        Domain::query()->findOrFail('domain-a')->delete();

        $this->assertSame([
            "sofia profile 'external' killgw gw-a-external",
            "sofia profile 'internal' killgw gw-a-internal",
            'bgapi reloadxml',
        ], $this->commands);
        $this->assertDatabaseMissing('v_gateways', ['domain_uuid' => 'domain-a']);
        $this->assertDatabaseHas('v_gateways', ['gateway_uuid' => 'gw-b-external']);
    }

    public function test_domain_is_still_deleted_when_freeswitch_is_unreachable(): void
    {
        $this->bindEsl(false);

        Domain::query()->findOrFail('domain-a')->delete();

        $this->assertSame([], $this->commands);
        $this->assertDatabaseMissing('v_domains', ['domain_uuid' => 'domain-a']);
        $this->assertDatabaseMissing('v_gateways', ['domain_uuid' => 'domain-a']);
    }
}

<?php

namespace Tests\Feature;

use App\Http\Controllers\DialplanController;
use App\Models\DialplanDetails;
use App\Models\Dialplans;
use App\Models\User;
use App\Services\DialplanService;
use App\Services\OutboundRouteCopyService;
use App\Services\OutboundRouteService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class OutboundRouteCopyTest extends TestCase
{
    private const URL = '/api/dialplans/outbound-routes/copy-to-domain';
    private const SOURCE = 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';
    private const TARGET = 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb';
    private const FOREIGN = 'cccccccc-cccc-4ccc-8ccc-cccccccccccc';
    private const USER = '11111111-1111-4111-8111-111111111111';
    private const GATEWAY = '22222222-2222-4222-8222-222222222222';
    private const ALTERNATE = '33333333-3333-4333-8333-333333333333';
    private const PERMISSIONS = ['dialplan_view', 'domain_select', 'outbound_route_add', 'outbound_route_copy'];

    private array $cleared = [];

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'copy_test', 'database.connections.copy_test' => [
            'driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '',
        ], 'cache.default' => 'array', 'session.driver' => 'array']);

        foreach ([new Dialplans, new DialplanDetails] as $model) {
            Schema::create($model->getTable(), function (Blueprint $table) use ($model) {
                $table->uuid($model->getKeyName())->primary();
                foreach (array_diff($model->getFillable(), [$model->getKeyName()]) as $column) {
                    $table->text($column)->nullable();
                }
                if ($model instanceof Dialplans) {
                    $table->text('template_signature')->nullable();
                }
            });
        }
        foreach ([
            'v_domains' => ['domain_name', 'domain_description', 'domain_enabled'],
            'v_gateways' => ['gateway_uuid', 'enabled'],
            'v_bridges' => ['bridge_uuid', 'bridge_enabled', 'bridge_destination'],
            'v_extensions' => ['extension', 'user_context', 'enabled'],
        ] as $name => $columns) {
            Schema::create($name, function (Blueprint $table) use ($columns) {
                $table->uuid('domain_uuid')->nullable();
                foreach ($columns as $column) {
                    $table->text($column)->nullable();
                }
            });
        }
        foreach ([self::SOURCE => 'a.invalid', self::TARGET => 'b.invalid', self::FOREIGN => 'c.invalid'] as $uuid => $name) {
            DB::table('v_domains')->insert(['domain_uuid' => $uuid, 'domain_name' => $name,
                'domain_description' => $uuid === self::TARGET ? 'Branch' : null, 'domain_enabled' => 'true']);
        }
        DB::table('v_gateways')->insert([
            ['gateway_uuid' => self::GATEWAY, 'domain_uuid' => null, 'enabled' => 'true'],
            ['gateway_uuid' => self::ALTERNATE, 'domain_uuid' => self::SOURCE, 'enabled' => 'true'],
        ]);

        $this->actingAs((new User)->forceFill(['user_uuid' => self::USER, 'domain_uuid' => self::SOURCE]));
        $this->withSession(['user_uuid' => self::USER, 'domain_uuid' => self::SOURCE, 'domain_name' => 'a.invalid',
            'domains' => [['domain_uuid' => self::SOURCE], ['domain_uuid' => self::TARGET]],
            'user.groups' => [(object) ['group_name' => 'superadmin', 'group_level' => 80]]]);
        $this->grant();
        $this->partialMock(DialplanService::class)->shouldReceive('clearDialplanCache')->andReturnUsing(function ($context) {
            $this->assertSame(0, DB::transactionLevel());
            $this->cleared[] = $context;
        });
    }

    private function grant(array $permissions = self::PERMISSIONS): void
    {
        $this->withSession(['permissions' => array_map(fn ($name) => (object) ['permission_name' => $name], $permissions)]);
    }

    private function route(string $actions = '', array $overrides = []): string
    {
        $uuid = (string) Str::uuid();
        DB::table('v_dialplans')->insert($overrides + [
            'dialplan_uuid' => $uuid, 'app_uuid' => OutboundRouteService::APP_UUID,
            'domain_uuid' => self::SOURCE, 'dialplan_context' => 'a.invalid', 'dialplan_name' => 'Local calls',
            'dialplan_description' => 'Custom route', 'dialplan_order' => '110', 'dialplan_enabled' => 'true',
            'dialplan_continue' => 'false', 'template_signature' => 'stock', 'update_user' => self::FOREIGN,
            'dialplan_xml' => '<extension name="Local calls" uuid="'.$uuid.'"><condition field="destination_number" expression="^9(\d+)$">'
                .$actions.'</condition></extension>',
        ]);

        return $uuid;
    }

    private function copy(array $items, string $domain = self::TARGET)
    {
        return $this->postJson(self::URL, ['items' => $items, 'target_domain_uuid' => $domain, 'dialplan_context' => 'global']);
    }

    public function test_copies_generated_routes_and_global_custom_xml_without_modifying_the_originals(): void
    {
        $this->grant([...self::PERMISSIONS, 'dialplan_domain', 'outbound_route_any_gateway']);
        $created = (new OutboundRouteService(new class extends DialplanService {
            public function clearDialplanCache(?string $context): void {}
        }))->create([
            'dialplan_name' => 'National', 'domain_uuid' => self::SOURCE, 'dialplan_context' => 'a.invalid',
            'dialplan_expression' => '^9(\d{10})$', 'gateway' => self::GATEWAY.':Primary',
            'gateway_2' => self::ALTERNATE.':Backup', 'dialplan_order' => 102, 'dialplan_enabled' => 'false',
            'dialplan_description' => 'Prefix and failover', 'prefix_number' => '1',
        ]);
        $id = $created['dialplan_uuids'][0];
        $global = $this->route('<action application="set" data="custom=one &amp; two" inline="true"/>',
            ['domain_uuid' => null, 'dialplan_context' => 'global']);
        $before = Dialplans::findOrFail($id);
        $originalXml = $before->dialplan_xml;
        $this->copy([$id, $global])->assertCreated()->assertJson(['count' => 2, 'skipped' => 0, 'domain' => 'Branch']);
        $this->assertSame(['b.invalid'], $this->cleared);
        $this->assertSame($originalXml, $before->fresh()->dialplan_xml);
        $this->assertSame('global', Dialplans::findOrFail($global)->dialplan_context);
        $copies = Dialplans::where('domain_uuid', self::TARGET)->get();
        $this->assertCount(2, $copies);
        $copy = $copies->firstWhere('dialplan_name', $before->dialplan_name);
        $this->assertNotSame($id, $copy->dialplan_uuid);
        $this->assertSame('b.invalid', $copy->dialplan_context);
        $this->assertSame(OutboundRouteService::APP_UUID, $copy->app_uuid);
        $this->assertSame('Prefix and failover', $copy->dialplan_description);
        $this->assertFalse($copy->dialplan_enabled);
        $this->assertSame('102', $copy->dialplan_order);
        $this->assertSame(str_replace($id, $copy->dialplan_uuid, $originalXml), $copy->dialplan_xml);
        $details = fn ($plan) => $plan->dialplan_details()->orderBy('dialplan_detail_order')->get()
            ->map(fn ($row) => collect($row->getAttributes())->except(['domain_uuid', 'dialplan_uuid', 'dialplan_detail_uuid', 'insert_date'])->all());
        $this->assertSame($details($before)->all(), $details($copy)->all());
        $this->assertContains('false', $details($copy)->pluck('dialplan_detail_enabled'));
        $this->assertSame([self::TARGET], $copy->dialplan_details->pluck('domain_uuid')->unique()->all());
        $this->assertEmpty(array_intersect($before->dialplan_details->modelKeys(), $copy->dialplan_details->modelKeys()));
        $custom = $copies->firstWhere('dialplan_name', 'Local calls');
        $this->assertTrue($custom->dialplan_enabled);
        $this->assertNull($custom->template_signature);
        $this->assertNull($custom->update_user);
        $this->assertSame(self::USER, $custom->insert_user);
        $this->assertStringContainsString('custom=one &amp; two', $custom->dialplan_xml);
        $this->assertStringContainsString('uuid="'.$custom->dialplan_uuid.'"', $custom->dialplan_xml);
        $this->assertCount(0, $custom->dialplan_details);

        $this->copy([$id, $global])->assertOk()->assertJson(['count' => 0, 'skipped' => 2]);
        $this->assertSame(['b.invalid'], $this->cleared);
        $this->assertDatabaseCount('v_dialplans', 4);
    }

    public function test_retargets_known_actions_in_both_xml_and_details_and_preserves_manual_edits(): void
    {
        $id = $this->route('<action application="set" data="domain_uuid='.self::SOURCE.'"/>'
            .'<action application="export" data="domain_name=a.invalid"/>'
            .'<action application="set" data="xml_only=${domain_name}"/>'
            .'<anti-action application="transfer" data="100 XML a.invalid"/>');
        DB::table('v_dialplan_details')->insert(['dialplan_uuid' => $id, 'dialplan_detail_uuid' => (string) Str::uuid(),
            'domain_uuid' => self::SOURCE, 'dialplan_detail_tag' => 'action', 'dialplan_detail_type' => 'transfer',
            'dialplan_detail_data' => '200 XML a.invalid', 'dialplan_detail_enabled' => 'false']);
        $this->copy([$id])->assertCreated();
        $copy = Dialplans::where('domain_uuid', self::TARGET)->sole();
        $this->assertStringContainsString('domain_uuid='.self::TARGET, $copy->dialplan_xml);
        $this->assertStringContainsString('domain_name=b.invalid', $copy->dialplan_xml);
        $this->assertStringContainsString('xml_only=${domain_name}', $copy->dialplan_xml);
        $this->assertStringContainsString('100 XML b.invalid', $copy->dialplan_xml);
        $this->assertSame('200 XML b.invalid', $copy->dialplan_details->sole()->dialplan_detail_data);
        $this->assertSame('200 XML a.invalid', Dialplans::findOrFail($id)->dialplan_details->sole()->dialplan_detail_data);
    }

    public function test_duplicates_are_skipped_without_suppressing_distinct_routes_or_overwriting_existing_ones(): void
    {
        $one = $this->route();
        $same = $this->route();
        $different = $this->route('', ['dialplan_order' => '120', 'dialplan_enabled' => 'false']);
        $this->copy([$one, $same])->assertCreated()->assertJson(['count' => 1, 'skipped' => 1]);
        $this->copy([$same, $different])->assertCreated()->assertJson(['count' => 1, 'skipped' => 1]);
        $this->assertSame(['110', '120'], Dialplans::where('domain_uuid', self::TARGET)
            ->orderBy('dialplan_order')->pluck('dialplan_order')->all());
        $this->assertSame(['b.invalid', 'b.invalid'], $this->cleared);
    }

    public function test_only_available_primary_and_alternate_gateways_can_be_used(): void
    {
        $route = $this->route('<action application="bridge" data="sofia/gateway/'.self::GATEWAY.'/$1"/>'
            .'<action application="bridge" data="sofia/gateway/'.self::ALTERNATE.'/$1"/>');
        $this->grant([...self::PERMISSIONS, 'outbound_route_any_gateway']);
        DB::table('v_gateways')->where('gateway_uuid', self::ALTERNATE)->update(['enabled' => 'false']);
        $this->copy([$route])->assertJsonValidationErrors('target_domain_uuid');
        DB::table('v_gateways')->where('gateway_uuid', self::ALTERNATE)->delete();
        $this->copy([$route])->assertJsonValidationErrors('target_domain_uuid');
        $this->assertSame([], $this->cleared);
        $this->grant();
        DB::table('v_gateways')->update(['domain_uuid' => self::TARGET]);
        $this->copy([$this->route('<action application="bridge" data="sofia/gateway/'.self::GATEWAY.'/$1"/>')])->assertCreated();
    }

    public function test_permissions_destination_scope_and_whole_selection_are_enforced(): void
    {
        $id = $this->route();
        foreach (self::PERMISSIONS as $permission) {
            $this->grant(array_diff(self::PERMISSIONS, [$permission]));
            $this->copy([$id])->assertForbidden();
        }
        $this->grant([...self::PERMISSIONS, 'dialplan_all']);
        $this->copy([$id], self::SOURCE)->assertForbidden();
        $this->copy([$id], self::FOREIGN)->assertForbidden();
        $this->copy([])->assertJsonValidationErrors('items');
        $this->copy([$id, $id])->assertJsonValidationErrors('items.0');
        $this->copy([$id], '')->assertJsonValidationErrors('target_domain_uuid');
        foreach ([['app_uuid' => self::USER], ['domain_uuid' => self::FOREIGN], ['domain_uuid' => null]] as $overrides) {
            $this->copy([$id, $this->route('', $overrides)])->assertNotFound();
        }
        DB::table('v_domains')->where('domain_uuid', self::TARGET)->update(['domain_enabled' => 'false']);
        $this->copy([$id])->assertForbidden();
        $this->assertDatabaseMissing('v_dialplans', ['domain_uuid' => self::TARGET]);
        $this->assertSame([], $this->cleared);
    }

    public function test_modal_lists_only_other_accessible_domains_on_the_outbound_page(): void
    {
        $this->startSession();
        $page = function ($category) {
            request()->merge(['category' => $category]);
            $response = app(DialplanController::class)->index(app(OutboundRouteCopyService::class));
            request()->headers->set('X-Inertia', 'true');

            return $response->toResponse(request())->getData(true)['props'];
        };
        $this->assertFalse($page('inbound')['permissions']['copy_to_domain']);
        $this->assertSame([], $page('other')['copyDomains']);
        $outbound = $page('outbound');
        $this->assertTrue($outbound['permissions']['copy_to_domain']);
        $this->assertSame([['value' => self::TARGET, 'label' => 'Branch']], $outbound['copyDomains']);
        $this->assertStringEndsWith(self::URL, $outbound['routes']['copy_to_domain']);
    }

    public function test_invalid_targets_and_xml_prevent_partial_writes(): void
    {
        $good = $this->route();
        $this->grant([...self::PERMISSIONS, 'extension_view', 'bridge_view']);
        DB::table('v_bridges')->insert(['domain_uuid' => self::SOURCE, 'bridge_uuid' => self::ALTERNATE,
            'bridge_enabled' => 'true', 'bridge_destination' => 'sofia/example']);
        DB::table('v_extensions')->insert(['domain_uuid' => self::SOURCE, 'extension' => '921', 'enabled' => 'true', 'user_context' => 'public']);
        foreach ([
            '<action application="bridge" data="sofia/gateway/'.self::ALTERNATE.'/$1"/>',
            '<action application="bridge" data="sofia/gateway/unknown/$1"/>',
            '<action application="lua" data="bridge.lua '.self::ALTERNATE.'"/>',
            '<action application="bridge" data="${sofia_contact(*/921@${domain_name})}"/>',
            '<action application="bridge" data="user/100@a.invalid"/>',
            '<action application="system" data="blocked"/>',
            '<invalid>',
        ] as $action) {
            $this->copy([$good, $this->route($action)])->assertJsonValidationErrors('target_domain_uuid');
        }
        $this->assertDatabaseMissing('v_dialplans', ['domain_uuid' => self::TARGET]);
        $this->assertSame([], $this->cleared);
        DB::table('v_extensions')->insert(['domain_uuid' => self::TARGET, 'extension' => '921', 'enabled' => 'true', 'user_context' => 'public']);
        $this->copy([$this->route('<action application="bridge" data="${sofia_contact(*/921@${domain_name})}"/>')])->assertCreated();
    }
}

<?php

namespace Tests\Feature;

use App\Http\Middleware\AuthorizeUser;
use App\Models\Domain;
use App\Models\User;
use App\Services\Install\InstallSchema;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DomainManagementTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config([
            'database.default' => 'domain_management',
            'database.connections.domain_management' => ['driver' => 'sqlite', 'database' => ':memory:'],
            'cache.default' => 'array', 'session.driver' => 'array', 'data.structure_caching.cache.store' => 'array',
        ]);
        app(InstallSchema::class)->ensureDomainsSchema();
    }

    public static function updateRoutes(): array
    {
        return [['PUT', '/api/domains/'], ['PATCH', '/api/v1/domains/']];
    }

    public function test_bulk_delete_requires_delete_permission_before_validation_or_lookup(): void
    {
        $this->actingAs((new User)->forceFill(['user_uuid' => (string) Str::uuid(), 'domain_uuid' => (string) Str::uuid()]));
        $this->withSession(['permissions' => [
            (object) ['permission_name' => 'domain_view'],
            (object) ['permission_name' => 'domain_select'],
            (object) ['permission_name' => 'domain_all'],
        ]]);
        DB::enableQueryLog();
        $this->postJson(route('domains.bulk.delete'), [])->assertForbidden();
        $this->postJson(route('domains.bulk.delete'), ['items' => [(string) Str::uuid()]])->assertForbidden();
        $this->assertSame([], DB::getQueryLog());
    }

    public function test_bulk_delete_checks_every_account_before_any_cleanup(): void
    {
        Event::fake(['eloquent.deleting: '.Domain::class]);
        $user = (string) Str::uuid();
        $group = (string) Str::uuid();
        [$home, $direct, $viaGroup, $other] = array_map(fn () => (string) Str::uuid(), range(1, 4));
        foreach ([$home, $direct, $viaGroup, $other] as $id) {
            DB::table('v_domains')->insert(['domain_uuid' => $id, 'domain_name' => $id.'.invalid']);
        }
        DB::statement('CREATE TABLE v_user_groups (user_uuid TEXT, group_uuid TEXT)');
        DB::statement('CREATE TABLE user_domain_permission (user_uuid TEXT, domain_uuid TEXT)');
        DB::statement('CREATE TABLE user_domain_group_permissions (user_uuid TEXT, domain_group_uuid TEXT)');
        DB::statement('CREATE TABLE domain_group_relations (domain_group_uuid TEXT, domain_uuid TEXT)');
        DB::table('user_domain_permission')->insert(['user_uuid' => $user, 'domain_uuid' => $direct]);
        DB::table('user_domain_group_permissions')->insert(['user_uuid' => $user, 'domain_group_uuid' => $group]);
        DB::table('domain_group_relations')->insert(['domain_group_uuid' => $group, 'domain_uuid' => $viaGroup]);

        $this->actingAs((new User)->forceFill(['user_uuid' => $user, 'domain_uuid' => $home]));
        $this->withSession(['domain_uuid' => $home, 'permissions' => [(object) ['permission_name' => 'domain_delete']]]);
        $url = route('domains.bulk.delete');
        foreach ([[], ['invalid'], [[$direct]], [$direct, $direct]] as $items) {
            $this->postJson($url, compact('items'))->assertUnprocessable();
        }
        $this->postJson($url, ['items' => [$other]])->assertForbidden();
        $this->postJson($url, ['items' => [$direct, $other]])->assertForbidden();
        $this->assertDatabaseCount('v_domains', 4);
        Event::assertNotDispatched('eloquent.deleting: '.Domain::class);

        $this->postJson($url, ['items' => [$direct, $viaGroup]])->assertOk();
        $this->assertDatabaseCount('v_domains', 2);
        $this->assertDatabaseHas('v_domains', ['domain_uuid' => $home]);
        $this->assertDatabaseHas('v_domains', ['domain_uuid' => $other]);
    }

    public function test_all_account_access_still_rejects_a_partly_missing_selection(): void
    {
        Event::fake(['eloquent.deleting: '.Domain::class]);
        $user = (string) Str::uuid();
        $group = (string) Str::uuid();
        $target = (string) Str::uuid();
        DB::table('v_domains')->insert(['domain_uuid' => $target, 'domain_name' => 'target.invalid']);
        DB::statement('CREATE TABLE v_user_groups (user_uuid TEXT, group_uuid TEXT)');
        DB::statement('CREATE TABLE v_group_permissions (group_uuid TEXT, permission_name TEXT, permission_assigned TEXT)');
        DB::table('v_user_groups')->insert(['user_uuid' => $user, 'group_uuid' => $group]);
        DB::table('v_group_permissions')->insert(['group_uuid' => $group, 'permission_name' => 'domain_all', 'permission_assigned' => 'true']);
        $this->actingAs((new User)->forceFill(['user_uuid' => $user, 'domain_uuid' => (string) Str::uuid()]));
        $this->withSession(['permissions' => [(object) ['permission_name' => 'domain_delete'], (object) ['permission_name' => 'domain_all']]]);

        $url = route('domains.bulk.delete');
        $this->postJson($url, ['items' => [$target, (string) Str::uuid()]])->assertNotFound();
        Event::assertNotDispatched('eloquent.deleting: '.Domain::class);
        $this->assertDatabaseCount('v_domains', 1);
        $this->postJson($url, ['items' => [$target]])->assertOk();
        $this->assertDatabaseCount('v_domains', 0);
    }

    #[DataProvider('updateRoutes')]
    public function test_only_the_label_and_status_can_be_changed(string $method, string $path): void
    {
        Event::fake(['eloquent.created: '.Domain::class]);
        $domain = Domain::create([
            'domain_name' => 'account.example.com', 'domain_description' => 'Account', 'domain_enabled' => false,
        ]);
        $url = $path.$domain->getKey();
        $this->actingAs((new User)->forceFill(['user_uuid' => (string) Str::uuid(), 'domain_uuid' => $domain->getKey()]));
        $this->withSession(['permissions' => [(object) ['permission_name' => 'domain_edit']]]);
        if ($method === 'PATCH') {
            $this->withoutMiddleware(AuthorizeUser::class)->withToken('test');
        }

        $response = $this->json($method, $url, ['domain_description' => 'Changed', 'domain_name' => 'other.example.com']);
        if ($method === 'PATCH') {
            $response->assertStatus(400)->assertJsonPath('error.param', 'domain_name');
        } else {
            $response->assertUnprocessable()->assertJsonValidationErrors('domain_name');
        }
        $this->assertSame('Account', $domain->fresh()->domain_description);

        $this->json($method, $url, ['domain_description' => 'Renamed label', 'domain_name' => 'ACCOUNT.EXAMPLE.COM'])->assertOk();
        $this->assertDatabaseHas('v_domains', [
            'domain_uuid' => $domain->getKey(), 'domain_name' => 'account.example.com',
            'domain_description' => 'Renamed label', 'domain_enabled' => false,
        ]);
        $this->json($method, $url, ['domain_description' => 'Renamed label', 'domain_enabled' => true])->assertOk();
        $this->assertTrue((bool) $domain->fresh()->domain_enabled);
    }

    public function test_account_permission_defaults_and_existing_denials_survive_reseeding(): void
    {
        DB::statement('CREATE TABLE v_permissions (permission_uuid TEXT PRIMARY KEY, application_name, permission_name UNIQUE, insert_date)');
        DB::statement('CREATE TABLE v_groups (group_uuid TEXT PRIMARY KEY, group_name)');
        DB::statement('CREATE TABLE v_group_permissions (group_permission_uuid TEXT PRIMARY KEY, group_uuid, group_name, permission_name, permission_protected, permission_assigned, insert_date, UNIQUE(group_uuid, permission_name))');
        foreach (['superadmin', 'multi-site admin', 'admin'] as $group) {
            DB::table('v_groups')->insert(['group_name' => $group, 'group_uuid' => (string) Str::uuid()]);
        }
        $seeder = new DatabaseSeeder();
        $seed = function () use ($seeder) {
            (new \ReflectionMethod($seeder, 'createPermissions'))->invoke($seeder);
            (new \ReflectionMethod($seeder, 'createGroupPermissions'))->invoke($seeder);
        };
        $seed();

        $names = ['domain_add', 'domain_all', 'domain_delete', 'domain_edit', 'domain_select', 'domain_view'];
        $this->assertSame($names, DB::table('v_permissions')->where('application_name', 'Domains')->orderBy('permission_name')->pluck('permission_name')->all());
        $grants = DB::table('v_group_permissions')->whereIn('permission_name', $names);
        $this->assertEqualsCanonicalizing(['domain_add', 'domain_all', 'domain_edit', 'domain_select', 'domain_view'],
            (clone $grants)->where('group_name', 'superadmin')->pluck('permission_name')->all());
        $this->assertSame(['domain_select'], (clone $grants)->where('group_name', 'multi-site admin')->pluck('permission_name')->all());
        $this->assertFalse((clone $grants)->where('group_name', 'admin')->exists());

        $edit = $grants->where('group_name', 'superadmin')->where('permission_name', 'domain_edit');
        $edit->update(['permission_assigned' => 'false']);
        $seed();
        $this->assertSame('false', $edit->value('permission_assigned'));
    }
}

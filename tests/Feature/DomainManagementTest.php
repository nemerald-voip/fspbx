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

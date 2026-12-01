<?php

namespace Tests\Feature;

use App\Models\Groups;
use App\Models\User;
use App\Models\UserGroup;
use App\Services\Install\InstallSchema;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class GroupManagementAuthorizationTest extends TestCase
{
    private string $account;
    private string $otherAccount;
    private Groups $local;
    private Groups $foreign;
    private Groups $global;
    private Groups $higher;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'database.default' => 'group_access_test',
            'database.connections.group_access_test' => ['driver' => 'sqlite', 'database' => ':memory:'],
            'cache.default' => 'array',
            'session.driver' => 'array',
        ]);
        $schema = app(InstallSchema::class);
        $schema->ensureDomainsSchema();
        $schema->ensureUsersSchema();
        $schema->ensureGroupsSchema();
        $this->account = (string) Str::uuid();
        $this->otherAccount = (string) Str::uuid();
        foreach ([$this->account, $this->otherAccount] as $account) {
            DB::table('v_domains')->insert(['domain_uuid' => $account, 'domain_name' => $account.'.invalid', 'domain_enabled' => 'true']);
        }
        $this->local = $this->group('Support', 30, $this->account);
        $this->foreign = $this->group('Foreign', 30, $this->otherAccount);
        $this->global = $this->group('Shared', 30, null);
        $this->higher = $this->group('Managers', 60, $this->account);
        $actor = (new User)->forceFill(['user_uuid' => (string) Str::uuid(), 'domain_uuid' => $this->account]);
        $role = $this->group('Delegated', 50, $this->account);
        UserGroup::create(['group_uuid' => $role->getKey(), 'user_uuid' => $actor->getKey(), 'domain_uuid' => $this->account]);
        $this->actingAs($actor)->withSession(['domain_uuid' => $this->account, 'domain.language.code' => 'en-us']);
        $this->permissions();
    }

    private function group(string $name, int $level, ?string $account): Groups
    {
        return Groups::create(['group_name' => $name, 'group_level' => $level, 'domain_uuid' => $account]);
    }

    private function permissions(string ...$names): void
    {
        $this->withSession(['permissions' => array_map(fn ($name) => (object) ['permission_name' => $name], $names)]);
    }

    public function test_group_reads_and_form_choices_use_their_action_and_account(): void
    {
        $this->getJson(route('groups.data'))->assertForbidden();
        $this->postJson(route('groups.select.all'))->assertForbidden();
        $this->postJson(route('groups.item.options'))->assertForbidden();
        $this->permissions('group_view');
        $this->postJson(route('groups.item.options'), ['item_uuid' => $this->local->getKey()])->assertForbidden();
        $this->getJson(route('groups.data'))->assertOk()->assertJsonFragment(['group_uuid' => $this->global->getKey()])
            ->assertJsonMissing(['group_uuid' => $this->foreign->getKey()]);
        $selected = $this->postJson(route('groups.select.all'))->assertOk()->json('items');
        $this->assertContains($this->local->getKey(), $selected);
        $this->assertNotContains($this->foreign->getKey(), $selected);
        $this->permissions('group_add', 'group_edit', 'group_view');
        $form = $this->postJson(route('groups.item.options'))->assertOk();
        $this->assertSame([$this->account], array_column($form->json('domains'), 'value'));
        $this->assertSame(['10', '20', '30', '40', '50'], array_column($form->json('group_levels'), 'value'));
        $this->postJson(route('groups.item.options'), ['item_uuid' => $this->foreign->getKey()])->assertNotFound();
        $this->postJson(route('groups.item.options'), ['item_uuid' => $this->higher->getKey()])->assertForbidden();
        $rows = collect($this->getJson(route('groups.data'))->assertOk()->json('data'))->keyBy('group_uuid');
        $this->assertTrue($rows[$this->local->getKey()]['can_manage']);
        $this->assertFalse($rows[$this->global->getKey()]['can_manage']);
        $this->assertFalse($rows[$this->higher->getKey()]['can_clone']);
    }

    public function test_group_writes_preserve_scope_and_level_and_reject_a_mixed_delete(): void
    {
        $this->permissions('group_add', 'group_edit', 'group_delete');
        $data = ['group_name' => 'Support staff', 'group_level' => 40, 'domain_uuid' => $this->account];
        $this->putJson(route('groups.update', $this->foreign), $data)->assertNotFound();
        foreach ([$this->global, $this->higher] as $group) {
            $this->putJson(route('groups.update', $group), $data)->assertForbidden();
        }
        foreach ([['domain_uuid' => null], ['domain_uuid' => $this->otherAccount], ['group_level' => 70], ['group_name' => 'SUPERADMIN']] as $change) {
            $this->putJson(route('groups.update', $this->local), $change + $data)->assertForbidden();
            $this->postJson(route('groups.store'), $change + $data)->assertForbidden();
        }
        $this->postJson(route('groups.bulk.delete'), ['items' => [$this->local->getKey(), $this->global->getKey()]])->assertForbidden();
        $this->assertSame('Support', $this->local->refresh()->group_name);
        $this->putJson(route('groups.update', $this->local), $data)->assertOk();
        $this->assertSame('Support staff', $this->local->refresh()->group_name);
    }

    public function test_delegated_grants_memberships_and_clones_respect_the_editors_permissions(): void
    {
        $this->permissions('group_add', 'group_member_add', 'group_permission_add', 'group_permission_view', 'group_view');
        foreach (['group_view', 'other_permission'] as $name) {
            DB::table('v_permissions')->insert(['permission_uuid' => (string) Str::uuid(), 'permission_name' => $name]);
        }
        $grant = ['items' => ['group_view'], 'assigned' => true];
        $this->postJson(route('groups.permissions.toggle', $this->global), $grant)->assertForbidden();
        $this->postJson(route('groups.permissions.toggle', $this->higher), $grant)->assertForbidden();
        $this->postJson(route('groups.permissions.toggle', $this->local), ['items' => ['group_view', 'other_permission']] + $grant)->assertForbidden();
        $this->assertDatabaseCount('v_group_permissions', 0);
        $this->postJson(route('groups.permissions.toggle', $this->local), $grant)->assertOk();
        $this->assertDatabaseHas('v_group_permissions', ['group_uuid' => $this->local->getKey(), 'domain_uuid' => $this->account]);
        $this->postJson(route('groups.permissions.toggle', $this->local), ['assigned' => false] + $grant)->assertForbidden();
        DB::table('v_group_permissions')->insert([
            'group_permission_uuid' => (string) Str::uuid(), 'group_uuid' => $this->local->getKey(),
            'domain_uuid' => $this->otherAccount, 'permission_name' => 'group_view', 'permission_assigned' => 'true',
        ]);
        $permissions = collect($this->getJson(route('groups.permissions.data', $this->local))->assertOk()->json('data'))->keyBy('permission_name');
        $this->assertTrue($permissions['group_view']['can_grant']);
        $this->assertFalse($permissions['other_permission']['can_grant']);
        DB::table('v_group_permissions')->insert([
            'group_permission_uuid' => (string) Str::uuid(), 'group_uuid' => $this->global->getKey(),
            'permission_name' => 'other_permission', 'permission_assigned' => 'true',
        ]);
        $member = (string) Str::uuid();
        DB::table('v_users')->insert(['user_uuid' => $member, 'domain_uuid' => $this->account]);
        $this->postJson(route('groups.members.store', $this->global), ['user_uuid' => $member])->assertForbidden();
        $this->postJson(route('groups.clone'), ['items' => [$this->global->getKey()]])->assertForbidden();
        $this->postJson(route('groups.members.store', $this->local), ['user_uuid' => $member])->assertCreated();
        $this->postJson(route('groups.clone'), ['items' => [$this->local->getKey()]])->assertCreated();
        $this->permissions('group_permission_delete');
        $this->postJson(route('groups.permissions.toggle', $this->local), ['assigned' => false] + $grant)->assertOk();
        $this->assertDatabaseHas('v_group_permissions', [
            'group_uuid' => $this->local->getKey(), 'domain_uuid' => $this->otherAccount, 'permission_name' => 'group_view',
        ]);
    }

    public function test_superadmin_can_manage_global_groups_but_still_needs_the_action_permission(): void
    {
        $role = $this->group('superadmin', 80, null);
        UserGroup::create(['group_uuid' => $role->getKey(), 'user_uuid' => auth()->id(), 'domain_uuid' => $this->account]);
        DB::table('v_permissions')->insert(['permission_uuid' => (string) Str::uuid(), 'permission_name' => 'catalog_example']);

        $grant = ['assigned' => true, 'items' => ['catalog_example']];
        $this->permissions('group_permission_view');
        $this->getJson(route('groups.permissions.data', $this->global))->assertOk()->assertJsonPath('data.0.assigned', false);
        $this->postJson(route('groups.permissions.toggle', $this->global), $grant)->assertForbidden();
        $this->permissions('group_add', 'group_permission_edit');
        $domains = $this->postJson(route('groups.item.options'))->assertOk()->json('domains');
        $this->assertEqualsCanonicalizing(['', $this->account, $this->otherAccount], array_column($domains, 'value'));
        $this->postJson(route('groups.permissions.toggle', $this->global), $grant)->assertOk();
        $this->assertDatabaseHas('v_group_permissions', ['group_uuid' => $this->global->getKey(), 'permission_name' => 'catalog_example']);
    }
}

<?php

namespace App\Http\Controllers;

use Inertia\Inertia;
use App\Models\Domain;
use App\Models\Groups;
use App\Models\GroupPermissions;
use App\Models\UserGroup;
use Illuminate\Support\Str;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\JsonResponse;
use App\Services\Auth\UserSessionInvalidationService;
use App\Services\Auth\GroupManagementAccess;
use App\Http\Requests\CreatePermissionGroupRequest;
use App\Http\Requests\UpdatePermissionGroupRequest;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\QueryBuilder;

class GroupsController extends Controller
{

    protected $viewName = 'Groups';

    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index()
    {
        // Check permissions
        if (!userCheckPermission("group_view")) {
            return redirect('/');
        }

        return Inertia::render(
            $this->viewName,
            [
                'pagination' => [
                    'per_page' => fspbx_pagination_per_page(),
                    'per_page_options' => fspbx_pagination_options(),
                ],

                'routes' => [
                    'current_page' => route('groups.index'),
                    'data_route' => route('groups.data'),
                    'item_options' => route('groups.item.options'),
                    'bulk_delete' => route('groups.bulk.delete'),
                    'clone' => route('groups.clone'),
                    'select_all' => route('groups.select.all'),
                    'members_data' => route('groups.members.data', ['group' => '__group_uuid__']),
                    'members_store' => route('groups.members.store', ['group' => '__group_uuid__']),
                    'members_delete' => route('groups.members.delete', ['group' => '__group_uuid__']),
                ],
                'permissions' => [
                    'create' => userCheckPermission('group_add'),
                    'update' => userCheckPermission('group_edit'),
                    'destroy' => userCheckPermission('group_delete'),
                    'members' => userCheckPermission('group_member_view'),
                    'view_permissions' => userCheckPermission('group_permission_view'),
                    'domain_groups_view' => userCheckPermission('domain_groups_list_view'),
                ],
            ]
        );
    }

    public function permissionsIndex(Groups $group)
    {
        if (!userCheckPermission('group_permission_view')) {
            return redirect('/');
        }

        if (!$this->canAccessGroup($group)) {
            abort(404);
        }

        $canManage = GroupManagementAccess::current()->canManage($group);
        return Inertia::render('GroupPermissions', [
            'group' => [
                'group_uuid' => $group->group_uuid,
                'group_name' => $group->group_name,
                'group_level' => $group->group_level,
                'group_description' => $group->group_description,
            ],
            'routes' => [
                'groups' => route('groups.index'),
                'data_route' => route('groups.permissions.data', ['group' => $group]),
                'toggle' => route('groups.permissions.toggle', ['group' => $group]),
                'reload' => route('groups.permissions.reload', ['group' => $group]),
                'members_data' => route('groups.members.data', ['group' => '__group_uuid__']),
                'members_store' => route('groups.members.store', ['group' => '__group_uuid__']),
                'members_delete' => route('groups.members.delete', ['group' => '__group_uuid__']),
            ],
            'permissions' => [
                'assign' => $canManage && (userCheckPermission('group_permission_add') || userCheckPermission('group_permission_edit')),
                'remove' => $canManage && (userCheckPermission('group_permission_delete') || userCheckPermission('group_permission_edit')),
                'reload' => userCheckPermission('group_permission_view'),
                'members' => userCheckPermission('group_member_view'),
            ],
        ]);
    }

    public function permissionsData(Groups $group): JsonResponse
    {
        if (!userCheckPermission('group_permission_view')) {
            return response()->json(['messages' => ['error' => [__('Access denied.')]]], 403);
        }

        if (!$this->canAccessGroup($group)) {
            return response()->json(['messages' => ['error' => [__('Group not found.')]]], 404);
        }

        $access = GroupManagementAccess::current();
        $rows = DB::table('v_permissions as permissions')
            ->whereNotNull('permissions.permission_name')
            ->leftJoin('v_group_permissions as group_permissions', function ($join) use ($group, $access) {
                $join->on('permissions.permission_name', '=', 'group_permissions.permission_name')
                    ->where('group_permissions.group_uuid', '=', $group->group_uuid);
                if (!$access->superadmin) {
                    $join->where(fn ($scope) => $scope->whereNull('group_permissions.domain_uuid')
                        ->orWhere('group_permissions.domain_uuid', $access->domainUuid));
                }
            })
            ->select([
                'permissions.permission_uuid',
                'permissions.application_name',
                'permissions.permission_name',
                'group_permissions.group_permission_uuid',
                'group_permissions.permission_assigned',
            ])
            ->distinct()
            ->orderBy('permissions.application_name')
            ->orderBy('permissions.permission_name')
            ->get()
            ->groupBy('permission_name')
            ->map(function ($permissionRows) use ($access) {
                $row = $permissionRows->first();
                $assignedRow = $permissionRows->firstWhere('permission_assigned', 'true');

                return [
                    'permission_uuid' => $row->permission_uuid,
                    'application_name' => $row->application_name ?: __('Uncategorized'),
                    'permission_name' => $row->permission_name,
                    'group_permission_uuid' => $assignedRow?->group_permission_uuid ?? $row->group_permission_uuid,
                    'assigned' => $assignedRow !== null,
                    'can_grant' => $access->canGrant($row->permission_name),
                ];
            })
            ->values();

        return response()->json(['data' => $rows]);
    }

    public function togglePermissionAssignments(Request $request, Groups $group): JsonResponse
    {
        if (!$this->canAccessGroup($group)) {
            return response()->json(['messages' => ['error' => [__('Group not found.')]]], 404);
        }

        $assigned = $request->boolean('assigned');

        if ($assigned && !userCheckPermission('group_permission_add') && !userCheckPermission('group_permission_edit')) {
            return response()->json(['messages' => ['error' => [__('Access denied.')]]], 403);
        }

        if (!$assigned && !userCheckPermission('group_permission_delete') && !userCheckPermission('group_permission_edit')) {
            return response()->json(['messages' => ['error' => [__('Access denied.')]]], 403);
        }

        $access = GroupManagementAccess::current();
        abort_unless($access->canManage($group), 403);
        $validated = $request->validate([
            'assigned' => ['required', 'boolean'],
            'items' => ['required', 'array', 'min:1'],
            'items.*' => ['required', 'string'],
        ]);
        $permissionNames = collect($validated['items'])->unique()->values();

        abort_if($assigned && $permissionNames->contains(fn ($name) => !$access->canGrant($name)), 403);
        $validPermissionNames = DB::table('v_permissions')
            ->whereIn('permission_name', $permissionNames)
            ->distinct()
            ->pluck('permission_name');

        if ($validPermissionNames->count() !== $permissionNames->count()) {
            return response()->json(['messages' => ['error' => [__('One or more permissions are invalid.')]]], 422);
        }

        $affectedUserUuids = DB::transaction(function () use ($assigned, $group, $validPermissionNames, $access) {
            $group = Groups::lockForUpdate()->findOrFail($group->group_uuid);
            abort_unless($access->canManage($group), 403);
            $members = $group->user_groups()->pluck('user_uuid');
            $grants = $group->permissions()->whereIn('permission_name', $validPermissionNames);
            if (!$access->superadmin) {
                $grants->where(fn ($scope) => $scope->whereNull('domain_uuid')->orWhere('domain_uuid', $access->domainUuid));
            }
            if (!$assigned) {
                $grants->delete();
                return $members;
            }

            $existingPermissions = $grants->get()->keyBy('permission_name');

            $now = date('Y-m-d H:i:s');
            $newRows = [];

            foreach ($validPermissionNames as $permissionName) {
                $existing = $existingPermissions->get($permissionName);

                if ($existing) {
                    $existing->forceFill([
                        'group_name' => $group->group_name,
                        'permission_assigned' => 'true',
                        'domain_uuid' => $group->domain_uuid ?? $existing->domain_uuid,
                    ])->save();

                    continue;
                }

                $newRows[] = [
                    'group_permission_uuid' => (string) Str::uuid(),
                    'group_uuid' => $group->group_uuid,
                    'group_name' => $group->group_name,
                    'domain_uuid' => $group->domain_uuid,
                    'permission_name' => $permissionName,
                    'permission_protected' => 'false',
                    'permission_assigned' => 'true',
                    'insert_date' => $now,
                ];
            }

            if ($newRows !== []) {
                GroupPermissions::query()->insert($newRows);
            }
            return $members;
        });

        app(UserSessionInvalidationService::class)->invalidateByUserUuids($affectedUserUuids);

        $count = $validPermissionNames->count();
        $message = $assigned
            ? trans_choice(':count permission assigned.|:count permissions assigned.', $count)
            : trans_choice(':count permission removed.|:count permissions removed.', $count);

        return response()->json(['messages' => ['success' => [$message]]]);
    }

    public function reloadPermissionSession(Groups $group): JsonResponse
    {
        if (!userCheckPermission('group_permission_view')) {
            return response()->json(['messages' => ['error' => [__('Access denied.')]]], 403);
        }

        if (!$this->canAccessGroup($group)) {
            return response()->json(['messages' => ['error' => [__('Group not found.')]]], 404);
        }

        $userGroups = collect(session('user.groups', []));
        $groupUuids = $userGroups->pluck('group_uuid')->filter()->values();

        if ($groupUuids->isEmpty()) {
            session()->forget('permissions');
            unset($_SESSION['permissions'], $_SESSION['user']['permissions']);

            return response()->json(['messages' => ['success' => [__('Permissions reloaded.')]]]);
        }

        $permissions = DB::table('v_permissions')
            ->join('v_group_permissions', 'v_permissions.permission_name', '=', 'v_group_permissions.permission_name')
            ->whereIn('v_group_permissions.group_uuid', $groupUuids)
            ->where('v_group_permissions.permission_assigned', 'true')
            ->where(function ($query) {
                $query->where('v_group_permissions.domain_uuid', session('domain_uuid'))
                    ->orWhereNull('v_group_permissions.domain_uuid');
            })
            ->distinct()
            ->get([
                'v_permissions.permission_uuid',
                'v_permissions.permission_name',
            ]);

        session()->put('permissions', $permissions);
        unset($_SESSION['permissions'], $_SESSION['user']['permissions']);

        foreach ($permissions as $permission) {
            $_SESSION['permissions'][$permission->permission_name] = true;
            $_SESSION['user']['permissions'][$permission->permission_name] = true;
        }

        return response()->json(['messages' => ['success' => [__('Permissions reloaded.')]]]);
    }

    public function membersData(Groups $group): JsonResponse
    {
        if (!userCheckPermission('group_member_view')) {
            return response()->json(['messages' => ['error' => [__('Access denied.')]]], 403);
        }

        if (!$this->canAccessGroup($group)) {
            return response()->json(['messages' => ['error' => [__('Group not found.')]]], 404);
        }

        $access = GroupManagementAccess::current();
        $canAdd = userCheckPermission('group_member_add') && $access->canDelegateRole($group);
        $members = $this->groupMembersQuery($group)
            ->get()
            ->map(fn ($member) => [
                'user_group_uuid' => $member->user_group_uuid,
                'user_uuid' => $member->user_uuid,
                'username' => $member->username,
                'user_email' => $member->user_email,
                'domain_uuid' => $member->domain_uuid,
                'domain_name' => $member->domain_name,
            ])
            ->values();

        return response()->json([
            'group' => [
                'group_uuid' => $group->group_uuid,
                'group_name' => $group->group_name,
                'group_description' => $group->group_description,
            ],
            'members' => $members,
            'available_users' => $canAdd ? $this->availableUsersForGroup($group) : [],
            'permissions' => [
                'add' => $canAdd,
                'delete' => userCheckPermission('group_member_delete') && $access->canUseRole($group),
                'show_domain' => userCheckPermission('user_all'),
            ],
        ]);
    }

    public function addMember(Request $request, Groups $group): JsonResponse
    {
        if (!userCheckPermission('group_member_add')) {
            return response()->json(['messages' => ['error' => [__('Access denied.')]]], 403);
        }

        if (!$this->canAccessGroup($group)) {
            return response()->json(['messages' => ['error' => [__('Group not found.')]]], 404);
        }

        $validated = $request->validate([
            'user_uuid' => ['required', 'uuid'],
        ]);

        $access = GroupManagementAccess::current();

        $membership = DB::transaction(function () use ($group, $validated, $access) {
            $group = Groups::lockForUpdate()->findOrFail($group->group_uuid);
            abort_unless($access->canDelegateRole($group), 403);
            $memberDomainUuid = $this->memberDomainUuid($group);
            abort_unless(DB::table('v_users')->where('user_uuid', $validated['user_uuid'])
                ->where('domain_uuid', $memberDomainUuid)->exists(), 404, __('User not found.'));
            return UserGroup::firstOrCreate([
                'domain_uuid' => $memberDomainUuid,
                'group_uuid' => $group->group_uuid,
                'user_uuid' => $validated['user_uuid'],
            ], ['group_name' => $group->group_name]);
        });
        if (!$membership->wasRecentlyCreated) {
            return response()->json(['messages' => ['error' => [__('User is already a member.')]]], 422);
        }

        app(UserSessionInvalidationService::class)->invalidateByUserUuids([$validated['user_uuid']]);

        return response()->json([
            'messages' => ['success' => [__('Member added.')]],
            'member_count' => $this->groupMemberCount($group),
        ], 201);
    }

    public function deleteMembers(Request $request, Groups $group): JsonResponse
    {
        if (!userCheckPermission('group_member_delete')) {
            return response()->json(['messages' => ['error' => [__('Access denied.')]]], 403);
        }

        if (!$this->canAccessGroup($group)) {
            return response()->json(['messages' => ['error' => [__('Group not found.')]]], 404);
        }

        $validated = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*' => ['required', 'uuid'],
        ]);

        $access = GroupManagementAccess::current();
        $affectedUserUuids = DB::transaction(function () use ($group, $validated, $access) {
            $group = Groups::lockForUpdate()->findOrFail($group->group_uuid);
            abort_unless($access->canUseRole($group), 403);
            $members = $group->user_groups()->whereIn('user_group_uuid', $validated['items']);
            if ($group->domain_uuid || !$access->superadmin || !userCheckPermission('user_all')) {
                $members->where('domain_uuid', $access->domainUuid);
            }
            $users = (clone $members)->pluck('user_uuid');
            $members->delete();
            return $users;
        });
        app(UserSessionInvalidationService::class)->invalidateByUserUuids($affectedUserUuids);

        return response()->json([
            'messages' => ['success' => [trans_choice(':count member removed.|:count members removed.', $affectedUserUuids->count())]],
            'member_count' => $this->groupMemberCount($group),
        ]);
    }

    /**
     *  Get data
     */
    public function getData(Request $request)
    {
        abort_unless(userCheckPermission('group_view'), 403);
        $access = GroupManagementAccess::current();
        return $this->scopedGroups($request)
            ->select([
                'group_uuid',
                'domain_uuid',
                'group_name',
                'group_level',
                'group_description',
            ])
            ->when(!$access->superadmin && userCheckPermission('group_add'), fn ($query) => $query->withExists([
                'permissions as has_restricted_grants' => fn ($grants) => $access->permissionsOutsideAuthority($grants, cloning: true),
            ]))
            ->withCount([
                'permissions',
                'user_groups' => function ($query) {
                    if (!userCheckPermission('user_all')) {
                        $query->where('domain_uuid', session('domain_uuid'));
                    }
                },
            ])
            ->allowedSorts([
                'group_name',
                'group_level',
                'group_description',
                'permissions_count',
                'user_groups_count',
            ])
            ->defaultSort('group_name')
            ->paginate(fspbx_pagination_per_page($request))
            ->through(function ($group) use ($access) {
                $group->can_manage = $access->canManage($group);
                $group->can_clone = $access->canUseRole($group) && !$group->has_restricted_grants;
                $group->makeHidden('has_restricted_grants');
                return $group;
            });
    }

    private function scopedGroups(Request $request): QueryBuilder
    {
        return QueryBuilder::for(Groups::class, $request)
            ->where(function ($query) {
                $query->where('domain_uuid', session('domain_uuid'))
                    ->orWhereNull('domain_uuid');
            })
            ->allowedFilters([
                AllowedFilter::callback('search', function ($query, $value) {
                    $needle = trim((string) $value);

                    if ($needle === '') {
                        return;
                    }

                    $query->where(function ($query) use ($needle) {
                        $query->where('group_name', 'ilike', "%{$needle}%")
                            ->orWhere('group_description', 'ilike', "%{$needle}%");
                    });
                }),
            ]);
    }

    private function canAccessGroup(Groups $group): bool
    {
        $domainUuid = session('domain_uuid');
        return $domainUuid && ($group->domain_uuid === $domainUuid || $group->domain_uuid === null);
    }


    public function getItemOptions(Request $request)
    {
        $editing = $request->filled('item_uuid');
        abort_unless(userCheckPermission($editing ? 'group_edit' : 'group_add'), 403);
        $request->validate(['item_uuid' => ['nullable', 'uuid']]);
        $access = GroupManagementAccess::current();
        if ($editing) {
            $item = Groups::findOrFail($request->input('item_uuid'));
            abort_unless($this->canAccessGroup($item), 404);
            abort_unless($access->canManage($item), 403);
        } else {
            $item = new Groups(['domain_uuid' => $access->superadmin ? null : $access->domainUuid]);
        }

        $domains = Domain::where('domain_enabled', 'true')
            ->when(!$access->superadmin, fn ($query) => $query->where('domain_uuid', $access->domainUuid))
            ->orderBy('domain_description')
            ->get(['domain_uuid', 'domain_name', 'domain_description'])
            ->map(fn ($domain) => ['value' => $domain->domain_uuid, 'label' => $domain->domain_description ?: $domain->domain_name]);
        if ($access->superadmin) {
            $domains->prepend(['value' => '', 'label' => __('Global')]);
        }

        $levels = [];
        $maxLevel = $access->superadmin ? 70 : min(70, $access->level);
        for ($level = 10; $level <= $maxLevel; $level += 10) {
            $levels[] = ['value' => (string) $level, 'label' => (string) $level];
        }

        return [
            'item' => $item,
            'routes' => [
                'store_route' => $editing ? null : route('groups.store'),
                'update_route' => $editing ? route('groups.update', $item) : null,
            ],
            'domains' => $domains,
            'group_levels' => $levels,
        ];
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function store(CreatePermissionGroupRequest $request)
    {
        $validated = $request->validated();
        $access = GroupManagementAccess::current();
        $access->authorizeAttributes($validated);

        try {
            DB::beginTransaction();

            $groupManager = Groups::create(array_merge($validated, [
                'domain_uuid' => $validated['domain_uuid'] ?? ($access->superadmin ? null : $access->domainUuid),
                'group_uuid'  => Str::uuid(),
                'group_protected' => 'false',
            ]));

            DB::commit();

            return response()->json([
                'messages'   => ['success' => [__('Group created')]],
                'group_uuid' => $groupManager->group_uuid,
            ]);
        } catch (\Throwable $e) {
            DB::rollBack();
            logger(
                'GroupManager store error: '
                    . $e->getMessage()
                    . ' at ' . $e->getFile() . ':' . $e->getLine()
            );

            return response()->json([
                'messages' => ['error' => [__('Something went wrong while creating the group.')]]
            ], 500);
        }
    }


    /**
     * Update the specified resource in storage.
     *
     * @param  \App\Http\Requests\UpdatePermissionGroupRequest  $request
     * @param  \App\Models\Groups                     $group
     * @return \Illuminate\Http\JsonResponse
     */
    public function update(UpdatePermissionGroupRequest $request, Groups $group)
    {
        $data = $request->validated();
        $access = GroupManagementAccess::current();
        $members = DB::transaction(function () use ($group, $data, $access) {
            $group = Groups::lockForUpdate()->findOrFail($group->group_uuid);
            abort_unless($this->canAccessGroup($group), 404);
            $access->authorizeAttributes($data, $group);
            $oldDomain = $group->domain_uuid;
            $group->update($data);
            if ($group->wasChanged('group_name')) {
                $group->user_groups()->update(['group_name' => $group->group_name]);
                $group->permissions()->update(['group_name' => $group->group_name]);
            }
            if ($group->wasChanged('domain_uuid')) {
                $group->permissions()->where(fn ($query) => $query->whereNull('domain_uuid')->orWhere('domain_uuid', $oldDomain))
                    ->update(['domain_uuid' => $group->domain_uuid]);
            }
            return $group->wasChanged(['group_name', 'group_level', 'domain_uuid'])
                ? $group->user_groups()->pluck('user_uuid') : [];
        });
        app(UserSessionInvalidationService::class)->invalidateByUserUuids($members);

        return response()->json([
            'messages' => ['success' => [__('Group updated')]],
            'group_uuid' => $group->group_uuid,
        ]);
    }



    /**
     * Remove the specified resource from storage.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function bulkDelete(Request $request)
    {
        abort_unless(userCheckPermission('group_delete'), 403);
        $validated = $request->validate([
            'items' => ['required', 'array'],
            'items.*' => ['required', 'uuid', 'distinct'],
        ]);
        $access = GroupManagementAccess::current();

        $affectedUsers = DB::transaction(function () use ($validated, $access) {
            $groups = Groups::whereKey($validated['items'])->orderBy('group_uuid')->lockForUpdate()->get();
            abort_if($groups->count() !== count($validated['items']), 404);
            abort_if($groups->contains(fn ($group) => !$this->canAccessGroup($group)), 404);
            abort_if($groups->contains(fn ($group) => !$access->canManage($group)), 403);
            $ids = $groups->modelKeys();
            $memberships = UserGroup::whereIn('group_uuid', $ids);
            $userUuids = (clone $memberships)->pluck('user_uuid');
            $memberships->delete();
            GroupPermissions::whereIn('group_uuid', $ids)->delete();
            Groups::whereKey($ids)->delete();
            return $userUuids;
        });
        app(UserSessionInvalidationService::class)->invalidateByUserUuids($affectedUsers);

        return response()->json(['messages' => ['success' => [__('Selected group(s) were deleted successfully.')]]]);
    }

    public function cloneGroup(Request $request): JsonResponse
    {
        if (!userCheckPermission('group_add')) {
            return response()->json([
                'messages' => ['error' => [__('Access denied.')]]
            ], 403);
        }

        $validated = $request->validate([
            'items' => ['required', 'array', 'size:1'],
            'items.*' => ['required', 'uuid'],
        ], [
            'items.size' => __('Select exactly one group to clone.'),
        ]);

        $access = GroupManagementAccess::current();
        $clone = DB::transaction(function () use ($validated, $access) {
            $source = Groups::lockForUpdate()->findOrFail($validated['items'][0]);
            abort_unless($this->canAccessGroup($source), 404);
            abort_unless($access->canDelegateRole($source, cloning: true), 403);

            $permissions = $source->permissions()
                ->where(fn ($query) => $query->whereNull('domain_uuid')->orWhere('domain_uuid', $access->domainUuid))
                ->get();
            $clone = Groups::create([
                'domain_uuid' => $access->domainUuid,
                'group_name' => $this->uniqueCloneName($source->group_name, $access->domainUuid),
                'group_level' => $source->group_level,
                'group_protected' => $source->group_protected,
                'group_description' => $source->group_description,
            ]);
            $now = now();
            $rows = $permissions->map(fn ($permission) => [
                'group_permission_uuid' => (string) Str::uuid(),
                'group_uuid' => $clone->group_uuid,
                'domain_uuid' => $clone->domain_uuid,
                'group_name' => $clone->group_name,
                'permission_name' => $permission->permission_name,
                'permission_protected' => $permission->permission_protected ?? 'false',
                'permission_assigned' => $permission->permission_assigned,
                'insert_date' => $now,
            ])->all();
            if ($rows) {
                GroupPermissions::insert($rows);
            }

            return $clone;
        });

        return response()->json([
            'messages' => ['success' => [__('Group cloned as :name.', ['name' => $clone->group_name])]],
            'group_uuid' => $clone->group_uuid,
        ], 201);
    }

    public function selectAll(Request $request)
    {
        abort_unless(userCheckPermission('group_view') && session('domain_uuid'), 403);
        try {
            $query = $this->scopedGroups($request)->defaultSort('group_name');
            if ($request->input('action') === 'delete') {
                $access = GroupManagementAccess::current();
                $uuids = $query->get(['group_uuid', 'group_name', 'group_level', 'domain_uuid'])
                    ->filter($access->canManage(...))->pluck('group_uuid');
            } else {
                $uuids = $query->pluck('group_uuid');
            }

            // Return a JSON response indicating success
            return response()->json([
                'messages' => ['success' => [__('All items selected')]],
                'items' => $uuids,
            ], 200);
        } catch (\Exception $e) {
            logger($e);
            // Handle any other exception that may occur
            return response()->json([
                'success' => false,
                'errors' => ['server' => [__('Failed to select all items')]]
            ], 500); // 500 Internal Server Error for any other errors
        }
    }

    private function uniqueCloneName(string $sourceName, ?string $domainUuid): string
    {
        $baseName = trim($sourceName) !== '' ? trim($sourceName) : 'Group';
        $baseName = mb_substr($baseName, 0, 240) . ' Copy';
        $candidate = $baseName;
        $suffix = 2;

        while ($this->groupNameExists($candidate, $domainUuid)) {
            $candidate = mb_substr($baseName, 0, 250 - strlen((string) $suffix)) . " {$suffix}";
            $suffix++;
        }

        return $candidate;
    }

    private function groupNameExists(string $groupName, ?string $domainUuid): bool
    {
        return Groups::query()
            ->where('group_name', $groupName)
            ->where(function ($query) use ($domainUuid) {
                $query->where('domain_uuid', $domainUuid)
                    ->orWhereNull('domain_uuid');
            })
            ->exists();
    }

    private function groupMembersQuery(Groups $group)
    {
        return DB::table('v_user_groups as user_groups')
            ->join('v_users as users', 'user_groups.user_uuid', '=', 'users.user_uuid')
            ->leftJoin('v_domains as domains', 'user_groups.domain_uuid', '=', 'domains.domain_uuid')
            ->where('user_groups.group_uuid', $group->group_uuid)
            ->when($group->domain_uuid, fn ($query) => $query->where('user_groups.domain_uuid', $group->domain_uuid))
            ->when(!userCheckPermission('user_all'), fn ($query) => $query->where('users.domain_uuid', session('domain_uuid')))
            ->orderBy('domains.domain_name')
            ->orderBy('users.username')
            ->select([
                'user_groups.user_group_uuid',
                'user_groups.user_uuid',
                'user_groups.domain_uuid',
                'users.username',
                'users.user_email',
                'domains.domain_name',
            ]);
    }

    private function availableUsersForGroup(Groups $group): array
    {
        $memberDomainUuid = $this->memberDomainUuid($group);
        $assignedUserUuids = UserGroup::query()
            ->where('group_uuid', $group->group_uuid)
            ->where('domain_uuid', $memberDomainUuid)
            ->pluck('user_uuid');

        return DB::table('v_users')
            ->where('domain_uuid', $memberDomainUuid)
            ->whereNotIn('user_uuid', $assignedUserUuids)
            ->orderBy('username')
            ->get(['user_uuid', 'username', 'user_email'])
            ->map(fn ($user) => [
                'value' => $user->user_uuid,
                'label' => $user->username,
                'detail' => $user->user_email,
            ])
            ->values()
            ->all();
    }

    private function memberDomainUuid(Groups $group): string
    {
        return $group->domain_uuid ?: session('domain_uuid');
    }

    private function groupMemberCount(Groups $group): int
    {
        return $this->groupMembersQuery($group)->count();
    }
}

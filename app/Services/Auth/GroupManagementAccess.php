<?php

namespace App\Services\Auth;

use App\Models\Groups;
use App\Services\UserService;
use Illuminate\Database\Eloquent\Builder;

class GroupManagementAccess
{
    private function __construct(
        public readonly string $domainUuid,
        public readonly bool $superadmin,
        public readonly int $level,
        private readonly array $permissions,
    ) {}

    public static function current(): self
    {
        $domainUuid = session('domain_uuid');
        abort_unless($domainUuid, 403);
        $users = app(UserService::class);
        $actor = request()->user();

        return new self(
            $domainUuid, $users->isSuperadmin($actor), $users->actorLevel($actor),
            array_fill_keys(collect(session('permissions', []))->pluck('permission_name')->all(), true),
        );
    }

    public function canUseRole(Groups $group): bool
    {
        return ($group->domain_uuid === null || $group->domain_uuid === $this->domainUuid)
            && ($this->superadmin || ($group->group_level !== null && $group->group_level <= $this->level
                && strtolower($group->group_name ?? '') !== 'superadmin'));
    }

    public function canManage(Groups $group): bool
    {
        return $this->canUseRole($group) && ($this->superadmin || $group->domain_uuid !== null);
    }

    public function canGrant(string $permission): bool
    {
        return $this->superadmin || isset($this->permissions[$permission]);
    }

    public function permissionsOutsideAuthority(Builder $query, bool $cloning = false): Builder
    {
        $query->where('permission_assigned', 'true');
        if ($cloning) {
            $query->where(fn ($scope) => $scope->whereNull('domain_uuid')->orWhere('domain_uuid', $this->domainUuid));
        }
        if (!$cloning || isset($this->permissions['group_permission_add']) || isset($this->permissions['group_permission_edit'])) {
            $query->whereNotIn('permission_name', array_keys($this->permissions));
        }
        return $query;
    }

    public function canDelegateRole(Groups $group, bool $cloning = false): bool
    {
        return $this->canUseRole($group) && ($this->superadmin
            || !$this->permissionsOutsideAuthority($group->permissions()->getQuery(), $cloning)->exists());
    }

    public function authorizeAttributes(array $data, ?Groups $group = null): void
    {
        if ($group) {
            abort_unless($this->canManage($group), 403);
        }
        if ($this->superadmin) {
            return;
        }

        $domainUuid = array_key_exists('domain_uuid', $data) ? $data['domain_uuid'] : ($group?->domain_uuid ?? $this->domainUuid);
        abort_unless($domainUuid === $this->domainUuid, 403);
        abort_if($data['group_level'] > $this->level, 403);

        if ($data['group_name'] !== $group?->group_name) {
            // Legacy sessions also resolve grants by name within the account and its shared groups.
            $name = strtolower(trim($data['group_name']));
            abort_if($name === 'superadmin' || Groups::where(fn ($query) => $query->whereNull('domain_uuid')->orWhere('domain_uuid', $this->domainUuid))
                ->when($group, fn ($query) => $query->whereKeyNot($group->getKey()))
                ->whereRaw('lower(group_name) = ?', [$name])->exists(), 403);
        }
    }
}

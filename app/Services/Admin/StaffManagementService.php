<?php

namespace App\Services\Admin;

use App\Models\AdminAuditLog;
use App\Models\User;
use App\Support\StaffAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class StaffManagementService
{
    public function roles()
    {
        return Role::query()->where('guard_name','web')
            ->whereIn('name', array_keys(config('staff.roles')))->with('permissions')->orderBy('name')->get();
    }

    public function manageAllowed(User $user): bool
    {
        if ($user->hasAnyRole(['admin','customer']) || $user->customerProfile()->exists()) return false;
        $roles = $user->getRoleNames()->all();
        $recognized = array_merge(['staff','admin manager','admin editor'], array_keys(config('staff.roles')));
        return count($roles) > 0 && !array_diff($roles, $recognized)
            && (StaffAccess::isManaged($user) || count(array_intersect($roles, array_keys(config('staff.roles')))) > 0
                || in_array('admin manager', $roles, true) || in_array('admin editor', $roles, true));
    }

    public function roleSafe(Role $role): bool
    {
        $expected = config('staff.roles')[$role->name] ?? null;
        $actual = $role->permissions->pluck('name')->all();
        return $role->guard_name === 'web' && $expected !== null
            && count($actual) > 0 && !array_diff($actual, $expected);
    }

    public function create(User $actor, array $data): User
    {
        return DB::transaction(function () use ($actor, $data) {
            $actor = $this->owner($actor);
            [$marker,$role,$permissions] = $this->assignment($data['role'], $data['permissions'] ?? []);
            $user = new User();
            $user->forceFill([
                'name' => $data['name'], 'email' => Str::lower($data['email']), 'phone' => $data['phone'],
                'password' => Hash::make(Str::random(64)), 'email_verified_at' => null,
                'is_active' => true, 'account_status' => 'pending', 'must_change_password' => false,
                'staff_access_version' => (string) Str::uuid(),
            ])->save();
            $user->syncRoles([$marker,$role]);
            $user->syncPermissions($permissions);
            $this->audit($actor, $user, 'staff.created', [], $this->snapshot($user));
            return $user;
        }, 3);
    }

    public function update(User $actor, User $target, array $data): void
    {
        DB::transaction(function () use ($actor,$target,$data) {
            $actor = $this->owner($actor);
            $user = $this->target($actor,$target);
            [$marker,$role,$permissions] = $this->assignment($data['role'], $data['permissions'] ?? []);
            $old = $this->snapshot($user);
            $user->syncRoles([$marker,$role]);
            $user->syncPermissions($permissions);
            $this->rotate($user);
            $this->audit($actor,$user,'staff.access_updated',$old,$this->snapshot($user->fresh()));
        }, 3);
    }

    public function setActive(User $actor, User $target, bool $active): void
    {
        DB::transaction(function () use ($actor,$target,$active) {
            $actor = $this->owner($actor);
            $user = $this->target($actor,$target);
            abort_unless(StaffAccess::isOperator($user), 409, 'Assign a staff role before changing login access.');
            if ((bool) $user->is_active === $active) return;
            $old = $this->snapshot($user);
            $user->forceFill(['is_active' => $active]);
            $this->rotate($user);
            $this->audit($actor,$user,$active ? 'staff.enabled' : 'staff.disabled',$old,$this->snapshot($user->fresh()));
        }, 3);
    }

    public function invite(User $actor, User $target): bool
    {
        $user = DB::transaction(function () use ($actor,$target) {
            $actor = $this->owner($actor);
            $user = $this->target($actor,$target);
            abort_unless(StaffAccess::isOperator($user) && $user->is_active, 409);
            $this->audit($actor,$user,'staff.password_setup_requested',[],[]);
            return $user;
        }, 3);
        // No plaintext password or reset token is stored, shown or logged.
        try {
            return Password::broker()->sendResetLink(['email' => $user->email]) === Password::RESET_LINK_SENT;
        } catch (\Throwable) {
            return false; // Account remains created; owner may retry after checking mail configuration.
        }
    }

    private function owner(User $actor): User
    {
        $locked = User::query()->lockForUpdate()->findOrFail($actor->id);
        abort_unless(StaffAccess::isOwner($locked) && $locked->is_active
            && $locked->hasVerifiedEmail() && !$locked->must_change_password, 403);
        return $locked;
    }

    private function target(User $actor, User $target): User
    {
        $user = User::query()->lockForUpdate()->findOrFail($target->id);
        abort_unless($actor->id !== $user->id && $this->manageAllowed($user), 403);
        return $user;
    }

    private function assignment(string $name, array $extra): array
    {
        $marker = Role::query()->where('guard_name','web')->where('name','staff')->first();
        $role = $this->roles()->firstWhere('name',$name);
        if (!$marker || $marker->permissions()->exists() || !$role || !$this->roleSafe($role)) {
            throw ValidationException::withMessages(['role' => 'Role is unavailable or has unexpected permissions. Review the staff role setup.']);
        }
        $extra = array_values(array_unique($extra));
        if (array_diff($extra, config('staff.extra_permissions'))) {
            throw ValidationException::withMessages(['permissions' => 'Only the listed read permissions can be added.']);
        }
        $permissions = Permission::query()->where('guard_name','web')->whereIn('name',$extra)->get();
        if ($permissions->count() !== count($extra)) {
            throw ValidationException::withMessages(['permissions' => 'A selected permission is not provisioned.']);
        }
        return [$marker,$role,$permissions];
    }

    private function rotate(User $user): void
    {
        $user->forceFill([
            'staff_access_version' => (string) Str::uuid(),
            'remember_token' => Str::random(60),
        ])->save();
    }

    private function snapshot(User $user): array
    {
        return [
            'roles' => $user->getRoleNames()->values()->all(),
            'direct_permissions' => $user->getDirectPermissions()->pluck('name')->values()->all(),
            'is_active' => (bool) $user->is_active,
        ];
    }

    private function audit(User $actor, User $user, string $action, array $old, array $new): void
    {
        AdminAuditLog::create([
            'actor_id' => $actor->id, 'subject_user_id' => $user->id,
            'entity_type' => 'user', 'entity_id' => $user->id, 'action' => $action,
            'old_values' => $old, 'new_values' => $new,
            'ip_address' => request()->ip(), 'user_agent' => request()->userAgent(),
        ]);
    }
}

<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\User;
use App\Settings\GeneralSettings;
use Illuminate\Auth\Access\HandlesAuthorization;
use Illuminate\Auth\Access\Response;

class UserPolicy
{
    use HandlesAuthorization;

    public function viewAny(User $user): bool
    {
        return $user->role === Role::Admin->value;
    }

    public function view(User $user, User $model): bool
    {
        if ($user->role === Role::Admin->value) {
            return true;
        }
        if ($user->id === $model->id) {
            return true;
        }

        return false;
    }

    public function create(User $user): bool
    {
        return $user->role === Role::Admin->value;
    }

    public function update(User $user, User $model): bool
    {
        if ($user->role === Role::Admin->value) {
            return true;
        }
        if ($user->id === $model->id) {
            return true;
        }

        return false;
    }

    /**
     * Whether the sign-in email, role, account status and system access may be changed.
     */
    public function updateAccess(User $user, User $model): bool
    {
        return $user->role === Role::Admin->value && $this->mayManageSettingsUser($user, $model);
    }

    /**
     * The reason is shown beside the disabled Delete button on the user's edit page.
     */
    public function delete(User $user, User $model): Response
    {
        if ($user->id === $model->id) {
            return $this->deny('You cannot delete your own account.');
        }

        return $user->role === Role::Admin->value && $this->mayManageSettingsUser($user, $model)
            ? $this->allow()
            : $this->deny('You are not authorised to delete this user.');
    }

    public function restore(User $user, User $model): void
    {
        //
    }

    public function forceDelete(User $user, User $model): bool
    {
        if ($user->id === $model->id) {
            return false; // cannot delete oneself
        }

        return $user->role === Role::Admin->value && $this->mayManageSettingsUser($user, $model);
    }

    /**
     * Only a settings user may remove another settings user, or change their sign-in details or access.
     */
    protected function mayManageSettingsUser(User $user, User $model): bool
    {
        $settings = app(GeneralSettings::class);

        return ! $settings->isAllowedSettingsUser($model) || $settings->isAllowedSettingsUser($user);
    }

    public function import(User $user): bool
    {
        return $user->role === Role::Admin->value;
    }
}

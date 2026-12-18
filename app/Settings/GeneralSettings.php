<?php

namespace App\Settings;

use App\Models\User;
use Spatie\LaravelSettings\Settings;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
class GeneralSettings extends Settings
{
    public string $siteName;

    /** @var int[] */
    public array $allowedSettingsUsers;

    public int $systemShiftStartHour;

    public int $systemShiftEndHour;

    public bool $enableUserAvailability;

    /** @var bool allow the volunteer to choose which locations they wish to be rostered onto */
    public bool $enableUserLocationChoices;

    public bool $enableShiftRemoveConfirm;

    public string $shiftRemoveConfirmMessage;

    /**
     * The day every calendar's week starts on, numbered as JavaScript's Date.getDay(): 0 is Sunday, 1 is Monday. The
     * whole organisation shares one schedule, so it is a site setting rather than each volunteer's browser locale.
     */
    public int $weekStartsOn;

    /**
     * Settings users are the admins who may change site settings and manage other settings users. Only they may change
     * a settings user's sign-in details or access, so a regular admin cannot use those to take the account over.
     */
    public function isAllowedSettingsUser(User|int|null $user): bool
    {
        $userId = $user instanceof User ? $user->getKey() : $user;

        return $userId !== null && in_array($userId, $this->allowedSettingsUsers, true);
    }

    public static function group(): string
    {
        return 'general';
    }
}

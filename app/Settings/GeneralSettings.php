<?php

namespace App\Settings;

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

    public static function group(): string
    {
        return 'general';
    }
}

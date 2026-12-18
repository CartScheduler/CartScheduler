<?php

use Spatie\LaravelSettings\Migrations\SettingsBlueprint;
use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    public function up(): void
    {
        $this->migrator->inGroup('shift_reminders', function (SettingsBlueprint $blueprint): void {
            $blueprint->add('enabled', false);
            $blueprint->add('sendAt', '17:00');
            $blueprint->add('daysBefore', 2);
            $blueprint->add('lastSentOn', null);
        });
    }
};

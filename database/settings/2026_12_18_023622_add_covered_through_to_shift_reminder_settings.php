<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    public function up(): void
    {
        $this->migrator->add('shift_reminders.coveredThrough', null);
    }

    public function down(): void
    {
        $this->migrator->delete('shift_reminders.coveredThrough');
    }
};

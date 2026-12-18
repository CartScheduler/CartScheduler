<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    /**
     * Monday, so existing sites keep the week start they had before the setting existed.
     */
    public function up(): void
    {
        $this->migrator->add('general.weekStartsOn', 1);
    }

    public function down(): void
    {
        $this->migrator->delete('general.weekStartsOn');
    }
};

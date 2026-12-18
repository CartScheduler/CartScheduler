<?php

use App\Models\EmailTemplate;
use Database\Seeders\EmailTemplateSeeder;
use Illuminate\Database\Migrations\Migration;

/**
 * Adds only the Shift Reminder template: running the whole seeder would overwrite templates admins have edited.
 */
return new class extends Migration
{
    public function up(): void
    {
        EmailTemplate::query()->insertOrIgnore([EmailTemplateSeeder::template('shift-reminder')]);
    }

    public function down(): void
    {
        EmailTemplate::query()->where('key', 'shift-reminder')->delete();
    }
};

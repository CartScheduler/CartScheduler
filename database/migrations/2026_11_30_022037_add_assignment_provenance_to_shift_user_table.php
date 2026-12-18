<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shift_user', static function (Blueprint $table) {
            $table->foreignId('assigned_by')->nullable()->after('shift_date')->constrained('users')->nullOnDelete();
            $table->string('assignment_source', 32)->nullable()->after('assigned_by');
        });
    }

    public function down(): void
    {
        Schema::table('shift_user', static function (Blueprint $table) {
            $table->dropConstrainedForeignId('assigned_by');
            $table->dropColumn('assignment_source');
        });
    }
};

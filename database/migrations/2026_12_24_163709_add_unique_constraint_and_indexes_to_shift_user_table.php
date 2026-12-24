<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->ensureThereAreNoDuplicateAssignments();

        Schema::table('shift_user', static function (Blueprint $table) {
            // First, so that nothing has changed if a duplicate was added since the check.
            $table->unique(['shift_id', 'user_id', 'shift_date']);
            // Counting the volunteers on each shift over a range of dates.
            $table->index(['shift_date', 'shift_id', 'user_id']);
            // Finding a volunteer's latest shift.
            $table->index(['user_id', 'shift_date']);
            $table->dropIndex(['shift_date']);
        });

        // The new indexes also serve the foreign keys. The database usually drops the old foreign key indexes by
        // itself, but keeps them if the table was restored from a backup, where they are listed explicitly.
        foreach (['shift_user_shift_id_foreign', 'shift_user_user_id_foreign'] as $index) {
            if (Schema::hasIndex('shift_user', $index)) {
                Schema::table('shift_user', static fn (Blueprint $table) => $table->dropIndex($index));
            }
        }
    }

    public function down(): void
    {
        Schema::table('shift_user', static function (Blueprint $table) {
            // First, because the foreign keys always need an index.
            $table->index('shift_id', 'shift_user_shift_id_foreign');
            $table->index('user_id', 'shift_user_user_id_foreign');
            $table->index('shift_date');
            $table->dropUnique(['shift_id', 'user_id', 'shift_date']);
            $table->dropIndex(['shift_date', 'shift_id', 'user_id']);
            $table->dropIndex(['user_id', 'shift_date']);
        });
    }

    /**
     * Which copy to keep is for a person to decide: they can differ in who made the assignment and which emails were
     * sent about it.
     */
    private function ensureThereAreNoDuplicateAssignments(): void
    {
        $duplicates = DB::table('shift_user')
            ->select(['shift_id', 'user_id', 'shift_date'])
            ->selectRaw('GROUP_CONCAT(id ORDER BY id) AS ids')
            ->groupBy('shift_id', 'user_id', 'shift_date')
            ->havingRaw('COUNT(*) > 1')
            ->orderByDesc('shift_date')
            ->get();

        if ($duplicates->isEmpty()) {
            return;
        }

        $examples = $duplicates
            ->take(10)
            ->map(fn (stdClass $duplicate) => "- shift $duplicate->shift_id, volunteer $duplicate->user_id, $duplicate->shift_date: shift_user ids $duplicate->ids")
            ->implode(PHP_EOL);

        throw new RuntimeException(
            "{$duplicates->count()} assignment(s) are stored more than once in shift_user. Nothing has been changed. "
            .'Delete the extra rows, then run the migration again. The most recent are:'.PHP_EOL.$examples
        );
    }
};

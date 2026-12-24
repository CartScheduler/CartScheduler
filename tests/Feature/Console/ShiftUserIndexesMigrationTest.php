<?php

use App\Models\Location;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Runs without RefreshDatabase: changing a table's structure commits the transaction that it relies on.
*/

beforeEach(function () {
    $this->artisan('migrate:fresh');
    $this->migration = require database_path('migrations/2026_12_24_163709_add_unique_constraint_and_indexes_to_shift_user_table.php');
    $this->indexes = fn () => collect(Schema::getIndexes('shift_user'))->pluck('name')->sort()->values()->all();
});

afterEach(function () {
    // The next test that uses RefreshDatabase then starts from a new database.
    RefreshDatabaseState::$migrated = false;
});

test('the migration stops, changing nothing, when an assignment is stored twice', function () {
    $this->migration->down();
    $indexesBefore = ($this->indexes)();

    $shift = Location::factory()->has(Shift::factory()->everyDay9am())->create()->shifts[0];
    $volunteer = User::factory()->enabled()->create();
    $assignment = ['shift_id' => $shift->id, 'user_id' => $volunteer->id, 'shift_date' => '2023-01-16'];
    $firstId = DB::table('shift_user')->insertGetId($assignment);
    $secondId = DB::table('shift_user')->insertGetId($assignment);
    DB::table('shift_user')->insert([...$assignment, 'shift_date' => '2023-01-17']);

    expect(fn () => $this->migration->up())->toThrow(
        RuntimeException::class,
        "shift $shift->id, volunteer $volunteer->id, 2023-01-16: shift_user ids $firstId,$secondId",
    )
        ->and(($this->indexes)())->toBe($indexesBefore)
        ->and(DB::table('shift_user')->count())->toBe(3);

    DB::table('shift_user')->delete($secondId);
    $this->migration->up();

    expect(($this->indexes)())->toContain('shift_user_shift_id_user_id_shift_date_unique');
});

test('the migration can be rolled back and run again', function () {
    $indexes = [
        'primary',
        'shift_user_assigned_by_foreign',
        'shift_user_shift_date_shift_id_user_id_index',
        'shift_user_shift_id_user_id_shift_date_unique',
        'shift_user_user_id_shift_date_index',
    ];
    expect(($this->indexes)())->toBe($indexes);

    $this->migration->down();
    expect(($this->indexes)())->toBe([
        'primary',
        'shift_user_assigned_by_foreign',
        'shift_user_shift_date_index',
        'shift_user_shift_id_foreign',
        'shift_user_user_id_foreign',
    ]);

    $this->migration->up();
    expect(($this->indexes)())->toBe($indexes);
});

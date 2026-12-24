<?php

use App\Enums\AssignmentSource;
use App\Models\Location;
use App\Models\Shift;
use App\Models\ShiftUser;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/*
| Shift::runningOn(), Shift::datesRunningOn() and ShiftUser::whereShiftRunsOnAssignmentDate() are the same rule: for a query with
| a date from PHP, for a loaded shift, and for a date in a column. Every case checks all three, so they cannot drift apart.
*/

const NO_WEEKDAYS = [
    'day_monday' => false,
    'day_tuesday' => false,
    'day_wednesday' => false,
    'day_thursday' => false,
    'day_friday' => false,
    'day_saturday' => false,
    'day_sunday' => false,
];

/**
 * @return array<int, string> The dates the shift runs on, out of the dates given
 */
function datesShiftRunsOn(array $shiftAttributes, array $dates): array
{
    $shift = Shift::factory()->everyDay9am()->for(Location::factory())->create($shiftAttributes);
    $volunteer = User::factory()->enabled()->create();
    foreach ($dates as $date) {
        $shift->attachUserOnDate($volunteer, $date, $volunteer, AssignmentSource::SelfBooked);
    }

    $fromPhpDate = array_values(array_filter($dates, fn (string $date) => Shift::query()->runningOn($date)->exists()));
    $fromLoadedShift = $shift->fresh()->datesRunningOn(array_combine($dates, array_map(Shift::weekdayColumn(...), $dates)));
    $fromAssignmentDate = ShiftUser::query()->onShiftThatRuns()->orderBy('shift_date')->pluck('shift_date')->all();

    expect($fromAssignmentDate)->toBe($fromPhpDate)
        ->and($fromLoadedShift)->toBe($fromPhpDate);

    return $fromPhpDate;
}

test('a shift runs only on its ticked weekday', function (string $column, string $expectedDate) {
    // Monday to Sunday
    $week = ['2023-05-01', '2023-05-02', '2023-05-03', '2023-05-04', '2023-05-05', '2023-05-06', '2023-05-07'];

    expect(datesShiftRunsOn([...NO_WEEKDAYS, $column => true], $week))->toBe([$expectedDate])
        ->and(Shift::weekdayColumn($expectedDate))->toBe($column);
})->with([
    ['day_monday', '2023-05-01'],
    ['day_tuesday', '2023-05-02'],
    ['day_wednesday', '2023-05-03'],
    ['day_thursday', '2023-05-04'],
    ['day_friday', '2023-05-05'],
    ['day_saturday', '2023-05-06'],
    ['day_sunday', '2023-05-07'],
]);

test('a shift runs on its first and last available dates, but not outside them', function (array $availability, array $expectedDates) {
    expect(datesShiftRunsOn($availability, ['2023-05-01', '2023-05-02', '2023-05-03', '2023-05-04']))->toBe($expectedDates);
})->with([
    'no dates' => [[], ['2023-05-01', '2023-05-02', '2023-05-03', '2023-05-04']],
    'from only' => [['available_from' => '2023-05-02'], ['2023-05-02', '2023-05-03', '2023-05-04']],
    'to only' => [['available_to' => '2023-05-03'], ['2023-05-01', '2023-05-02', '2023-05-03']],
    'both' => [['available_from' => '2023-05-02', 'available_to' => '2023-05-03'], ['2023-05-02', '2023-05-03']],
]);

test('the time of day does not change whether a shift runs', function (string $time) {
    Shift::factory()->everyDay9am()->for(Location::factory())
        ->create(['available_from' => '2023-05-02', 'available_to' => '2023-05-02']);

    $runsOn = fn (string $date) => Shift::query()->runningOn(CarbonImmutable::parse("$date $time"))->exists();

    expect($runsOn('2023-05-01'))->toBeFalse()
        ->and($runsOn('2023-05-02'))->toBeTrue()
        ->and($runsOn('2023-05-03'))->toBeFalse();
})->with(['00:00:00', '12:00:00', '23:59:59']);

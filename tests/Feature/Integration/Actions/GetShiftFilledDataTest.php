<?php

use App\Actions\GetAvailableShiftsCount;
use App\Actions\GetShiftFilledData;
use App\Enums\AssignmentSource;
use App\Models\Location;
use App\Models\Shift;
use App\Models\ShiftUser;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->getShiftFilledData = app(GetShiftFilledData::class);
});

test('filled shifts data is returning correct data', function () {
    $shiftId = Shift::factory()
        ->everyDay9am()
        ->for(Location::factory()->state(['max_volunteers' => 4]))
        ->create()->getKey();

    $userIds = User::factory()->count(3)->create()->map(fn (User $user) => $user->id);

    $dateRange = collect();
    collect(CarbonPeriod::create('2023-10-01', '2023-10-31')->toArray())
        ->map(fn (Carbon $date) => $dateRange->push(
            ...$userIds->map(fn (int $userId) => [
                'shift_date' => $date->format('Y-m-d'),
                'shift_id' => $shiftId,
                'user_id' => $userId,
            ])
        ));

    ShiftUser::factory()
        ->forEachSequence(...$dateRange->toArray())
        ->create();

    $this->travelTo('2023-10-01');

    // Test both fortnight and month
    collect([['count' => 14, 'period' => 'fortnight'], ['count' => 31, 'period' => 'month']])
        ->each(function (array $item) use ($dateRange) {
            $shiftFilledData = $this->getShiftFilledData->execute($item['period']);
            expect($shiftFilledData)->toHaveCount($item['count']);
            foreach ($shiftFilledData as $i => $iValue) {
                // $i * 3 because the dates come in groups of 3
                expect($iValue->date)->toBe($dateRange[$i * 3]['shift_date']);
                expect($iValue->shifts_filled)->toBe(3);
                expect($iValue->shifts_available)->toBe(4);
            }
        });

    // Confirm the default period is month
    $shiftFilledData = $this->getShiftFilledData->execute();
    expect($shiftFilledData)->toHaveCount(31);
});

test('volunteers on a day their shift no longer runs are not counted, the same as on the calendar', function () {
    $this->travelTo('2023-10-02'); // Monday
    $location = Location::factory()->state(['max_volunteers' => 2])->has(Shift::factory()->everyDay9am()->count(2))->create();
    $users = User::factory()->count(3)->enabled()->create();
    $location->shifts[0]->attachUserOnDate($users[0], '2023-10-02', $users[0], AssignmentSource::SelfBooked);
    $location->shifts[1]->attachUserOnDate($users[1], '2023-10-02', $users[1], AssignmentSource::SelfBooked);
    $location->shifts[1]->attachUserOnDate($users[2], '2023-10-02', $users[2], AssignmentSource::SelfBooked);
    $location->shifts[1]->update(['day_monday' => false]);

    $chart = $this->getShiftFilledData->execute('fortnight')[0];
    $calendar = app(GetAvailableShiftsCount::class)->execute('2023-10-02', '2023-10-02')['2023-10-02'];

    expect($chart->date)->toBe('2023-10-02')
        ->and($chart->shifts_filled)->toBe(1)
        ->and($chart->shifts_available)->toBe(2)
        ->and($calendar->volunteer_count)->toBe(1)
        ->and($calendar->max_allowed)->toBe(2);
});

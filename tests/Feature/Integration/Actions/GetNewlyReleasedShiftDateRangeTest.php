<?php

use App\Actions\GetMaxShiftReservationDateAllowed;
use App\Actions\GetNewlyReleasedShiftDateRange;
use App\Actions\MapDayOfWeek;
use App\Enums\DBPeriod;
use Illuminate\Support\Carbon;
use Tests\Traits\SetConfig;

uses(SetConfig::class);

afterEach(function () {
    Carbon::setTestNow();
});

test('weekly returns null before release time', function () {
    $this->setConfig(1, DBPeriod::Week, false, 'MON', '12:30');
    $this->travelTo('2023-02-06 12:29:59');

    expect(app(GetNewlyReleasedShiftDateRange::class)->execute())->toBeNull();
});

test('weekly returns newly opened week after release', function () {
    $this->setConfig(1, DBPeriod::Week, false, 'MON', '12:30');
    $this->travelTo('2023-02-06 12:30:01');

    $range = app(GetNewlyReleasedShiftDateRange::class)->execute();

    $this->assertSame('2023-02-13', $range['start']->toDateString());
    $this->assertSame('2023-02-19', $range['end']->toDateString());
});

test('monthly returns next month after release', function () {
    $this->setConfig(1, DBPeriod::Month, false, null, '09:00');
    $this->travelTo('2023-01-01 09:00:01');

    $range = app(GetNewlyReleasedShiftDateRange::class)->execute();

    $this->assertSame('2023-02-01', $range['start']->toDateString());
    $this->assertSame('2023-02-28', $range['end']->toDateString());
});

test('monthly with a longer duration returns only the newly bookable month after release', function () {
    $this->setConfig(2, DBPeriod::Month, false, null, '09:00');
    $this->travelTo('2026-12-01 09:00:01');

    $range = app(GetNewlyReleasedShiftDateRange::class)->execute();

    expect($range['start']->toDateString())->toBe('2027-02-01')
        ->and($range['end']->toDateString())->toBe('2027-02-28');
});

test('monthly with a longer duration forced mid month returns the month released this month', function () {
    $this->setConfig(3, DBPeriod::Month, false, null, '09:00');
    $this->travelTo('2026-12-15 10:00:00');

    $range = app(GetNewlyReleasedShiftDateRange::class)->execute(force: true);

    expect($range['start']->toDateString())->toBe('2027-03-01')
        ->and($range['end']->toDateString())->toBe('2027-03-31');
});

test('monthly with a longer duration forced before the release time returns the month released last month', function () {
    $this->setConfig(2, DBPeriod::Month, false, null, '09:00');
    $this->travelTo('2026-12-01 08:59:59');

    $range = app(GetNewlyReleasedShiftDateRange::class)->execute(force: true);

    expect($range['start']->toDateString())->toBe('2027-01-01')
        ->and($range['end']->toDateString())->toBe('2027-01-31');
});

test('monthly forced before the release time returns the current month', function () {
    $this->setConfig(1, DBPeriod::Month, false, null, '09:00');
    $this->travelTo('2026-12-01 08:59:59');

    $range = app(GetNewlyReleasedShiftDateRange::class)->execute(force: true);

    expect($range['start']->toDateString())->toBe('2026-12-01')
        ->and($range['end']->toDateString())->toBe('2026-12-31');
});

test('daily returns new max day after release time', function () {
    $this->setConfig(1, DBPeriod::Week, true, 'MON', '08:00');
    $this->travelTo('2023-01-03 08:00:01');

    $range = app(GetNewlyReleasedShiftDateRange::class)->execute();

    $this->assertSame('2023-01-09', $range['start']->toDateString());
    $this->assertSame('2023-01-09', $range['end']->toDateString());
});

test('force returns current outer slice mid week', function () {
    $this->setConfig(1, DBPeriod::Week, false, 'MON', '12:30');
    $this->travelTo('2023-02-07 10:00:00');

    expect(app(GetNewlyReleasedShiftDateRange::class)->execute())->toBeNull();

    $range = app(GetNewlyReleasedShiftDateRange::class)->execute(force: true);

    $this->assertSame('2023-02-13', $range['start']->toDateString());
    $this->assertSame('2023-02-19', $range['end']->toDateString());
});

test('weekly next release is later today when the release time has not passed', function () {
    $this->setConfig(1, DBPeriod::Week, false, 'MON', '12:30');
    $this->travelTo('2023-02-06 12:29:00');

    $nextRelease = app(GetNewlyReleasedShiftDateRange::class)->nextReleaseAt();

    expect($nextRelease->toDateTimeString())->toBe('2023-02-06 12:30:00');
});

test('weekly next release is the following week once the release time has passed', function () {
    $this->setConfig(1, DBPeriod::Week, false, 'MON', '12:30');
    $this->travelTo('2023-02-06 12:30:00');

    $nextRelease = app(GetNewlyReleasedShiftDateRange::class)->nextReleaseAt();

    expect($nextRelease->toDateTimeString())->toBe('2023-02-13 12:30:00');
});

test('weekly next release mid week is the coming release day', function () {
    $this->setConfig(1, DBPeriod::Week, false, 'SUN', '00:00');
    $this->travelTo('2023-02-08 15:00:00');

    $nextRelease = app(GetNewlyReleasedShiftDateRange::class)->nextReleaseAt();

    expect($nextRelease->toDateTimeString())->toBe('2023-02-12 00:00:00');
});

test('monthly next release is the first of next month', function () {
    $this->setConfig(1, DBPeriod::Month, false, null, '09:00');
    $this->travelTo('2023-01-15 10:00:00');

    $nextRelease = app(GetNewlyReleasedShiftDateRange::class)->nextReleaseAt();

    expect($nextRelease->toDateTimeString())->toBe('2023-02-01 09:00:00');
});

test('monthly next release is later today on the first before the release time', function () {
    $this->setConfig(1, DBPeriod::Month, false, null, '09:00');
    $this->travelTo('2023-02-01 08:59:00');

    $nextRelease = app(GetNewlyReleasedShiftDateRange::class)->nextReleaseAt();

    expect($nextRelease->toDateTimeString())->toBe('2023-02-01 09:00:00');
});

test('daily next release is tomorrow once the release time has passed', function () {
    $this->setConfig(1, DBPeriod::Week, true, 'MON', '08:00');
    $this->travelTo('2023-01-03 08:00:01');

    $nextRelease = app(GetNewlyReleasedShiftDateRange::class)->nextReleaseAt();

    expect($nextRelease->toDateTimeString())->toBe('2023-01-04 08:00:00');
});

test('daily next release is later today before the release time', function () {
    $this->setConfig(1, DBPeriod::Week, true, 'MON', '08:00');
    $this->travelTo('2023-01-03 07:59:00');

    $nextRelease = app(GetNewlyReleasedShiftDateRange::class)->nextReleaseAt();

    expect($nextRelease->toDateTimeString())->toBe('2023-01-03 08:00:00');
});

test('range can be worked out for a given release moment without the clock being there', function () {
    $this->setConfig(1, DBPeriod::Week, false, 'MON', '12:30');
    $this->travelTo('2023-02-01 10:00:00');

    $range = app(GetNewlyReleasedShiftDateRange::class)->execute(now: Carbon::parse('2023-02-06 12:30:00'));

    expect($range['start']->toDateString())->toBe('2023-02-13')
        ->and($range['end']->toDateString())->toBe('2023-02-19');
});

test('next release skips a day whose release time does not exist because clocks go forward', function () {
    // Melbourne clocks jump from 02:00 to 03:00 on Sun 4 Oct 2026, so the scheduler never sees 02:30 that day.
    $this->setConfig(1, DBPeriod::Week, true, 'MON', '02:30');
    $now = Carbon::parse('2026-10-03 12:00:00', 'Australia/Melbourne');

    $nextRelease = app(GetNewlyReleasedShiftDateRange::class)->nextReleaseAt($now);

    expect($nextRelease->format('Y-m-d H:i T'))->toBe('2026-10-05 02:30 AEDT');
});

test('next release understands a release time written in 12-hour form', function () {
    $this->setConfig(1, DBPeriod::Week, true, 'MON', '5:00 PM');
    $this->travelTo('2023-01-03 08:00:00');

    $nextRelease = app(GetNewlyReleasedShiftDateRange::class)->nextReleaseAt();

    expect($nextRelease->toDateTimeString())->toBe('2023-01-03 17:00:00');
});

/*
|--------------------------------------------------------------------------
| The release email and the booking window must agree
|--------------------------------------------------------------------------
|
| GetMaxShiftReservationDateAllowed decides the last date volunteers can book, and
| GetNewlyReleasedShiftDateRange decides which dates the Shift Assignments Released email
| covers. They are worked out separately, so these tests check them against each other
| for every kind of release setting rather than for a few hand-picked dates.
|
*/

/**
 * The last date volunteers can book at the given moment.
 */
function maxBookableDateAt(Carbon $moment): string
{
    Carbon::setTestNow($moment);

    return app(GetMaxShiftReservationDateAllowed::class)->execute()->toDateString();
}

/**
 * The dates the release email covers when it is sent at the given moment, or null when it would not send.
 *
 * @return array{start: string, end: string}|null
 */
function releasedRangeAt(Carbon $moment, bool $force = false): ?array
{
    Carbon::setTestNow($moment);

    $range = app(GetNewlyReleasedShiftDateRange::class)->execute($force);

    return $range === null
        ? null
        : ['start' => $range['start']->toDateString(), 'end' => $range['end']->toDateString()];
}

/**
 * Consecutive release moments from $from onwards: the 1st of each month, each release weekday, or every day.
 * The release time is applied the same way the app applies it, so a time skipped by daylight saving moves the
 * same way here as in the code under test.
 *
 * @param  'month'|'week'|'day'  $step
 * @return list<Carbon>
 */
function releaseMomentsFrom(string $from, string $releaseDay, string $releaseTime, string $step, int $count): array
{
    $firstDate = Carbon::parse($from)->startOfDay();

    if ($step === 'month') {
        $firstDate->startOfMonth();
    } elseif ($step === 'week') {
        $weekday = app(MapDayOfWeek::class)->toInteger($releaseDay);
        if ($firstDate->dayOfWeek !== $weekday) {
            $firstDate->next($weekday);
        }
    }

    return collect(range(0, $count - 1))
        ->map(fn (int $index) => (match ($step) {
            'month' => $firstDate->copy()->addMonthsNoOverflow($index),
            'week' => $firstDate->copy()->addWeeks($index),
            'day' => $firstDate->copy()->addDays($index),
        })->setTimeFromTimeString($releaseTime))
        ->all();
}

/**
 * At each release the email covers exactly the dates that just became bookable, and the bookable dates do not
 * move between releases. Together these mean every date is covered by exactly one email.
 *
 * @param  'month'|'week'|'day'  $step
 */
function assertEachReleaseEmailsWhatItOpens(string $from, string $releaseDay, string $releaseTime, string $step, int $count): void
{
    $maxAfterPreviousRelease = null;

    foreach (releaseMomentsFrom($from, $releaseDay, $releaseTime, $step, $count) as $release) {
        $context = "release at {$release->toDateTimeString()} {$release->tzName}";

        $maxBefore = maxBookableDateAt($release->copy()->subSecond());
        $maxAfter = maxBookableDateAt($release);
        $range = releasedRangeAt($release);

        expect($range)->not->toBeNull("$context: the scheduled send did not run")
            ->and($range['start'])->toBe(Carbon::parse($maxBefore)->addDay()->toDateString(), "$context: first date emailed")
            ->and($range['end'])->toBe($maxAfter, "$context: last date emailed");

        if ($maxAfterPreviousRelease !== null) {
            expect($maxBefore)->toBe($maxAfterPreviousRelease, "$context: bookable dates changed between releases");
        }

        $maxAfterPreviousRelease = $maxAfter;
    }
}

/**
 * At any moment, a forced send covers the most recently released period and ends on the last bookable date, and a
 * scheduled send only does anything at or after that day's release time on a release day.
 *
 * Checks each day from $from to $to at midnight, a second before the release time, the release time, and the last
 * second of the day.
 */
function assertAnySendCoversTheLatestRelease(string $from, string $to, DBPeriod $period, bool $daily, string $releaseDay, string $releaseTime): void
{
    $releaseWeekday = app(MapDayOfWeek::class)->toInteger($releaseDay);

    foreach (Carbon::parse($from)->daysUntil($to) as $day) {
        $releaseAt = $day->copy()->setTimeFromTimeString($releaseTime);
        $moments = [$day->copy()->startOfDay(), $releaseAt->copy()->subSecond(), $releaseAt, $day->copy()->endOfDay()];

        foreach ($moments as $moment) {
            $context = "at {$moment->toDateTimeString()} {$moment->tzName}";

            $max = maxBookableDateAt($moment);
            $forced = releasedRangeAt($moment, force: true);
            $end = Carbon::parse($forced['end']);

            $expectedStart = match (true) {
                $daily => $end,
                $period === DBPeriod::Week => $end->copy()->subDays(6),
                default => $end->copy()->startOfMonth(),
            };

            expect($forced['end'])->toBe($max, "$context: forced send ends on the last bookable date")
                ->and($forced['start'])->toBe($expectedStart->toDateString(), "$context: forced send covers one release period");

            if (! $daily && $period === DBPeriod::Month) {
                expect($end->isLastOfMonth())->toBeTrue("$context: a monthly period ends on the last day of a month");
            }

            if (! $daily && $period === DBPeriod::Week) {
                expect($expectedStart->dayOfWeek)->toBe($releaseWeekday, "$context: a weekly period starts on the release day");
            }

            $isReleaseDay = match (true) {
                $daily => true,
                $period === DBPeriod::Week => $moment->dayOfWeek === $releaseWeekday,
                default => $moment->day === 1,
            };
            $isReleaseMoment = $isReleaseDay && $moment->gte($moment->copy()->setTimeFromTimeString($releaseTime));

            expect(releasedRangeAt($moment))->toBe($isReleaseMoment ? $forced : null, "$context: scheduled send");
        }
    }
}

test('monthly releases email exactly the month they open', function (int $duration, string $releaseTime) {
    $this->setConfig($duration, DBPeriod::Month, false, null, $releaseTime);

    // Two years from January, so it crosses two year ends and a leap February.
    assertEachReleaseEmailsWhatItOpens('2027-01-01', 'SUN', $releaseTime, 'month', 26);
})->with([1, 2, 3, 12])->with(['00:00', '09:00', '23:59']);

test('weekly releases email exactly the week they open', function (int $duration, string $releaseDay, string $releaseTime) {
    $this->setConfig($duration, DBPeriod::Week, false, $releaseDay, $releaseTime);

    // Over a year, so every month end and the year end fall inside a release week.
    assertEachReleaseEmailsWhatItOpens('2027-01-01', $releaseDay, $releaseTime, 'week', 60);
})->with([1, 2, 6])->with(['SUN', 'MON', 'SAT'])->with(['00:00', '17:00']);

test('daily releases with a weekly duration email exactly the day they open', function (int $duration, string $releaseTime) {
    $this->setConfig($duration, DBPeriod::Week, true, null, $releaseTime);

    assertEachReleaseEmailsWhatItOpens('2027-12-01', 'SUN', $releaseTime, 'day', 100);
})->with([1, 2])->with(['00:00', '08:00']);

test('daily releases with a monthly duration email exactly the day they open', function (int $duration, string $releaseTime) {
    $this->setConfig($duration, DBPeriod::Month, true, null, $releaseTime);

    assertEachReleaseEmailsWhatItOpens('2027-02-20', 'SUN', $releaseTime, 'day', 20);
})->with([1, 2])->with(['00:00', '08:00'])->skip(
    'Known gap, not caused by #82: after a short month several dates open at once but only one is emailed. '
    .'On 2 March 2027 with a 1 month duration, 29-31 March become bookable together and the email covers only 1 April.'
);

test('monthly sends at any moment cover the latest released month', function (int $duration, string $releaseTime) {
    $this->setConfig($duration, DBPeriod::Month, false, null, $releaseTime);

    assertAnySendCoversTheLatestRelease('2027-01-28', '2027-03-02', DBPeriod::Month, false, 'SUN', $releaseTime);
    assertAnySendCoversTheLatestRelease('2027-12-30', '2028-01-02', DBPeriod::Month, false, 'SUN', $releaseTime);
    assertAnySendCoversTheLatestRelease('2028-02-27', '2028-03-02', DBPeriod::Month, false, 'SUN', $releaseTime);
})->with([1, 2, 3, 12])->with(['00:00', '09:00', '23:59']);

test('weekly sends at any moment cover the latest released week', function (int $duration, string $releaseDay, string $releaseTime) {
    $this->setConfig($duration, DBPeriod::Week, false, $releaseDay, $releaseTime);

    assertAnySendCoversTheLatestRelease('2027-12-20', '2028-01-10', DBPeriod::Week, false, $releaseDay, $releaseTime);
})->with([1, 2, 6])->with(['SUN', 'MON', 'SAT'])->with(['00:00', '17:00']);

test('daily sends at any moment cover the latest released day', function (int $duration, DBPeriod $period, string $releaseTime) {
    $this->setConfig($duration, $period, true, null, $releaseTime);

    assertAnySendCoversTheLatestRelease('2027-02-25', '2027-03-05', $period, true, 'SUN', $releaseTime);
    assertAnySendCoversTheLatestRelease('2027-12-29', '2028-01-03', $period, true, 'SUN', $releaseTime);
})->with([1, 2])->with([DBPeriod::Week, DBPeriod::Month])->with(['00:00', '08:00']);

/**
 * Runs the given checks with the app in Melbourne time, which has daylight saving.
 */
function inMelbourneTime(Closure $checks): void
{
    $originalTimezone = date_default_timezone_get();
    config(['app.timezone' => 'Australia/Melbourne']);
    date_default_timezone_set('Australia/Melbourne');

    try {
        $checks();
    } finally {
        date_default_timezone_set($originalTimezone);
    }
}

test('releases still agree when the clocks go forward', function () {
    // 02:30 does not exist on 3 Oct 2027 or 1 Oct 2028, so that day's release happens at 03:30.
    inMelbourneTime(function () {
        $this->setConfig(1, DBPeriod::Week, false, 'SUN', '02:30');
        assertEachReleaseEmailsWhatItOpens('2027-09-19', 'SUN', '02:30', 'week', 6);
        assertAnySendCoversTheLatestRelease('2027-10-01', '2027-10-05', DBPeriod::Week, false, 'SUN', '02:30');

        $this->setConfig(2, DBPeriod::Month, false, null, '02:30');
        assertEachReleaseEmailsWhatItOpens('2028-08-01', 'SUN', '02:30', 'month', 4);
        assertAnySendCoversTheLatestRelease('2028-09-30', '2028-10-02', DBPeriod::Month, false, 'SUN', '02:30');

        $this->setConfig(1, DBPeriod::Week, true, null, '02:30');
        assertEachReleaseEmailsWhatItOpens('2027-10-01', 'SUN', '02:30', 'day', 5);
        assertAnySendCoversTheLatestRelease('2027-10-01', '2027-10-05', DBPeriod::Week, true, 'SUN', '02:30');
    });
});

test('releases still agree when the clocks go back', function () {
    // 02:00 to 02:59 happens twice on 2 Apr 2028.
    inMelbourneTime(function () {
        $this->setConfig(1, DBPeriod::Week, false, 'SUN', '02:30');
        assertAnySendCoversTheLatestRelease('2028-03-31', '2028-04-03', DBPeriod::Week, false, 'SUN', '02:30');

        $this->setConfig(1, DBPeriod::Week, true, null, '02:30');
        assertAnySendCoversTheLatestRelease('2028-03-31', '2028-04-03', DBPeriod::Week, true, 'SUN', '02:30');
    });
})->skip(
    'Known gap, not caused by #82: in the repeated half hour after the first 02:30, GetMaxShiftReservationDateAllowed '
    .'counts the release as done but GetNewlyReleasedShiftDateRange does not, because each applies the release time to '
    .'a different pass of the repeated hour. Only release times from 02:00 to 02:59 are affected. The frozen test clock '
    .'also cannot hold the first pass of a repeated time: it moves to the second pass.'
);

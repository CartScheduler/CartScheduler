<?php

use App\Actions\GetNewlyReleasedShiftDateRange;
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

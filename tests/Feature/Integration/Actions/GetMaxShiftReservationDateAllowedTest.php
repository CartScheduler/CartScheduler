<?php

use App\Actions\GetMaxShiftReservationDateAllowed;
use App\Enums\DBPeriod;
use Illuminate\Support\Carbon;
use Tests\Traits\SetConfig;

uses(SetConfig::class);

test('the last date moves on at the release time', function (array $release, string $now, string $lastDate) {
    $this->setConfig(...$release);
    $this->travelTo(Carbon::parse($now));

    expect(app(GetMaxShiftReservationDateAllowed::class)->execute()->toDateTimeString())->toBe("$lastDate 23:59:59");
})->with([
    // 15 September 2025 is a Monday.
    'daily, a minute before' => [[2, DBPeriod::Week, true, null, '10:00'], '2025-09-15 09:59:59', '2025-09-27'],
    'daily, on time' => [[2, DBPeriod::Week, true, null, '10:00'], '2025-09-15 10:00:00', '2025-09-28'],
    'daily, at midnight' => [[1, DBPeriod::Month, true, null, '00:00'], '2025-09-15 00:00:00', '2025-10-14'],
    'weekly, before the time on release day' => [[1, DBPeriod::Week, false, 'MON', '12:30'], '2025-09-15 12:29:59', '2025-09-21'],
    'weekly, on time' => [[1, DBPeriod::Week, false, 'MON', '12:30'], '2025-09-15 12:30:00', '2025-09-28'],
    'weekly, the last moment of the week' => [[1, DBPeriod::Week, false, 'MON', '12:30'], '2025-09-21 23:59:59', '2025-09-28'],
    'weekly, across a new year' => [[1, DBPeriod::Week, false, 'MON', '00:00'], '2025-12-29 00:00:00', '2026-01-11'],
    'monthly, before the time on the first' => [[1, DBPeriod::Month, false, null, '09:00'], '2025-10-01 08:59:59', '2025-10-31'],
    'monthly, on time' => [[1, DBPeriod::Month, false, null, '09:00'], '2025-10-01 09:00:00', '2025-11-30'],
    'monthly, two months ahead, before the time on the first' => [[2, DBPeriod::Month, false, null, '09:00'], '2025-10-01 08:59:59', '2025-11-30'],
    'monthly, on the 31st before a short month' => [[1, DBPeriod::Month, false, null, '00:00'], '2026-01-31 12:00:00', '2026-02-28'],
    'monthly, before a leap day' => [[1, DBPeriod::Month, false, null, '00:00'], '2028-01-31 12:00:00', '2028-02-29'],
    'no months ahead, before the time on the first' => [[0, DBPeriod::Month, false, null, '09:00'], '2025-10-01 08:59:59', '2025-10-31'],
]);

test('the message says how far ahead shifts can be booked', function (array $release, string $message) {
    $this->setConfig(...$release);

    expect(app(GetMaxShiftReservationDateAllowed::class)->getFailMessage())->toBe("Sorry, you can only reserve shifts up to $message");
})->with([
    'daily, weeks' => [[2, DBPeriod::Week, true, null, '10:00'], '2 week(s) in advance.'],
    'daily, months' => [[2, DBPeriod::Month, true, null, '10:00'], '2 month(s) in advance.'],
    'weekly' => [[2, DBPeriod::Week, false, 'MON', '14:30'], '2 week(s) in advance, starting each Monday at 2:30 PM'],
    'monthly' => [[2, DBPeriod::Month, false, null, '10:00'], '2 month(s) in advance, after this month'],
]);

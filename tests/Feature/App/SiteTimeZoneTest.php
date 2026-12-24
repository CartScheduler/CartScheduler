<?php

use App\Enums\AssignmentSource;
use App\Enums\DBPeriod;
use App\Http\Requests\ExportDateRangeRequest;
use App\Models\Location;
use App\Models\Shift;
use App\Models\ShiftUser;
use App\Models\User;
use App\Models\UserVacation;
use App\Settings\GeneralSettings;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Traits\SetConfig;

uses(RefreshDatabase::class);

uses(SetConfig::class);

beforeEach(function () {
    $this->setConfig(1, DBPeriod::Month, false, null, '00:00');
    $this->location = Location::factory()->allPublishers()->has(Shift::factory()->everyDay9am())->create();
    $this->shift = $this->location->shifts->first();
    $this->volunteer = User::factory()->enabled()->create(['is_unrestricted' => true]);

    /** Puts the site in a time zone, and sets the clock to a moment given in UTC. */
    $this->atSite = function (string $timezone, string $utc): void {
        config(['app.timezone' => $timezone]);
        date_default_timezone_set($timezone);
        $this->travelTo(CarbonImmutable::parse($utc, 'UTC')->setTimezone($timezone));
    };

    $this->book = fn (mixed $date, bool $reserve = true) => $this->actingAs($this->volunteer)->postJson('/reserve-shift', [
        'location' => $this->location->id,
        'shift' => $this->shift->id,
        'do_reserve' => $reserve,
        'date' => $date,
    ]);
});

dataset('moments when the date differs from UTC', [
    'just before midnight in Perth' => ['Australia/Perth', '2025-09-15 15:59:59', '2025-09-15'],
    'just after midnight in Perth' => ['Australia/Perth', '2025-09-15 16:00:00', '2025-09-16'],
    'just before midnight in Los Angeles' => ['America/Los_Angeles', '2025-09-16 06:59:59', '2025-09-15'],
    'just after midnight in Los Angeles' => ['America/Los_Angeles', '2025-09-16 07:00:00', '2025-09-16'],
    'furthest ahead of UTC' => ['Pacific/Kiritimati', '2025-12-31 10:00:00', '2026-01-01'],
    'furthest behind UTC' => ['Pacific/Pago_Pago', '2026-01-01 10:59:59', '2025-12-31'],
    'the evening daylight saving starts in Melbourne' => ['Australia/Melbourne', '2025-10-04 14:30:00', '2025-10-05'],
    'the evening daylight saving ends in Melbourne' => ['Australia/Melbourne', '2026-04-04 12:59:59', '2026-04-04'],
]);

test('a volunteer can book from the site\'s today, and it is saved on that date', function (string $timezone, string $utc, string $today) {
    ($this->atSite)($timezone, $utc);

    ($this->book)(CarbonImmutable::parse($today)->subDay()->toDateString())->assertJsonValidationErrors('date');
    ($this->book)($today)->assertOk();

    expect(ShiftUser::query()->pluck('shift_date')->map(fn ($date) => substr((string) $date, 0, 10))->all())->toBe([$today]);
})->with('moments when the date differs from UTC');

test('the calendar covers every date from the site\'s today to the last one that can be booked', function (string $timezone, string $utc, string $today) {
    ($this->atSite)($timezone, $utc);

    $response = $this->actingAs($this->volunteer)->getJson("/shifts/$today")->assertOk();

    $lastDate = CarbonImmutable::parse($today)->startOfMonth()->addMonth()->endOfMonth()->toDateString();
    $everyDate = collect(CarbonPeriod::create($today, $lastDate))->map->toDateString()->all();
    expect($response->json('maxDateReservation'))->toBe($lastDate)
        ->and(array_keys($response->json('freeShifts')))->toBe($everyDate);
})->with('moments when the date differs from UTC');

test('the last date can be booked and the next one cannot', function (string $timezone, string $utc, string $today) {
    ($this->atSite)($timezone, $utc);
    $lastDate = CarbonImmutable::parse($today)->startOfMonth()->addMonth()->endOfMonth();

    ($this->book)($lastDate->addDay()->toDateString())->assertJsonValidationErrors('date');
    ($this->book)($lastDate->toDateString())->assertOk();
})->with('moments when the date differs from UTC');

test('a shift runs on its first and last dates, and a holiday covers both of its own', function (string $timezone, string $utc, string $today) {
    ($this->atSite)($timezone, $utc);
    $first = CarbonImmutable::parse($today)->addDays(2);
    $this->shift->update(['available_from' => $first->toDateString(), 'available_to' => $first->addDays(3)->toDateString()]);
    UserVacation::factory()->for($this->volunteer)
        ->create(['start_date' => $first->addDay()->toDateString(), 'end_date' => $first->addDays(2)->toDateString()]);
    app(GeneralSettings::class)->fill(['enableUserAvailability' => true])->save();

    $bookable = collect(range(-1, 4))
        ->filter(fn (int $day) => ($this->book)($first->addDays($day)->toDateString())->isOk())
        ->values()->all();

    expect($bookable)->toBe([0, 3]);
})->with('moments when the date differs from UTC');

dataset('dates that are not plain dates', [
    'a time and offset, which is another day here' => '2025-09-15T23:00:00Z',
    'a date and time' => '2025-09-17 09:00:00',
    'a date that does not exist' => '2025-02-30',
    'the wrong order' => '17-09-2025',
    'words' => 'tomorrow',
    'not a date' => 'nonsense',
    'missing' => null,
    'a list' => [['2025-09-17']],
]);

test('booking and leaving a shift only accept a plain date', function (mixed $date) {
    ($this->atSite)('Australia/Perth', '2025-09-15 04:00:00');
    $this->shift->attachUserOnDate($this->volunteer, '2025-09-16', $this->volunteer, AssignmentSource::SelfBooked);

    ($this->book)($date)->assertJsonValidationErrors('date');
    ($this->book)($date, reserve: false)->assertJsonValidationErrors('date');

    $this->assertDatabaseCount('shift_user', 1);
})->with('dates that are not plain dates');

test('admins can only use a plain date to assign, move and find volunteers', function (mixed $date) {
    ($this->atSite)('Australia/Perth', '2025-09-15 04:00:00');
    $otherLocation = Location::factory()->allPublishers()->has(Shift::factory()->everyDay9am())->create();
    $this->actingAs(User::factory()->adminRoleUser()->create());

    $this->putJson('/admin/toggle-shift-for-user', [
        'location' => $this->location->id,
        'shift' => $this->shift->id,
        'user' => $this->volunteer->id,
        'do_reserve' => true,
        'date' => $date,
    ])->assertJsonValidationErrors('date');
    $this->putJson('/admin/move-volunteer-to-shift', [
        'user_id' => $this->volunteer->id,
        'location_id' => $otherLocation->id,
        'shift_id' => $otherLocation->shifts->first()->id,
        'old_shift_id' => $this->shift->id,
        'date' => $date,
    ])->assertJsonValidationErrors('date');
    $this->getJson("/admin/available-users-for-shift/{$this->shift->id}?".http_build_query(['date' => $date]))
        ->assertJsonValidationErrors('date');
})->with('dates that are not plain dates');

test('a volunteer can leave a shift after the last date, and an admin can assign one', function () {
    ($this->atSite)('Australia/Perth', '2025-09-15 04:00:00');
    $this->shift->attachUserOnDate($this->volunteer, '2025-11-01', $this->volunteer, AssignmentSource::SelfBooked);

    ($this->book)('2025-11-01', reserve: false)->assertOk();
    $this->assertDatabaseCount('shift_user', 0);

    $this->actingAs(User::factory()->adminRoleUser()->create())->putJson('/admin/toggle-shift-for-user', [
        'location' => $this->location->id,
        'shift' => $this->shift->id,
        'user' => $this->volunteer->id,
        'do_reserve' => true,
        'date' => '2025-11-01',
    ])->assertOk();
    $this->assertDatabaseCount('shift_user', 1);
});

test('the calendar has nothing to show after the last date, or for a date that does not exist', function (string $date) {
    ($this->atSite)('Australia/Perth', '2025-09-15 04:00:00');

    $this->actingAs($this->volunteer)->getJson("/shifts/$date")->assertOk()->assertExactJson([
        'locations' => [],
        'shifts' => [],
        'freeShifts' => [],
        'maxDateReservation' => '2025-10-31',
    ]);
})->with(['2025-11-01', '2025-13-45']);

test('date filters and exports only accept plain dates', function (string $date) {
    $this->actingAs(User::factory()->enabled()->adminRoleUser()->create());

    $this->getJson(route('admin.notifications.index', ['from' => $date]))->assertJsonValidationErrors('from');
    $this->getJson(route('admin.notifications.index', ['to' => $date]))->assertJsonValidationErrors('to');

    $exportRules = (new ExportDateRangeRequest)->rules();
    expect(validator(['start_date' => $date, 'end_date' => $date], $exportRules)->errors()->keys())->toBe(['start_date', 'end_date'])
        ->and(validator(['start_date' => '2025-09-15', 'end_date' => '2025-09-15'], $exportRules)->passes())->toBeTrue()
        ->and(validator(['start_date' => '2025-09-15', 'end_date' => '2025-09-14'], $exportRules)->errors()->keys())->toBe(['end_date']);
})->with(['2025-09-15T23:30:00-07:00', 'tomorrow', '15/09/2025']);

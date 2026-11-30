<?php

use App\Enums\AssignmentSource;
use App\Models\Location;
use App\Models\Shift;
use App\Models\User;
use App\Models\UserVacation;
use App\Settings\GeneralSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    GeneralSettings::fake(['enableUserAvailability' => true]);
    $this->travelTo('2023-01-02 09:00:00');
    $this->location = Location::factory()
        ->allPublishers()
        ->has(Shift::factory()->everyDay9am())
        ->create();
    $this->shift = $this->location->shifts->first();
    $this->volunteer = User::factory()->enabled()->create();
});

test('a volunteer cannot book a shift during their own holiday', function (string $date) {
    UserVacation::factory()->for($this->volunteer)->create(['start_date' => '2023-01-04', 'end_date' => '2023-01-06']);

    $this->actingAs($this->volunteer)->postJson('/reserve-shift', [
        'location' => $this->location->id,
        'shift' => $this->shift->id,
        'do_reserve' => true,
        'date' => $date,
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['shift' => "you're on holiday on this date"]);

    $this->assertDatabaseCount('shift_user', 0);
})->with([
    'first day' => '2023-01-04',
    'middle day' => '2023-01-05',
    'last day' => '2023-01-06',
]);

test('a volunteer can book a shift outside their holiday', function (string $date) {
    UserVacation::factory()->for($this->volunteer)->create(['start_date' => '2023-01-04', 'end_date' => '2023-01-06']);

    $this->actingAs($this->volunteer)->postJson('/reserve-shift', [
        'location' => $this->location->id,
        'shift' => $this->shift->id,
        'do_reserve' => true,
        'date' => $date,
    ])->assertOk();

    $this->assertDatabaseCount('shift_user', 1);
})->with([
    'day before' => '2023-01-03',
    'day after' => '2023-01-07',
]);

test('a volunteer can still remove themselves from a shift during their holiday', function () {
    $this->shift->attachUserOnDate($this->volunteer, '2023-01-05', $this->volunteer, AssignmentSource::SelfBooked);
    UserVacation::factory()->for($this->volunteer)->create(['start_date' => '2023-01-04', 'end_date' => '2023-01-06']);

    $this->actingAs($this->volunteer)->postJson('/reserve-shift', [
        'location' => $this->location->id,
        'shift' => $this->shift->id,
        'do_reserve' => false,
        'date' => '2023-01-05',
    ])->assertOk();

    $this->assertDatabaseCount('shift_user', 0);
});

test('holidays do not block bookings when user availability is disabled', function () {
    GeneralSettings::fake(['enableUserAvailability' => false]);
    UserVacation::factory()->for($this->volunteer)->create(['start_date' => '2023-01-04', 'end_date' => '2023-01-06']);

    $this->actingAs($this->volunteer)->postJson('/reserve-shift', [
        'location' => $this->location->id,
        'shift' => $this->shift->id,
        'do_reserve' => true,
        'date' => '2023-01-05',
    ])->assertOk();
});

test('an admin can still assign a volunteer who is on holiday', function () {
    $admin = User::factory()->enabled()->adminRoleUser()->create();
    UserVacation::factory()->for($this->volunteer)->create(['start_date' => '2023-01-04', 'end_date' => '2023-01-06']);

    $this->actingAs($admin)->putJson('/admin/toggle-shift-for-user', [
        'date' => '2023-01-05',
        'do_reserve' => true,
        'location' => $this->location->id,
        'shift' => $this->shift->id,
        'user' => $this->volunteer->id,
    ])->assertOk();

    $this->assertDatabaseCount('shift_user', 1);
});

test('the volunteer list for admins flags volunteers who are on holiday on the shift date', function () {
    $admin = User::factory()->enabled()->adminRoleUser()->create();
    $other = User::factory()->enabled()->create();
    UserVacation::factory()->for($this->volunteer)->create(['start_date' => '2023-01-04', 'end_date' => '2023-01-06']);

    $response = $this->actingAs($admin)
        ->getJson("/admin/available-users-for-shift/{$this->shift->id}?date=2023-01-05&showAll=1")
        ->assertOk();

    $flags = collect($response->json())->mapWithKeys(fn (array $user) => [$user['id'] => $user['is_on_holiday']]);
    expect($flags[$this->volunteer->id])->toBeTrue()
        ->and($flags[$other->id])->toBeFalse();

    $this->actingAs($admin)
        ->getJson("/admin/available-users-for-shift/{$this->shift->id}?date=2023-01-07&showAll=1")
        ->assertOk()
        ->assertJsonFragment(['id' => $this->volunteer->id, 'is_on_holiday' => false]);
});

test('the volunteer list has no holiday flag when user availability is disabled', function () {
    GeneralSettings::fake(['enableUserAvailability' => false]);
    $admin = User::factory()->enabled()->adminRoleUser()->create();
    UserVacation::factory()->for($this->volunteer)->create(['start_date' => '2023-01-04', 'end_date' => '2023-01-06']);

    $response = $this->actingAs($admin)
        ->getJson("/admin/available-users-for-shift/{$this->shift->id}?date=2023-01-05&showAll=1")
        ->assertOk();

    expect(collect($response->json())->firstWhere('id', $this->volunteer->id))->not->toHaveKey('is_on_holiday');
});

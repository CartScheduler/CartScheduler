<?php

use App\Enums\AssignmentSource;
use App\Models\Location;
use App\Models\Shift;
use App\Models\ShiftUser;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo('2023-01-02 09:00:00');
    $this->date = '2023-01-03';
    $this->location = Location::factory()
        ->allPublishers()
        ->has(Shift::factory()->everyDay9am())
        ->create();
    $this->shift = $this->location->shifts->first();
});

test('a volunteer booking their own shift is recorded as self-booked by them', function () {
    $volunteer = User::factory()->enabled()->create();

    $this->actingAs($volunteer)->postJson('/reserve-shift', [
        'location' => $this->location->id,
        'shift' => $this->shift->id,
        'do_reserve' => true,
        'date' => $this->date,
    ])->assertOk();

    $assignment = ShiftUser::sole();
    expect($assignment->assigned_by)->toBe($volunteer->id)
        ->and($assignment->assignment_source)->toBe(AssignmentSource::SelfBooked)
        ->and($assignment->assignedBy->is($volunteer))->toBeTrue();
});

test('an admin assigning a volunteer is recorded as an admin assignment by that admin', function () {
    $admin = User::factory()->adminRoleUser()->create();
    $volunteer = User::factory()->userRoleUser()->enabled()->create();

    $this->actingAs($admin)->putJson('/admin/toggle-shift-for-user', [
        'date' => $this->date,
        'do_reserve' => true,
        'location' => $this->location->id,
        'shift' => $this->shift->id,
        'user' => $volunteer->id,
    ])->assertOk();

    $assignment = ShiftUser::sole();
    expect($assignment->user_id)->toBe($volunteer->id)
        ->and($assignment->assigned_by)->toBe($admin->id)
        ->and($assignment->assignment_source)->toBe(AssignmentSource::Admin);
});

test('an admin booking a shift for themselves on the front end is recorded as self-booked', function () {
    $admin = User::factory()->adminRoleUser()->create();

    $this->actingAs($admin)->postJson('/reserve-shift', [
        'location' => $this->location->id,
        'shift' => $this->shift->id,
        'do_reserve' => true,
        'date' => $this->date,
    ])->assertOk();

    expect(ShiftUser::sole()->assignment_source)->toBe(AssignmentSource::SelfBooked);
});

test('moving a volunteer to another shift records the new assignment as made by the admin', function () {
    $admin = User::factory()->adminRoleUser()->create();
    $volunteer = User::factory()->userRoleUser()->enabled()->create();
    $otherLocation = Location::factory()
        ->allPublishers()
        ->has(Shift::factory()->everyDay9am())
        ->create();
    $otherShift = $otherLocation->shifts->first();
    $this->shift->attachUserOnDate($volunteer, $this->date, $volunteer, AssignmentSource::SelfBooked);

    $this->actingAs($admin)->putJson('/admin/move-volunteer-to-shift', [
        'date' => $this->date,
        'location_id' => $otherLocation->id,
        'shift_id' => $otherShift->id,
        'old_shift_id' => $this->shift->id,
        'user_id' => $volunteer->id,
    ])->assertSuccessful();

    $assignment = ShiftUser::sole();
    expect($assignment->shift_id)->toBe($otherShift->id)
        ->and($assignment->assigned_by)->toBe($admin->id)
        ->and($assignment->assignment_source)->toBe(AssignmentSource::Admin);
});

test('assignments made before provenance was recorded read as unknown', function () {
    $volunteer = User::factory()->enabled()->create();
    ShiftUser::factory()->create(['shift_id' => $this->shift->id, 'user_id' => $volunteer->id, 'shift_date' => $this->date]);

    $assignment = ShiftUser::sole();
    expect($assignment->assigned_by)->toBeNull()
        ->and($assignment->assignment_source)->toBeNull();
});

test('deleting the user who made an assignment keeps the assignment and clears assigned_by', function () {
    $admin = User::factory()->adminRoleUser()->create();
    $volunteer = User::factory()->enabled()->create();
    $this->shift->attachUserOnDate($volunteer, $this->date, $admin, AssignmentSource::Admin);

    $admin->delete();

    $assignment = ShiftUser::sole();
    expect($assignment->assigned_by)->toBeNull()
        ->and($assignment->assignment_source)->toBe(AssignmentSource::Admin);
});

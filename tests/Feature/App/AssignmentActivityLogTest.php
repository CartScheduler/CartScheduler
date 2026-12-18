<?php

use App\Enums\AssignmentSource;
use App\Events\AssignmentMade;
use App\Events\AssignmentRemoved;
use App\Listeners\DebounceAssignmentActivity;
use App\Models\Location;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo('2023-01-02 09:00:00');
    $this->date = '2023-01-03';
    $this->location = Location::factory()
        ->allPublishers()
        ->has(Shift::factory()->everyDay9am())
        ->create();
    $this->shift = $this->location->shifts->first();
    $this->volunteer = User::factory()->userRoleUser()->enabled()->create();
    $this->admin = User::factory()->adminRoleUser()->create();

    config(['queue.default' => 'database']);
    Activity::query()->delete();
});

function bookOwnShift(User $volunteer, bool $doReserve, ?string $date = null): void
{
    test()->actingAs($volunteer)->postJson('/reserve-shift', [
        'location' => test()->location->id,
        'shift' => test()->shift->id,
        'do_reserve' => $doReserve,
        'date' => $date ?? test()->date,
    ])->assertOk();
}

function adminToggles(User $admin, User $volunteer, bool $doReserve): void
{
    test()->actingAs($admin)->putJson('/admin/toggle-shift-for-user', [
        'date' => test()->date,
        'do_reserve' => $doReserve,
        'location' => test()->location->id,
        'shift' => test()->shift->id,
        'user' => $volunteer->id,
    ])->assertOk();
}

function adminMoves(User $admin, User $volunteer, Shift $from, Shift $to): void
{
    test()->actingAs($admin)->putJson('/admin/move-volunteer-to-shift', [
        'date' => test()->date,
        'location_id' => $to->location_id,
        'shift_id' => $to->id,
        'old_shift_id' => $from->id,
        'user_id' => $volunteer->id,
    ])->assertSuccessful();
}

/**
 * Runs the queued jobs that are due now, as the scheduler-started worker would. The worker's memory limit is
 * raised because it measures the whole test process, which passes the 128 MB default late in a full run.
 */
function runDueJobs(): void
{
    test()->artisan('queue:work', ['--stop-when-empty' => true, '--sleep' => 0, '--memory' => 4096])->assertSuccessful();
}

/**
 * @return Collection<int, Activity>
 */
function assignmentActivities(): Collection
{
    return Activity::query()->whereIn('description', ['shift_reserved', 'shift_unreserved'])->orderBy('id')->get();
}

/**
 * @return list<string>
 */
function loggedChanges(): array
{
    return assignmentActivities()->pluck('description')->all();
}

test('a change is logged once it has been left alone for the whole window, dated when it happened', function () {
    bookOwnShift($this->volunteer, true);
    $bookedAt = now()->toDateTimeString();

    $this->travel(DebounceAssignmentActivity::WINDOW_MINUTES - 1)->minutes();
    runDueJobs();
    expect(loggedChanges())->toBe([]);

    $this->travel(1)->minutes();
    runDueJobs();

    $activity = assignmentActivities()->sole();
    expect($activity->description)->toBe('shift_reserved')
        ->and($activity->created_at->toDateTimeString())->toBe($bookedAt)
        ->and($activity->causer->is($this->volunteer))->toBeTrue()
        ->and($activity->subject->is($this->shift))->toBeTrue()
        ->and($activity->properties->sortKeys()->all())->toBe([
            'assignment_source' => AssignmentSource::SelfBooked->value,
            'shift.location.name' => $this->location->name,
            'shift_date' => $this->date,
            'user_id' => $this->volunteer->id,
        ]);
});

test('a volunteer removing themselves and booking again within the window logs nothing', function () {
    $this->shift->attachUserOnDate($this->volunteer, $this->date, $this->volunteer, AssignmentSource::SelfBooked);

    bookOwnShift($this->volunteer, false);
    $this->travel(5)->minutes();
    bookOwnShift($this->volunteer, true);

    $this->travel(1)->hour();
    runDueJobs();

    expect(loggedChanges())->toBe([]);
});

test('a volunteer booking and then removing themselves within the window logs nothing', function () {
    bookOwnShift($this->volunteer, true);
    $this->travel(5)->minutes();
    bookOwnShift($this->volunteer, false);

    $this->travel(1)->hour();
    runDueJobs();

    expect(loggedChanges())->toBe([]);
});

test('an admin assigning and then removing a volunteer within the window logs nothing', function () {
    adminToggles($this->admin, $this->volunteer, true);
    $this->travel(5)->minutes();
    adminToggles($this->admin, $this->volunteer, false);

    $this->travel(1)->hour();
    runDueJobs();

    expect(loggedChanges())->toBe([]);
});

test('an admin removing and putting back a volunteer within the window logs nothing', function () {
    $this->shift->attachUserOnDate($this->volunteer, $this->date, $this->volunteer, AssignmentSource::SelfBooked);

    adminToggles($this->admin, $this->volunteer, false);
    $this->travel(5)->minutes();
    adminToggles($this->admin, $this->volunteer, true);

    $this->travel(1)->hour();
    runDueJobs();

    expect(loggedChanges())->toBe([]);
});

test('an odd number of changes within the window logs only the last one, by whoever made it', function () {
    bookOwnShift($this->volunteer, true);
    $this->travel(2)->minutes();
    adminToggles($this->admin, $this->volunteer, false);
    $this->travel(2)->minutes();
    adminToggles($this->admin, $this->volunteer, true);
    $lastChangeAt = now()->toDateTimeString();

    $this->travel(1)->hour();
    runDueJobs();

    $activity = assignmentActivities()->sole();
    expect($activity->description)->toBe('shift_reserved')
        ->and($activity->created_at->toDateTimeString())->toBe($lastChangeAt)
        ->and($activity->causer->is($this->admin))->toBeTrue()
        ->and($activity->properties['assignment_source'])->toBe(AssignmentSource::Admin->value);
});

test('each change restarts the window', function () {
    $this->shift->attachUserOnDate($this->volunteer, $this->date, $this->volunteer, AssignmentSource::SelfBooked);

    bookOwnShift($this->volunteer, false);
    $this->travel(8)->minutes();
    bookOwnShift($this->volunteer, true);
    $this->travel(8)->minutes();
    bookOwnShift($this->volunteer, false);
    $lastChangeAt = now()->toDateTimeString();

    $this->travel(DebounceAssignmentActivity::WINDOW_MINUTES - 1)->minutes();
    runDueJobs();
    expect(loggedChanges())->toBe([]);

    $this->travel(1)->minutes();
    runDueJobs();

    $activity = assignmentActivities()->sole();
    expect($activity->description)->toBe('shift_unreserved')
        ->and($activity->created_at->toDateTimeString())->toBe($lastChangeAt)
        ->and($activity->properties['user'])->toBe($this->volunteer->id);
});

test('changes further apart than the window are each logged', function () {
    $this->shift->attachUserOnDate($this->volunteer, $this->date, $this->volunteer, AssignmentSource::SelfBooked);

    bookOwnShift($this->volunteer, false);
    $this->travel(DebounceAssignmentActivity::WINDOW_MINUTES + 1)->minutes();
    runDueJobs();
    bookOwnShift($this->volunteer, true);

    $this->travel(1)->hour();
    runDueJobs();

    expect(loggedChanges())->toBe(['shift_unreserved', 'shift_reserved']);
});

test('changes to different dates are logged separately', function () {
    bookOwnShift($this->volunteer, true);
    bookOwnShift($this->volunteer, true, '2023-01-04');
    $this->travel(1)->minutes();
    bookOwnShift($this->volunteer, false);

    $this->travel(1)->hour();
    runDueJobs();

    $activity = assignmentActivities()->sole();
    expect($activity->description)->toBe('shift_reserved')
        ->and($activity->properties['shift_date'])->toBe('2023-01-04');
});

test('moving a volunteer logs the removal from the old shift and the new assignment', function () {
    $otherShift = Location::factory()->allPublishers()->has(Shift::factory()->everyDay9am())->create()->shifts->first();
    $this->shift->attachUserOnDate($this->volunteer, $this->date, $this->volunteer, AssignmentSource::SelfBooked);

    adminMoves($this->admin, $this->volunteer, $this->shift, $otherShift);

    $this->travel(1)->hour();
    runDueJobs();

    $activities = assignmentActivities();
    expect($activities->pluck('description')->all())->toBe(['shift_unreserved', 'shift_reserved'])
        ->and($activities->pluck('subject_id')->all())->toBe([$this->shift->id, $otherShift->id])
        ->and($activities->pluck('causer_id')->unique()->all())->toBe([$this->admin->id]);
});

test('moving a volunteer and moving them back within the window logs nothing', function () {
    $otherShift = Location::factory()->allPublishers()->has(Shift::factory()->everyDay9am())->create()->shifts->first();
    $this->shift->attachUserOnDate($this->volunteer, $this->date, $this->volunteer, AssignmentSource::SelfBooked);

    adminMoves($this->admin, $this->volunteer, $this->shift, $otherShift);
    $this->travel(3)->minutes();
    adminMoves($this->admin, $this->volunteer, $otherShift, $this->shift);

    $this->travel(1)->hour();
    runDueJobs();

    expect(loggedChanges())->toBe([]);
});

test('a job that runs after its pending change has expired from the cache still logs the change', function () {
    bookOwnShift($this->volunteer, true);
    Cache::flush();

    $this->travel(1)->hour();
    runDueJobs();

    expect(loggedChanges())->toBe(['shift_reserved']);
});

test('with the queue switched off, each change is logged straight away', function () {
    config(['queue.default' => 'sync']);

    bookOwnShift($this->volunteer, true);
    bookOwnShift($this->volunteer, false);

    expect(loggedChanges())->toBe(['shift_reserved', 'shift_unreserved']);
});

test('making an assignment writes one activity entry, not a second one for the shift_user row', function () {
    config(['queue.default' => 'sync']);

    bookOwnShift($this->volunteer, true);

    expect(Activity::count())->toBe(1);
});

test('a move announces the removal and the new assignment, after the database commit', function () {
    Event::fake([AssignmentMade::class, AssignmentRemoved::class]);
    $otherShift = Location::factory()->allPublishers()->has(Shift::factory()->everyDay9am())->create()->shifts->first();
    $this->shift->attachUserOnDate($this->volunteer, $this->date, $this->volunteer, AssignmentSource::SelfBooked);

    adminMoves($this->admin, $this->volunteer, $this->shift, $otherShift);

    Event::assertDispatched(AssignmentRemoved::class, fn (AssignmentRemoved $event) => $event->shiftId === $this->shift->id
        && $event->volunteerId === $this->volunteer->id
        && $event->changedById === $this->admin->id
        && $event->source === AssignmentSource::Admin);
    Event::assertDispatched(AssignmentMade::class, fn (AssignmentMade $event) => $event->shiftId === $otherShift->id);
    expect(new AssignmentMade(1, 1, $this->date, 'x', 1, AssignmentSource::Admin, now()->toImmutable()))
        ->toBeInstanceOf(ShouldDispatchAfterCommit::class);
});

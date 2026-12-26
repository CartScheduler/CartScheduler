<?php

use App\Actions\GetHolidayAssignmentIssues;
use App\Enums\AssignmentSource;
use App\Models\Location;
use App\Models\Shift;
use App\Models\ShiftUser;
use App\Models\User;
use App\Models\UserVacation;
use App\Settings\GeneralSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;

uses(RefreshDatabase::class);

beforeEach(function () {
    GeneralSettings::fake(['enableUserAvailability' => true]);
    $this->travelTo('2023-01-02 09:00:00');
    $this->admin = User::factory()->enabled()->adminRoleUser()->create(['name' => 'Admin Person']);
    $this->location = Location::factory()
        ->allPublishers()
        ->has(Shift::factory()->everyDay9am())
        ->create(['name' => 'Main Street']);
    $this->shift = $this->location->shifts->first();
});

test('an assignment inside a holiday is an assignment issue', function () {
    $volunteer = User::factory()->enabled()->create();
    $this->shift->attachUserOnDate($volunteer, '2023-01-10', $this->admin, AssignmentSource::Admin);
    UserVacation::factory()->for($volunteer)->create(['start_date' => '2023-01-09', 'end_date' => '2023-01-12']);

    expect(app(GetHolidayAssignmentIssues::class)->count())->toBe(1);
});

test('the first and last days of a holiday both count', function () {
    $volunteer = User::factory()->enabled()->create();
    $this->shift->attachUserOnDate($volunteer, '2023-01-09', $this->admin, AssignmentSource::Admin);
    $this->shift->attachUserOnDate($volunteer, '2023-01-12', $this->admin, AssignmentSource::Admin);
    UserVacation::factory()->for($volunteer)->create(['start_date' => '2023-01-09', 'end_date' => '2023-01-12']);

    expect(app(GetHolidayAssignmentIssues::class)->count())->toBe(2);
});

test('a one-day holiday on the shift date counts', function () {
    $volunteer = User::factory()->enabled()->create();
    $this->shift->attachUserOnDate($volunteer, '2023-01-10', $this->admin, AssignmentSource::Admin);
    UserVacation::factory()->for($volunteer)->create(['start_date' => '2023-01-10', 'end_date' => '2023-01-10']);

    expect(app(GetHolidayAssignmentIssues::class)->count())->toBe(1);
});

test('assignments outside the holiday are not issues', function () {
    $volunteer = User::factory()->enabled()->create();
    $this->shift->attachUserOnDate($volunteer, '2023-01-08', $this->admin, AssignmentSource::Admin);
    $this->shift->attachUserOnDate($volunteer, '2023-01-13', $this->admin, AssignmentSource::Admin);
    UserVacation::factory()->for($volunteer)->create(['start_date' => '2023-01-09', 'end_date' => '2023-01-12']);

    expect(app(GetHolidayAssignmentIssues::class)->count())->toBe(0);
});

test('another volunteer\'s holiday does not make an issue', function () {
    $volunteer = User::factory()->enabled()->create();
    $other = User::factory()->enabled()->create();
    $this->shift->attachUserOnDate($volunteer, '2023-01-10', $this->admin, AssignmentSource::Admin);
    UserVacation::factory()->for($other)->create(['start_date' => '2023-01-09', 'end_date' => '2023-01-12']);

    expect(app(GetHolidayAssignmentIssues::class)->count())->toBe(0);
});

test('past assignments, disabled volunteers, shifts and locations are ignored', function () {
    $volunteer = User::factory()->enabled()->create();
    UserVacation::factory()->for($volunteer)->create(['start_date' => '2022-12-20', 'end_date' => '2023-01-20']);
    $this->shift->attachUserOnDate($volunteer, '2023-01-01', $this->admin, AssignmentSource::Admin);

    $disabledVolunteer = User::factory()->create(['is_enabled' => false]);
    UserVacation::factory()->for($disabledVolunteer)->create(['start_date' => '2023-01-09', 'end_date' => '2023-01-12']);
    $this->shift->attachUserOnDate($disabledVolunteer, '2023-01-10', $this->admin, AssignmentSource::Admin);

    $disabledShift = Shift::factory()->everyDay9am()->create(['location_id' => $this->location->id, 'is_enabled' => false]);
    $disabledShift->attachUserOnDate($volunteer, '2023-01-11', $this->admin, AssignmentSource::Admin);

    $disabledLocation = Location::factory()->allPublishers()->has(Shift::factory()->everyDay9am())->create(['is_enabled' => false]);
    $disabledLocation->shifts->first()->attachUserOnDate($volunteer, '2023-01-12', $this->admin, AssignmentSource::Admin);

    expect(app(GetHolidayAssignmentIssues::class)->count())->toBe(0);

    $this->shift->attachUserOnDate($volunteer, '2023-01-02', $this->admin, AssignmentSource::Admin);
    expect(app(GetHolidayAssignmentIssues::class)->count())->toBe(1);
});

test('assignments on a day the shift does not run are ignored, as the dashboard does not show them', function () {
    $volunteer = User::factory()->enabled()->create();
    UserVacation::factory()->for($volunteer)->create(['start_date' => '2023-01-09', 'end_date' => '2023-01-15']);

    // 2023-01-10 is a Tuesday.
    $weekdaysOnly = Shift::factory()->everyDay9am()->create(['location_id' => $this->location->id, 'day_tuesday' => false]);
    $weekdaysOnly->attachUserOnDate($volunteer, '2023-01-10', $this->admin, AssignmentSource::Admin);

    $notYetAvailable = Shift::factory()->everyDay9am()->create(['location_id' => $this->location->id, 'available_from' => '2023-01-12']);
    $notYetAvailable->attachUserOnDate($volunteer, '2023-01-11', $this->admin, AssignmentSource::Admin);

    $noLongerAvailable = Shift::factory()->everyDay9am()->create(['location_id' => $this->location->id, 'available_to' => '2023-01-11']);
    $noLongerAvailable->attachUserOnDate($volunteer, '2023-01-12', $this->admin, AssignmentSource::Admin);

    expect(app(GetHolidayAssignmentIssues::class)->count())->toBe(0);
});

test('the first and last available days of a shift both count', function () {
    $volunteer = User::factory()->enabled()->create();
    UserVacation::factory()->for($volunteer)->create(['start_date' => '2023-01-09', 'end_date' => '2023-01-15']);
    $limitedShift = Shift::factory()->everyDay9am()->create([
        'location_id' => $this->location->id,
        'available_from' => '2023-01-10',
        'available_to' => '2023-01-12',
    ]);
    $limitedShift->attachUserOnDate($volunteer, '2023-01-10', $this->admin, AssignmentSource::Admin);
    $limitedShift->attachUserOnDate($volunteer, '2023-01-12', $this->admin, AssignmentSource::Admin);

    $issueDates = app(GetHolidayAssignmentIssues::class)->execute()
        ->map(fn (ShiftUser $issue) => Carbon\Carbon::parse($issue->shift_date)->toDateString())
        ->all();

    expect($issueDates)->toBe(['2023-01-10', '2023-01-12']);
});

test('an issue disappears when the holiday is removed', function () {
    $volunteer = User::factory()->enabled()->create();
    $this->shift->attachUserOnDate($volunteer, '2023-01-10', $this->admin, AssignmentSource::Admin);
    $holiday = UserVacation::factory()->for($volunteer)->create(['start_date' => '2023-01-09', 'end_date' => '2023-01-12']);
    expect(app(GetHolidayAssignmentIssues::class)->count())->toBe(1);

    $holiday->delete();

    expect(app(GetHolidayAssignmentIssues::class)->count())->toBe(0);
});

test('the next 7 days are today and the 6 days after it', function () {
    $volunteer = User::factory()->enabled()->create();
    UserVacation::factory()->for($volunteer)->create(['start_date' => '2023-01-02', 'end_date' => '2023-01-31']);
    // Today is Monday 2023-01-02, so the window ends on Sunday 2023-01-08.
    $this->shift->attachUserOnDate($volunteer, '2023-01-02', $this->admin, AssignmentSource::Admin);
    $this->shift->attachUserOnDate($volunteer, '2023-01-08', $this->admin, AssignmentSource::Admin);
    $this->shift->attachUserOnDate($volunteer, '2023-01-09', $this->admin, AssignmentSource::Admin);

    expect(app(GetHolidayAssignmentIssues::class)->counts())
        ->open->toBe(3)
        ->next_7_days->toBe(2);
});

test('the admin page lists issues with their details, nearest first', function () {
    $volunteer = User::factory()->enabled()->create(['name' => 'Jane Holiday', 'email' => 'jane@example.test', 'mobile_phone' => '0400 000 000']);
    $colleague = User::factory()->enabled()->create(['name' => 'Bob Colleague']);
    UserVacation::factory()->for($volunteer)->create(['start_date' => '2023-01-09', 'end_date' => '2023-01-17', 'description' => 'Trip']);
    $this->shift->attachUserOnDate($volunteer, '2023-01-16', $this->admin, AssignmentSource::Admin);
    // Made before provenance was recorded, so its source is unknown.
    ShiftUser::factory()->create(['shift_id' => $this->shift->id, 'user_id' => $volunteer->id, 'shift_date' => '2023-01-10']);
    $this->shift->attachUserOnDate($colleague, '2023-01-10', $this->admin, AssignmentSource::Admin);

    $this->actingAs($this->admin)
        ->get('/admin/assignment-issues')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Admin/AssignmentIssues/List')
            ->has('issues', 2)
            ->where('issues.0.shift_date', '2023-01-10')
            ->where('issues.0.volunteer_name', 'Jane Holiday')
            ->where('issues.0.volunteer_email', 'jane@example.test')
            ->where('issues.0.volunteer_phone', '0400 000 000')
            ->where('issues.0.location_name', 'Main Street')
            ->has('issues.0.shift_id')
            ->where('issues.0.reason', 'holiday')
            ->where('issues.0.holiday_start', '2023-01-09')
            ->where('issues.0.holiday_end', '2023-01-17')
            ->where('issues.0.holiday_description', 'Trip')
            ->where('issues.0.assignment_source', null)
            ->where('issues.0.other_volunteers', ['Bob Colleague'])
            ->where('issues.1.shift_date', '2023-01-16')
            ->where('issues.1.assignment_source', 'admin')
            ->where('issues.1.assigned_by_name', 'Admin Person')
            ->where('issues.1.other_volunteers', [])
            ->missing('assignmentIssueCount')
            ->loadDeferredProps('assignment-issues', fn (AssertableInertia $reload) => $reload->where('assignmentIssueCount', 2))
        );
});

test('the admin page shows an empty list when there are no issues', function () {
    $this->actingAs($this->admin)
        ->get('/admin/assignment-issues')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->has('issues', 0)
            ->loadDeferredProps('assignment-issues', fn (AssertableInertia $reload) => $reload->where('assignmentIssueCount', 0))
        );
});

test('the page and the count are not available when user availability is disabled', function () {
    GeneralSettings::fake(['enableUserAvailability' => false]);

    $this->actingAs($this->admin)->get('/admin/assignment-issues')->assertNotFound();

    $this->actingAs($this->admin)
        ->get('/admin/exports')
        ->assertInertia(fn (AssertableInertia $page) => $page->missing('assignmentIssueCount'));
});

test('non admins cannot see the page or the count', function () {
    $volunteer = User::factory()->enabled()->create();

    $this->actingAs($volunteer)->get('/admin/assignment-issues')->assertForbidden();

    $this->actingAs($volunteer)
        ->get('/')
        ->assertInertia(fn (AssertableInertia $page) => $page->missing('assignmentIssueCount'));
});

test('the admin dashboard shows the open count and the count for the next 7 days', function () {
    $volunteer = User::factory()->enabled()->create();
    UserVacation::factory()->for($volunteer)->create(['start_date' => '2023-01-02', 'end_date' => '2023-01-31']);
    $this->shift->attachUserOnDate($volunteer, '2023-01-05', $this->admin, AssignmentSource::Admin);
    $this->shift->attachUserOnDate($volunteer, '2023-01-20', $this->admin, AssignmentSource::Admin);

    $this->actingAs($this->admin)
        ->get('/admin')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('assignmentIssues.open', 2)
            ->where('assignmentIssues.next_7_days', 1)
        );
});

test('the admin dashboard shows zero counts when there are no issues', function () {
    $this->actingAs($this->admin)
        ->get('/admin')
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('assignmentIssues.open', 0)
            ->where('assignmentIssues.next_7_days', 0)
        );
});

test('the admin dashboard has no assignment issues panel when user availability is disabled', function () {
    GeneralSettings::fake(['enableUserAvailability' => false]);

    $this->actingAs($this->admin)
        ->get('/admin')
        ->assertInertia(fn (AssertableInertia $page) => $page->where('assignmentIssues', null));
});

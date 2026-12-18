<?php

use App\Actions\NotifyVolunteersOfReleasedShifts;
use App\Actions\PreviewShiftAssignmentsReleased;
use App\Enums\AssignmentSource;
use App\Enums\DBPeriod;
use App\Models\Location;
use App\Models\Shift;
use App\Models\User;
use App\Models\UserVacation;
use App\Settings\GeneralSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Traits\SetConfig;

uses(RefreshDatabase::class);

uses(SetConfig::class);

/*
 * February 2023
 * Mo Tu We Th Fr Sa Su
 *        1  2  3  4  5
 *  6  7  8  9 10 11 12  <- now: Wed 1 Feb, next release Mon 6 at 12:30
 * 13 14 15 16 17 18 19  <- Release Period of that send
 */
beforeEach(function () {
    $this->setConfig(1, DBPeriod::Week, false, 'MON', '12:30');
    $this->travelTo('2023-02-01 10:00:00');
    $this->shift = Shift::factory()->everyDay9am()->for(Location::factory())->create();
});

test('previews the next send time and the Release Period it covers', function () {
    $preview = app(PreviewShiftAssignmentsReleased::class)->execute();

    expect(Carbon::parse($preview->sends_at)->toDateTimeString())->toBe('2023-02-06 12:30:00')
        ->and($preview->period_start)->toBe('13 February 2023')
        ->and($preview->period_end)->toBe('19 February 2023');
});

test('labels the next send and the Release Period short enough to fit on one line', function () {
    $preview = app(PreviewShiftAssignmentsReleased::class)->execute();

    expect($preview->sends_at_label)->toBe([
        'UTC' => 'Mon 6 Feb 2023, 12:30 PM UTC',
        'Australia/Melbourne' => 'Mon 6 Feb 2023, 12:30 PM AEDT',
    ][date_default_timezone_get()])
        ->and($preview->period_label)->toBe('Mon 13 Feb 2023 – Sun 19 Feb 2023');
});

test('lists each enabled volunteer with assignments in the Release Period once, with their assignment count', function () {
    $volunteer = User::factory()->userRoleUser()->enabled()->create(['name' => 'Alice Archer', 'email' => 'alice@example.com']);
    $volunteer->attachShiftOnDate($this->shift, '2023-02-14', $volunteer, AssignmentSource::SelfBooked);
    $volunteer->attachShiftOnDate($this->shift, '2023-02-16', $volunteer, AssignmentSource::SelfBooked);

    $preview = app(PreviewShiftAssignmentsReleased::class)->execute();

    expect($preview->recipients)->toHaveCount(1)
        ->and($preview->recipients[0]->name)->toBe('Alice Archer')
        ->and($preview->recipients[0]->email)->toBe('alice@example.com')
        ->and($preview->recipients[0]->assignment_count)->toBe(2);
});

test('a disabled volunteer with assignments is listed as not emailed rather than a recipient', function () {
    $volunteer = User::factory()->userRoleUser()->create(['name' => 'Dan Disabled', 'is_enabled' => false]);
    $volunteer->attachShiftOnDate($this->shift, '2023-02-15', $volunteer, AssignmentSource::SelfBooked);

    $preview = app(PreviewShiftAssignmentsReleased::class)->execute();

    expect($preview->recipients)->toBeEmpty()
        ->and($preview->disabled_volunteers)->toHaveCount(1)
        ->and($preview->disabled_volunteers[0]->name)->toBe('Dan Disabled')
        ->and($preview->disabled_volunteers[0]->assignment_count)->toBe(1);
});

test('assignments already emailed are listed as already emailed rather than a recipient', function () {
    $alreadyEmailed = User::factory()->userRoleUser()->enabled()->create(['name' => 'Erin Emailed']);
    $alreadyEmailed->attachShiftOnDate($this->shift, '2023-02-14', $alreadyEmailed, AssignmentSource::SelfBooked);

    $this->travelTo('2023-02-06 12:30:01');
    app(NotifyVolunteersOfReleasedShifts::class)->execute();

    $preview = app(PreviewShiftAssignmentsReleased::class)->execute(Carbon::parse('2023-02-01 10:00:00'));

    expect($preview->period_start)->toBe('13 February 2023')
        ->and($preview->recipients)->toBeEmpty()
        ->and($preview->already_emailed)->toHaveCount(1)
        ->and($preview->already_emailed[0]->name)->toBe('Erin Emailed')
        ->and($preview->already_emailed[0]->assignment_count)->toBe(1);
});

test('assignments outside the Release Period are left out', function () {
    $volunteer = User::factory()->userRoleUser()->enabled()->create();
    $volunteer->attachShiftOnDate($this->shift, '2023-02-12', $volunteer, AssignmentSource::SelfBooked);
    $volunteer->attachShiftOnDate($this->shift, '2023-02-20', $volunteer, AssignmentSource::SelfBooked);

    expect(app(PreviewShiftAssignmentsReleased::class)->execute()->recipients)->toBeEmpty();
});

test('still previews when the email is disabled, and says so', function () {
    config(['cart-scheduler.shift_assignment_notifications_enabled' => false]);
    $volunteer = User::factory()->userRoleUser()->enabled()->create();
    $volunteer->attachShiftOnDate($this->shift, '2023-02-14', $volunteer, AssignmentSource::SelfBooked);

    $preview = app(PreviewShiftAssignmentsReleased::class)->execute();

    expect($preview->enabled)->toBeFalse()
        ->and($preview->recipients)->toHaveCount(1);
});

test('says the email is enabled when notifications are switched on', function () {
    config(['cart-scheduler.shift_assignment_notifications_enabled' => true]);

    expect(app(PreviewShiftAssignmentsReleased::class)->execute()->enabled)->toBeTrue();
});

test('a volunteer with new and already emailed shifts is a recipient for the new ones only', function () {
    $volunteer = User::factory()->userRoleUser()->enabled()->create(['name' => 'Mia Mixed']);
    $volunteer->attachShiftOnDate($this->shift, '2023-02-14', $volunteer, AssignmentSource::SelfBooked);

    $this->travelTo('2023-02-06 12:30:01');
    app(NotifyVolunteersOfReleasedShifts::class)->execute();

    $volunteer->attachShiftOnDate($this->shift, '2023-02-15', $volunteer, AssignmentSource::SelfBooked);
    $volunteer->attachShiftOnDate($this->shift, '2023-02-16', $volunteer, AssignmentSource::SelfBooked);

    $preview = app(PreviewShiftAssignmentsReleased::class)->execute(Carbon::parse('2023-02-01 10:00:00'));

    expect($preview->recipients)->toHaveCount(1)
        ->and($preview->recipients[0]->assignment_count)->toBe(2)
        ->and($preview->already_emailed)->toHaveCount(1)
        ->and($preview->already_emailed[0]->assignment_count)->toBe(1);
});

test('shifts during the volunteer\'s own holiday are listed as on holiday rather than emailed', function () {
    GeneralSettings::fake(['enableUserAvailability' => true]);
    $volunteer = User::factory()->userRoleUser()->enabled()->create(['name' => 'Hana Holiday']);
    $volunteer->attachShiftOnDate($this->shift, '2023-02-14', $volunteer, AssignmentSource::SelfBooked);
    $volunteer->attachShiftOnDate($this->shift, '2023-02-17', $volunteer, AssignmentSource::SelfBooked);
    UserVacation::factory()->for($volunteer)->create(['start_date' => '2023-02-16', 'end_date' => '2023-02-18']);

    $preview = app(PreviewShiftAssignmentsReleased::class)->execute();

    expect($preview->recipients)->toHaveCount(1)
        ->and($preview->recipients[0]->assignment_count)->toBe(1)
        ->and($preview->on_holiday)->toHaveCount(1)
        ->and($preview->on_holiday[0]->name)->toBe('Hana Holiday')
        ->and($preview->on_holiday[0]->assignment_count)->toBe(1);
});

test('no one is listed as on holiday when volunteer availability is switched off', function () {
    GeneralSettings::fake(['enableUserAvailability' => false]);
    $volunteer = User::factory()->userRoleUser()->enabled()->create();
    $volunteer->attachShiftOnDate($this->shift, '2023-02-17', $volunteer, AssignmentSource::SelfBooked);
    UserVacation::factory()->for($volunteer)->create(['start_date' => '2023-02-16', 'end_date' => '2023-02-18']);

    $preview = app(PreviewShiftAssignmentsReleased::class)->execute();

    expect($preview->recipients)->toHaveCount(1)
        ->and($preview->on_holiday)->toBeEmpty();
});

test('a disabled volunteer\'s shifts during their holiday are listed as disabled, not on holiday', function () {
    GeneralSettings::fake(['enableUserAvailability' => true]);
    $volunteer = User::factory()->userRoleUser()->create(['name' => 'Dara Disabled', 'is_enabled' => false]);
    $volunteer->attachShiftOnDate($this->shift, '2023-02-14', $volunteer, AssignmentSource::SelfBooked);
    $volunteer->attachShiftOnDate($this->shift, '2023-02-17', $volunteer, AssignmentSource::SelfBooked);
    UserVacation::factory()->for($volunteer)->create(['start_date' => '2023-02-16', 'end_date' => '2023-02-18']);

    $preview = app(PreviewShiftAssignmentsReleased::class)->execute();

    expect($preview->on_holiday)->toBeEmpty()
        ->and($preview->disabled_volunteers)->toHaveCount(1)
        ->and($preview->disabled_volunteers[0]->name)->toBe('Dara Disabled')
        ->and($preview->disabled_volunteers[0]->assignment_count)->toBe(2);
});

test('a volunteer who turned off notification emails is listed as opted out rather than a recipient', function () {
    $volunteer = User::factory()->userRoleUser()->enabled()->notificationEmailsOff()->create(['name' => 'Owen Optout']);
    $volunteer->attachShiftOnDate($this->shift, '2023-02-14', $volunteer, AssignmentSource::SelfBooked);
    $volunteer->attachShiftOnDate($this->shift, '2023-02-16', $volunteer, AssignmentSource::SelfBooked);

    $preview = app(PreviewShiftAssignmentsReleased::class)->execute();

    expect($preview->recipients)->toBeEmpty()
        ->and($preview->opted_out)->toHaveCount(1)
        ->and($preview->opted_out[0]->name)->toBe('Owen Optout')
        ->and($preview->opted_out[0]->assignment_count)->toBe(2);
});

test('an opted out volunteer is listed as on holiday for shifts during their holiday, and as disabled when their account is disabled', function () {
    GeneralSettings::fake(['enableUserAvailability' => true]);
    $onHoliday = User::factory()->userRoleUser()->enabled()->notificationEmailsOff()->create(['name' => 'Hana Holiday']);
    $onHoliday->attachShiftOnDate($this->shift, '2023-02-14', $onHoliday, AssignmentSource::SelfBooked);
    $onHoliday->attachShiftOnDate($this->shift, '2023-02-17', $onHoliday, AssignmentSource::SelfBooked);
    UserVacation::factory()->for($onHoliday)->create(['start_date' => '2023-02-16', 'end_date' => '2023-02-18']);
    $disabled = User::factory()->userRoleUser()->notificationEmailsOff()->create(['name' => 'Dan Disabled', 'is_enabled' => false]);
    $disabled->attachShiftOnDate($this->shift, '2023-02-15', $disabled, AssignmentSource::SelfBooked);

    $preview = app(PreviewShiftAssignmentsReleased::class)->execute();

    expect(collect($preview->on_holiday)->pluck('name')->all())->toBe(['Hana Holiday'])
        ->and(collect($preview->disabled_volunteers)->pluck('name')->all())->toBe(['Dan Disabled'])
        ->and(collect($preview->opted_out)->pluck('name')->all())->toBe(['Hana Holiday'])
        ->and($preview->opted_out[0]->assignment_count)->toBe(1);
});

test('assignments on shifts that will not happen are not counted in the preview', function () {
    $volunteer = User::factory()->userRoleUser()->enabled()->create(['name' => 'Rita Runs']);
    $notOnTuesdays = Shift::factory()->everyDay9am()->for(Location::factory())->create(['day_tuesday' => false]);
    $turnedOff = Shift::factory()->everyDay9am()->for(Location::factory())->create(['is_enabled' => false]);
    $volunteer->attachShiftOnDate($this->shift, '2023-02-14', $volunteer, AssignmentSource::SelfBooked);
    $volunteer->attachShiftOnDate($notOnTuesdays, '2023-02-14', $volunteer, AssignmentSource::SelfBooked);
    $volunteer->attachShiftOnDate($turnedOff, '2023-02-15', $volunteer, AssignmentSource::SelfBooked);

    $preview = app(PreviewShiftAssignmentsReleased::class)->execute();

    expect(collect($preview->recipients)->pluck('name')->all())->toBe(['Rita Runs'])
        ->and($preview->recipients[0]->assignment_count)->toBe(1);
});

<?php

use App\Actions\PreviewShiftReminders;
use App\Data\EmailSendPreviewData;
use App\Enums\AssignmentSource;
use App\Models\Location;
use App\Models\Shift;
use App\Models\User;
use App\Models\UserVacation;
use App\Settings\GeneralSettings;
use App\Settings\ShiftReminderSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;

uses(RefreshDatabase::class);

/*
 * February 2023: reminders at 17:00, 2 days before. A send on Mon 6 covers Wed 8.
 */
beforeEach(function () {
    $this->settings = app(ShiftReminderSettings::class);
    $this->settings->enabled = true;
    $this->settings->sendAt = '17:00';
    $this->settings->daysBefore = 2;
    $this->settings->save();
    $this->shift = Shift::factory()->everyDay9am()->for(Location::factory())->create();
});

function previewReminders(): EmailSendPreviewData
{
    return app(PreviewShiftReminders::class)->execute();
}

test('before the send time, the next send is today and covers the shifts two days later', function () {
    $this->travelTo('2023-02-06 10:00:00');

    $preview = previewReminders();

    expect(Carbon::parse($preview->sends_at)->toDateTimeString())->toBe('2023-02-06 17:00:00')
        ->and($preview->period_label)->toBe('Wed 8 Feb 2023')
        ->and($preview->enabled)->toBeTrue();
});

test('once today\'s reminders are sent, the next send is tomorrow', function () {
    $this->travelTo('2023-02-06 18:00:00');
    $this->settings->lastSentOn = '2023-02-06';
    $this->settings->save();

    $preview = previewReminders();

    expect(Carbon::parse($preview->sends_at)->toDateTimeString())->toBe('2023-02-07 17:00:00')
        ->and($preview->period_label)->toBe('Thu 9 Feb 2023');
});

test('a send that is due but has not run goes out at the next scheduler run', function () {
    $this->travelTo('2023-02-06 18:00:30');

    expect(Carbon::parse(previewReminders()->sends_at)->toDateTimeString())->toBe('2023-02-06 18:01:00');
});

test('while reminders are off, the preview shows the next send time if they were on', function () {
    $this->settings->enabled = false;
    $this->settings->save();
    $this->travelTo('2023-02-06 18:00:00');

    $preview = previewReminders();

    expect(Carbon::parse($preview->sends_at)->toDateTimeString())->toBe('2023-02-07 17:00:00')
        ->and($preview->enabled)->toBeFalse();
});

test('lists who will and won\'t be reminded, and why', function () {
    GeneralSettings::fake(['enableUserAvailability' => true]);
    $this->travelTo('2023-02-06 10:00:00');
    $volunteers = [
        'recipient' => User::factory()->enabled()->create(['name' => 'Rita Recipient']),
        'disabled' => User::factory()->create(['name' => 'Dan Disabled', 'is_enabled' => false]),
        'holiday' => User::factory()->enabled()->create(['name' => 'Hana Holiday']),
        'opted out' => User::factory()->enabled()->notificationEmailsOff()->create(['name' => 'Owen Optout']),
        'other day' => User::factory()->enabled()->create(['name' => 'Olly Otherday']),
    ];
    foreach ($volunteers as $key => $volunteer) {
        $volunteer->attachShiftOnDate($this->shift, $key === 'other day' ? '2023-02-09' : '2023-02-08', $volunteer, AssignmentSource::SelfBooked);
    }
    UserVacation::factory()->for($volunteers['holiday'])->create(['start_date' => '2023-02-08', 'end_date' => '2023-02-08']);

    $preview = previewReminders();
    $names = fn (array $list) => collect($list)->pluck('name')->all();

    expect($names($preview->recipients))->toBe(['Rita Recipient'])
        ->and($names($preview->disabled_volunteers))->toBe(['Dan Disabled'])
        ->and($names($preview->on_holiday))->toBe(['Hana Holiday'])
        ->and($names($preview->opted_out))->toBe(['Owen Optout'])
        ->and($preview->already_emailed)->toBeEmpty();
});

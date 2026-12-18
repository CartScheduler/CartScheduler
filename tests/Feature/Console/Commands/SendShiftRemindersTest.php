<?php

use App\Actions\SendShiftReminders;
use App\Enums\AssignmentSource;
use App\Enums\NotificationStatus;
use App\Enums\NotificationType;
use App\Mail\ShiftReminder;
use App\Models\Location;
use App\Models\NotificationLog;
use App\Models\Shift;
use App\Models\User;
use App\Models\UserVacation;
use App\Notifications\ShiftReminderNotification;
use App\Settings\GeneralSettings;
use App\Settings\ShiftReminderSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Queue\Events\JobQueueing;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;

uses(RefreshDatabase::class);

/*
 * February 2023
 * Mo Tu We Th Fr Sa Su
 *        1  2  3  4  5
 *  6  7  8  9 10 11 12   <- reminders sent Mon 6 at 17:00 cover Wed 8
 */
beforeEach(function () {
    useShiftReminderSettings(enabled: true, sendAt: '17:00', daysBefore: 2);
    $this->shift = Shift::factory()->everyDay9am()->for(Location::factory()->state(['name' => 'Town Square']))->create();
});

function useShiftReminderSettings(bool $enabled, string $sendAt = '17:00', int $daysBefore = 2): void
{
    $settings = app(ShiftReminderSettings::class);
    $settings->enabled = $enabled;
    $settings->sendAt = $sendAt;
    $settings->daysBefore = $daysBefore;
    $settings->save();
}

function assignVolunteer(User $volunteer, Shift $shift, string $date): void
{
    $volunteer->attachShiftOnDate($shift, $date, $volunteer, AssignmentSource::SelfBooked);
}

/**
 * @return Collection<int, ShiftReminder>
 */
function reminderMails(): Collection
{
    return collect(Notification::sentNotifications())
        ->flatten(1)
        ->flatMap(fn (array $notificationsByClass) => $notificationsByClass[ShiftReminderNotification::class] ?? [])
        ->map(fn (array $sent) => $sent['notification']->toMail($sent['notifiable']))
        ->values();
}

test('nothing is sent before the send time', function () {
    Notification::fake();
    assignVolunteer(User::factory()->enabled()->create(), $this->shift, '2023-02-08');
    $this->travelTo('2023-02-06 16:59:00');

    expect(app(SendShiftReminders::class)->execute())->toBe(['users_notified' => 0, 'assignments_notified' => 0]);
    Notification::assertNothingSent();
});

test('at the send time, each volunteer gets one email about their shifts on the shift date', function () {
    Notification::fake();
    $volunteer = User::factory()->enabled()->create();
    $otherShift = Shift::factory()->everyDay9am()->for(Location::factory())->create(['start_time' => '13:00:00', 'end_time' => '15:00:00']);
    assignVolunteer($volunteer, $this->shift, '2023-02-08');
    assignVolunteer($volunteer, $otherShift, '2023-02-08');
    assignVolunteer($volunteer, $this->shift, '2023-02-09');
    $this->travelTo('2023-02-06 17:00:00');

    expect(app(SendShiftReminders::class)->execute())->toBe(['users_notified' => 1, 'assignments_notified' => 2]);

    $mail = reminderMails()->sole();
    expect($mail->reminder['date'])->toBe('Wednesday, 8 February 2023')
        ->and($mail->shifts)->toHaveCount(2)
        ->and($mail->shifts->pluck('date')->unique()->all())->toBe(['Wednesday, 8 February 2023']);
});

test('the days before setting picks the shift date', function () {
    Notification::fake();
    useShiftReminderSettings(enabled: true, sendAt: '17:00', daysBefore: 1);
    $volunteer = User::factory()->enabled()->create();
    assignVolunteer($volunteer, $this->shift, '2023-02-07');
    assignVolunteer($volunteer, $this->shift, '2023-02-08');
    $this->travelTo('2023-02-06 17:00:00');

    app(SendShiftReminders::class)->execute();

    expect(reminderMails()->sole()->reminder['date'])->toBe('Tuesday, 7 February 2023');
});

test('reminders go out once a day however often the scheduler checks', function () {
    Notification::fake();
    $volunteer = User::factory()->enabled()->create();
    assignVolunteer($volunteer, $this->shift, '2023-02-08');
    $this->travelTo('2023-02-06 17:00:00');
    app(SendShiftReminders::class)->execute();

    $late = User::factory()->enabled()->create();
    assignVolunteer($late, $this->shift, '2023-02-08');
    $this->travelTo('2023-02-06 17:01:00');

    expect(app(SendShiftReminders::class)->execute())->toBe(['users_notified' => 0, 'assignments_notified' => 0]);
    Notification::assertNotSentTo($late, ShiftReminderNotification::class);
});

test('a send missed at its time goes out later the same day, and is dropped after midnight', function () {
    Notification::fake();
    $volunteer = User::factory()->enabled()->create();
    assignVolunteer($volunteer, $this->shift, '2023-02-08');
    assignVolunteer($volunteer, $this->shift, '2023-02-09');

    $this->travelTo('2023-02-06 21:30:00');
    app(SendShiftReminders::class)->execute();

    expect(reminderMails()->sole()->reminder['date'])->toBe('Wednesday, 8 February 2023');

    // Monday's send happened; Tuesday's send was missed entirely, so Wednesday's shifts get no reminder.
    $this->travelTo('2023-02-08 00:30:00');
    expect(app(SendShiftReminders::class)->execute())->toBe(['users_notified' => 0, 'assignments_notified' => 0]);

    $this->travelTo('2023-02-08 17:00:00');
    expect(app(SendShiftReminders::class)->execute())->toBe(['users_notified' => 0, 'assignments_notified' => 0]);
});

test('nothing is sent while reminders are turned off', function () {
    Notification::fake();
    useShiftReminderSettings(enabled: false);
    assignVolunteer(User::factory()->enabled()->create(), $this->shift, '2023-02-08');
    $this->travelTo('2023-02-06 17:00:00');

    expect(app(SendShiftReminders::class)->execute())->toBe(['users_notified' => 0, 'assignments_notified' => 0]);
    $this->artisan('cart-scheduler:send-shift-reminders')
        ->expectsOutputToContain('Shift reminders are turned off')
        ->assertSuccessful();
    Notification::assertNothingSent();
});

test('each assignment gets one reminder even when the settings change', function () {
    $volunteer = User::factory()->enabled()->create();
    assignVolunteer($volunteer, $this->shift, '2023-02-08');
    $this->travelTo('2023-02-06 17:00:00');

    expect(app(SendShiftReminders::class)->execute())->toBe(['users_notified' => 1, 'assignments_notified' => 1]);

    useShiftReminderSettings(enabled: true, sendAt: '17:00', daysBefore: 1);
    $this->travelTo('2023-02-07 17:00:00');

    expect(app(SendShiftReminders::class)->execute())->toBe(['users_notified' => 0, 'assignments_notified' => 0])
        ->and(NotificationLog::query()->where('type', NotificationType::ShiftReminder->value)->sole()->status)
        ->toBe(NotificationStatus::Sent);
});

test('the email lists the other volunteers and ends with a link to the notification email setting', function () {
    $volunteer = User::factory()->enabled()->create();
    $teammate = User::factory()->enabled()->create(['name' => 'Tess Teammate', 'mobile_phone' => '0400 111 222']);
    assignVolunteer($volunteer, $this->shift, '2023-02-08');
    assignVolunteer($teammate, $this->shift, '2023-02-08');
    $this->travelTo('2023-02-06 17:00:00');

    app(SendShiftReminders::class)->execute();

    $email = app('mailer')->getSymfonyTransport()->messages()
        ->map(fn ($sent) => $sent->getOriginalMessage())
        ->first(fn ($message) => $message->getTo()[0]->getAddress() === $volunteer->email);

    expect($email->getSubject())->toContain('Shift Reminder: Wednesday, 8 February 2023')
        ->and($email->getHtmlBody())
        ->toContain('Town Square')
        ->toContain('Tess Teammate')
        ->toContain('0400 111 222')
        ->toContain('Change your email settings');
});

test('disabled volunteers are not reminded', function () {
    Notification::fake();
    $disabled = User::factory()->create(['is_enabled' => false]);
    assignVolunteer($disabled, $this->shift, '2023-02-08');
    $this->travelTo('2023-02-06 17:00:00');

    expect(app(SendShiftReminders::class)->execute())->toBe(['users_notified' => 0, 'assignments_notified' => 0]);
});

test('shifts during the volunteer\'s own holiday are left out while volunteer availability is on', function (bool $availabilityOn, int $expected) {
    Notification::fake();
    GeneralSettings::fake(['enableUserAvailability' => $availabilityOn]);
    $volunteer = User::factory()->enabled()->create();
    assignVolunteer($volunteer, $this->shift, '2023-02-08');
    UserVacation::factory()->for($volunteer)->create(['start_date' => '2023-02-07', 'end_date' => '2023-02-09']);
    $this->travelTo('2023-02-06 17:00:00');

    expect(app(SendShiftReminders::class)->execute()['assignments_notified'])->toBe($expected);
})->with([
    'availability on' => [true, 0],
    'availability off' => [false, 1],
]);

test('volunteers who turned off notification emails are skipped and logged as skipped', function () {
    Notification::fake();
    $optedOut = User::factory()->enabled()->notificationEmailsOff()->create();
    assignVolunteer($optedOut, $this->shift, '2023-02-08');
    $this->travelTo('2023-02-06 17:00:00');

    expect(app(SendShiftReminders::class)->execute())->toBe(['users_notified' => 0, 'assignments_notified' => 0]);
    Notification::assertNotSentTo($optedOut, ShiftReminderNotification::class);

    $log = NotificationLog::query()->whereMorphedTo('notifiable', $optedOut)->sole();
    expect($log->type)->toBe(NotificationType::ShiftReminder->value)
        ->and($log->status)->toBe(NotificationStatus::Skipped)
        ->and($log->error)->toBe('They have turned off notification emails.')
        ->and($log->shiftUsers)->toHaveCount(1);
});

test('the command sends when due and reports how many were queued', function () {
    Notification::fake();
    assignVolunteer(User::factory()->enabled()->create(), $this->shift, '2023-02-08');
    $this->travelTo('2023-02-06 17:00:00');

    $this->artisan('cart-scheduler:send-shift-reminders')
        ->expectsOutput('Queued shift reminders for 1 volunteer(s) covering 1 assignment(s).')
        ->assertSuccessful();
    $this->artisan('cart-scheduler:send-shift-reminders')
        ->expectsOutput('No shift reminders to send.')
        ->assertSuccessful();
});

test('the force flag sends before the send time', function () {
    Notification::fake();
    assignVolunteer(User::factory()->enabled()->create(), $this->shift, '2023-02-08');
    $this->travelTo('2023-02-06 09:00:00');

    $this->artisan('cart-scheduler:send-shift-reminders', ['--force' => true])->assertSuccessful();

    expect(reminderMails())->toHaveCount(1);
});

test('raising days before also covers the dates the earlier setting had not reached yet', function () {
    Notification::fake();
    $volunteer = User::factory()->enabled()->create();
    foreach (['2023-02-08', '2023-02-09', '2023-02-10', '2023-02-11'] as $date) {
        assignVolunteer($volunteer, $this->shift, $date);
    }

    $this->travelTo('2023-02-06 17:00:00');
    app(SendShiftReminders::class)->execute();

    useShiftReminderSettings(enabled: true, sendAt: '17:00', daysBefore: 4);
    $this->travelTo('2023-02-07 17:00:00');

    expect(app(SendShiftReminders::class)->execute())->toBe(['users_notified' => 1, 'assignments_notified' => 3])
        ->and(reminderMails()->pluck('reminder.date')->all())->toBe([
            'Wednesday, 8 February 2023',
            'Thursday, 9 February 2023',
            'Friday, 10 February 2023',
            'Saturday, 11 February 2023',
        ]);
});

test('after a day with no send, raising days before does not reach back over the missed dates', function () {
    Notification::fake();
    $volunteer = User::factory()->enabled()->create();
    assignVolunteer($volunteer, $this->shift, '2023-02-09');
    assignVolunteer($volunteer, $this->shift, '2023-02-11');

    $this->travelTo('2023-02-06 17:00:00');
    app(SendShiftReminders::class)->execute();

    useShiftReminderSettings(enabled: true, sendAt: '17:00', daysBefore: 3);
    $this->travelTo('2023-02-08 17:00:00');

    expect(app(SendShiftReminders::class)->execute())->toBe(['users_notified' => 1, 'assignments_notified' => 1])
        ->and(reminderMails()->sole()->reminder['date'])->toBe('Saturday, 11 February 2023');
});

test('shifts that are turned off, or at a location that is turned off, are not reminded', function () {
    Notification::fake();
    $volunteer = User::factory()->enabled()->create();
    $disabledShift = Shift::factory()->everyDay9am()->for(Location::factory())->create(['is_enabled' => false]);
    $shiftAtDisabledLocation = Shift::factory()->everyDay9am()->for(Location::factory()->state(['is_enabled' => false]))->create();
    assignVolunteer($volunteer, $disabledShift, '2023-02-08');
    assignVolunteer($volunteer, $shiftAtDisabledLocation, '2023-02-08');
    $this->travelTo('2023-02-06 17:00:00');

    expect(app(SendShiftReminders::class)->execute())->toBe(['users_notified' => 0, 'assignments_notified' => 0]);
});

test('a forced send does not stand in for the scheduled one, which still reminds anyone assigned since', function () {
    $early = User::factory()->enabled()->create();
    $late = User::factory()->enabled()->create();
    assignVolunteer($early, $this->shift, '2023-02-08');

    $this->travelTo('2023-02-06 09:00:00');
    expect(app(SendShiftReminders::class)->execute(force: true))->toBe(['users_notified' => 1, 'assignments_notified' => 1]);

    assignVolunteer($late, $this->shift, '2023-02-08');
    $this->travelTo('2023-02-06 17:00:00');

    expect(app(SendShiftReminders::class)->execute())->toBe(['users_notified' => 1, 'assignments_notified' => 1]);

    $sentTo = app('mailer')->getSymfonyTransport()->messages()
        ->map(fn ($sent) => $sent->getOriginalMessage()->getTo()[0]->getAddress());
    expect($sentTo->all())->toBe([$early->email, $late->email])
        ->and(app(ShiftReminderSettings::class)->refresh()->lastSentOn)->toBe('2023-02-06');
});

test('an opted out volunteer is skipped once, however many times the send runs', function () {
    Notification::fake();
    $optedOut = User::factory()->enabled()->notificationEmailsOff()->create();
    assignVolunteer($optedOut, $this->shift, '2023-02-08');

    $this->travelTo('2023-02-06 09:00:00');
    app(SendShiftReminders::class)->execute(force: true);
    $this->travelTo('2023-02-06 17:00:00');
    app(SendShiftReminders::class)->execute();

    $optedOut->update(['receives_notification_emails' => true]);
    app(SendShiftReminders::class)->execute(force: true);

    Notification::assertNotSentTo($optedOut, ShiftReminderNotification::class);
    expect(NotificationLog::query()->whereMorphedTo('notifiable', $optedOut)->count())->toBe(1);
});

test('when the queue is off, one volunteer\'s failed email does not stop the others, and the day still counts as sent', function () {
    $failing = User::factory()->enabled()->create(['email' => 'fails@example.com']);
    $other = User::factory()->enabled()->create();
    assignVolunteer($failing, $this->shift, '2023-02-08');
    assignVolunteer($other, $this->shift, '2023-02-08');
    Event::listen(MessageSending::class, function (MessageSending $event) {
        if ($event->message->getTo()[0]->getAddress() === 'fails@example.com') {
            throw new RuntimeException('The mail server refused the message.');
        }
    });
    $this->travelTo('2023-02-06 17:00:00');

    expect(app(SendShiftReminders::class)->execute())->toBe(['users_notified' => 1, 'assignments_notified' => 1]);

    $sentTo = app('mailer')->getSymfonyTransport()->messages()
        ->map(fn ($sent) => $sent->getOriginalMessage()->getTo()[0]->getAddress());
    expect($sentTo->all())->toBe([$other->email])
        ->and(app(ShiftReminderSettings::class)->refresh()->lastSentOn)->toBe('2023-02-06')
        ->and(NotificationLog::query()->whereMorphedTo('notifiable', $failing)->sole()->status)->toBe(NotificationStatus::Failed);
});

test('recording the send keeps reminder settings an admin saved while it ran', function () {
    Notification::fake();
    assignVolunteer(User::factory()->enabled()->create(), $this->shift, '2023-02-08');
    $this->travelTo('2023-02-06 17:00:00');
    $send = app(SendShiftReminders::class);
    app(ShiftReminderSettings::class)->refresh();

    DB::table('settings')->where('group', 'shift_reminders')->where('name', 'sendAt')
        ->update(['payload' => json_encode('19:15')]);
    DB::table('settings')->where('group', 'shift_reminders')->where('name', 'daysBefore')
        ->update(['payload' => json_encode(5)]);

    $send->execute();

    $settings = app(ShiftReminderSettings::class)->refresh();
    expect($settings->sendAt)->toBe('19:15')
        ->and($settings->daysBefore)->toBe(5)
        ->and($settings->lastSentOn)->toBe('2023-02-06')
        ->and($settings->coveredThrough)->toBe('2023-02-08');
});

test('Markdown in a volunteer\'s name is shown as typed in the reminder, never as a link or image', function () {
    $volunteer = User::factory()->enabled()->create(['name' => 'Bob [click](http://evil.test) ![x](http://evil.test/x.png)']);
    assignVolunteer($volunteer, $this->shift, '2023-02-08');
    $this->travelTo('2023-02-06 17:00:00');

    app(SendShiftReminders::class)->execute();

    $html = app('mailer')->getSymfonyTransport()->messages()->sole()->getOriginalMessage()->getHtmlBody();
    expect($html)->toContain('Dear Bob [click](http://evil.test) ![x](http://evil.test/x.png),')
        ->not->toContain('href="http://evil.test')
        ->not->toContain('<img');
});

test('shifts that no longer run on the assignment date are not reminded', function () {
    Notification::fake();
    $volunteer = User::factory()->enabled()->create();
    $endedShift = Shift::factory()->everyDay9am()->for(Location::factory())->create(['available_to' => '2023-02-07 23:59:59']);
    $notOnWednesdays = Shift::factory()->everyDay9am()->for(Location::factory())->create(['day_wednesday' => false]);
    assignVolunteer($volunteer, $endedShift, '2023-02-08');
    assignVolunteer($volunteer, $notOnWednesdays, '2023-02-08');
    assignVolunteer($volunteer, $this->shift, '2023-02-08');
    $this->travelTo('2023-02-06 17:00:00');

    expect(app(SendShiftReminders::class)->execute())->toBe(['users_notified' => 1, 'assignments_notified' => 1]);
});

test('after days before is lowered then raised, the gap starts from what the recent sends covered', function () {
    Notification::fake();
    $volunteer = User::factory()->enabled()->create();

    useShiftReminderSettings(enabled: true, sendAt: '17:00', daysBefore: 7);
    $this->travelTo('2023-02-06 17:00:00');
    app(SendShiftReminders::class)->execute();

    useShiftReminderSettings(enabled: true, sendAt: '17:00', daysBefore: 2);
    $this->travelTo('2023-02-07 17:00:00');
    app(SendShiftReminders::class)->execute();
    assignVolunteer($volunteer, $this->shift, '2023-02-11');
    $this->travelTo('2023-02-08 17:00:00');
    app(SendShiftReminders::class)->execute();

    useShiftReminderSettings(enabled: true, sendAt: '17:00', daysBefore: 5);
    $this->travelTo('2023-02-09 17:00:00');

    expect(app(SendShiftReminders::class)->execute())->toBe(['users_notified' => 1, 'assignments_notified' => 1])
        ->and(reminderMails()->sole()->reminder['date'])->toBe('Saturday, 11 February 2023');
});

test('a reminder that never reached the queue leaves the day open, so the next run sends it', function () {
    config(['queue.default' => 'database']);
    $unlucky = User::factory()->enabled()->create(['email' => 'unlucky@example.com']);
    $other = User::factory()->enabled()->create();
    assignVolunteer($unlucky, $this->shift, '2023-02-08');
    assignVolunteer($other, $this->shift, '2023-02-08');
    $queueIsDown = true;
    Event::listen(JobQueueing::class, function (JobQueueing $event) use (&$queueIsDown) {
        if ($queueIsDown && $event->job->notifiables->first()->email === 'unlucky@example.com') {
            throw new RuntimeException('The queue could not be reached.');
        }
    });
    $this->travelTo('2023-02-06 17:00:00');

    expect(app(SendShiftReminders::class)->execute())->toBe(['users_notified' => 1, 'assignments_notified' => 1])
        ->and(app(ShiftReminderSettings::class)->refresh()->lastSentOn)->toBeNull();

    $queueIsDown = false;
    $this->travelTo('2023-02-06 17:01:00');

    expect(app(SendShiftReminders::class)->execute())->toBe(['users_notified' => 1, 'assignments_notified' => 1])
        ->and(app(ShiftReminderSettings::class)->refresh()->lastSentOn)->toBe('2023-02-06')
        ->and(DB::table('jobs')->count())->toBe(2)
        ->and(NotificationLog::query()->whereMorphedTo('notifiable', $unlucky)->sole()->status)->toBe(NotificationStatus::Queued);
});

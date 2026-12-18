<?php

use App\Enums\AssignmentSource;
use App\Enums\NotificationType;
use App\Models\Location;
use App\Models\NotificationLog;
use App\Models\Shift;
use App\Models\ShiftUser;
use App\Models\User;
use App\Notifications\ShiftAssignmentsReleasedNotification;
use App\Notifications\ShiftReminderNotification;
use App\Notifications\UserAccountCreatedNotification;
use App\Settings\GeneralSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    $this->admin = User::factory()->enabled()->adminRoleUser()->create();
    $settings = app(GeneralSettings::class);
    $settings->allowedSettingsUsers = [$this->admin->getKey()];
    $settings->save();
});

/**
 * A failed shift email for a volunteer with one assignment on the given date.
 *
 * @return array{0: User, 1: ShiftUser, 2: NotificationLog}
 */
function failedShiftEmailFor(string $shiftDate): array
{
    $user = User::factory()->userRoleUser()->enabled()->create();
    $shift = Shift::factory()->everyDay9am()->for(Location::factory())->create();
    $user->attachShiftOnDate($shift, $shiftDate, $user, AssignmentSource::SelfBooked);
    $assignment = ShiftUser::query()->where('user_id', $user->id)->firstOrFail();

    $log = NotificationLog::factory()->forUser($user)->ofType(NotificationType::ShiftAssignmentsReleased)->failed()->create();
    $log->shiftUsers()->attach($assignment);

    return [$user, $assignment, $log];
}

test('a failed welcome email can be sent again', function () {
    Notification::fake();
    $user = User::factory()->enabled()->create(['password' => null]);
    $log = NotificationLog::factory()->forUser($user)->failed()->create();

    $this->actingAs($this->admin)
        ->from('/admin/notifications')
        ->post("/admin/notifications/{$log->id}/resend")
        ->assertRedirect('/admin/notifications')
        ->assertSessionHas('flash.bannerStyle', 'success');

    Notification::assertSentTo($user, UserAccountCreatedNotification::class);
});

test('a failed welcome email is sent again even when notification emails are turned off', function () {
    Notification::fake();
    $user = User::factory()->enabled()->notificationEmailsOff()->create(['password' => null]);
    $log = NotificationLog::factory()->forUser($user)->failed()->create();

    $this->actingAs($this->admin)
        ->post("/admin/notifications/{$log->id}/resend")
        ->assertSessionHas('flash.bannerStyle', 'success');

    Notification::assertSentTo($user, UserAccountCreatedNotification::class);
});

test('a failed shift email is sent again for its upcoming assignments', function () {
    Notification::fake();
    [$user, $assignment, $log] = failedShiftEmailFor(now()->addDays(3)->toDateString());

    $this->actingAs($this->admin)
        ->post("/admin/notifications/{$log->id}/resend")
        ->assertSessionHas('flash.bannerStyle', 'success');

    Notification::assertSentTo($user, ShiftAssignmentsReleasedNotification::class,
        fn (ShiftAssignmentsReleasedNotification $notification) => $notification->shiftUserIds === [$assignment->id]
            && $notification->period['start'] === now()->addDays(3)->format('j F Y'));
});

test('a failed shift reminder is sent again for its upcoming assignments', function () {
    Notification::fake();
    [$user, $assignment, $log] = failedShiftEmailFor(now()->addDays(2)->toDateString());
    $log->update(['type' => NotificationType::ShiftReminder->value]);

    $this->actingAs($this->admin)
        ->post("/admin/notifications/{$log->id}/resend")
        ->assertSessionHas('flash.bannerStyle', 'success');

    Notification::assertSentTo($user, ShiftReminderNotification::class, fn (ShiftReminderNotification $notification) => $notification->shiftUserIds === [$assignment->id]
        && $notification->reminder['date'] === now()->addDays(2)->format('l, j F Y'));
});

test('a failed shift reminder for a volunteer who turned off notification emails is not sent again', function () {
    Notification::fake();
    [$user, , $log] = failedShiftEmailFor(now()->addDays(2)->toDateString());
    $log->update(['type' => NotificationType::ShiftReminder->value]);
    $user->update(['receives_notification_emails' => false, 'name' => 'Otto Optout']);

    $this->actingAs($this->admin)
        ->post("/admin/notifications/{$log->id}/resend")
        ->assertSessionHas('flash.bannerStyle', 'danger')
        ->assertSessionHas('flash.banner', fn (string $banner) => str_contains($banner, 'Otto Optout has turned off notification emails'));

    Notification::assertNothingSent();
});

test('emails that cannot be rebuilt are not sent again, with the reason why', function (NotificationLog $log, string $reason) {
    Notification::fake();

    $this->actingAs($this->admin)
        ->post("/admin/notifications/{$log->id}/resend")
        ->assertSessionHas('flash.bannerStyle', 'danger')
        ->assertSessionHas('flash.banner', fn (string $banner) => str_contains($banner, $reason));

    Notification::assertNothingSent();

    $this->actingAs($this->admin)
        ->get('/admin/notifications')
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('logs.data', fn ($logs) => collect($logs)->contains(fn ($row) => $row['id'] === $log->id
                && $row['can_resend'] === false
                && ($log->status->value === 'sent'
                    ? $row['cannot_resend_reason'] === null
                    : str_contains((string) $row['cannot_resend_reason'], $reason)))));
})->with([
    'already sent' => [
        fn () => NotificationLog::factory()->forUser(User::factory()->enabled()->create(['password' => null]))->create(),
        "doesn't need sending again",
    ],
    'welcome email for someone who has logged in' => [
        fn () => NotificationLog::factory()->forUser(User::factory()->enabled()->create(['name' => 'Lou Login']))->failed()->create(),
        'Lou Login already has a password',
    ],
    'password reset' => [
        fn () => NotificationLog::factory()->forUser(User::factory()->enabled()->create(['name' => 'Pat Reset']))
            ->ofType(NotificationType::PasswordReset)->failed()->create(),
        "Use \"Send Password Reset Email\" on Pat Reset's user page",
    ],
    'email verification' => [
        fn () => NotificationLog::factory()->forUser(User::factory()->enabled()->create())->ofType(NotificationType::VerifyEmail)->failed()->create(),
        'Verification links expire',
    ],
    'team invitation' => [
        fn () => NotificationLog::factory()->forUser(User::factory()->enabled()->create())->ofType(NotificationType::TeamInvitation)->failed()->create(),
        'send a new invitation instead',
    ],
    'shift email for past shifts' => [
        fn () => failedShiftEmailFor(now()->subDays(2)->toDateString())[2],
        'already happened or have been removed',
    ],
    'shift email for a disabled account' => [
        function () {
            $log = failedShiftEmailFor(now()->addDays(2)->toDateString())[2];
            $log->notifiable->update(['is_enabled' => false, 'name' => 'Dee Disabled']);

            return $log;
        },
        "Dee Disabled's account is disabled",
    ],
    'shift email for a volunteer who turned off notification emails' => [
        function () {
            $log = failedShiftEmailFor(now()->addDays(2)->toDateString())[2];
            $log->notifiable->update(['receives_notification_emails' => false, 'name' => 'Otto Optout']);

            return $log;
        },
        'Otto Optout has turned off notification emails',
    ],
    'deleted account' => [
        fn () => NotificationLog::factory()->failed()->create(['notifiable_type' => (new User)->getMorphClass(), 'notifiable_id' => 999999]),
        'has been deleted',
    ],
    'no account' => [
        fn () => NotificationLog::factory()->failed()->create(),
        "wasn't linked to anyone's account",
    ],
]);

test('a failed email that was later sent successfully is not sent again', function () {
    Notification::fake();
    $user = User::factory()->enabled()->create(['password' => null]);
    $log = NotificationLog::factory()->forUser($user)->failed()->create();
    NotificationLog::factory()->forUser($user)->create(['sent_at' => now()->addMinute()]);

    $this->actingAs($this->admin)
        ->post("/admin/notifications/{$log->id}/resend")
        ->assertSessionHas('flash.bannerStyle', 'danger');

    Notification::assertNothingSent();
});

test('the log shows later attempts and whether a failed email can be sent again', function () {
    $user = User::factory()->enabled()->create(['password' => null]);
    $first = NotificationLog::factory()->forUser($user)->failed()->create(['attempts' => 5]);
    NotificationLog::factory()->forUser($user)->failed()->create();
    $resendable = NotificationLog::query()->latest('id')->first();

    $other = User::factory()->enabled()->create(['password' => null]);
    $sentLater = NotificationLog::factory()->forUser($other)->failed()->create();
    NotificationLog::factory()->forUser($other)->create();

    $this->actingAs($this->admin)
        ->get('/admin/notifications?status=failed')
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('logs.data', function ($logs) use ($first, $resendable, $sentLater) {
                $logs = collect($logs)->keyBy('id');

                return $logs[$first->id]['later_attempts'] === 1
                    && $logs[$first->id]['later_sent_at'] === null
                    && $logs[$first->id]['can_resend'] === true
                    && $logs[$resendable->id]['later_attempts'] === 0
                    && $logs[$resendable->id]['can_resend'] === true
                    && $logs[$sentLater->id]['later_sent_at'] !== null
                    && $logs[$sentLater->id]['can_resend'] === false;
            }));
});

test('shift emails only count later attempts about the same assignments', function () {
    [$user, , $log] = failedShiftEmailFor(now()->addDays(3)->toDateString());
    NotificationLog::factory()->forUser($user)->ofType(NotificationType::ShiftAssignmentsReleased)->create();

    $this->actingAs($this->admin)
        ->get('/admin/notifications?status=failed')
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('logs.data.0.id', $log->id)
            ->where('logs.data.0.later_attempts', 0)
            ->where('logs.data.0.can_resend', true));
});

test('a resend that fails straight away is reported in plain english', function () {
    $user = User::factory()->enabled()->create(['password' => null]);
    $log = NotificationLog::factory()->forUser($user)->failed()->create();
    config(['queue.default' => 'sync', 'mail.default' => 'smtp', 'mail.mailers.smtp.host' => 'unreachable.invalid', 'mail.mailers.smtp.port' => 2525]);

    $this->actingAs($this->admin)
        ->post("/admin/notifications/{$log->id}/resend")
        ->assertSessionHas('flash.bannerStyle', 'danger')
        ->assertSessionHas('flash.banner', fn (string $banner) => str_starts_with($banner, 'Sending failed again.'));
});

test('admins not on the settings list cannot resend', function () {
    $log = NotificationLog::factory()->failed()->create();
    $otherAdmin = User::factory()->enabled()->adminRoleUser()->create();

    $this->actingAs($otherAdmin)->post("/admin/notifications/{$log->id}/resend")->assertNotFound();
});

test('failures later sent successfully are left out of the failed count and split by the resolution filter', function () {
    $resolvedUser = User::factory()->enabled()->create();
    $resolved = NotificationLog::factory()->forUser($resolvedUser)->failed()->create();
    NotificationLog::factory()->forUser($resolvedUser)->create();

    $failedAgainUser = User::factory()->enabled()->create();
    $failedAgain = NotificationLog::factory()->forUser($failedAgainUser)->failed()->create();
    NotificationLog::factory()->forUser($failedAgainUser)->failed()->create();
    $latestFailure = NotificationLog::query()->latest('id')->first();

    $otherTypeUser = User::factory()->enabled()->create();
    $otherType = NotificationLog::factory()->forUser($otherTypeUser)->failed()->create();
    NotificationLog::factory()->forUser($otherTypeUser)->ofType(NotificationType::PasswordReset)->create();

    $orphan = NotificationLog::factory()->failed()->create();

    $this->actingAs($this->admin)
        ->get('/admin/notifications?status=failed&resolution=unresolved')
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('stats.failed_last_7_days', 4)
            ->where('filters.resolution', 'unresolved')
            ->where('logs.data', fn ($logs) => collect($logs)->pluck('id')->sort()->values()->all()
                === collect([$failedAgain->id, $latestFailure->id, $otherType->id, $orphan->id])->sort()->values()->all()));

    $this->actingAs($this->admin)
        ->get('/admin/notifications?status=failed&resolution=resolved')
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('filters.resolution', 'resolved')
            ->has('logs.data', 1)
            ->where('logs.data.0.id', $resolved->id));

    $this->actingAs($this->admin)
        ->get('/admin/notifications?status=failed')
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->has('logs.data', 5)
            ->where('logs.data', fn ($logs) => collect($logs)->pluck('id')->contains($resolved->id)));
});

test('a shift email only counts as resolved by a later email about the same assignments', function () {
    [$user, $assignment, $log] = failedShiftEmailFor(now()->addDays(3)->toDateString());
    NotificationLog::factory()->forUser($user)->ofType(NotificationType::ShiftAssignmentsReleased)->create();

    expect(NotificationLog::query()->failedOrStalled()->unresolved()->pluck('id')->all())->toBe([$log->id]);

    $resend = NotificationLog::factory()->forUser($user)->ofType(NotificationType::ShiftAssignmentsReleased)->create();
    $resend->shiftUsers()->attach($assignment);

    expect(NotificationLog::query()->failedOrStalled()->unresolved()->exists())->toBeFalse()
        ->and(NotificationLog::query()->failedOrStalled()->resolved()->pluck('id')->all())->toBe([$log->id]);
});

test('an unknown resolution filter is rejected', function () {
    $this->actingAs($this->admin)
        ->get('/admin/notifications?status=failed&resolution=maybe')
        ->assertSessionHasErrors('resolution');
});

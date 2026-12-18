<?php

use App\Mail\UserAccountCreated;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
});

test('a new volunteer receives notification emails by default', function () {
    $user = User::factory()->create();

    expect($user->receives_notification_emails)->toBeTrue()
        ->and($user->fresh()->receives_notification_emails)->toBeTrue()
        ->and((new User)->receives_notification_emails)->toBeTrue();
});

test('the profile page shows whether the volunteer receives notification emails', function (bool $receives) {
    $user = User::factory()->enabled()->create(['receives_notification_emails' => $receives]);

    $this->actingAs($user)
        ->get(route('profile.show'))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Profile/Show')
            ->where('receivesNotificationEmails', $receives));
})->with([true, false]);

test('a volunteer can turn notification emails off and back on', function () {
    $user = User::factory()->enabled()->create();

    $this->actingAs($user)
        ->from(route('profile.show'))
        ->put(route('update.user.notification-emails'), ['receives_notification_emails' => false])
        ->assertRedirect(route('profile.show'));

    expect($user->fresh()->receives_notification_emails)->toBeFalse();

    $this->actingAs($user)
        ->put(route('update.user.notification-emails'), ['receives_notification_emails' => true]);

    expect($user->fresh()->receives_notification_emails)->toBeTrue();
});

test('the notification emails setting must be given as true or false', function (array $data) {
    $user = User::factory()->enabled()->create();

    $this->actingAs($user)
        ->putJson(route('update.user.notification-emails'), $data)
        ->assertUnprocessable()
        ->assertJsonValidationErrors('receives_notification_emails');

    expect($user->fresh()->receives_notification_emails)->toBeTrue();
})->with([
    'missing' => [[]],
    'not a boolean' => [['receives_notification_emails' => 'sometimes']],
]);

test('a guest cannot change the notification emails setting', function () {
    $this->put(route('update.user.notification-emails'), ['receives_notification_emails' => false])
        ->assertRedirect(route('login'));
});

test('a volunteer changes only their own setting', function () {
    $user = User::factory()->enabled()->create();
    $other = User::factory()->enabled()->create();

    $this->actingAs($user)
        ->put(route('update.user.notification-emails'), ['receives_notification_emails' => false, 'user_id' => $other->id]);

    expect($user->fresh()->receives_notification_emails)->toBeFalse()
        ->and($other->fresh()->receives_notification_emails)->toBeTrue();
});

test('an admin sees and can change a volunteer\'s notification emails setting', function () {
    $admin = User::factory()->enabled()->adminRoleUser()->create();
    $user = User::factory()->enabled()->notificationEmailsOff()->create();

    $this->actingAs($admin)
        ->get(route('admin.users.edit', $user))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('editUser.receives_notification_emails', false));

    $userData = $user->makeVisible('role', 'mobile_phone')->toArray();

    $this->actingAs($admin)
        ->putJson(route('admin.users.update', $user), [...$userData, 'receives_notification_emails' => true])
        ->assertRedirect(route('admin.users.edit', $user));

    expect($user->fresh()->receives_notification_emails)->toBeTrue();
});

test('an admin edit that leaves out the setting keeps it', function () {
    $admin = User::factory()->enabled()->adminRoleUser()->create();
    $user = User::factory()->enabled()->notificationEmailsOff()->create();

    $this->actingAs($admin)
        ->putJson(route('admin.users.update', $user), $user->makeVisible('role', 'mobile_phone')->toArray())
        ->assertRedirect(route('admin.users.edit', $user));

    expect($user->fresh()->receives_notification_emails)->toBeFalse();
});

test('a system email has no link to the notification emails setting', function () {
    $user = User::factory()->enabled()->notificationEmailsOff()->create(['password' => null]);

    (new UserAccountCreated($user))->assertDontSeeInHtml('Change your email settings');
});

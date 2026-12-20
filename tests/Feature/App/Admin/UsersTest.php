<?php

use App\Enums\Role;
use App\Mail\UserAccountCreated;
use App\Models\Location;
use App\Models\User;
use App\Models\UserAvailability;
use App\Models\UserVacation;
use App\Notifications\UserAccountCreatedNotification;
use App\Settings\GeneralSettings;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;

uses(RefreshDatabase::class);

test('admin can retrieve all users', function () {
    $admin = User::factory()->enabled()->adminRoleUser()->create();
    User::factory()->enabled()->count(5)->create();

    $this->actingAs($admin)
        ->get('/admin/users')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Admin/Users/List')
            ->has('users', 6)
        );
});

test('admin can show create user form', function () {
    $admin = User::factory()->enabled()->adminRoleUser()->create();

    $this->actingAs($admin)
        ->getJson('/admin/users/create')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Admin/Users/Add')
        );
});

test('admin can show edit user form', function () {
    $admin = User::factory()->enabled()->adminRoleUser()->create();

    $mondayHours = range(8, 12);

    $wife = User::factory()->enabled()->female()->create();
    $husband = User::factory()
        ->enabled()
        ->male()
        ->state(['spouse_id' => $wife->id])
        ->has(
            UserAvailability::factory()
                ->state([
                    'day_monday' => $mondayHours,
                    'num_mondays' => 3,
                ]), 'availability')
        ->has(UserVacation::factory(), 'vacations')
        ->has(Location::factory()->count(2), 'rosterLocations')
        ->create();

    $this->actingAs($admin)
        ->get("/admin/users/$husband->id/edit")
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Admin/Users/Edit')
            ->has('editUser', fn (AssertableInertia $data) => $data
                ->where('id', $husband->id)
                ->where('spouse.name', $husband->spouse->name)
                ->where('spouse.id', $husband->spouse->id)
                ->where('selectedLocations.0', $husband->rosterLocations[0]->id)
                ->where('vacations.0.id', $husband->vacations[0]->id)
                ->where('availability.day_monday', $mondayHours)
                ->where('availability.comments', $husband->availability->comments)
                ->etc()
            )
        );
});

test('admin can add new user and user receives email', function () {
    $admin = User::factory()->adminRoleUser()->state(['is_enabled' => true])->create();
    $this->assertDatabaseCount('users', 1);
    $user = User::factory()->enabled()->makeOne();
    $this->assertDatabaseCount('users', 1);

    $userData = $user->makeVisible('role', 'mobile_phone')->toArray();

    Notification::fake();
    $this->actingAs($admin)
        ->postJson('/admin/users/', $userData)
        ->assertRedirect()
        ->assertSessionHas('flash.message', "$user->name was successfully created.");
    Notification::assertSentTimes(UserAccountCreatedNotification::class, 1);

    $this->assertDatabaseCount('users', 2);
});

test('admin adds new user with bad data fails', function () {
    $admin = User::factory()->adminRoleUser()->state(['is_enabled' => true])->create();
    $this->assertDatabaseCount('users', 1);

    $userData = [
        'name' => '',
        'email' => 'invalid email',
        'role' => 'invalid role',
        'gender' => 'invalid gender',
        'mobile_phone' => 'invalid phone',
        'year_of_birth' => 'invalid year',
        'appointment' => 'invalid appointment',
        'serving_as' => 'invalid serving as',
        'marital_status' => 'invalid marital status',
        'responsible_brother' => 'invalid responsible brother',
        'is_unrestricted' => 'invalid unrestricted',
    ];

    Notification::fake();
    $this->actingAs($admin)
        ->postJson('/admin/users/', $userData)
        ->assertUnprocessable()
        ->assertInvalid([
            'name',
            'email',
            'role',
            'gender',
            'mobile_phone',
            'year_of_birth',
            'appointment',
            'serving_as',
            'marital_status',
            'responsible_brother',
            'is_unrestricted',
        ]);
    $this->assertDatabaseCount('users', 1);
    Notification::assertNothingSent();
});

test('restrict admin user disallow remove admin rights', function () {
    $admin = User::factory()->enabled()->adminRoleUser()->create();
    $demotedUser = User::factory()->enabled()->adminRoleUser()->create();

    GeneralSettings::fake(['allowedSettingsUsers' => [$admin->id, $demotedUser->id]]);

    $this->actingAs($admin)
        ->putJson("/admin/users/$demotedUser->id", [
            'id' => $demotedUser->id,
            'name' => $demotedUser->name,
            'email' => $demotedUser->email,
            'mobile_phone' => $demotedUser->mobile_phone,
            'role' => Role::Admin->value,
            'gender' => $demotedUser->gender,
            'year_of_birth' => $demotedUser->year_of_birth,
            'appointment' => $demotedUser->appointment,
            'serving_as' => $demotedUser->serving_as,
            'marital_status' => $demotedUser->marital_status,
            'responsible_brother' => $demotedUser->responsible_brother,
            'is_unrestricted' => false,
        ])
        ->assertInvalid(['is_unrestricted' => 'Restricted users cannot be an administrator.']);

    $this->assertDatabaseHas('users',
        ['id' => $demotedUser->id, 'role' => Role::Admin->value, 'is_unrestricted' => true]);
});

test('admin can edit user and test bad email', function () {
    $admin = User::factory()->adminRoleUser()->state(['is_enabled' => true])->create();
    $oldEmail = 'foo@example.com';
    $user = User::factory()->enabled()->state(['email' => $oldEmail])->create();
    expect($user->fresh()->email)->toEqual($oldEmail);

    $userData = $user->makeVisible('role', 'mobile_phone')->toArray();
    $newEmail = 'invalid email';
    $userData['email'] = $newEmail;

    $this->actingAs($admin)
        ->putJson("/admin/users/{$user->getKey()}", $userData)
        ->assertUnprocessable();

    $newEmail = 'bar@example.com';
    $userData['email'] = $newEmail;

    $this->actingAs($admin)
        ->putJson("/admin/users/{$user->getKey()}", $userData)
        ->assertRedirect("/admin/users/{$user->getKey()}/edit")
        ->assertSessionHas('flash.message', "$user->name was successfully modified.");

    expect($user->fresh()->email)->toEqual($newEmail);
});

test('admin can delete user', function () {
    $admin = User::factory()->adminRoleUser()->state(['is_enabled' => true])->create();
    $user = User::factory()->enabled()->create();
    $this->assertDatabaseCount('users', 2);

    $this->actingAs($admin)
        ->deleteJson("/admin/users/{$user->getKey()}")
        ->assertRedirect()
        ->assertSessionHas('flash.message', "$user->name was successfully deleted.");
    $this->assertDatabaseCount('users', 1);

    $this->actingAs($admin)
        ->deleteJson('/admin/users/9999999')
        ->assertnotFound();
    $this->assertDatabaseCount('users', 1);
});

test('admin can send password reset email', function () {
    $admin = User::factory()->adminRoleUser()->state(['is_enabled' => true])->create();
    $user = User::factory()->enabled()->create();

    // Note: password reset uses the 'notifications' feature of Laravel, not the 'mail' feature
    Mail::fake();
    Notification::fake();
    $this->actingAs($admin)
        ->postJson("/admin/resend-welcome-email?user_id={$user->getKey()}")
        ->assertOk()
        ->assertJsonPath('message', 'A password reset link has been sent to the user.');
    Notification::assertSentToTimes($user, ResetPassword::class);
    Notification::assertNotSentTo($user, UserAccountCreatedNotification::class);
});

test('password reset too many requests', function () {
    $admin = User::factory()->adminRoleUser()->state(['is_enabled' => true])->create();
    $user = User::factory()->enabled()->create();

    Mail::fake();
    Notification::fake();
    Password::shouldReceive('sendResetLink')
        ->andReturn(Password::RESET_LINK_SENT, Password::RESET_LINK_SENT, Password::RESET_THROTTLED);

    for ($i = 0; $i < 3; $i++) {
        // 3rd request should fail
        $expected = $i < 2 ? 'has been sent' : 'too many password reset attempts';
        $this->actingAs($admin)
            ->postJson("/admin/resend-welcome-email?user_id={$user->getKey()}")
            ->assertStatus($i < 2 ? 200 : 429)
            ->assertContainsStringIgnoringCase('message', $expected);
    }
    Notification::assertNotSentTo($user, UserAccountCreatedNotification::class);
});

test('password reset unhandled password response', function () {
    $admin = User::factory()->adminRoleUser()->state(['is_enabled' => true])->create();
    $user = User::factory()->enabled()->create();

    Mail::fake();
    Notification::fake();
    Password::shouldReceive('sendResetLink')
        ->andReturn(Password::INVALID_USER);

    // 3rd request should fail
    $this->actingAs($admin)
        ->postJson("/admin/resend-welcome-email?user_id={$user->getKey()}")
        ->assertserverError()
        ->assertContainsStringIgnoringCase('message', 'unknown error');
    Notification::assertNotSentTo($user, UserAccountCreatedNotification::class);
});

test('admin can resend welcome email', function () {
    $admin = User::factory()->adminRoleUser()->state(['is_enabled' => true])->create();
    $user = User::factory()->enabled()->state(['password' => null])->create();

    Notification::fake();
    $this->actingAs($admin)
        ->postJson("/admin/resend-welcome-email?user_id={$user->getKey()}")
        ->assertOk()
        ->assertJsonPath('message', 'Welcome email was sent');

    Notification::assertSentToTimes($user, UserAccountCreatedNotification::class, 1);
});

test('resend welcome email is correct', function () {
    $admin = User::factory()->adminRoleUser()->state(['is_enabled' => true])->create();
    $user = User::factory()->enabled()->state(['password' => null])->create();

    Notification::fake();
    $this->actingAs($admin)
        ->postJson("/admin/resend-welcome-email?user_id={$user->getKey()}")
        ->assertOk()
        ->assertJsonPath('message', 'Welcome email was sent');

    Notification::assertSentToTimes($user, UserAccountCreatedNotification::class, 1);
});

test('welcome email is correct', function () {
    // The name is pinned rather than faked. Blade escapes the apostrophe to
    // &#039;, then the Markdown mailable's CommonMark pass decodes it back to
    // a bare apostrophe - CommonMark re-escapes &, < and > on output, but not
    // quotes. assertSeeInHtml escapes its expectation by default, so it would
    // look for &#039; and not find it. Faker only sometimes produces a name
    // with an apostrophe, which made this fail intermittently on CI.
    $user = User::factory()->enabled()->state(['name' => "Prof. Reina O'Connell", 'password' => null])->create();

    $textMatch = "Dear $user->name, an account has been created for you on the ".config('app.name').' Public Witnessing web application.';
    $mailable = (new UserAccountCreated($user))
        ->assertHasSubject(config('app.name').' Account Activation')
        ->assertSeeInHtml($textMatch, escape: false)
        ->assertSeeInText($textMatch);

    $render = $mailable->render();
    $hashed = Str::of($render)->match('/set-password\/\d+\/([a-zA-Z0-9]+)/');
    expect(Password::tokenExists($user, $hashed))->toBeTrue();
});

test('validations are working', function () {
    $admin = User::factory()->adminRoleUser()->state(['is_enabled' => true])->create();

    $userData = [
        'name' => str_repeat('a', 256),
        'email' => $admin->email,
        'role' => 'peanut',
        'gender' => 'gorilla',
        'mobile_phone' => 'my phone number',
        'year_of_birth' => '1900',
        'appointment' => 'peanut',
        'serving_as' => 'hyena',
        'marital_status' => 'watermelon',
        'responsible_brother' => 'yes',
        'is_unrestricted' => 'no',
    ];

    $this->actingAs($admin)
        ->postJson('/admin/users/', $userData)
        ->assertUnprocessable()
        ->assertInvalid(array_keys($userData));

    $this->assertDatabaseCount('users', 1);
});

test('duplicate user is not created', function () {
    $admin = User::factory()->adminRoleUser()->state(['is_enabled' => true])->create();
    $user = User::factory()->enabled()->create();
    $user2 = User::factory()->enabled()->state(['email' => $user->email])->makeOne();

    $this->actingAs($admin)
        ->postJson('/admin/users/', $user2->toArray())
        ->assertUnprocessable()
        ->assertInvalid(['email']);

    $this->assertDatabaseCount('users', 2);
});

test('phone number is created properly', function () {
    $admin = User::factory()->adminRoleUser()->state(['is_enabled' => true])->create();
    $user = User::factory()->enabled()->makeOne();

    $userData = $user->makeVisible('role')->toArray();
    $userData['mobile_phone'] = '1 234 4567 89 ';

    $this->actingAs($admin)
        ->postJson('/admin/users/', $userData)
        ->assertRedirect();

    $this->assertDatabaseCount('users', 2);

    $user = User::firstWhere('name', $userData['name']);
    expect($user->mobile_phone)->toEqual('1234 456 789');

    $storedDbValue = DB::table('users')->where('id', $user->id)->value('mobile_phone');
    expect($storedDbValue)->toEqual('1234456789');
});

test('phone number is updated properly', function () {
    $admin = User::factory()->adminRoleUser()->state(['is_enabled' => true])->create();
    $user = User::factory()->enabled()->state(['mobile_phone' => '1111111111'])->create();

    $userData = $user->makeVisible('role')->toArray();
    $userData['mobile_phone'] = '1 234 4567 89 ';

    $this->actingAs($admin)
        ->putJson("/admin/users/{$user->getKey()}", $userData)
        ->assertRedirect("/admin/users/{$user->getKey()}/edit");

    expect($user->fresh()->mobile_phone)->toEqual('1234 456 789');

    $userData['mobile_phone'] = '+61412345678';

    $this->actingAs($admin)
        ->putJson("/admin/users/{$user->getKey()}", $userData)
        ->assertRedirect("/admin/users/{$user->getKey()}/edit")
        ->assertSessionHas('flash.message', "$user->name was successfully modified.");

    $storedDbValue = DB::table('users')->where('id', $user->id)->value('mobile_phone');
    expect($storedDbValue)->toEqual('0412345678');

    expect($user->fresh()->mobile_phone)->toEqual('0412 345 678');
});

test('admin can add update delete user vacations', function () {
    $admin = User::factory()->adminRoleUser()->state(['is_enabled' => true])->create();
    $user = User::factory()->enabled()->create();

    $vacationData = [
        'user_id' => $user->getKey(),
        'vacations' => [
            ['start_date' => '2023-01-01', 'end_date' => '2023-01-15', 'description' => 'Testing'],
            ['start_date' => '2023-02-01', 'end_date' => '2023-02-15', 'description' => 'Testing 2'],
        ],
    ];

    $this->actingAs($admin)
        ->putJson('/user/vacations', $vacationData)
        ->assertRedirect("/admin/users/{$user->getKey()}/edit");

    $user->refresh()->load(['vacations']);
    expect($user->vacations)->toHaveCount(2);
    expect($user->vacations[0]->description)->toBe('Testing');
    expect($user->vacations[1]->description)->toBe('Testing 2');
    $vacation = $user->vacations[0];
    $vacation->start_date = '2023-01-07';
    $vacation->description = 'Testing Updated';
    $this->actingAs($admin)
        ->putJson('/user/vacations', [
            'user_id' => $user->getKey(),
            'vacations' => [$vacation->toArray()],
        ])
        ->assertRedirect("/admin/users/{$user->getKey()}/edit");

    $user->refresh()->load(['vacations']);
    expect($user->vacations)->toHaveCount(2);
    expect($user->vacations[0]->start_date)->toBe('2023-01-07');
    expect($user->vacations[0]->description)->toBe('Testing Updated');
    expect($user->vacations[1]->description)->toBe('Testing 2');

    $this->actingAs($admin)
        ->putJson('/user/vacations', [
            'user_id' => $user->getKey(),
            'deletedVacations' => [['id' => $vacation->getKey()]],
        ])
        ->assertRedirect("/admin/users/{$user->getKey()}/edit");

    $user->refresh()->load(['vacations']);
    expect($user->vacations)->toHaveCount(1);
    expect($user->vacations[0]->description)->toBe('Testing 2');
});

test('admin can add update user regular availability', function () {
    $settings = app()->make(GeneralSettings::class);
    $settings->enableUserAvailability = true;
    $settings->save();

    $admin = User::factory()->adminRoleUser()->state(['is_enabled' => true])->create();
    $user = User::factory()->enabled()->create();
    $availability = UserAvailability::factory()->wedThuTenToOne()->state(['user_id' => $user->getKey()])->makeOne();

    $this->assertDatabaseEmpty('user_availabilities');
    $this->actingAs($admin)
        ->putJson('/user/availability', $availability->toArray())
        ->assertRedirect("/admin/users/{$user->getKey()}/edit");
    $this->assertDatabaseCount('user_availabilities', 1);
    $this->assertDatabaseHas('user_availabilities',
        Arr::except($availability->getAttributes(), ['created_at', 'updated_at']));

    $availability->num_wednesdays = 0;
    $availability->num_fridays = 1;
    $availability->day_wednesday = null;
    $availability->day_friday = range(10, 13);
    $availability->comments = 'Testing';

    $this->actingAs($admin)
        ->putJson('/user/availability', $availability->toArray())
        ->assertRedirect("/admin/users/{$user->getKey()}/edit");
    $this->assertDatabaseHas('user_availabilities',
        Arr::except($availability->getAttributes(), ['created_at', 'updated_at']));
});

test('admin can maintain user location choices', function () {
    $settings = app()->make(GeneralSettings::class);
    $settings->enableUserLocationChoices = true;
    $settings->save();

    $admin = User::factory()->adminRoleUser()->state(['is_enabled' => true])->create();
    $user = User::factory()->enabled()->create();
    $locations = Location::factory()->count(6)->create();

    $choiceData = [
        'user_id' => $user->getKey(),
        'selectedLocations' => [
            $locations[0]->getKey(),
            $locations[2]->getKey(),
        ],
    ];

    $this->actingAs($admin)
        ->putJson('/user/available-locations', $choiceData)
        ->assertRedirect("/admin/users/{$user->getKey()}/edit")
        ->assertSessionHas('flash.banner', 'volunteer preferred locations have been updated.');

    $user->refresh()->load(['rosterLocations']);
    expect($user->rosterLocations)->toHaveCount(2);

    $rosterLocations = $user->rosterLocations->pluck('name');
    expect($rosterLocations)->toContain($locations[0]->name);
    expect($rosterLocations)->toContain($locations[2]->name);
    expect($rosterLocations)->not->toContain($locations[1]->name, 'Verify data is not duplicated');

    $choiceData['selectedLocations'][1] = $locations[1]->getKey();

    $this->actingAs($admin)
        ->putJson('/user/available-locations', $choiceData)
        ->assertRedirect("/admin/users/{$user->getKey()}/edit");

    $user->refresh()->load(['rosterLocations']);
    $rosterLocations = $user->rosterLocations->pluck('name');
    expect($rosterLocations)->toContain($locations[0]->name);
    expect($rosterLocations)->toContain($locations[1]->name);
});

test('admin cant maintain disabled feature of user location choices', function () {
    $admin = User::factory()->adminRoleUser()->state(['is_enabled' => true])->create();
    $user = User::factory()->enabled()->create();
    $locations = Location::factory()->count(3)->create();

    $choiceData = [
        'user_id' => $user->getKey(),
        'selectedLocations' => [
            $locations[0]->getKey(),
            $locations[2]->getKey(),
        ],
    ];

    $this->actingAs($admin)
        ->putJson('/user/available-locations', $choiceData)
        ->assertInvalid(['featureDisabled']);
});

test('get admin users only returns users with admin role', function () {
    $admins = User::factory()->count(3)->adminRoleUser()->create();
    User::factory()->enabled()->count(3)->create();

    $this->actingAs($admins[0])
        ->getJson('/admin/admin-users')
        ->assertOk()
        ->assertJsonCount(3)
        ->assertJson([
            ['id' => $admins[0]->id, 'name' => $admins[0]->name],
            ['id' => $admins[1]->id, 'name' => $admins[1]->name],
            ['id' => $admins[2]->id, 'name' => $admins[2]->name],
        ]);
});

test('does attach spouse', function () {
    $admin = User::factory()->enabled()->adminRoleUser()->create();
    $users = User::factory()
        ->enabled()
        ->sequence(['gender' => 'male'], ['gender' => 'female'])
        ->count(2)
        ->create();

    $userData = $users[0]->makeVisible(['role', 'mobile_phone'])->toArray();
    $userData['marital_status'] = 'married';
    $userData['spouse_id'] = $users[1]->getKey();

    $this->actingAs($admin)
        ->putJson("/admin/users/{$users[0]->getKey()}", $userData)
        ->assertRedirect();

    $users = $users->fresh('spouse');

    expect($users[1]->getKey())->toBe($users[0]->spouse_id);
    expect($users[1]->getKey())->toBe($users[0]->spouse->getKey());

    expect($users[0]->getKey())->toBe($users[1]->spouse_id);
    expect($users[0]->getKey())->toBe($users[1]->spouse->getKey());
});

test('does detach spouse', function () {
    $admin = User::factory()->enabled()->adminRoleUser()->create();
    $male = User::factory()->enabled()->male()->create();
    $female = User::factory()->enabled()->female()->create();

    $male->update(['marital_status' => 'married', 'spouse_id' => $female->getKey()]);
    $female = $female->fresh();

    expect($female->id)->toBe($male->spouse_id);
    expect($male->id)->toBe($female->spouse_id);

    $maleData = $male->makeVisible(['role', 'mobile_phone'])->toArray();
    $maleData['spouse_id'] = null;

    $this->actingAs($admin)
        ->putJson("/admin/users/{$male->getKey()}", $maleData)
        ->assertRedirect();

    $male = $male->fresh('spouse');
    $female = $female->fresh('spouse');

    expect($male->spouse_id)->toBeNull();
    expect($male->spouse)->toBeNull();

    expect($female->spouse_id)->toBeNull();
    expect($female->spouse)->toBeNull();
});

test('does not detach spouse when the spouse is omitted from the request', function () {
    $admin = User::factory()->enabled()->adminRoleUser()->create();
    $male = User::factory()->enabled()->male()->create();
    $female = User::factory()->enabled()->female()->create();

    $male->update(['marital_status' => 'married', 'spouse_id' => $female->getKey()]);

    $maleData = $male->makeVisible(['role', 'mobile_phone'])->toArray();
    $maleData['marital_status'] = 'married';
    $maleData['name'] = 'Updated Name';

    expect($maleData)->not->toHaveKey('spouse_id');

    $this->actingAs($admin)
        ->putJson("/admin/users/{$male->getKey()}", $maleData)
        ->assertRedirect();

    $male = $male->fresh();
    $female = $female->fresh();

    expect($male->name)->toBe('Updated Name');
    expect($male->spouse_id)->toBe($female->getKey());
    expect($female->spouse_id)->toBe($male->getKey());
});

test('can resubmit the spouse already attached to the user', function () {
    $admin = User::factory()->enabled()->adminRoleUser()->create();
    $male = User::factory()->enabled()->male()->create();
    $female = User::factory()->enabled()->female()->create();

    $male->update(['marital_status' => 'married', 'spouse_id' => $female->getKey()]);

    $maleData = $male->makeVisible(['role', 'mobile_phone'])->toArray();
    $maleData['marital_status'] = 'married';
    $maleData['spouse_id'] = $female->getKey();

    $this->actingAs($admin)
        ->putJson("/admin/users/{$male->getKey()}", $maleData)
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect($male->fresh()->spouse_id)->toBe($female->getKey());
    expect($female->fresh()->spouse_id)->toBe($male->getKey());
});

test('changing spouse detaches the previous spouse and attaches the new one', function () {
    $admin = User::factory()->enabled()->adminRoleUser()->create();
    $male = User::factory()->enabled()->male()->create(['marital_status' => 'married']);
    $firstWife = User::factory()->enabled()->female()->create();
    $secondWife = User::factory()->enabled()->female()->create(['marital_status' => 'single']);

    $male->update(['marital_status' => 'married', 'spouse_id' => $firstWife->getKey()]);

    $maleData = $male->makeVisible(['role', 'mobile_phone'])->toArray();
    $maleData['marital_status'] = 'married';
    $maleData['spouse_id'] = $secondWife->getKey();

    $this->actingAs($admin)
        ->putJson("/admin/users/{$male->getKey()}", $maleData)
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $secondWife = $secondWife->fresh();

    expect($male->fresh()->spouse_id)->toBe($secondWife->getKey());
    expect($secondWife->spouse_id)->toBe($male->getKey());
    expect($secondWife->marital_status)->toBe('married');
    expect($firstWife->fresh()->spouse_id)->toBeNull();
});

test('admin can add new user with a spouse', function () {
    Mail::fake();
    $admin = User::factory()->enabled()->adminRoleUser()->create();
    $wife = User::factory()->enabled()->female()->create();

    $this->actingAs($admin)
        ->postJson('/admin/users', [
            'name' => 'New Husband',
            'email' => 'new.husband@example.com',
            'role' => Role::User->value,
            'gender' => 'male',
            'mobile_phone' => '0400 000 000',
            'marital_status' => 'married',
            'spouse_id' => $wife->getKey(),
            'is_enabled' => true,
            'is_unrestricted' => true,
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $husband = User::where('email', 'new.husband@example.com')->firstOrFail();

    expect($husband->spouse_id)->toBe($wife->getKey());
    expect($wife->fresh()->spouse_id)->toBe($husband->getKey());
});

test('spouse candidates are the opposite gender and not attached to another user', function () {
    $admin = User::factory()->enabled()->adminRoleUser()->male()->create(['name' => 'Admin']);
    $husband = User::factory()->enabled()->male()->create(['name' => 'Husband']);
    $wife = User::factory()->enabled()->female()->create(['name' => 'Wife']);
    $otherHusband = User::factory()->enabled()->male()->create(['name' => 'Other Husband']);
    $takenWife = User::factory()->enabled()->female()->create(['name' => 'Taken Wife']);
    $singleSister = User::factory()->enabled()->female()->create(['name' => 'Anna Single']);

    $husband->update(['marital_status' => 'married', 'spouse_id' => $wife->getKey()]);
    $otherHusband->update(['marital_status' => 'married', 'spouse_id' => $takenWife->getKey()]);

    $this->actingAs($admin)
        ->getJson(route('admin.spouse-candidates.get', ['gender' => 'male', 'user_id' => $husband->getKey()]))
        ->assertOk()
        ->assertExactJson([
            ['id' => $singleSister->getKey(), 'name' => 'Anna Single'],
            ['id' => $wife->getKey(), 'name' => 'Wife'],
        ]);

    $this->actingAs($admin)
        ->getJson(route('admin.spouse-candidates.get', ['gender' => 'male']))
        ->assertOk()
        ->assertExactJson([
            ['id' => $singleSister->getKey(), 'name' => 'Anna Single'],
        ]);

    $this->actingAs($admin)
        ->getJson(route('admin.spouse-candidates.get', ['gender' => 'female', 'user_id' => $singleSister->getKey()]))
        ->assertOk()
        ->assertExactJson([
            ['id' => $admin->getKey(), 'name' => 'Admin'],
        ]);
});

test('spouse candidates require a valid gender', function () {
    $admin = User::factory()->enabled()->adminRoleUser()->create();

    $this->actingAs($admin)
        ->getJson(route('admin.spouse-candidates.get'))
        ->assertInvalid(['gender']);

    $this->actingAs($admin)
        ->getJson(route('admin.spouse-candidates.get', ['gender' => 'other']))
        ->assertInvalid(['gender']);
});

test('non admin users cannot retrieve spouse candidates', function () {
    $user = User::factory()->enabled()->male()->create();

    $this->actingAs($user)
        ->getJson(route('admin.spouse-candidates.get', ['gender' => 'male']))
        ->assertForbidden();
});

test('setting marital status to anything but married detaches the spouse from both users', function (string $maritalStatus) {
    $admin = User::factory()->enabled()->adminRoleUser()->create();
    $male = User::factory()->enabled()->male()->create(['marital_status' => 'married']);
    $female = User::factory()->enabled()->female()->create(['marital_status' => 'married']);

    $male->update(['marital_status' => 'married', 'spouse_id' => $female->getKey()]);

    $maleData = $male->makeVisible(['role', 'mobile_phone'])->toArray();
    $maleData['marital_status'] = $maritalStatus;
    $maleData['spouse_id'] = $female->getKey();

    $this->actingAs($admin)
        ->putJson("/admin/users/{$male->getKey()}", $maleData)
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $male = $male->fresh();

    expect($male->marital_status)->toBe($maritalStatus);
    expect($male->spouse_id)->toBeNull();
    expect($female->fresh()->spouse_id)->toBeNull();
})->with(['single', 'separated', 'divorced', 'widowed']);

test('the model detaches the spouse when the marital status is no longer married', function () {
    $male = User::factory()->enabled()->male()->create(['marital_status' => 'married']);
    $female = User::factory()->enabled()->female()->create(['marital_status' => 'married']);

    $male->update(['marital_status' => 'married', 'spouse_id' => $female->getKey()]);
    expect($female->fresh()->spouse_id)->toBe($male->getKey());

    $female->fresh()->update(['marital_status' => 'widowed']);

    expect($female->fresh()->spouse_id)->toBeNull();
    expect($male->fresh()->spouse_id)->toBeNull();
});

test('a new user who is not married is not attached to a spouse', function () {
    Mail::fake();
    $wife = User::factory()->enabled()->female()->create();

    $husband = User::unguarded(static fn () => User::create([
        'uuid' => Str::uuid(),
        'name' => 'New Husband',
        'email' => 'new.husband@example.com',
        'role' => Role::User->value,
        'gender' => 'male',
        'mobile_phone' => '0400000000',
        'marital_status' => 'single',
        'spouse_id' => $wife->getKey(),
    ]));

    expect($husband->fresh()->spouse_id)->toBeNull();
    expect($wife->fresh()->spouse_id)->toBeNull();
});

test('admin can view a user as json', function () {
    $admin = User::factory()->enabled()->adminRoleUser()->create();
    $male = User::factory()->enabled()->male()->create(['marital_status' => 'married']);
    $female = User::factory()->enabled()->female()->create(['marital_status' => 'married']);
    $male->update(['marital_status' => 'married', 'spouse_id' => $female->getKey()]);

    $this->actingAs($admin)
        ->getJson(route('admin.users.show', $female))
        ->assertOk()
        ->assertJson([
            'id' => $female->getKey(),
            'name' => $female->name,
            'email' => $female->email,
            'gender' => 'female',
            'marital_status' => 'married',
            'spouse' => ['id' => $male->getKey(), 'name' => $male->name],
        ]);
});

test('non admin users cannot view another user as json', function () {
    $user = User::factory()->enabled()->create();
    $other = User::factory()->enabled()->create();

    $this->actingAs($user)
        ->getJson(route('admin.users.show', $other))
        ->assertForbidden();
});

test('cannot attach user who is already a spouse', function () {
    $admin = User::factory()->enabled()->adminRoleUser()->create();
    $male = User::factory()->enabled()->male()->create();
    $male2 = User::factory()->enabled()->male()->create();
    $female = User::factory()->enabled()->female()->create();

    $male->update(['marital_status' => 'married', 'spouse_id' => $female->getKey()]);
    $female = $female->fresh();

    expect($female->id)->toBe($male->spouse_id);
    expect($male->id)->toBe($female->spouse_id);
    expect($male2->spouse_id)->toBeNull();

    $male2Data = $male2->makeVisible(['role', 'mobile_phone'])->toArray();
    $male2Data['marital_status'] = 'married';
    $male2Data['spouse_id'] = $female->getKey();

    $this->actingAs($admin)
        ->putJson("/admin/users/{$male2->getKey()}", $male2Data)
        ->assertInvalid(['spouse_id' => "The 'spouse' has already been attached to another user"]);
});

test('can only attach user of opposite gender', function () {
    $admin = User::factory()->enabled()->adminRoleUser()->create();
    $male = User::factory()->enabled()->male()->create();
    $male2 = User::factory()->enabled()->male()->create();

    $userData = $male->makeVisible(['role', 'mobile_phone'])->toArray();
    $userData['spouse_id'] = $male2->getKey();

    $this->actingAs($admin)
        ->putJson("/admin/users/{$male->getKey()}", $userData)
        ->assertInvalid(['spouse_id' => 'The spouse id needs a user who is not male']);
});

/*
|--------------------------------------------------------------------------
| Escaping in the welcome email
|--------------------------------------------------------------------------
|
| The mailable is Markdown, so a name passes through two stages: Blade's
| e() escapes it, then CommonMark parses the result. CommonMark decodes the
| entities Blade produced and re-escapes only &, < and > on its way out, so
| quotes arrive at the recipient as literal characters. That is safe in text
| content, but it is easy to assume otherwise - assertSeeInHtml escapes its
| expectation by default, which is what made the apostrophe case fail.
|
*/

dataset('specialCharacterNameProvider', function () {
    return [
        'apostrophe stays literal' => ["Reina O'Connell", "Reina O'Connell"],
        'double quote stays literal' => ['Ann "Annie" Lee', 'Ann "Annie" Lee'],
        'ampersand becomes an entity' => ['Tom & Jerry', 'Tom &amp; Jerry'],
        'angle brackets become entities' => ['a < b > c', 'a &lt; b &gt; c'],
        'an entity in the name is escaped again' => ['AT&amp;T', 'AT&amp;amp;T'],
        'accented characters are left alone' => ['Renée Müller', 'Renée Müller'],
    ];
});

test('the welcome email escapes the characters that matter in a name', function (string $name, string $expected) {
    $user = User::factory()->enabled()->state(['name' => $name, 'password' => null])->create();

    // escape: false, because $expected is already written as the HTML we want
    // to find. Letting the assertion escape it would re-encode the quotes that
    // CommonMark deliberately leaves bare.
    (new UserAccountCreated($user))->assertSeeInHtml("Dear $expected, an account has been created for you", escape: false);
})->with('specialCharacterNameProvider');

test('Markdown in a name cannot become a link, an image or emphasis in the welcome email', function () {
    $user = User::factory()->enabled()->state([
        'name' => 'Bob [click](http://evil.test) ![x](http://evil.test/x.png) *Smith*',
        'password' => null,
    ])->create();

    $html = (new UserAccountCreated($user))->render();

    expect($html)->toContain('Dear Bob [click](http://evil.test) ![x](http://evil.test/x.png) *Smith*, an account')
        ->not->toContain('href="http://evil.test')
        ->not->toContain('<img')
        ->not->toContain('<em>');
});

test('a script tag in a name cannot reach the welcome email as markup', function () {
    $user = User::factory()->enabled()->state(['name' => '<script>alert(1)</script>', 'password' => null])->create();

    $html = (new UserAccountCreated($user))->render();

    expect($html)->toContain('&lt;script&gt;alert(1)&lt;/script&gt;')
        ->and(stripos($html, '<script'))->toBeFalse()
        ->and(stripos($html, 'javascript:'))->toBeFalse();
});

test('admin can attach a spouse on its own', function () {
    $admin = User::factory()->enabled()->adminRoleUser()->create();
    $male = User::factory()->enabled()->male()->create(['name' => 'Single Man', 'marital_status' => 'single']);
    $female = User::factory()->enabled()->female()->create(['name' => 'Single Woman', 'marital_status' => 'single']);

    $this->actingAs($admin)
        ->patchJson(route('admin.users.spouse.update', $male), ['spouse_id' => $female->getKey()])
        ->assertOk()
        ->assertExactJson(['spouse' => ['id' => $female->getKey(), 'name' => 'Single Woman']]);

    $male = $male->fresh();
    $female = $female->fresh();

    expect($male->spouse_id)->toBe($female->getKey());
    expect($female->spouse_id)->toBe($male->getKey());
    // Holding a spouse is what says they are married
    expect($male->marital_status)->toBe('married');
    expect($female->marital_status)->toBe('married');
});

test('admin can disconnect a spouse on its own', function () {
    $admin = User::factory()->enabled()->adminRoleUser()->create();
    $male = User::factory()->enabled()->male()->create(['marital_status' => 'married']);
    $female = User::factory()->enabled()->female()->create(['marital_status' => 'married']);

    $male->update(['marital_status' => 'married', 'spouse_id' => $female->getKey()]);

    $this->actingAs($admin)
        ->patchJson(route('admin.users.spouse.update', $male), ['spouse_id' => null])
        ->assertOk()
        ->assertExactJson(['spouse' => null]);

    expect($male->fresh()->spouse_id)->toBeNull();
    expect($female->fresh()->spouse_id)->toBeNull();
    // Disconnecting says nothing about whether they are still married
    expect($male->fresh()->marital_status)->toBe('married');
});

test('the spouse-only endpoint leaves the rest of the record alone', function () {
    $admin = User::factory()->enabled()->adminRoleUser()->create();
    $male = User::factory()->enabled()->male()->create(['name' => 'Unchanged', 'marital_status' => 'married']);
    $female = User::factory()->enabled()->female()->create(['marital_status' => 'married']);

    $this->actingAs($admin)
        ->patchJson(route('admin.users.spouse.update', $male), [
            'spouse_id' => $female->getKey(),
            'name' => 'Renamed',
            'role' => Role::Admin->value,
        ])
        ->assertOk();

    expect($male->fresh()->name)->toBe('Unchanged');
    expect($male->fresh()->role)->toBe(Role::User->value);
});

test('the spouse-only endpoint rejects a spouse of the same gender', function () {
    $admin = User::factory()->enabled()->adminRoleUser()->create();
    $male = User::factory()->enabled()->male()->create();
    $otherMale = User::factory()->enabled()->male()->create();

    $this->actingAs($admin)
        ->patchJson(route('admin.users.spouse.update', $male), ['spouse_id' => $otherMale->getKey()])
        ->assertInvalid(['spouse_id']);

    expect($male->fresh()->spouse_id)->toBeNull();
});

test('the spouse-only endpoint rejects a spouse attached to someone else', function () {
    $admin = User::factory()->enabled()->adminRoleUser()->create();
    $male = User::factory()->enabled()->male()->create(['marital_status' => 'single']);
    $otherMale = User::factory()->enabled()->male()->create(['marital_status' => 'married']);
    $takenFemale = User::factory()->enabled()->female()->create(['marital_status' => 'married']);

    $otherMale->update(['marital_status' => 'married', 'spouse_id' => $takenFemale->getKey()]);

    $this->actingAs($admin)
        ->patchJson(route('admin.users.spouse.update', $male), ['spouse_id' => $takenFemale->getKey()])
        ->assertInvalid(['spouse_id']);

    expect($male->fresh()->spouse_id)->toBeNull();
    expect($takenFemale->fresh()->spouse_id)->toBe($otherMale->getKey());
});

test('the spouse-only endpoint accepts the spouse already attached to the user', function () {
    $admin = User::factory()->enabled()->adminRoleUser()->create();
    $male = User::factory()->enabled()->male()->create(['marital_status' => 'married']);
    $female = User::factory()->enabled()->female()->create(['marital_status' => 'married']);

    $male->update(['marital_status' => 'married', 'spouse_id' => $female->getKey()]);

    $this->actingAs($admin)
        ->patchJson(route('admin.users.spouse.update', $male), ['spouse_id' => $female->getKey()])
        ->assertOk();

    expect($male->fresh()->spouse_id)->toBe($female->getKey());
});

test('non admin users cannot change a spouse', function () {
    $user = User::factory()->enabled()->male()->create();
    $female = User::factory()->enabled()->female()->create();

    $this->actingAs($user)
        ->patchJson(route('admin.users.spouse.update', $user), ['spouse_id' => $female->getKey()])
        ->assertForbidden();

    expect($user->fresh()->spouse_id)->toBeNull();
});

/**
 * The edit form's payload for a user, unchanged.
 *
 * @return array<string, mixed>
 */
function userEditPayload(User $user): array
{
    return [
        'id' => $user->id,
        'name' => $user->name,
        'email' => $user->email,
        'mobile_phone' => $user->mobile_phone,
        'role' => $user->role,
        'gender' => $user->gender,
        'year_of_birth' => $user->year_of_birth,
        'appointment' => $user->appointment,
        'serving_as' => $user->serving_as,
        'marital_status' => $user->marital_status,
        'responsible_brother' => $user->responsible_brother,
        'is_unrestricted' => (bool) $user->is_unrestricted,
        'is_enabled' => (bool) $user->is_enabled,
    ];
}

test('an admin who is not a settings user cannot change a settings user\'s sign-in email or access', function (string $field, mixed $value, string $label) {
    $settingsUser = User::factory()->enabled()->adminRoleUser()->create(['email' => 'settings@example.com']);
    $admin = User::factory()->enabled()->adminRoleUser()->create();
    GeneralSettings::fake(['allowedSettingsUsers' => [$settingsUser->id]]);

    $this->actingAs($admin)
        ->putJson("/admin/users/$settingsUser->id", [...userEditPayload($settingsUser), $field => $value])
        ->assertInvalid([$field => "You are not authorised to change $label for this user."]);

    $this->assertDatabaseHas('users', [
        'id' => $settingsUser->id,
        'email' => 'settings@example.com',
        'role' => Role::Admin->value,
        'is_enabled' => true,
        'is_unrestricted' => true,
    ]);
})->with([
    'email' => ['email', 'attacker@example.com', 'email'],
    'role' => ['role', Role::User->value, 'role'],
    'enabled' => ['is_enabled', false, 'account status'],
    'unrestricted' => ['is_unrestricted', false, 'system access'],
]);

test('an admin who is not a settings user can still edit a settings user\'s other details', function () {
    $settingsUser = User::factory()->enabled()->adminRoleUser()->create(['email' => 'Settings@Example.com']);
    $admin = User::factory()->enabled()->adminRoleUser()->create();
    GeneralSettings::fake(['allowedSettingsUsers' => [$settingsUser->id]]);

    $this->actingAs($admin)
        ->putJson("/admin/users/$settingsUser->id", [...userEditPayload($settingsUser), 'name' => 'New Name'])
        ->assertRedirect("/admin/users/$settingsUser->id/edit");

    expect($settingsUser->fresh()->name)->toBe('New Name');
});

test('a settings user can change another settings user\'s sign-in email', function () {
    $settingsUser = User::factory()->enabled()->adminRoleUser()->create();
    $admin = User::factory()->enabled()->adminRoleUser()->create();
    GeneralSettings::fake(['allowedSettingsUsers' => [$settingsUser->id, $admin->id]]);

    $this->actingAs($admin)
        ->putJson("/admin/users/$settingsUser->id", [...userEditPayload($settingsUser), 'email' => 'new@example.com'])
        ->assertRedirect("/admin/users/$settingsUser->id/edit");

    expect($settingsUser->fresh()->email)->toBe('new@example.com');
});

test('only a settings user can delete a settings user', function () {
    $settingsUser = User::factory()->enabled()->adminRoleUser()->create();
    $otherSettingsUser = User::factory()->enabled()->adminRoleUser()->create();
    $admin = User::factory()->enabled()->adminRoleUser()->create();
    GeneralSettings::fake(['allowedSettingsUsers' => [$settingsUser->id, $otherSettingsUser->id]]);

    $this->actingAs($admin)
        ->deleteJson("/admin/users/$settingsUser->id")
        ->assertForbidden();
    $this->assertModelExists($settingsUser);

    $this->actingAs($otherSettingsUser)
        ->deleteJson("/admin/users/$settingsUser->id")
        ->assertRedirect();
    $this->assertModelMissing($settingsUser);
});

test('the edit page says which controls the admin may not use', function (string $viewer, string $edited, bool $accessLocked, ?string $reason) {
    $users = [
        'settings user' => User::factory()->enabled()->adminRoleUser()->create(),
        'other settings user' => User::factory()->enabled()->adminRoleUser()->create(),
        'admin' => User::factory()->enabled()->adminRoleUser()->create(),
        'volunteer' => User::factory()->enabled()->create(),
    ];
    GeneralSettings::fake(['allowedSettingsUsers' => [$users['settings user']->id, $users['other settings user']->id]]);

    $this->actingAs($users[$viewer])
        ->get("/admin/users/{$users[$edited]->id}/edit")
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('accessLocked', $accessLocked)
            ->where('deleteBlockedReason', $reason));
})->with([
    'admin editing a settings user' => ['admin', 'settings user', true, 'You are not authorised to delete this user.'],
    'admin editing a volunteer' => ['admin', 'volunteer', false, null],
    'admin editing themselves' => ['admin', 'admin', false, 'You cannot delete your own account.'],
    'settings user editing another' => ['settings user', 'other settings user', false, null],
    'settings user editing themselves' => ['settings user', 'settings user', false, 'You cannot delete your own account.'],
]);

test('a name must be on one line', function (string $name) {
    $admin = User::factory()->enabled()->adminRoleUser()->create();
    $user = User::factory()->enabled()->create();

    $this->actingAs($admin)
        ->putJson("/admin/users/$user->id", [...userEditPayload($user), 'name' => $name])
        ->assertInvalid(['name' => 'The name must be on one line.']);
})->with([
    'a line break' => ["Bob\n\n[click](https://evil.test)"],
    'a carriage return' => ["Bob\rSmith"],
    'a tab' => ["Bob\tSmith"],
]);

test('the edit page receives responsible brother as a boolean, which the checkbox needs', function (bool $isResponsible) {
    $admin = User::factory()->enabled()->adminRoleUser()->create();
    $user = User::factory()->enabled()->male()->state(['responsible_brother' => $isResponsible])->create();

    $this->actingAs($admin)
        ->get("/admin/users/$user->id/edit")
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('editUser.responsible_brother', $isResponsible));
})->with([
    'trained' => [true],
    'not trained' => [false],
]);

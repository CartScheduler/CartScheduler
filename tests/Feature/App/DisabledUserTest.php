<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

test('a disabled user who is still signed in is signed out of the profile pages', function (string $method, string $uri, array $data) {
    $user = User::factory()->create(['is_enabled' => false, 'name' => 'Old Name', 'password' => Hash::make('password')]);

    $this->actingAs($user)->{$method}($uri, $data)
        ->assertStatus(303)
        ->assertRedirect('/');

    // The session guard: the profile page switches the default guard to Sanctum, which keeps the user it found.
    $this->assertGuest('web');
    $user->refresh();
    expect($user->name)->toBe('Old Name')
        ->and(Hash::check('password', $user->password))->toBeTrue();
})->with([
    'profile page' => ['get', '/user/profile', []],
    'profile details' => ['put', '/user/profile-information', ['name' => 'New Name', 'email' => 'new@example.com']],
    'password' => ['put', '/user/password', ['current_password' => 'password', 'password' => 'new-password', 'password_confirmation' => 'new-password']],
]);

test('a disabled user gets a 401 from a JSON request', function () {
    $user = User::factory()->create(['is_enabled' => false]);

    $this->actingAs($user)->putJson('/user/profile-information', ['name' => 'New Name', 'email' => $user->email])
        ->assertUnauthorized();
});

test('an enabled user can still use the profile pages', function () {
    $this->withoutVite();
    $user = User::factory()->enabled()->create();

    $this->actingAs($user)->get('/user/profile')->assertOk();
    $this->assertAuthenticatedAs($user);
});

<?php

use App\Actions\ReservationLock;
use App\Models\Location;
use App\Models\Shift;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

/**
 * A reservation lock that runs $beforeCallback once it holds the lock, as if another request had just finished its
 * booking. Checks made inside the lock see that booking; checks made before it would not.
 */
function lockThatLetsAnotherRequestFinishFirst(Closure $beforeCallback): object
{
    $lock = new class($beforeCallback) extends ReservationLock
    {
        public bool $wasUsed = false;

        public function __construct(private readonly Closure $beforeCallback) {}

        public function run(Closure $callback): mixed
        {
            return parent::run(function () use ($callback) {
                $this->wasUsed = true;
                ($this->beforeCallback)();

                return $callback();
            });
        }
    };
    app()->instance(ReservationLock::class, $lock);

    return $lock;
}

beforeEach(function () {
    $this->travelTo(CarbonImmutable::createFromTimeString('2023-01-15 12:00:00'));
    $this->location = Location::factory()->allPublishers()->has(Shift::factory()->everyDay9am())->create();
    $this->shift = $this->location->shifts[0];
});

test('the reservation lock cannot be taken twice at once', function () {
    $acquiredInside = app(ReservationLock::class)->run(fn () => Cache::lock(ReservationLock::NAME, 10)->get());

    expect($acquiredInside)->toBeFalse()
        ->and(Cache::lock(ReservationLock::NAME, 10)->get())->toBeTrue();
});

test('a volunteer\'s booking is checked inside the lock, so a booking made just before it is seen', function () {
    $volunteer = User::factory()->enabled()->create();
    lockThatLetsAnotherRequestFinishFirst(fn () => $this->shift->users()->attach($volunteer, ['shift_date' => '2023-01-16']));

    $this->actingAs($volunteer)->postJson('/reserve-shift', [
        'location' => $this->location->id,
        'shift' => $this->shift->id,
        'do_reserve' => true,
        'date' => '2023-01-16',
    ])->assertUnprocessable();

    expect(DB::table('shift_user')->where('user_id', $volunteer->id)->count())->toBe(1);
});

test('an admin\'s booking is checked inside the lock, so a booking made just before it is seen', function () {
    $admin = User::factory()->enabled()->adminRoleUser()->create();
    $volunteer = User::factory()->enabled()->create();
    lockThatLetsAnotherRequestFinishFirst(fn () => $this->shift->users()->attach($volunteer, ['shift_date' => '2023-01-16']));

    $this->actingAs($admin)->putJson('/admin/toggle-shift-for-user', [
        'date' => '2023-01-16',
        'do_reserve' => true,
        'location' => $this->location->id,
        'shift' => $this->shift->id,
        'user' => $volunteer->id,
    ])->assertUnprocessable();

    expect(DB::table('shift_user')->where('user_id', $volunteer->id)->count())->toBe(1);
});

test('moving a volunteer is checked inside the lock', function () {
    $admin = User::factory()->enabled()->adminRoleUser()->create();
    $lock = lockThatLetsAnotherRequestFinishFirst(fn () => null);

    $this->actingAs($admin)->putJson('/admin/move-volunteer-to-shift', [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['user_id', 'location_id', 'shift_id']);

    expect($lock->wasUsed)->toBeTrue();
});

<?php

use App\Actions\DoShiftReservation;
use App\Enums\AssignmentSource;
use App\Events\AssignmentMade;
use App\Models\Location;
use App\Models\Shift;
use App\Models\ShiftUser;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->location = Location::factory()->state(['max_volunteers' => 3])->has(Shift::factory()->everyDay9am())->create();
    $this->shift = $this->location->shifts[0];
    $this->volunteer = User::factory()->enabled()->create();
    $this->shift->attachUserOnDate($this->volunteer, '2023-01-16', $this->volunteer, AssignmentSource::SelfBooked);
});

test('the database refuses the same volunteer twice on a shift and date', function () {
    expect(fn () => $this->shift->attachUserOnDate($this->volunteer, '2023-01-16', $this->volunteer, AssignmentSource::SelfBooked))
        ->toThrow(UniqueConstraintViolationException::class);
});

test('the same volunteer can be on the shift on another date, and another volunteer on the same date', function () {
    $this->shift->attachUserOnDate($this->volunteer, '2023-01-17', $this->volunteer, AssignmentSource::SelfBooked);
    $colleague = User::factory()->enabled()->create();
    $this->shift->attachUserOnDate($colleague, '2023-01-16', $colleague, AssignmentSource::SelfBooked);

    expect(ShiftUser::query()->count())->toBe(3);
});

test('a duplicate that gets past the checks is a validation error, and is not announced', function () {
    Event::fake([AssignmentMade::class]);

    expect(fn () => app(DoShiftReservation::class)->execute(
        $this->shift, $this->location, $this->volunteer->id, Carbon::parse('2023-01-16'), $this->volunteer, AssignmentSource::SelfBooked,
    ))->toThrow(ValidationException::class, 'The shift has already been taken.');

    Event::assertNotDispatched(AssignmentMade::class);
    expect(ShiftUser::query()->count())->toBe(1);
});

<?php

use App\Actions\GetAvailableUsersForShift;
use App\Models\Location;
use App\Models\Shift;
use App\Models\ShiftUser;
use App\Models\User;
use App\Models\UserAvailability;
use App\Models\UserVacation;
use App\Settings\GeneralSettings;
use Illuminate\Database\Eloquent\Factories\Sequence;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->getAvailableUsersForShift = $this->app->make(GetAvailableUsersForShift::class);
    $this->settings = $this->app->make(GeneralSettings::class);
});

test('show users with no overlapping shifts', function () {
    $locations = Location::factory()
        ->state(['max_volunteers' => 3])
        ->count(2)
        ->has(Shift::factory()->everyDay9am())
        ->create();

    $locations->load('shifts');

    $users = User::factory()
        ->count(5)
        ->enabled()
        ->has(
            UserAvailability::factory()->weekdays9To5()->count(1),
            'availability'
        )
        ->create()
        ->chunk(3);

    /** @var Collection<User> $attachedUsers */
    $attachedUsers = $users->get(0);

    /** @var Collection<User> $unattachedUsers */
    $unattachedUsers = $users->get(1);

    $dateRange = collect();

    $attachedUsers
        ->each(fn (User $user) => $dateRange
            ->push([
                'shift_date' => '2023-05-15',
                'shift_id' => $locations[0]->shifts[0]->id,
                'user_id' => $user->id,
            ])
        );

    ShiftUser::factory()
        ->forEachSequence(...$dateRange->toArray())
        ->create();

    // Note, 'un-available' users still exclude users who are on a shift at the same time - hence making sure the
    // true and false values have the same result because 'enableUserAvailability' is not set to true
    $showOnlyAvailableValues = [true, false];
    foreach ($showOnlyAvailableValues as $showOnlyAvailable) {
        $availableUsers = $this->getAvailableUsersForShift->execute(
            shift: $locations[1]->shifts[0],
            date: Carbon::parse('2023-05-15'),
            showOnlyAvailable: $showOnlyAvailable,
            showOnlyResponsibleBros: false,
            hidePublishers: false,
            showOnlyElders: false,
            showOnlyMinisterialServants: false,
        );
        expect($availableUsers)->toHaveCount($unattachedUsers->count());

        /** @var User $availableUser */
        foreach ($availableUsers as $availableUser) {
            expect($unattachedUsers->contains(fn (User $user) => $user->getKey() === $availableUser->getKey()))->toBeTrue();
        }
    }
});

test('show users who are available on day and hour and arnt on vacation', function () {
    $this->settings->enableUserAvailability = true;
    $this->settings->save();

    $locations = Location::factory()
        ->state(['max_volunteers' => 3])
        ->count(2)
        ->has(Shift::factory()->everyDay9am())
        ->create();

    $locations->load('shifts');

    $users = User::factory()->count(10)->enabled()->create();
    $chosenUsers = $users->filter(fn (User $user, int $key) => $key >= 2 && $key <= 4);

    // Set the first 5 users to be available on the 15th (ie monday). Everyone else should be unavailable
    UserAvailability::factory()
        ->count(10)
        ->state(new Sequence(
            fn (Sequence $sequence) => [
                'user_id' => $users[$sequence->index]->id,
                'day_monday' => $sequence->index < 5 ? range(8, 12) : null,
                'num_mondays' => $sequence->index < 5 ? random_int(1, 4) : 0,
            ]
        ))
        ->create();

    // Set a vacation for the first 4 users
    UserVacation::factory()
        ->count(4)
        ->state(new Sequence(
            fn (Sequence $sequence) => match ($sequence->index) {
                // on holiday over the shift - should be unavailable
                0 => ['user_id' => $users[0]->id, 'start_date' => '2023-05-10', 'end_date' => '2023-05-25'],
                // on holiday day of the shift - should be unavailable
                1 => ['user_id' => $users[1]->id, 'start_date' => '2023-05-15', 'end_date' => '2023-05-15'],
                // on holiday before the shift - should be available
                2 => ['user_id' => $users[2]->id, 'start_date' => '2023-05-05', 'end_date' => '2023-05-14'],
                // on holiday after the shift - should be available
                3 => ['user_id' => $users[3]->id, 'start_date' => '2023-05-16', 'end_date' => '2023-05-25'],
                // remaining users don't have a vacation set
            }
        ))
        ->create();

    $showOnlyAvailableValues = [true, false];
    foreach ($showOnlyAvailableValues as $showOnlyAvailable) {
        $availableUsers = $this->getAvailableUsersForShift->execute(
            shift: $locations[1]->shifts[0],
            date: Carbon::parse('2023-05-15'),
            showOnlyAvailable: $showOnlyAvailable,
            showOnlyResponsibleBros: false,
            hidePublishers: false,
            showOnlyElders: false,
            showOnlyMinisterialServants: false,
        );

        expect($availableUsers)->toHaveCount($showOnlyAvailable ? 3 : $users->count());

        foreach ($chosenUsers as $chosenUser) {
            expect($availableUsers->contains(fn (User $user) => $user->getKey() === $chosenUser->getKey()))->toBeTrue();
        }
    }
});

test('show only responsible brothers', function () {
    $locations = Location::factory()
        ->state(['max_volunteers' => 3])
        ->count(2)
        ->has(Shift::factory()->everyDay9am())
        ->create();

    $locations->load('shifts');

    /** @var Collection<int, Collection<int, User>> $users */
    $users = User::factory()->state(['responsible_brother' => false])->enabled()->count(5)->create()->chunk(3);

    /** @var Collection<int, Collection<int, User>> $responsibleBros */
    $responsibleBros = User::factory()->responsibleBrother()->count(3)->create()->chunk(2);

    $attachedUsers = $users->get(1)->merge($responsibleBros->get(1));
    // 3 users, 1 of which is a responsible brother
    $remainingUsers = $users->get(0)->merge($responsibleBros->get(0));

    // 5 users, 2 of which are responsible brothers
    $dateRange = collect();
    $attachedUsers->each(fn (User $user) => $dateRange
        ->push([
            'shift_date' => '2023-05-15',
            'shift_id' => $locations[0]->shifts[0]->id,
            'user_id' => $user->id,
        ])
    );

    ShiftUser::factory()
        ->forEachSequence(...$dateRange->toArray())
        ->create();

    $availableUsers = $this->getAvailableUsersForShift->execute(
        shift: $locations[1]->shifts[0],
        date: Carbon::parse('2023-05-15'),
        showOnlyAvailable: true,
        showOnlyResponsibleBros: true,
        hidePublishers: false,
        showOnlyElders: false,
        showOnlyMinisterialServants: false,
    );

    // Make sure all returned users are responsible brothers
    expect($availableUsers->filter(fn (User $user) => $user->responsible_brother === true))->toHaveCount($availableUsers->count());

    /** @var User $availableUser */
    foreach ($availableUsers as $availableUser) {
        expect($remainingUsers->contains(fn (User $user) => $user->getKey() === $availableUser->getKey()))->toBeTrue();
    }
});

test('show only pioneers', function () {
    $locations = Location::factory()
        ->state(['max_volunteers' => 3])
        ->count(2)
        ->has(Shift::factory()->everyDay9am())
        ->create();

    $locations->load('shifts');

    /** @var Collection<int, Collection<int, User>> $publishers */
    $publishers = User::factory()->count(5)->publisher()->create()->chunk(3);

    /** @var Collection<int, Collection<int, User>> $pioneers */
    $pioneers = User::factory()->pioneer()->count(3)->create()->chunk(2);

    $attachedUsers = $publishers->get(1)->merge($pioneers->get(1));
    // 3 users, 1 of which is a pioneer
    $remainingUsers = $publishers->get(0)->merge($pioneers->get(0));

    // 5 users, 2 of which are pioneers
    $dateRange = collect();
    $attachedUsers->each(fn (User $user) => $dateRange
        ->push([
            'shift_date' => '2023-05-15',
            'shift_id' => $locations[0]->shifts[0]->id,
            'user_id' => $user->id,
        ])
    );

    ShiftUser::factory()
        ->forEachSequence(...$dateRange->toArray())
        ->create();

    $availableUsers = $this->getAvailableUsersForShift->execute(
        shift: $locations[1]->shifts[0],
        date: Carbon::parse('2023-05-15'),
        showOnlyAvailable: true,
        showOnlyResponsibleBros: false,
        hidePublishers: true,
        showOnlyElders: false,
        showOnlyMinisterialServants: false,
    );

    expect($availableUsers->filter(fn (User $user) => $user->serving_as !== 'publisher'))->toHaveCount($availableUsers->count());

    /** @var User $availableUser */
    foreach ($availableUsers as $availableUser) {
        expect($remainingUsers->contains(fn (User $user) => $user->getKey() === $availableUser->getKey()))->toBeTrue();
    }
});

test('show only elders', function () {
    $locations = Location::factory()
        ->state(['max_volunteers' => 3])
        ->count(2)
        ->has(Shift::factory()->everyDay9am())
        ->create();

    $locations->load('shifts');

    /** @var Collection<int, Collection<int, User>> $elders */
    $elders = User::factory()->count(5)->elder()->create()->chunk(3);

    /** @var Collection<int, Collection<int, User>> $nonElders */
    $nonElders = User::factory()->enabled()->state(['appointment' => null])->count(3)->create()->chunk(2);

    $attachedUsers = $elders->get(1)->merge($nonElders->get(1));
    // 3 users, 1 of which is an elder
    $remainingUsers = $elders->get(0)->merge($nonElders->get(0));

    // 5 users, 2 of which are elders
    $dateRange = collect();
    $attachedUsers->each(fn (User $user) => $dateRange
        ->push([
            'shift_date' => '2023-05-15',
            'shift_id' => $locations[0]->shifts[0]->id,
            'user_id' => $user->id,
        ])
    );

    ShiftUser::factory()
        ->forEachSequence(...$dateRange->toArray())
        ->create();

    $availableUsers = $this->getAvailableUsersForShift->execute(
        shift: $locations[1]->shifts[0],
        date: Carbon::parse('2023-05-15'),
        showOnlyAvailable: true,
        showOnlyResponsibleBros: false,
        hidePublishers: false,
        showOnlyElders: true,
        showOnlyMinisterialServants: false,
    );

    expect($availableUsers->filter(fn (User $user) => $user->appointment === 'elder'))->toHaveCount($availableUsers->count());

    /** @var User $availableUser */
    foreach ($availableUsers as $availableUser) {
        expect($remainingUsers->contains(fn (User $user) => $user->getKey() === $availableUser->getKey()))->toBeTrue();
    }
});

test('show only ministerial servants', function () {
    $locations = Location::factory()
        ->state(['max_volunteers' => 3])
        ->count(2)
        ->has(Shift::factory()->everyDay9am())
        ->create();

    $locations->load('shifts');

    /** @var Collection<int, Collection<int, User>> $mSs */
    $mSs = User::factory()->count(5)->ministerialServant()->create()->chunk(3);

    /** @var Collection<int, Collection<int, User>> $nonMSs */
    $nonMSs = User::factory()->enabled()->state(['appointment' => null])->count(3)->create()->chunk(2);

    $attachedUsers = $mSs->get(1)->merge($nonMSs->get(1));
    // 3 users, 1 of which is an MS
    $remainingUsers = $mSs->get(0)->merge($nonMSs->get(0));

    // 5 users, 2 of which are MSs
    $dateRange = collect();
    $attachedUsers->each(fn (User $user) => $dateRange
        ->push([
            'shift_date' => '2023-05-15',
            'shift_id' => $locations[0]->shifts[0]->id,
            'user_id' => $user->id,
        ])
    );

    ShiftUser::factory()
        ->forEachSequence(...$dateRange->toArray())
        ->create();

    $availableUsers = $this->getAvailableUsersForShift->execute(
        shift: $locations[1]->shifts[0],
        date: Carbon::parse('2023-05-15'),
        showOnlyAvailable: true,
        showOnlyResponsibleBros: false,
        hidePublishers: false,
        showOnlyElders: false,
        showOnlyMinisterialServants: true,
    );

    expect($availableUsers->filter(fn (User $user) => $user->appointment === 'ministerial servant'))->toHaveCount($availableUsers->count());

    /** @var User $availableUser */
    foreach ($availableUsers as $availableUser) {
        expect($remainingUsers->contains(fn (User $user) => $user->getKey() === $availableUser->getKey()))->toBeTrue();
    }
});

test('show only appointed brothers', function () {
    $locations = Location::factory()
        ->state(['max_volunteers' => 4])
        ->count(2)
        ->has(Shift::factory()->everyDay9am())
        ->create();

    $locations->load('shifts');

    /** @var Collection<int, Collection<int, User>> $appointedBros */
    $appointedBros = User::factory()
        ->count(6)
        ->sequence(['appointment' => 'elder'], ['appointment' => 'ministerial servant'])
        ->create()
        ->chunk(3);

    /** @var Collection<int, Collection<int, User>> $nonAppointed */
    $nonAppointed = User::factory()
        ->male()
        ->enabled()
        ->state(['appointment' => null])
        ->count(3)
        ->create()
        ->chunk(2);

    $attachedUsers = $appointedBros->get(1)->merge($nonAppointed->get(1));
    // 4 users, 3 of which are appointed brothers
    $remainingUsers = $appointedBros->get(0)->merge($nonAppointed->get(0));

    // 5 users, 3 of which are appointed brothers
    $dateRange = collect();
    $attachedUsers->each(fn (User $user) => $dateRange
        ->push([
            'shift_date' => '2023-05-15',
            'shift_id' => $locations[0]->shifts[0]->id,
            'user_id' => $user->id,
        ])
    );

    ShiftUser::factory()
        ->forEachSequence(...$dateRange->toArray())
        ->create();

    $availableUsers = $this->getAvailableUsersForShift->execute(
        shift: $locations[1]->shifts[0],
        date: Carbon::parse('2023-05-15'),
        showOnlyAvailable: true,
        showOnlyResponsibleBros: false,
        hidePublishers: false,
        showOnlyElders: true,
        showOnlyMinisterialServants: true,
    );

    expect($availableUsers->filter(
        fn (User $user) => $user->appointment === 'elder' || $user->appointment === 'ministerial servant'))->toHaveCount($availableUsers->count());

    /** @var User $availableUser */
    foreach ($availableUsers as $availableUser) {
        expect($remainingUsers->contains(fn (User $user) => $user->getKey() === $availableUser->getKey()))->toBeTrue();
    }
});

test('toggle all user filters', function () {
    $locations = Location::factory()
        ->state(['max_volunteers' => 5])
        ->count(2)
        ->has(Shift::factory()->everyDay9am())
        ->create();

    $locations->load('shifts');

    /** @var Collection<int, Collection<int, User>> $nonRegular */
    $nonRegular = User::factory()
        ->count(8)
        ->responsibleBrother()
        ->pioneer()
        ->sequence(
            ['appointment' => 'elder'],
            ['appointment' => 'ministerial servant'],
        )
        ->create()
        ->chunk(4);

    /** @var Collection<int, Collection<int, User>> $regular */
    $regular = User::factory()
        ->male()
        ->publisher()
        ->state(['responsible_brother' => false, 'appointment' => null])
        ->count(3)
        ->create()
        ->chunk(2);

    $attachedUsers = $nonRegular->get(1)->merge($regular->get(1));
    // 4 users, 3 of which are appointed brothers
    $remainingUsers = $nonRegular->get(0)->merge($regular->get(0));

    // 5 users, 3 of which are appointed brothers
    $dateRange = collect();
    $attachedUsers->each(fn (User $user) => $dateRange
        ->push([
            'shift_date' => '2023-05-15',
            'shift_id' => $locations[0]->shifts[0]->id,
            'user_id' => $user->id,
        ])
    );

    ShiftUser::factory()
        ->forEachSequence(...$dateRange->toArray())
        ->create();

    $availableUsers = $this->getAvailableUsersForShift->execute(
        shift: $locations[1]->shifts[0],
        date: Carbon::parse('2023-05-15'),
        showOnlyAvailable: true,
        showOnlyResponsibleBros: true,
        hidePublishers: true,
        showOnlyElders: true,
        showOnlyMinisterialServants: true,
    );

    expect($availableUsers->filter(
        fn (User $user) => in_array($user->appointment, ['elder', 'ministerial servant'], true)
            && $user->serving_as !== 'publisher'
            && $user->responsible_brother
    ))->toHaveCount($availableUsers->count());

    /** @var User $availableUser */
    foreach ($availableUsers as $availableUser) {
        expect($remainingUsers->contains(fn (User $user) => $user->getKey() === $availableUser->getKey()))->toBeTrue();
    }

    // Make sure the correct users are returned when filters are removed
    $availableUsers = $this->getAvailableUsersForShift->execute(
        shift: $locations[1]->shifts[0],
        date: Carbon::parse('2023-05-15'),
        showOnlyAvailable: true,
        showOnlyResponsibleBros: false,
        hidePublishers: false,
        showOnlyElders: false,
        showOnlyMinisterialServants: false,
    );

    expect($availableUsers->filter(
        fn (User $user) => (
            in_array($user->appointment, ['elder', 'ministerial servant', null], true)
            && in_array($user->serving_as, ['field missionary', 'special pioneer', 'bethel family member', 'regular pioneer', 'publisher'], true)
            && ($user->responsible_brother || ! $user->responsible_brother) // seems redundant but it can be both
        )
    ))->toHaveCount($availableUsers->count());

    /** @var User $availableUser */
    foreach ($availableUsers as $availableUser) {
        expect($remainingUsers->contains(fn (User $user) => $user->getKey() === $availableUser->getKey()))->toBeTrue();
    }
});

test('last shift details all come from the most recent shift', function () {
    $user = User::factory()->enabled()->create();
    $userWithoutShifts = User::factory()->enabled()->create();

    $morningShift = Shift::factory()
        ->everyDay9am()
        ->for(Location::factory()->state(['name' => 'Morning Location']))
        ->create();
    $afternoonShift = Shift::factory()
        ->everyDay9am()
        ->for(Location::factory()->state(['name' => 'Afternoon Location']))
        ->create(['start_time' => '15:00:00', 'end_time' => '18:00:00']);

    // The older shift starts later in the day than the most recent one, so its time must not be paired with the newer date
    ShiftUser::factory()
        ->forEachSequence(
            ['user_id' => $user->id, 'shift_id' => $afternoonShift->id, 'shift_date' => '2023-05-01'],
            ['user_id' => $user->id, 'shift_id' => $morningShift->id, 'shift_date' => '2023-05-08'],
        )
        ->create();

    $findUsers = fn () => $this->getAvailableUsersForShift->execute(
        shift: $morningShift,
        date: Carbon::parse('2023-05-15'),
        showOnlyAvailable: false,
        showOnlyResponsibleBros: false,
        hidePublishers: false,
        showOnlyElders: false,
        showOnlyMinisterialServants: false,
    )->keyBy('id');

    $availableUsers = $findUsers();

    expect($availableUsers)->toHaveCount(2)
        ->and($availableUsers[$user->id])
        ->last_shift_date->toBe('2023-05-08')
        ->last_shift_start_time->toBe('09:00:00')
        ->last_location_name->toBe('Morning Location')
        ->and($availableUsers[$userWithoutShifts->id])
        ->last_shift_date->toBeNull()
        ->last_shift_start_time->toBeNull()
        ->last_location_name->toBeNull();

    // With two shifts on the most recent date, the one that starts later is the last shift
    ShiftUser::factory()->create([
        'user_id' => $user->id, 'shift_id' => $afternoonShift->id, 'shift_date' => '2023-05-08',
    ]);

    $availableUsers = $findUsers();

    expect($availableUsers)->toHaveCount(2)
        ->and($availableUsers[$user->id])
        ->last_shift_date->toBe('2023-05-08')
        ->last_shift_start_time->toBe('15:00:00')
        ->last_location_name->toBe('Afternoon Location');

    // Upcoming shifts count too: the last shift is the most recently rostered one, even if it is after the viewed date
    ShiftUser::factory()->create([
        'user_id' => $user->id, 'shift_id' => $morningShift->id, 'shift_date' => '2023-06-01',
    ]);

    expect($findUsers()[$user->id])
        ->last_shift_date->toBe('2023-06-01')
        ->last_shift_start_time->toBe('09:00:00')
        ->last_location_name->toBe('Morning Location');
});

test('the last shift ignores disabled shifts and shifts at disabled locations', function () {
    $user = User::factory()->enabled()->create();
    $userWithOnlyDisabledShifts = User::factory()->enabled()->create();

    $enabledShift = Shift::factory()->everyDay9am()->for(Location::factory()->state(['name' => 'Enabled Location']))->create();
    $disabledShift = Shift::factory()->everyDay9am()->for(Location::factory())->create(['is_enabled' => false]);
    $shiftAtDisabledLocation = Shift::factory()->everyDay9am()->for(Location::factory()->state(['is_enabled' => false]))->create();

    ShiftUser::factory()
        ->forEachSequence(
            ['user_id' => $user->id, 'shift_id' => $enabledShift->id, 'shift_date' => '2023-05-01'],
            ['user_id' => $user->id, 'shift_id' => $disabledShift->id, 'shift_date' => '2023-05-02'],
            ['user_id' => $user->id, 'shift_id' => $shiftAtDisabledLocation->id, 'shift_date' => '2023-05-03'],
            ['user_id' => $userWithOnlyDisabledShifts->id, 'shift_id' => $disabledShift->id, 'shift_date' => '2023-05-02'],
        )
        ->create();

    $availableUsers = $this->getAvailableUsersForShift->execute(
        shift: $enabledShift,
        date: Carbon::parse('2023-05-15'),
        showOnlyAvailable: false,
        showOnlyResponsibleBros: false,
        hidePublishers: false,
        showOnlyElders: false,
        showOnlyMinisterialServants: false,
    )->keyBy('id');

    expect($availableUsers[$user->id])
        ->last_shift_date->toBe('2023-05-01')
        ->last_location_name->toBe('Enabled Location')
        ->and($availableUsers[$userWithOnlyDisabledShifts->id]->last_shift_date)->toBeNull();
});

test('a volunteer with several holidays is listed once, and only when none covers the date', function () {
    $this->settings->enableUserAvailability = true;
    $this->settings->save();

    $shift = Shift::factory()->everyDay9am()->for(Location::factory())->create();
    $user = User::factory()->enabled()->has(UserAvailability::factory()->weekdays9To5(), 'availability')->create();
    UserVacation::factory()
        ->forEachSequence(
            ['user_id' => $user->id, 'start_date' => '2023-05-01', 'end_date' => '2023-05-03'],
            ['user_id' => $user->id, 'start_date' => '2023-05-16', 'end_date' => '2023-05-17'],
        )
        ->create();

    $listedOn = fn (string $date) => $this->getAvailableUsersForShift->execute(
        shift: $shift,
        date: Carbon::parse($date),
        showOnlyAvailable: true,
        showOnlyResponsibleBros: false,
        hidePublishers: false,
        showOnlyElders: false,
        showOnlyMinisterialServants: false,
    );

    expect($listedOn('2023-05-15'))->toHaveCount(1)
        ->and($listedOn('2023-05-15')->first()->is_on_holiday)->toBeFalse()
        ->and($listedOn('2023-05-16'))->toBeEmpty()
        ->and($listedOn('2023-05-17'))->toBeEmpty()
        ->and($listedOn('2023-05-18'))->toHaveCount(1);
});

test('volunteers can be limited to those who chose the location, or have not chosen any', function (bool $isEnabled, bool $showOnlyThoseWhoChoseLocation, array $expected) {
    $this->settings->enableUserAvailability = false;
    $this->settings->enableUserLocationChoices = $isEnabled;
    $this->settings->save();

    [$location, $otherLocation] = Location::factory()->count(2)->state(['requires_brother' => false])->has(Shift::factory()->everyDay9am())->create();
    User::factory()->enabled()->create(['name' => 'Chose it'])->rosterLocations()->attach([$location->id, $otherLocation->id]);
    User::factory()->enabled()->create(['name' => 'Chose another'])->rosterLocations()->attach($otherLocation);
    User::factory()->enabled()->create(['name' => 'Chose none']);

    // The Available filter must not bring the location choice back: it can't be turned off while availability is off.
    foreach ([true, false] as $showOnlyAvailable) {
        $volunteers = $this->getAvailableUsersForShift->execute(
            shift: $location->shifts->first(),
            date: Carbon::parse('2023-05-15'),
            showOnlyAvailable: $showOnlyAvailable,
            showOnlyResponsibleBros: false,
            hidePublishers: false,
            showOnlyElders: false,
            showOnlyMinisterialServants: false,
            showOnlyThoseWhoChoseLocation: $showOnlyThoseWhoChoseLocation,
        );

        expect($volunteers->pluck('name')->sort()->values()->all())->toBe($expected);
    }
})->with([
    'filter on' => [true, true, ['Chose it', 'Chose none']],
    'filter off' => [true, false, ['Chose another', 'Chose it', 'Chose none']],
    'location choices turned off' => [false, true, ['Chose another', 'Chose it', 'Chose none']],
]);

test('the locations volunteers chose are listed by name, without disabled ones', function () {
    $this->settings->enableUserAvailability = false;
    $this->settings->enableUserLocationChoices = true;
    $this->settings->save();

    [$market, $beach, $closed] = Location::factory()
        ->count(3)
        ->state(['requires_brother' => false])
        ->state(new Sequence(['name' => 'Market'], ['name' => 'Beach'], ['name' => 'Closed', 'is_enabled' => false]))
        ->create();
    $shift = Shift::factory()->everyDay9am()->for($market)->create();

    $admin = User::factory()->adminRoleUser()->create();
    $choseSeveral = User::factory()->enabled()->create();
    $choseSeveral->rosterLocations()->attach([$market->id, $beach->id, $closed->id]);
    $choseOnlyDisabled = User::factory()->enabled()->create();
    $choseOnlyDisabled->rosterLocations()->attach($closed);

    $volunteers = fn () => $this->actingAs($admin)
        ->getJson(route('admin.available-users-for-shift', [
            'shift' => $shift,
            'date' => '2023-05-15',
            'showOnlyThoseWhoChoseLocation' => 1,
        ]))
        ->assertOk()
        ->collect()
        ->keyBy('id');

    // Someone whose only choice is disabled is treated like someone who has not chosen any.
    expect($volunteers()[$choseSeveral->id]['roster_locations'])->toBe([
        ['id' => $beach->id, 'name' => 'Beach'],
        ['id' => $market->id, 'name' => 'Market'],
    ])->and($volunteers()[$choseOnlyDisabled->id]['roster_locations'])->toBe([]);

    $this->settings->enableUserLocationChoices = false;
    $this->settings->save();

    expect($volunteers()[$choseSeveral->id])->not->toHaveKey('roster_locations');
});

<?php

namespace App\Http\Controllers;

use App\Actions\GetAvailableShiftsCount;
use App\Actions\GetLocationsForShifts;
use App\Actions\GetMaxShiftReservationDateAllowed;
use App\Actions\GetUserShiftsData;
use App\Data\AvailableShiftMetaData;
use App\Data\AvailableShiftsData;
use App\Data\DayShiftsData;
use App\Data\LocationData;
use App\Models\User;
use Bugsnag\BugsnagLaravel\Facades\Bugsnag;
use Carbon\Carbon;
use Carbon\Exceptions\InvalidFormatException;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

class AvailableShiftsController extends Controller
{
    public function __construct(
        private readonly GetLocationsForShifts $getLocationsForShifts,
        private readonly GetUserShiftsData $getUserShiftsData,
        private readonly GetAvailableShiftsCount $getAvailableShiftsCount,
        private readonly GetMaxShiftReservationDateAllowed $getMaxShiftReservationDateAllowed
    ) {}

    /**
     * With `?day_only=1` it returns the chosen day's locations, and the free places for the rest of that month, so the
     * calendar shows what other people have booked. It leaves out the volunteer's own shifts, and other months.
     */
    public function __invoke(Request $request, string $shiftDate)
    {
        $user = $request->user();
        $endDate = $this->getMaxShiftReservationDateAllowed->execute()->endOfDay();
        $formattedEndDate = $endDate->toDateString();

        $returnData = [
            'locations' => [],
            'shifts' => [],
            'freeShifts' => [],
            'maxDateReservation' => $formattedEndDate,
        ];

        try {
            $selectedDate = Carbon::parse($shiftDate)->endOfDay();
            if ($selectedDate->isAfter($endDate)) {
                return $returnData;
            }
        } catch (InvalidFormatException $e) {
            Bugsnag::notifyException($e);

            return $returnData;
        }

        // Locations are the list of locations in the 'accordion' menu
        $locations = $this->getLocationsForShifts->execute(
            date: $selectedDate->toDateString(),
            user: $user,
            userFields: [
                'uuid',
                'name',
                'gender',
                'mobile_phone',
            ],
        );

        if ($request->boolean('day_only')) {
            $firstDate = $selectedDate->copy()->startOfMonth()->max(Carbon::today());
            $lastDate = $selectedDate->copy()->endOfMonth()->min($endDate);

            return DayShiftsData::from([
                'locations' => LocationData::collect($locations),
                'freeShifts' => $this->getFreeShifts($user, $firstDate->toDateString(), $lastDate->toDateString()),
                'maxDateReservation' => $formattedEndDate,
            ]);
        }

        $formattedStartDate = Carbon::today()->endOfDay()->format('Y-m-d');
        $shifts = $this->getUserShiftsData->execute($formattedStartDate, $formattedEndDate, $user);

        return AvailableShiftsData::from([
            'locations' => LocationData::collect($locations),
            'shifts' => $shifts,
            'freeShifts' => $this->getFreeShifts($user, $formattedStartDate, $formattedEndDate),
            'maxDateReservation' => $formattedEndDate,
        ]);
    }

    /**
     * Restricted volunteers are not told which days have free places.
     *
     * @return Collection<string, AvailableShiftMetaData> Keyed by date
     */
    private function getFreeShifts(User $user, string $startDate, string $endDate): Collection
    {
        return $user->is_unrestricted
            ? $this->getAvailableShiftsCount->execute($startDate, $endDate)
            : collect();
    }
}

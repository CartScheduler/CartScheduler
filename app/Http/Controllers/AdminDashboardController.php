<?php

namespace App\Http\Controllers;

use App\Actions\GetHolidayAssignmentIssues;
use App\Actions\GetNotificationStats;
use App\Actions\GetOutstandingReportCount;
use App\Actions\GetQueueStatus;
use App\Actions\GetShiftFilledData;
use App\Data\FilledShiftData;
use App\Enums\CacheKey;
use App\Models\Location;
use App\Models\User;
use App\Settings\GeneralSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Validator;
use Inertia\Inertia;

class AdminDashboardController extends Controller
{
    private const string OPEN_ON_DATE_KEY = 'admin_dashboard_open_on_date';

    private const string OPEN_ON_ASSIGNMENT_KEY = 'admin_dashboard_open_on_assignment';

    public function __invoke(
        Request $request,
        GetShiftFilledData $shiftFilledData,
        GetOutstandingReportCount $getOutstandingReportCount,
        GeneralSettings $settings,
        GetHolidayAssignmentIssues $getHolidayAssignmentIssues,
    ) {
        if ($request->has('date')) {
            return $this->redirectWithoutDate($request);
        }

        $canEditSettings = in_array($request->user()->getKey(), $settings->allowedSettingsUsers, true);

        return Inertia::render('Admin/Dashboard', [
            'assignmentIssues' => $settings->enableUserAvailability ? $getHolidayAssignmentIssues->counts() : null,
            'openOnDate' => $request->session()->get(self::OPEN_ON_DATE_KEY),
            'openOnAssignment' => $request->session()->get(self::OPEN_ON_ASSIGNMENT_KEY),
            // Live (uncached) so failures and queue problems show straight away.
            'notificationStats' => $canEditSettings ? app(GetNotificationStats::class)->execute() : null,
            'queueStatus' => $canEditSettings ? app(GetQueueStatus::class)->execute() : null,
            'totalUsers' => Cache::flexible(
                key: CacheKey::TotalUsers,
                ttl: [7200, 10800],
                callback: static fn () => User::all()->count()
            ),
            'totalLocations' => Cache::flexible(
                key: CacheKey::TotalLocations,
                ttl: [60, 300],
                callback: static fn () => Location::all()->count()
            ),
            'shiftFilledData' => Cache::flexible(
                key: CacheKey::ShiftFilledData,
                ttl: [7200, 10800],
                callback: static fn () => FilledShiftData::collect($shiftFilledData->execute('fortnight'))
            ),
            'outstandingReports' => Cache::flexible(
                key: CacheKey::OutstandingReports,
                ttl: [7200, 10800],
                callback: static fn () => $getOutstandingReportCount->execute()
            ),
        ]);
    }

    /**
     * `?date=YYYY-MM-DD` opens the dashboard on that day, e.g. from the Assignment issues page. With `&shift=` and
     * `&volunteer=` (their ids) it also opens that shift and highlights the volunteer. These are flashed and the browser sent to the plain dashboard URL, so the parameters never enter the browser history: a refresh
     * opens on today, Back returns to the previous page, and the deferred props are requested once, from the final
     * URL. Changing the URL on the client raced the deferred-props request and added history entries.
     */
    private function redirectWithoutDate(Request $request): RedirectResponse
    {
        $redirect = redirect()->route('admin.dashboard', $request->except('date', 'shift', 'volunteer'));

        if (Validator::make($request->only('date'), ['date' => ['string', 'date_format:Y-m-d']])->fails()) {
            return $redirect;
        }

        $redirect->with(self::OPEN_ON_DATE_KEY, $request->string('date')->toString());

        $assignment = Validator::make($request->only('shift', 'volunteer'), [
            'shift' => ['required', 'integer'],
            'volunteer' => ['required', 'integer'],
        ]);

        return $assignment->passes()
            ? $redirect->with(self::OPEN_ON_ASSIGNMENT_KEY, [
                'shiftId' => $request->integer('shift'),
                'volunteerId' => $request->integer('volunteer'),
            ])
            : $redirect;
    }
}

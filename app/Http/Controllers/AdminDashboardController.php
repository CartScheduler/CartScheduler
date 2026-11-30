<?php

namespace App\Http\Controllers;

use App\Actions\GetHolidayAssignmentIssues;
use App\Actions\GetNotificationStats;
use App\Actions\GetOutstandingReportCount;
use App\Actions\GetQueueStatus;
use App\Actions\GetShiftFilledData;
use App\Data\AssignmentIssueCountsData;
use App\Data\FilledShiftData;
use App\Enums\CacheKey;
use App\Models\Location;
use App\Models\User;
use App\Settings\GeneralSettings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Inertia\Inertia;

class AdminDashboardController extends Controller
{
    public function __invoke(
        Request $request,
        GetShiftFilledData $shiftFilledData,
        GetOutstandingReportCount $getOutstandingReportCount,
        GeneralSettings $settings,
        GetHolidayAssignmentIssues $getHolidayAssignmentIssues,
    ) {
        $canEditSettings = in_array($request->user()->getKey(), $settings->allowedSettingsUsers, true);

        return Inertia::render('Admin/Dashboard', [
            // Live (uncached): an issue must leave the panel as soon as it is resolved.
            'assignmentIssues' => $settings->enableUserAvailability
                ? new AssignmentIssueCountsData(
                    open: $getHolidayAssignmentIssues->count(),
                    next_7_days: $getHolidayAssignmentIssues->countWithinDays(7),
                )
                : null,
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
}

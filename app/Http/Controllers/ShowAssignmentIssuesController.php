<?php

namespace App\Http\Controllers;

use App\Actions\GetHolidayAssignmentIssues;
use App\Data\AssignmentIssueData;
use App\Models\ShiftUser;
use App\Settings\GeneralSettings;
use Inertia\Inertia;
use Inertia\Response;

class ShowAssignmentIssuesController extends Controller
{
    public function __invoke(GeneralSettings $settings, GetHolidayAssignmentIssues $getHolidayAssignmentIssues): Response
    {
        abort_unless($settings->enableUserAvailability, 404);

        $issues = $getHolidayAssignmentIssues->execute();
        $otherVolunteers = $getHolidayAssignmentIssues->otherVolunteersFor($issues);

        return Inertia::render('Admin/AssignmentIssues/List', [
            'issues' => $issues
                ->map(fn (ShiftUser $assignment) => AssignmentIssueData::fromHolidayIssue($assignment, $otherVolunteers[$assignment->id] ?? []))
                ->values(),
        ]);
    }
}

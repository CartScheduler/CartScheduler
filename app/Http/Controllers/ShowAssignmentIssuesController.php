<?php

namespace App\Http\Controllers;

use App\Actions\GetHolidayAssignmentIssues;
use App\Data\AssignmentIssueData;
use App\Models\ShiftUser;
use App\Settings\GeneralSettings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

class ShowAssignmentIssuesController extends Controller
{
    public function __invoke(GeneralSettings $settings, GetHolidayAssignmentIssues $getHolidayAssignmentIssues): Response
    {
        abort_unless($settings->enableUserAvailability, 404);

        $issues = $getHolidayAssignmentIssues->execute();

        $otherVolunteers = $this->otherVolunteersByShiftAndDate($issues);

        return Inertia::render('Admin/AssignmentIssues/List', [
            'issues' => $issues
                ->map(fn (ShiftUser $assignment) => AssignmentIssueData::fromHolidayIssue(
                    $assignment,
                    collect($otherVolunteers[$this->shiftKey($assignment)] ?? [])
                        ->reject(fn (array $volunteer) => $volunteer['id'] === $assignment->user_id)
                        ->pluck('name')
                        ->values()
                        ->all(),
                ))
                ->values(),
        ]);
    }

    /**
     * Everyone on each affected shift, fetched in one query.
     *
     * @param  iterable<ShiftUser>  $issues
     * @return array<string, array<int, array{id: int, name: string}>>
     */
    private function otherVolunteersByShiftAndDate(iterable $issues): array
    {
        $keys = collect($issues)->map(fn (ShiftUser $assignment) => [
            'shift_id' => $assignment->shift_id,
            'shift_date' => Carbon::parse($assignment->shift_date)->toDateString(),
        ])->unique(fn (array $key) => $key['shift_id'].'|'.$key['shift_date']);

        if ($keys->isEmpty()) {
            return [];
        }

        return ShiftUser::query()
            ->with('user:id,name')
            ->where(fn (Builder $query) => $keys->each(fn (array $key) => $query->orWhere(fn (Builder $query) => $query
                ->where('shift_id', $key['shift_id'])
                ->whereDate('shift_date', $key['shift_date']))))
            ->get()
            ->groupBy(fn (ShiftUser $assignment) => $this->shiftKey($assignment))
            ->map(fn ($assignments) => $assignments
                ->sortBy(fn (ShiftUser $assignment) => $assignment->user->name)
                ->map(fn (ShiftUser $assignment) => ['id' => $assignment->user_id, 'name' => $assignment->user->name])
                ->values()
                ->all())
            ->all();
    }

    private function shiftKey(ShiftUser $assignment): string
    {
        return $assignment->shift_id.'|'.Carbon::parse($assignment->shift_date)->toDateString();
    }
}

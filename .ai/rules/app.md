---
paths:
  - 'app/**'
---

# App

## Dates are plain dates in the site's time zone, never UTC
shift_date, available_from, available_to and Holidays are calendar dates, and shift times are clock times, where the site is (APP_TIMEZONE). Do not convert them to UTC: an early shift would move to the day before. Requests must send dates as plain Y-m-d, so validate them with `date_format:Y-m-d`, not `date`: that also accepts a time with an offset, which can be another day here. Moments such as created_at and sent_at are saved in the site's time zone too, and are sent to the browser with their offset. tests/Feature/App/SiteTimeZoneTest.php checks moments when the date differs from UTC.

Related trap when verifying: CI copies `.env.example`, which sets `APP_TIMEZONE=UTC`. Local development uses `.env`, which sets `Australia/Melbourne`. A date-sensitive test can therefore pass locally and fail only on CI. The same two files also disagree on `CA_SHIFT_RESERVATION_DURATION` (1 MONTH vs 6 WEEK) and `CA_MAX_VOLUNTEERS_PER_SHIFT` (4 vs 5).

To reproduce CI's environment locally (use the compose service name: the container name comes from the checkout's folder, e.g. `cartscheduler-laravel.test-1`, so a hard-coded container name breaks in other checkouts):

    docker compose exec -e APP_TIMEZONE=UTC laravel.test php artisan test

## Domain terms live in GLOSSARY.md
The domain terms (Holiday, Availability, Assignment, Assignment source, Assignment issue, Release Period, Reservation Window) and the words to avoid are defined in GLOSSARY.md at the repo root. Read it before naming things or writing UI copy. The code names differ from some terms: a Holiday is the UserVacation model (user_vacations table), Availability is UserAvailability, and an Assignment is a ShiftUser row (shift_user table).

## Assignment issue: what the Holiday reason matches
The Holiday reason (see GLOSSARY.md) matches an assignment dated today or later, for an enabled volunteer, on an enabled shift at an enabled location, whose date falls inside one of that volunteer's Holidays. The shift must also run on that date (its weekday ticked, and the date within available_from and available_to), because the dashboard shows no other shifts and the issue could not be cleared from there. Self-booked assignments count too. Holiday end_date is stored as end of day, so test date matching under APP_TIMEZONE=UTC too.

## Assignment issues never unassign the volunteer, and are never dismissed
Volunteers may always add a Holiday, even over shifts they are assigned to. The app must not remove the volunteer from the shift; a scheduler chooses the replacement. Saving a Holiday shows the usual flash message only. The list of Assignment issues is computed from current data: an issue goes away only when the volunteer is removed from the shift, the Holiday changes, or the shift date passes. Moving the volunteer to another shift does not clear it: the dashboard's Move keeps the same date. There is no dismiss action; if the Holiday is wrong, an admin corrects the Holiday.

## Booking during a Holiday
A volunteer cannot book a shift during their own Holiday: the booking is blocked and they are told to change the Holiday first. An admin assigning a volunteer who is on a Holiday sees an "On holiday" label beside the name and a warning, but may continue.

## Shift assignment provenance: assigned_by plus assignment_source
Each shift_user row records assigned_by (the user who made the assignment; the volunteer's own ID for a self-booking) and assignment_source (self, admin, linked_volunteer), set when the assignment is made. Do not derive the source from the assigner's current role: roles change, and an Admin can also book through the front end. NULL in either column means "unknown" and is only for rows that existed before the columns. Build only the self and admin sources for now; add linked_volunteer together with the linked-volunteers feature, which does not exist yet.

## Holiday features follow the enableUserAvailability setting
Volunteers can only see and edit Holidays when GeneralSettings::enableUserAvailability is on. So everything built on Holidays follows that setting: when it is off, there is no Assignment issues page or dashboard panel, no "On holiday" label, and no booking block or warning. Otherwise a volunteer could be told to fix a Holiday they cannot reach.

## Release Period: code names, and the email trap
Release Period and Reservation Window are defined in GLOSSARY.md. Code also calls the Release Period "outer reservation slice", "released period" and the placeholder `period`.
Trap: the send skips assignments already notified and only looks at the current Release Period, so anyone assigned after their period was released never gets this email.

## Shift Assignments Released skips shifts during a Holiday
The Shift Assignments Released send leaves out any shift dated inside the volunteer's own Holiday (only while enableUserAvailability is on), and the email page preview lists those as "On holiday". The volunteer stays assigned; the shift is an Assignment issue for a scheduler. The Holiday match is ShiftUser::scopeDuringOwnHoliday(), shared with GetHolidayAssignmentIssues; change it there, not in either caller.

## Assignment changes are announced with events, never logged directly
Booking, removing or moving a volunteer must dispatch AssignmentMade or AssignmentRemoved (after the database change); DebounceAssignmentActivity turns these into the shift_reserved / shift_unreserved activity log entries. Do not call activity() for assignment changes, or the 10-minute debounce is bypassed. Any new code that adds or removes a ShiftUser row must dispatch one of these events. ShiftUser deliberately has no LogsActivity trait: it would log every booking twice.

## Assignment activity debouncing needs a real queue and a shared cache
Each change queues RecordAssignmentActivity 10 minutes later; only the latest change for a volunteer, shift and date is logged, and nothing is logged if they end up as they started. With QUEUE_CONNECTION=sync every change is logged straight away. The pending state lives in the default cache, so with several servers the cache must be database or redis: with per-server file caches the jobs cannot see it and every change is logged. A job that finds no pending entry logs its change, so a cache clear can add entries but never lose one.

## Settings users are protected from regular admins
Settings users (GeneralSettings::allowedSettingsUsers) are the admins who may change site settings. Check membership with GeneralSettings::isAllowedSettingsUser(). Every settings endpoint, reads and writes, must check it: controllers use EnsuresAllowedSettingsUser, and the two settings update requests call it from authorize() so the check runs before validation. A regular admin must not be able to change a settings user's email, role, is_enabled or is_unrestricted (UserPolicy::updateAccess, applied by UserRequest::protectSettingsUserAccess and by the edit page, which disables those fields and Delete; and UsersImport keeps is_unrestricted), nor delete one (UserPolicy): changing the email and resetting the password would take the account over, and making them restricted removes their access (RevokesUserAccess). Apply the same check to any new endpoint that changes another user's sign-in details or access.

## Booking checks run inside the reservation lock
Any code that adds, removes or moves a volunteer on a shift must take App\Actions\ReservationLock once and run its checks (already booked, overlapping shift, brother needed, shift full, shift running on the date) and the change inside it; checked outside, two requests at the same moment can both pass. Cache locks are not re-entrant, so never take it again inside. ToggleUserOntoShift takes a validation closure for this; MoveUserToNewShiftRequest skips validation on resolve and the controller calls validateInsideReservationLock(). The lock lives in the default cache, so with several servers the cache must be shared (database or redis). tests/Feature/App/ReservationLockTest.php fakes a booking made just before the checks run.

## The database refuses duplicate assignments
shift_user has a unique constraint on (shift_id, user_id, shift_date), so a volunteer cannot be on the same shift and date twice. It is a safety net, not a replacement for the checks inside the reservation lock. DoShiftReservation turns a violation into the normal "already been taken" validation error, so add bookings through it. The constraint's index also serves the shift_id foreign key, and the (user_id, shift_date) index the user_id one: don't drop either without adding a replacement.

## One rule for whether a shift runs on a date
A shift runs on a date when that weekday is ticked and the date is inside available_from and available_to (both days included, compared as whole dates). Never write this out again. When the date is known in PHP, use the Shift::runningOn($date) scope, or $shift->datesRunningOn() to check loaded shifts against many dates. When the date is shift_user.shift_date, use ShiftUser::whereShiftRunsOnAssignmentDate(), or the onShiftThatRuns() scope to check that the shift and location are enabled too. When the query needs columns from shifts or locations, join them with ShiftUser's joinEnabledShift() scope, which also checks that both are enabled. Shift::weekdayColumn($date) gives only the column name. Last Shift in GetAvailableUsersForShift ignores this rule on purpose: it includes shifts that no longer run. A stored database function was measured at 4 to 6 times slower.

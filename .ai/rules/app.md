---
paths:
  - 'app/**'
---

# App

## Known timezone bugs, and the local/CI timezone split
There are outstanding timezone bugs in the application, flagged 2026-09-11 and not yet diagnosed or fixed. Treat date and time handling as suspect until that work happens, and do not assume existing behaviour here is correct.

Related trap when verifying: CI copies `.env.example`, which sets `APP_TIMEZONE=UTC`. Local development uses `.env`, which sets `Australia/Melbourne`. A date-sensitive test can therefore pass locally and fail only on CI. The same two files also disagree on `CA_SHIFT_RESERVATION_DURATION` (1 MONTH vs 6 WEEK) and `CA_MAX_VOLUNTEERS_PER_SHIFT` (4 vs 5).

To reproduce CI's environment locally (use the compose service name: the container name comes from the checkout's folder, e.g. `cartscheduler-laravel.test-1`, so a hard-coded container name breaks in other checkouts):

    docker compose exec -e APP_TIMEZONE=UTC laravel.test php artisan test

## Holiday is the domain term; the model is UserVacation
A Holiday is a range of whole days (first and last day included) when a volunteer cannot serve. Screens, flash messages and emails say "holiday"; the model and table stay UserVacation / user_vacations. Do not say "vacation", "unavailability" or "leave" to users. Holiday is not Availability (UserAvailability = the weekly hours a volunteer can usually work).

## Assignment issue: the term, and the Holiday reason
An Assignment issue is a shift assignment (ShiftUser) that its volunteer can no longer do, so a scheduler must find a replacement. Each one has a reason. The first reason is Holiday: an assignment dated today or later, for an enabled volunteer, on an enabled shift at an enabled location, whose date falls inside one of that volunteer's Holidays. Self-booked assignments count too. Do not call these "clashes" or "conflicts". Holiday end_date is stored as end of day and the app has known timezone bugs (see the timezone rule), so test date matching under APP_TIMEZONE=UTC too.

## Assignment issues never unassign the volunteer, and are never dismissed
Volunteers may always add a Holiday, even over shifts they are assigned to. The app must not remove the volunteer from the shift; a scheduler chooses the replacement. Saving a Holiday shows the usual flash message only. The list of Assignment issues is computed from current data: an issue goes away only when the volunteer is moved or removed, the Holiday changes, or the shift date passes. There is no dismiss action; if the Holiday is wrong, an admin corrects the Holiday.

## Booking during a Holiday
A volunteer cannot book a shift during their own Holiday: the booking is blocked and they are told to change the Holiday first. An admin assigning a volunteer who is on a Holiday sees an "On holiday" label beside the name and a warning, but may continue.

## Shift assignment provenance: assigned_by plus assignment_source
Decided, not built yet. Each shift_user row records assigned_by (the user who made the assignment; the volunteer's own ID for a self-booking) and assignment_source (self, admin, linked_volunteer), set when the assignment is made. Do not derive the source from the assigner's current role: roles change, and an Admin can also book through the front end. NULL in either column means "unknown" and is only for rows that existed before the columns. Build only the self and admin sources for now; add linked_volunteer together with the linked-volunteers feature, which does not exist yet.

## Holiday features follow the enableUserAvailability setting
Volunteers can only see and edit Holidays when GeneralSettings::enableUserAvailability is on. So everything built on Holidays follows that setting: when it is off, there is no Assignment issues page or dashboard panel, no "On holiday" label, and no booking block or warning. Otherwise a volunteer could be told to fix a Holiday they cannot reach.

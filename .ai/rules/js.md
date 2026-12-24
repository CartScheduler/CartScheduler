---
paths:
  - 'resources/js/**'
---

# Js

## Calendars start the week on the site's "Week starts on" setting
Every calendar starts its week on the day set in Admin → Settings (`GeneralSettings::weekStartsOn`, numbered as `Date.getDay()`: 0 is Sunday; default Monday). It is a site setting, not the viewer's browser locale, because the whole organisation shares one schedule. Sites outside Australia may start on Sunday or Saturday.

It is applied once, through `resources/js/primevue-options.ts`: `main.ts` installs PrimeVue with `primeVueOptions(weekStartsOn)` from the first page, and `followSiteWeekStart()` updates it after each visit. Do not set `first-day-of-week` on individual date pickers, and do not install PrimeVue with options that skip this module. `CalendarWeekStart.test.ts` guards it. Release weeks in the backend start on the configured release day, which is a separate idea.

## General request failures are shown in one place
resources/js/handle-failed-requests.ts shows a toast for 401, 429, 419, 5xx and no connection, for direct axios requests and Inertia visits alike (Inertia uses the same axios instance). Other responses, such as 422 and 403, are for the page to explain. A catch block that shows its own toast must first check requestFailureMessage(e) from Utils/requestFailure.ts and skip its toast if that returns a message, or the user is told twice. useToast() only works where a layout renders AppToasts.vue, so every layout must include it: AuthLayout once did not, and sign-in errors were silently lost. A 401 also opens the login page, so the server must only send one when the user is not signed in: use 403 when a signed-in user may not do something.

## The calendar loads once, then picking a date refreshes that day and its month
useLocationFilter.ts fetches everything when the page opens, after a booking, and when someone returns to the tab after a minute. When a volunteer picks a date it sends `day_only=1`, which returns that day's locations and the free places for the rest of that month; these are merged into the free places already loaded. An admin always fetches everything, which is one day's locations and one month's free places. Free places can still be slightly old: never use them to decide whether a booking is allowed, the server checks that. getShifts() always fetches everything; call it after anything that changes the roster. useRosteredLocations() recalculates only when serverDates is triggered, so a day-only response must still call triggerRef(serverDates).

## "Today" is the site's date, and a plain date is never a moment
Shifts happen where the site is, but a volunteer's device can be in another time zone, where it may already be tomorrow. Use useSiteToday() to find out what day it is, never `new Date()`. The server sends dates as plain Y-m-d text: compare them as text or read them with parseISO, never with `new Date(date)` or utcToZonedTime, which treat them as midnight UTC and can move them to another day (#12). Test date code with setDevice() from __tests__/utils/deviceTimeZone.ts, with a device both ahead of and behind the site.

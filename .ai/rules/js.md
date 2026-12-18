---
paths:
  - 'resources/js/**'
---

# Js

## Calendars start the week on the site's "Week starts on" setting
Every calendar starts its week on the day set in Admin → Settings (`GeneralSettings::weekStartsOn`, numbered as `Date.getDay()`: 0 is Sunday; default Monday). It is a site setting, not the viewer's browser locale, because the whole organisation shares one schedule. Sites outside Australia may start on Sunday or Saturday.

It is applied once, through `resources/js/primevue-options.ts`: `main.ts` installs PrimeVue with `primeVueOptions(weekStartsOn)` from the first page, and `followSiteWeekStart()` updates it after each visit. Do not set `first-day-of-week` on individual date pickers, and do not install PrimeVue with options that skip this module. `CalendarWeekStart.test.ts` guards it. Release weeks in the backend start on the configured release day, which is a separate idea.

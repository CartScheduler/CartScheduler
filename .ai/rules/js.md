---
paths:
  - 'resources/js/**'
---

# Js

## Calendars start the week on Monday
Every calendar starts its week on Monday, the Australian standard. It is set once, as `locale.firstDayOfWeek = 1` in `resources/js/primevue-options.ts`, which `main.ts` installs. Do not set `first-day-of-week` on individual date pickers, and do not install PrimeVue with options that skip this module. `CalendarWeekStart.test.ts` guards it. Release weeks in the backend start on the configured release day, which is a separate idea.

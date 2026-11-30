---
paths:
  - app/Actions/GetNewlyReleasedShiftDateRange.php
---

# Actions

## Known bug: monthly Release Period spans too many months
With monthly release and duration >= 2, monthlyRange() returns next month through month N (e.g. 1 Dec run → 1 Jan–28 Feb) instead of only the newly bookable month (Feb, per GetMaxShiftReservationDateAllowed). Assignments made after an earlier release then get a late "released" email. Weekly/daily are correct. Accepted as a bug to fix separately (2026-11-30); UI must show the range the code actually produces, not an idealised one.

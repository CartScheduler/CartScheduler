import type { Temporal } from "temporal-polyfill";

export type AvailableShifts = App.Data.AvailableShiftsData["shifts"];

/**
 * Resolve the first available shift for the given calendar date out of the
 * nested `serverDates` structure (`{ [date]: { [shiftId]: shift[] } }`),
 * returning `undefined` when the date is absent or holds no shifts.
 */
export default function getFirstShiftForDate(
  serverDates: AvailableShifts | undefined,
  date: Temporal.PlainDate,
): App.Data.UserShiftData | undefined {
  const selectedDate = serverDates?.[date.toString()];
  if (!selectedDate) {
    return undefined;
  }

  const firstShiftKey = Object.keys(selectedDate)[0];
  if (!firstShiftKey) {
    return undefined;
  }

  return selectedDate[firstShiftKey as unknown as number]?.[0];
}

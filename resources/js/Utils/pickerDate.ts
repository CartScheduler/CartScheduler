import { Temporal } from "temporal-polyfill";

/**
 * PrimeVue's date pickers only understand `Date`, and read it in the device's time zone. These two functions are the
 * only place the app may use `Date`: everywhere else a day is a `Temporal.PlainDate`, which has no time zone.
 */

/** Midday, because midnight does not exist on some days when daylight saving starts. */
export const toPickerDate = ({ year, month, day }: Temporal.PlainDate): Date => new Date(year, month - 1, day, 12);

export const fromPickerDate = (date: Date): Temporal.PlainDate => Temporal.PlainDate.from({
  year: date.getFullYear(),
  month: date.getMonth() + 1,
  day: date.getDate(),
});

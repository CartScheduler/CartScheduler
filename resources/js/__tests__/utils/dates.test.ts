import { Temporal } from "temporal-polyfill";
import { describe, expect, it } from "vitest";
import { setDevice } from "@/__tests__/utils/deviceTimeZone";
import {
  formatDayMonth, formatDayOfMonth, formatTime, hoursSince, monthName, parsePlainDate, shortMonthName, shortWeekdayName,
  sundayFirstIndex, timeAgo, weekdayName,
} from "@/Utils/dates";
import { fromPickerDate, toPickerDate } from "@/Utils/pickerDate";
import relativeDateToNow from "@/Utils/relativeDateToNow";

const day = (value: string) => Temporal.PlainDate.from(value);

describe("names", () => {
  it("names every month", () => {
    const months = Array.from({ length: 12 }, (_, index) => day("2025-01-31").add({ months: index }));

    expect(months.map(monthName)).toEqual([
      "January",
      "February",
      "March",
      "April",
      "May",
      "June",
      "July",
      "August",
      "September",
      "October",
      "November",
      "December",
    ]);
    expect(months.map(shortMonthName).join(" ")).toBe("Jan Feb Mar Apr May Jun Jul Aug Sep Oct Nov Dec");
  });

  it("names every weekday, and numbers them from Sunday", () => {
    // 14 September 2025 is a Sunday.
    const week = Array.from({ length: 7 }, (_, index) => day("2025-09-14").add({ days: index }));

    expect(week.map(weekdayName)).toEqual(["Sunday", "Monday", "Tuesday", "Wednesday", "Thursday", "Friday", "Saturday"]);
    expect(week.map(shortWeekdayName).join(" ")).toBe("Sun Mon Tue Wed Thu Fri Sat");
    expect(week.map(sundayFirstIndex)).toEqual([0, 1, 2, 3, 4, 5, 6]);
  });

  it("writes a day and month", () => {
    expect(formatDayMonth(day("2025-09-05"))).toBe("5 Sep");
  });

  it("writes the day of the month with its ending", () => {
    const january = Array.from({ length: 31 }, (_, index) => formatDayOfMonth({ day: index + 1 }));

    expect(january.join(" ")).toBe(
      "1st 2nd 3rd 4th 5th 6th 7th 8th 9th 10th 11th 12th 13th 14th 15th 16th 17th 18th 19th 20th "
      + "21st 22nd 23rd 24th 25th 26th 27th 28th 29th 30th 31st",
    );
  });
});

describe("formatTime", () => {
  it.each([
    ["00:00:00", "12:00 AM"],
    ["00:05:00", "12:05 AM"],
    ["09:00:00", "9:00 AM"],
    ["11:59:59", "11:59 AM"],
    ["12:00:00", "12:00 PM"],
    ["13:30:00", "1:30 PM"],
    ["23:59:00", "11:59 PM"],
  ])("writes %s as %s", (time, expected) => {
    expect(formatTime(time)).toBe(expected);
    expect(formatTime(Temporal.PlainTime.from(time))).toBe(expected);
  });

  it("is not affected by an hour that daylight saving skips on the device", () => {
    // 2:30 am did not exist in Melbourne on this day.
    setDevice("Australia/Melbourne", "2025-10-05T00:00:00+10:00");

    expect(formatTime("02:30:00")).toBe("2:30 AM");
  });
});

describe("parsePlainDate", () => {
  it("reads a plain date", () => {
    expect(parsePlainDate("2024-02-29")?.toString()).toBe("2024-02-29");
  });

  it("keeps the written date of a moment, whatever its offset", () => {
    expect(parsePlainDate("2025-09-15T23:30:00-07:00")?.toString()).toBe("2025-09-15");
  });

  it.each([undefined, null, "", "tomorrow", "2025-02-29", "2025-13-01", "15/09/2025"])("gives nothing for %s", (value) => {
    expect(parsePlainDate(value)).toBeUndefined();
  });
});

describe("how long ago", () => {
  it.each([
    ["2025-09-15T12:00:30Z", "less than a minute ago"],
    ["2025-09-15T12:00:01Z", "less than a minute ago"],
    ["2025-09-15T12:00:00Z", "1 minute ago"],
    ["2025-09-15T11:58:59Z", "2 minutes ago"],
    ["2025-09-15T11:01:01Z", "59 minutes ago"],
    ["2025-09-15T11:01:00Z", "1 hour ago"],
    ["2025-09-14T12:01:01Z", "23 hours ago"],
    ["2025-09-14T12:01:00Z", "1 day ago"],
    ["2025-09-12T12:01:00Z", "3 days ago"],
    // The same moment as a minute ago, as a site in Perth writes it.
    ["2025-09-15T20:00:00+08:00", "1 minute ago"],
    // A server clock slightly ahead of the device's.
    ["2025-09-15T12:01:20Z", "less than a minute ago"],
  ])("%s is %s", (moment, expected) => {
    setDevice("America/Los_Angeles", "2025-09-15T12:01:00Z");

    expect(timeAgo(moment)).toBe(expected);
  });

  it("counts the hours that passed, not the ones on the clock, when daylight saving starts", () => {
    setDevice("Australia/Melbourne", "2025-10-05T12:00:00+11:00");

    expect(hoursSince("2025-10-04T12:00:00+10:00")).toBe(23);
  });

  it.each([undefined, "", "yesterday", "2025-09-15"])("does not count hours from %s", (moment) => {
    expect(hoursSince(moment)).toBeUndefined();
  });
});

describe("relativeDateToNow", () => {
  it.each([
    // 15 September 2025 is a Monday.
    ["2025-09-13", "Saturday"],
    ["2025-09-14", "Yesterday"],
    ["2025-09-15", "Today"],
    ["2025-09-16", "Tomorrow"],
    ["2025-09-17", "This Wednesday"],
    ["2025-09-20", "This Saturday"],
    ["2025-09-21", "Next Sunday"],
    ["2025-09-27", "Next Saturday"],
    ["2025-09-28", "Sunday"],
    ["2026-09-15", "Tuesday"],
  ])("%s is %s", (date, expected) => {
    expect(relativeDateToNow(day(date), day("2025-09-15"))).toBe(expected);
  });

  it("looks across the end of a year", () => {
    expect(relativeDateToNow(day("2026-01-01"), day("2025-12-31"))).toBe("Tomorrow");
  });
});

describe("dates for PrimeVue's pickers", () => {
  const devices = [
    "Australia/Melbourne",
    "Australia/Lord_Howe",
    "America/Los_Angeles",
    "Pacific/Kiritimati",
    "Pacific/Pago_Pago",
    // Daylight saving starts at midnight in these, so that day has no midnight.
    "America/Santiago",
    "Africa/Cairo",
    "Asia/Beirut",
  ];

  it.each(devices)("come back as the same day, every day for two years, in %s", (device) => {
    setDevice(device, "2025-01-01T00:00:00Z");

    for (let date = day("2024-01-01"); date.year < 2026; date = date.add({ days: 1 })) {
      expect(fromPickerDate(toPickerDate(date)).toString()).toBe(date.toString());
    }
  });

  it.each(devices)("give the day shown, at either end of that day, in %s", (device) => {
    setDevice(device, "2025-01-01T00:00:00Z");

    expect(fromPickerDate(new Date(2025, 11, 31, 23, 59, 59)).toString()).toBe("2025-12-31");
    expect(fromPickerDate(new Date(2026, 0, 1, 0, 0, 0)).toString()).toBe("2026-01-01");
  });

  it("are at midday", () => {
    expect(toPickerDate(day("2025-09-15")).getHours()).toBe(12);
  });
});

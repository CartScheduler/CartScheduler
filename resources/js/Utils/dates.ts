import { Temporal } from "temporal-polyfill";

const MONTHS = [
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
] as const;
/** Temporal numbers the days from 1 (Monday) to 7 (Sunday). */
const WEEKDAYS = ["Monday", "Tuesday", "Wednesday", "Thursday", "Friday", "Saturday", "Sunday"] as const;

type DateParts = Pick<Temporal.PlainDate, "day" | "month" | "dayOfWeek">;
type TimeParts = Pick<Temporal.PlainTime, "hour" | "minute">;

/** "September" */
export const monthName = (date: DateParts): string => MONTHS[date.month - 1]!;
/** "Sep" */
export const shortMonthName = (date: DateParts): string => monthName(date).slice(0, 3);
/** "Monday" */
export const weekdayName = (date: DateParts): string => WEEKDAYS[date.dayOfWeek - 1]!;
/** "Mon" */
export const shortWeekdayName = (date: DateParts): string => weekdayName(date).slice(0, 3);
/** "15 Sep" */
export const formatDayMonth = (date: DateParts): string => `${date.day} ${shortMonthName(date)}`;

/** "15th" */
export const formatDayOfMonth = ({ day }: Pick<DateParts, "day">): string => {
  // 11th, 12th and 13th do not follow their last digit.
  if (day >= 11 && day <= 13) {
    return `${day}th`;
  }
  return `${day}${{ 1: "st", 2: "nd", 3: "rd" }[day % 10] ?? "th"}`;
};

/** "9:00 AM". The server sends times as "09:00:00". */
export const formatTime = (time: string | TimeParts): string => {
  const { hour, minute } = typeof time === "string" ? Temporal.PlainTime.from(time) : time;

  return `${hour % 12 || 12}:${String(minute).padStart(2, "0")} ${hour < 12 ? "AM" : "PM"}`;
};

/** The day's place in a list that starts on Sunday, such as a shift's `js_days`. */
export const sundayFirstIndex = (date: Pick<DateParts, "dayOfWeek">): number => date.dayOfWeek % 7;

/** Undefined when the text is empty or not a date. */
export const parsePlainDate = (value: string | null | undefined): Temporal.PlainDate | undefined => {
  if (!value) {
    return undefined;
  }
  try {
    return Temporal.PlainDate.from(value);
  } catch {
    return undefined;
  }
};

/** How long ago it was, or undefined when the text is empty or not a moment. */
export const hoursSince = (moment: string | undefined): number | undefined => {
  if (!moment) {
    return undefined;
  }
  try {
    return Temporal.Instant.from(moment).until(Temporal.Now.instant()).total("hours");
  } catch {
    return undefined;
  }
};

/** "5 minutes ago". The moment must include its offset, as the server sends it. */
export const timeAgo = (moment: string): string => {
  const minutes = Math.floor(Temporal.Instant.from(moment).until(Temporal.Now.instant()).total("minutes"));
  if (minutes < 1) {
    return "less than a minute ago";
  }

  const [amount, unit] = minutes < 60
    ? [minutes, "minute"]
    : minutes < 60 * 24
      ? [Math.floor(minutes / 60), "hour"]
      : [Math.floor(minutes / 60 / 24), "day"];

  return `${amount} ${unit}${amount === 1 ? "" : "s"} ago`;
};

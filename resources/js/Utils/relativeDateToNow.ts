import { weekdayName } from "@/Utils/dates";
import type { Temporal } from "temporal-polyfill";

export default function(date: Temporal.PlainDate, today: Temporal.PlainDate) {
  const days = today.until(date).days;
  if (days === -1) {
    return "Yesterday";
  }
  if (days === 0) {
    return "Today";
  }
  if (days === 1) {
    return "Tomorrow";
  }
  if (days > 1 && days < 6) {
    return `This ${weekdayName(date)}`;
  }
  if (days >= 6 && days < 13) {
    return `Next ${weekdayName(date)}`;
  }
  return weekdayName(date);
}

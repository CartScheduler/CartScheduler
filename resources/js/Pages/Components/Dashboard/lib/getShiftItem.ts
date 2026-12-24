import { formatTime } from "@/Utils/dates";
import type { Temporal } from "temporal-polyfill";

export type ShiftItem = {
  date: Temporal.PlainDate;
  formattedDate: string;
  startTime: string;
  endTime: string;
  location: string;
  locationId: number;
};

export default function(shift: App.Data.UserShiftData, date: Temporal.PlainDate): ShiftItem {
  return {
    date,
    formattedDate: date.toString(),
    startTime: formatTime(shift.start_time),
    endTime: formatTime(shift.end_time),
    location: shift.location_name,
    locationId: shift.location_id,
  } satisfies ShiftItem;
}

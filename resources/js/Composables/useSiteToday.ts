import { usePage } from "@inertiajs/vue3";
import { setHours } from "date-fns";
import { utcToZonedTime } from "date-fns-tz";

/**
 * Today's date where the shifts are, at midday. The device can be in another time zone, where it may already be
 * tomorrow, so never use `new Date()` to decide what day it is.
 */
export default function() {
  const page = usePage();

  return () => setHours(utcToZonedTime(new Date(), page.props.shiftAvailability.timezone), 12);
}

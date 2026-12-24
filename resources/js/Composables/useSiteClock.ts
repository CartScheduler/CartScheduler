import { usePage } from "@inertiajs/vue3";
import { Temporal } from "temporal-polyfill";
import { formatDayMonth, formatTime } from "@/Utils/dates";

/**
 * The date and time where the shifts are. The device can be in another time zone, where it may already be tomorrow,
 * so never use the device's clock to decide what day it is.
 */
export default function() {
  const page = usePage();
  const timeZone = () => page.props.shiftAvailability.timezone;

  /** Today's date at the site. */
  const siteToday = (): Temporal.PlainDate => Temporal.Now.plainDateISO(timeZone());

  /** "15 Sep 2025, 9:00 AM" at the site. The moment must include its offset, as the server sends it. */
  const formatMoment = (moment: string): string => {
    const atSite = Temporal.Instant.from(moment).toZonedDateTimeISO(timeZone());

    return `${formatDayMonth(atSite)} ${atSite.year}, ${formatTime(atSite)}`;
  };

  return { siteToday, formatMoment };
}

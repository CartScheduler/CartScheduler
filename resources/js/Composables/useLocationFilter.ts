import { useEventListener } from "@vueuse/core";
import axios from "axios";
import { endOfDay, formatISO, isAfter, isBefore, isSameDay, parse, setHours } from "date-fns";
import { utcToZonedTime } from "date-fns-tz";
import { computed, ref, shallowRef, triggerRef, watch } from "vue";
import type { Ref } from "vue";

export type Location = App.Data.AvailableShiftsData["locations"][number] & {
  freeShifts?: number;
  filterShifts?: Shift[];
};

export type Shift = Omit<App.Data.ShiftData, "volunteers"> & {
  volunteers: Array<App.Data.UserData | null>;
  maxedFemales?: boolean;
  freeShifts: number;
};

export interface EmptyShift {
  startTime: Date;
  endTime: Date;
  location: string;
  locationId: number;
  shiftId: number;
  currentVolunteers: App.Data.UserData[];
  days: [boolean, boolean, boolean, boolean, boolean, boolean, boolean];
  available_from: string | undefined;
  available_to: string | undefined;
}

/** Coming back to the page sooner than this does not refresh it. */
const REFRESH_AFTER_MS = 60_000;

/**
 * @param initialDate The day to open on instead of today. Set here, before the picker mounts, so the calendar
 *   starts on that month: PrimeVue keeps showing the old month when its value changes from outside after mounting.
 */
export default function(timezone: Ref<string>, canAdmin = false, initialDate?: Date) {

  const date = ref(initialDate ?? setHours(utcToZonedTime(new Date(), timezone.value), 12));
  /** The date the current serverLocations/serverDates were fetched for. */
  const loadedDate = ref<Date>(date.value);

  const serverLocations = shallowRef<Location[]>([]);
  const serverDates = shallowRef<App.Data.AvailableShiftsData["shifts"]>();
  const freeShifts = shallowRef<App.Data.AvailableShiftsData["freeShifts"]>();
  const maxReservationDate = ref<Date | undefined>(endOfDay(utcToZonedTime(new Date(), timezone.value)));
  const isLoading = ref(false);
  /**
   * True once the first request has finished, whatever it returned. An empty list of locations does not mean
   * "still loading": a restricted volunteer gets none on a day they are not rostered, nor does anyone on a day
   * without shifts. It is true after a failed request too, so the user can still pick a date and try again.
   */
  const hasLoaded = ref(false);
  const formattedDate = computed(() => date.value ? formatISO(date.value, { representation: "date" }) : "");

  let latestRequest = 0;
  let latestCalendarRequest = 0;
  let loaderTimeout: ReturnType<typeof setTimeout> | undefined;
  /** When the calendar data was last fetched. */
  let calendarLoadedAt = 0;
  /** Whether the calendar data has been fetched, or is being fetched. If not, the next request gets it. */
  let hasCalendar = false;

  /**
   * Fetches the chosen day, and by default all the calendar data: free places and the volunteer's own shifts. With
   * dayOnly, the calendar data is only the free places for the rest of that month.
   */
  const fetchShifts = async (showLoader: boolean, dayOnly: boolean) => {
    const request = ++latestRequest;
    const requestedDate = date.value;
    if (!dayOnly) {
      latestCalendarRequest = request;
      hasCalendar = true;
    }

    if (showLoader) {
      clearTimeout(loaderTimeout);
      loaderTimeout = setTimeout(() => isLoading.value = true, 1000);
    }

    let needsCalendar = false;
    try {
      const path = canAdmin ? route("admin.assigned-shifts", formattedDate.value) : route("shifts", formattedDate.value);

      const { data } = await axios.get<App.Data.AvailableShiftsData | App.Data.DayShiftsData>(
        path,
        dayOnly ? { params: { day_only: 1 } } : undefined,
      );
      const maxDate = data.maxDateReservation
        ? endOfDay(utcToZonedTime(data.maxDateReservation, timezone.value))
        : undefined;

      // A slow response can arrive after the person has moved to another date. Its locations are then for the wrong
      // day, but its calendar data is still wanted unless that has been asked for again.
      if (request === latestRequest) {
        serverLocations.value = data.locations;
        loadedDate.value = requestedDate;
      }
      if (!dayOnly) {
        if (request === latestCalendarRequest) {
          serverDates.value = (data as App.Data.AvailableShiftsData).shifts;
          freeShifts.value = data.freeShifts;
          maxReservationDate.value = maxDate;
          calendarLoadedAt = Date.now();
        }
      } else if (request === latestRequest) {
        freeShifts.value = { ...freeShifts.value, ...data.freeShifts };
        // The volunteer's shifts have not changed, but whatever is worked out from them also depends on the day.
        triggerRef(serverDates);
        // More dates have been released since the calendar was loaded.
        needsCalendar = maxDate?.getTime() !== maxReservationDate.value?.getTime();
      }
    } catch (e) {
      if (request === latestCalendarRequest) {
        hasCalendar = false;
      }
      throw e;
    } finally {
      hasLoaded.value = true;
      if (request === latestRequest) {
        clearTimeout(loaderTimeout);
        isLoading.value = false;
      }
    }

    if (needsCalendar) {
      await getShifts(false);
    }
  };

  const getShifts = (showLoader = true) => fetchShifts(showLoader, false);

  /**
   * Watch the date change and request shifts for the new dates
   */
  watch(date, (newDate, previousDate) => {
    if (!newDate || isSameDay(newDate, previousDate)) {
      return;
    }

    // An admin's calendar data is only the free places for the month, so they always need all of it.
    void fetchShifts(true, hasCalendar && !canAdmin);
  }, { flush: "post" });

  /**
   * Other people book while the page is open, so refresh when someone comes back to it.
   */
  useEventListener(document, "visibilitychange", () => {
    if (document.visibilityState !== "visible" || !calendarLoadedAt || Date.now() - calendarLoadedAt < REFRESH_AFTER_MS) {
      return;
    }

    // A failure has already been shown to the user, and the page still works with the data it has.
    getShifts(false).catch(() => {});
  });

  const emptyShiftsForTime = ref<EmptyShift[]>([]);

  const setReservations = (maxVolunteers: number, shift: Shift, location: App.Data.LocationData) => {
    shift.freeShifts = 0;

    const volunteers = (shift.volunteers as Array<App.Data.UserData>).sort((a, b) => {
      if (a.gender === b.gender) {
        return 0;
      }

      return b.gender.localeCompare(a.gender);
    });

    // Never below zero: a shift can have too many volunteers after an admin lowers the location's maximum.
    const length = Math.max(0, maxVolunteers - volunteers.length);

    if (length) {
      // Add nulls to the end of the array to indicate empty slots
      shift.freeShifts = length;
      const nullArray = Array(length).fill(null);
      shift.volunteers = [...volunteers, ...nullArray];

      emptyShiftsForTime.value.push({
        // no need to timezone here, because we are only extracting the time
        startTime: parse(shift.start_time, "HH:mm:ss", date.value),
        endTime: parse(shift.end_time, "HH:mm:ss", date.value),
        location: location.name,
        locationId: location.id,
        shiftId: shift.id,
        currentVolunteers: volunteers,
        days: shift.js_days,
        available_from: shift.available_from,
        available_to: shift.available_to,
      });
    }
  };

  const addShift = (shifts: Shift[], shift: Shift) => {
    if (shift.available_from) {
      const from = utcToZonedTime(shift.available_from, timezone.value);
      if (isBefore(date.value, from)) {
        return false;
      }
    }
    if (shift.available_to) {
      const to = utcToZonedTime(`${shift.available_to}T23:59:59`, timezone.value);
      if (isAfter(date.value, to)) {
        return false;
      }
    }
    shifts.push(shift);
    return true;
  };

  const addLocation = (mappedLocations: Location[], location: Location, shift: Shift) => {
    const existingLocation = mappedLocations.find((l) => l.id === location.id);
    if (!existingLocation) {
      location.filterShifts = [];
      if (addShift(location.filterShifts, shift)) {
        mappedLocations.push(location);
      }
      return;
    }

    if (!existingLocation.filterShifts) {
      existingLocation.filterShifts = [];
    }

    if (!existingLocation.filterShifts?.find((s) => s.id === shift.id)) {
      addShift(existingLocation.filterShifts, shift);
    }
  };

  /**
   * This computed function filters and maps server locations and then returns an array of locations
   * which have available shifts. The availability of shifts is determined based on the number of
   * volunteers and the selected date. The function also takes into account the gender requirement
   * of a location and whether the maximum number of female volunteers has been reached for
   * each location.
   */
  const locations = computed<Location[]>(() => {
    if (!serverLocations?.value) {
      return [];
    }

    const mappedLocations: App.Data.LocationData[] = [];
    let myLocations: Location[] | undefined = structuredClone(serverLocations.value);
    emptyShiftsForTime.value = [];

    for (const location of myLocations) {
      location.freeShifts = 0;

      let freeShifts = 0;
      if (!location.shifts) {
        location.shifts = [];
      }

      for (const shift of location.shifts as Shift[]) {
        if (location.requires_brother) {
          let femaleCount = 0;
          for (const filVolunteer of shift.volunteers) {
            if (filVolunteer?.gender === "female") {
              femaleCount++;
            }
          }
          shift.maxedFemales = femaleCount >= location.max_volunteers - 1;
        }
        setReservations(location.max_volunteers, shift, location);

        freeShifts += shift.freeShifts;
        const dayOfWeek = date.value.getDay();
        const mappedDay = shift.js_days[dayOfWeek];
        if (mappedDay) {
          addLocation(mappedLocations, location, shift);
        }
      }

      location.freeShifts += freeShifts;
      delete location.shifts;
    }
    // just to clear up some memory
    // noinspection JSUnusedAssignment
    myLocations = undefined;

    return mappedLocations;
  });

  return {
    date,
    emptyShiftsForTime,
    freeShifts,
    hasLoaded,
    isLoading,
    loadedDate,
    locations,
    maxReservationDate,
    serverDates,
    getShifts,
  };
}

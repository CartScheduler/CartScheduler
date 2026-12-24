<script setup lang="ts">
import { usePage } from "@inertiajs/vue3";
import {
  addDays,
  addMonths,
  eachDayOfInterval,
  endOfMonth,
  isAfter,
  isBefore,
  isSameDay,
  parseISO,
  set,
  startOfDay,
  startOfMonth,
  subDays,
  subMonths,
} from "date-fns";
import { computed, nextTick, useTemplateRef } from "vue";
import useSiteToday from "@/Composables/useSiteToday";
import type { DatePickerDateSlotOptions, DatePickerMonthChangeEvent } from "primevue";
import type { DateMark } from "@/types/types";

export type LocationsOnDate = {
  locations: DateMark["locations"];
  date: DateMark["date"];
};

const {
  date,
  maxDate,
  shiftMarkers = [],
  freeShifts,
  canViewHistorical = false,
  isReady = true,
} = defineProps<{
  date: Date;
  maxDate?: Date | undefined;
  shiftMarkers?: DateMark[];
  markerDates?: App.Data.AvailableShiftsData["shifts"] | undefined;
  freeShifts?: App.Data.AvailableShiftsData["freeShifts"] | undefined;
  canViewHistorical?: boolean;
  /**
   * Covers the picker until the data behind it has arrived, so the markers do
   * not appear a beat after the dates they belong to.
   *
   * Defaults to ready. A caller that says nothing gets a calendar it can use;
   * the alternative is a spinner that never lifts, which is what an omitted
   * prop used to buy on the admin dashboard.
   */
  isReady?: boolean;
}>();

const emit = defineEmits<{
  "update:date": [Date];
}>();

const selectedDate = computed({
  get: () => set(date, { hours: 12, minutes: 0, seconds: 0, milliseconds: 0 }),
  // set the date at midday to be safe...
  set: (value) => emit("update:date", set(value, { hours: 12, minutes: 0, seconds: 0, milliseconds: 0 })),
});

const page = usePage();

const isRestricted = computed(() => !page.props.isUnrestricted);

const today = useSiteToday()();
const notBefore = canViewHistorical
  ? startOfDay(startOfMonth(subMonths(today, 6)))
  : startOfDay(today);

// Note, this is computed because maxDate is a reactive value whereas notAfter has no need for reactivity
const notAfter = computed(() =>
  canViewHistorical
    ? endOfMonth(addMonths(notBefore, 12))
    : maxDate);

const highlights = computed(() => {
  const highlighted: Date[] = [];
  if (!freeShifts) return highlighted;

  for (const key in freeShifts) {
    if (!Object.hasOwn(freeShifts, key)) {
      continue;
    }
    if (!freeShifts[key]?.has_availability) {
      continue;
    }
    highlighted.push(parseISO(key));
  }
  return highlighted;
});

/** The most days of a neighbouring month that can share a week with the month on show. */
const MAX_NEIGHBOURING_DAYS = 6;

/**
 * If the user is restricted, we need to disable all dates that they're not rostered for, including the
 * days of the neighbouring months that fill out the first and last weeks.
 */
const restrictedDates = computed(() => {
  if (!isRestricted.value) {
    return undefined;
  }

  let paddedDates: Date[] | null = eachDayOfInterval({
    start: subDays(startOfMonth(selectedDate.value), MAX_NEIGHBOURING_DAYS),
    end: addDays(endOfMonth(selectedDate.value), MAX_NEIGHBOURING_DAYS),
  });

  const restricted: Date[] = [];

  for (const date of paddedDates) {
    // Whole date, not day-of-month. Comparing `getDate()` alone let a marker on
    // the 5th of any month leave the 5th of every other month selectable for a
    // restricted user — `hasMarker` below already compares all three parts.
    if (!shiftMarkers.some((m) => isSameDay(m.date, date))) {
      restricted.push(date);
    }
  }

  paddedDates = null;

  return restricted;
});

// Template ref to the PrimeVue DatePicker so we can keep its displayed month/year
// in sync after we programmatically change the selected date (see syncView).
const datePicker = useTemplateRef<{ currentMonth: number; currentYear: number }>("datePicker");

/**
 * PrimeVue re-derives its displayed month/year from a stale internal value whenever the
 * v-model changes externally (its `modelValue` watcher calls `updateCurrentMetaData()`
 * before refreshing `rawValue`). That causes the calendar to snap back to the previous
 * month after navigation. Re-assert the view on the next tick, once the model has settled.
 */
const syncView = (date: Date) => {
  void nextTick(() => {
    if (!datePicker.value) {
      return;
    }
    datePicker.value.currentMonth = date.getMonth();
    datePicker.value.currentYear = date.getFullYear();
  });
};

/**
 * Used to set the date when the user changes month (or year). This ensures that the next month's values are loaded.
 *
 * Navigating forward selects the first day of the new month, navigating back selects the last day,
 * rather than carrying the previously selected day across months.
 */
const updateMonthYear = ({ month, year }: DatePickerMonthChangeEvent) => {
  // PrimeVue DatePickerMonthChangeEvent `month` event is 1 indexed (1 = January) instead of JS 0 indexed (0 = January)
  month--;

  const currentDate = selectedDate.value;
  const goingForward = year > currentDate.getFullYear()
    || (year === currentDate.getFullYear() && month > currentDate.getMonth());

  // Forward -> first day of the new month; back -> last day of the new month
  // (day 0 of the following month resolves to the last day of the target month).
  let newDate = goingForward
    ? new Date(year, month, 1, 12)
    : new Date(year, month + 1, 0, 12);

  // Keep the selection within the allowed range.
  if (isBefore(newDate, notBefore)) {
    newDate = notBefore;
  } else if (notAfter.value && isAfter(newDate, notAfter.value)) {
    newDate = notAfter.value;
  }

  selectedDate.value = newDate;
  syncView(newDate);
};

// Function to check if a date is highlighted (has free shifts)
const isDateHighlighted = (date: DatePickerDateSlotOptions) => {
  if (!freeShifts || !highlights.value.length) return false;

  const dateObj = new Date(date.year, date.month, date.day);

  return highlights.value.some((d) =>
    d.getDate() === dateObj.getDate() &&
    d.getMonth() === dateObj.getMonth() &&
    d.getFullYear() === dateObj.getFullYear());
};

// Function to check if a date has a marker (user's shifts)
const hasMarker = (date: DatePickerDateSlotOptions) => {
  if (!shiftMarkers.length) return false;

  const dateObj = new Date(date.year, date.month, date.day);

  return shiftMarkers.some((m) =>
    m.date.getDate() === dateObj.getDate() &&
    m.date.getMonth() === dateObj.getMonth() &&
    m.date.getFullYear() === dateObj.getFullYear());
};

/**
 * PrimeVue only fills in the selected day when it can be picked. A restricted user is often on a day they
 * cannot pick (today, or the first or last of a month they moved to), so that day gets an outline instead.
 */
const isViewedButDisabled = (date: DatePickerDateSlotOptions) =>
  !date.selectable && isSameDay(new Date(date.year, date.month, date.day), selectedDate.value);

const canGoBack = computed(() => isAfter(
  set(selectedDate.value, { date: 1, hours: 12, minutes: 0, seconds: 0, milliseconds: 0 }),
  set(notBefore, { date: 1, hours: 12, minutes: 0, seconds: 0, milliseconds: 0 }),
));

const canGoForward = computed(() => {
  if (!notAfter.value) {
    return true;
  }
  return isBefore(
    set(selectedDate.value, { date: 1, hours: 12, minutes: 0, seconds: 0, milliseconds: 0 }),
    set(notAfter.value, { date: 1, hours: 12, minutes: 0, seconds: 0, milliseconds: 0 }),
  );
});
</script>

<template>
  <!--
    No height policy of its own: the picker fills whatever box the caller hands
    it. The dashboard's calendar column is a `1fr` track that has to be allowed
    to be shorter than a month, so it passes `sm:h-0 sm:min-h-full` to keep the
    calendar from setting the track's height. The admin dashboard's row is
    content-sized, so it passes nothing and the calendar sizes the row.

    Collapsing here instead would apply the first case to both: the admin
    calendar would contribute no height, the row would be sized by the shorter
    accordion beside it, and the calendar would spill over the panel below.
  -->
  <div class="flex flex-col">
    <ComponentSpinner :show="!isReady"
                      class="flex flex-1 flex-col min-h-0">
      <PDatePicker ref="datePicker"
                   v-model="selectedDate"
                   inline
                   selectOtherMonths
                   :minDate="notBefore"
                   :maxDate="notAfter"
                   :disabled="false"
                   :showIcon="false"
                   :showButtonBar="false"
                   :manualInput="false"
                   :dateFormat="'mm/dd/yy'"
                   :disabledDates="restrictedDates"
                   @month-change="updateMonthYear"
                   @year-change="updateMonthYear">
        <template #prevbutton="{ actionCallback }">
          <button v-if="canGoBack"
                  @click="actionCallback"
                  class="iconify mdi--chevron-left-circle-outline text-lg text-neutral-500 hover:text-neutral-900 dark:hover:text-neutral-300"></button>
          <div v-else class="iconify mdi--chevron-left-circle-outline text-lg text-neutral-200 dark:text-neutral-700"></div>
        </template>

        <template #nextbutton="{ actionCallback }">
          <button v-if="canGoForward"
                  @click="actionCallback"
                  class="iconify mdi--chevron-right-circle-outline text-lg text-neutral-500 hover:text-neutral-900 dark:hover:text-neutral-300"></button>
          <div v-else
               class="iconify mdi--chevron-right-circle-outline text-lg text-neutral-200 dark:text-neutral-700"></div>
        </template>

        <template #date="{ date }">
          <span class="formatted-date"
                :class="{
                  'highlighted-date': isDateHighlighted(date),
                  'marker-date': hasMarker(date),
                  'viewed-date': isViewedButDisabled(date),
                }">
            {{ date.day }}
          </span>
        </template>
      </PDatePicker>
      <div v-if="freeShifts" class="text-sm text-center text-gray-500">Blue squares indicate free shifts</div>
    </ComponentSpinner>
  </div>
</template>

<script setup lang="ts">
import { usePage } from "@inertiajs/vue3";
import { Temporal } from "temporal-polyfill";
import { computed, nextTick, useTemplateRef } from "vue";
import useSiteClock from "@/Composables/useSiteClock";
import { fromPickerDate, toPickerDate } from "@/Utils/pickerDate";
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
  date: Temporal.PlainDate;
  maxDate?: Temporal.PlainDate | undefined;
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
  "update:date": [Temporal.PlainDate];
}>();

/** The date as PrimeVue's picker needs it. */
const selectedDate = computed({
  get: () => toPickerDate(date),
  set: (value) => emit("update:date", fromPickerDate(value)),
});

const page = usePage();

const isRestricted = computed(() => !page.props.isUnrestricted);

const today = useSiteClock().siteToday();
const notBefore = canViewHistorical
  ? today.subtract({ months: 6 }).with({ day: 1 })
  : today;

const endOfMonth = (day: Temporal.PlainDate) => day.with({ day: day.daysInMonth });

// Note, this is computed because maxDate is a reactive value whereas notAfter has no need for reactivity
const notAfter = computed(() =>
  canViewHistorical
    ? endOfMonth(notBefore.add({ months: 12 }))
    : maxDate);

const pickerNotBefore = toPickerDate(notBefore);
const pickerNotAfter = computed(() => notAfter.value && toPickerDate(notAfter.value));

/** The dates with the user's own shifts, as Y-m-d. */
const markedDates = computed(() => new Set(shiftMarkers.map((marker) => marker.date.toString())));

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

  const lastDate = endOfMonth(date).add({ days: MAX_NEIGHBOURING_DAYS });
  const restricted: Date[] = [];

  for (
    let day = date.with({ day: 1 }).subtract({ days: MAX_NEIGHBOURING_DAYS });
    Temporal.PlainDate.compare(day, lastDate) <= 0;
    day = day.add({ days: 1 })
  ) {
    if (!markedDates.value.has(day.toString())) {
      restricted.push(toPickerDate(day));
    }
  }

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
const syncView = (viewedDate: Temporal.PlainDate) => {
  void nextTick(() => {
    if (!datePicker.value) {
      return;
    }
    datePicker.value.currentMonth = viewedDate.month - 1;
    datePicker.value.currentYear = viewedDate.year;
  });
};

/**
 * Used to set the date when the user changes month (or year). This ensures that the next month's values are loaded.
 *
 * Navigating forward selects the first day of the new month, navigating back selects the last day,
 * rather than carrying the previously selected day across months.
 */
const updateMonthYear = ({ month, year }: DatePickerMonthChangeEvent) => {
  // Here PrimeVue counts months from 1, as Temporal does. In the date slot below it counts them from 0.
  const firstOfMonth = Temporal.PlainDate.from({ year, month, day: 1 });

  let newDate = Temporal.PlainDate.compare(firstOfMonth, date) > 0 ? firstOfMonth : endOfMonth(firstOfMonth);

  // Keep the selection within the allowed range.
  if (Temporal.PlainDate.compare(newDate, notBefore) < 0) {
    newDate = notBefore;
  } else if (notAfter.value && Temporal.PlainDate.compare(newDate, notAfter.value) > 0) {
    newDate = notAfter.value;
  }

  emit("update:date", newDate);
  syncView(newDate);
};

const slotDate = ({ year, month, day }: DatePickerDateSlotOptions) =>
  Temporal.PlainDate.from({ year, month: month + 1, day });

const hasFreeShifts = (day: DatePickerDateSlotOptions) => !!freeShifts?.[slotDate(day).toString()]?.has_availability;

/** Whether the user has a shift on the date. */
const hasMarker = (day: DatePickerDateSlotOptions) => markedDates.value.has(slotDate(day).toString());

/**
 * PrimeVue only fills in the selected day when it can be picked. A restricted user is often on a day they
 * cannot pick (today, or the first or last of a month they moved to), so that day gets an outline instead.
 */
const isViewedButDisabled = (day: DatePickerDateSlotOptions) => !day.selectable && slotDate(day).equals(date);

const compareMonths = (one: Temporal.PlainDate, two: Temporal.PlainDate) =>
  Temporal.PlainYearMonth.compare(one.toPlainYearMonth(), two.toPlainYearMonth());

const canGoBack = computed(() => compareMonths(date, notBefore) > 0);

const canGoForward = computed(() => !notAfter.value || compareMonths(date, notAfter.value) < 0);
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
                   :minDate="pickerNotBefore"
                   :maxDate="pickerNotAfter"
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
                  'highlighted-date': hasFreeShifts(date),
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

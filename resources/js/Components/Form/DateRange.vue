<script setup lang="ts">
import { computed, watch, shallowRef, useId } from "vue";
import useSiteClock from "@/Composables/useSiteClock";
import JetInputError from "@/Jetstream/InputError.vue";
import JetLabel from "@/Jetstream/Label.vue";
import { parsePlainDate } from "@/Utils/dates";
import { fromPickerDate, toPickerDate } from "@/Utils/pickerDate";
import type { Temporal } from "temporal-polyfill";

const props = withDefaults(defineProps<{
  // `exactOptionalPropertyTypes` treats an absent prop and one holding
  // `undefined` as different, so a parent passing a value it has not filled in
  // yet needs the union spelled out. The booleans below take their value from
  // `withDefaults`, so they are never undefined by the time they are read.
  startDate?: string | undefined;
  endDate?: string | undefined;
  startError?: string | undefined;
  endError?: string | undefined;
  /** When true, dates before today can be selected (e.g. export date ranges). */
  allowPastDates?: boolean;
  /** When true, the end date may match the start date (e.g. single-day exports). */
  allowSameDayEnd?: boolean;
}>(), {
  allowPastDates: false,
  allowSameDayEnd: false,
});

const emit = defineEmits([
  "update:startDate",
  "update:endDate",
]);

const fieldFormat = "D d M yy";
const { siteToday } = useSiteClock();

const start = shallowRef<Temporal.PlainDate>();
const end = shallowRef<Temporal.PlainDate>();

watch(() => props.startDate, (value) => {
  start.value = parsePlainDate(value) ?? start.value;
}, { immediate: true });

watch(() => props.endDate, (value) => {
  end.value = parsePlainDate(value) ?? end.value;
}, { immediate: true });

/** The dates as PrimeVue's pickers need them. */
const pickerStart = computed({
  get: () => start.value && toPickerDate(start.value),
  set: (value) => {
    if (value) {
      start.value = fromPickerDate(value);
      emit("update:startDate", start.value.toString());
    }
  },
});

const pickerEnd = computed({
  get: () => end.value && toPickerDate(end.value),
  set: (value) => {
    if (value) {
      end.value = fromPickerDate(value);
      emit("update:endDate", end.value.toString());
    }
  },
});

const startMinDate = computed(() => props.allowPastDates ? undefined : toPickerDate(siteToday()));

const endMinDate = computed(() => {
  if (start.value) {
    return toPickerDate(props.allowSameDayEnd ? start.value : start.value.add({ days: 1 }));
  }

  return props.allowPastDates ? undefined : toPickerDate(siteToday().add({ days: 1 }));
});

const id = useId();
</script>

<template>
  <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 grid-rows-1 items-center">
    <div class="flex flex-col 1 gap-1">
      <JetLabel :for="`${id}-start`" class="font-bold text-center" :has-error="!!startError" value="From"/>

      <PDatePicker :input-id="`${id}-start`"
                   v-model="pickerStart"
                   :minDate="startMinDate"
                   :maxDate="pickerEnd"
                   :dateFormat="fieldFormat"
                   input-class="w-full"/>
      <JetInputError :message="startError" />
    </div>
    <div class="flex flex-col gap-1">
      <JetLabel :for="`${id}-end`" class="font-bold" :has-error="!!endError" value="To"/>

      <PDatePicker :input-id="`${id}-end`"
                   v-model="pickerEnd"
                   :minDate="endMinDate"
                   :dateFormat="fieldFormat"
                   input-class="w-full"/>
      <JetInputError :message="endError" />
    </div>
  </div>
</template>

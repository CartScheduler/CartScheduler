<script setup lang="ts">
import { templateRef } from "@vueuse/core";
import { Temporal } from "temporal-polyfill";
import { computed, ref, useId } from "vue";
import { formatTime, sundayFirstIndex } from "@/Utils/dates";
import type { EmptyShift, Shift } from "@/Composables/useLocationFilter";

export interface Selection {
  label: string;
  volunteers?: App.Data.UserData[];
  newLocationId: number;
  newShiftId: number;
}

const props = defineProps<{
  volunteer: App.Data.UserData;
  date: Temporal.PlainDate;
  shift: Shift;
  locationId: number;
  emptyShiftsForTime: Array<EmptyShift>;
}>();

const emit = defineEmits<{
  update: [{ target: HTMLElement; selection: Selection }];
}>();

const model = ref<Selection>();

const shiftStart = computed(() => Temporal.PlainTime.from(props.shift.start_time));
const dayOfWeek = computed(() => sundayFirstIndex(props.date));
const formattedDate = computed(() => props.date.toString());

/** The server refuses a move to a shift that starts further away than this: see ShiftOverlapsOtherShiftRule. */
const MAX_MINUTES_APART = 30;

const startsNearby = (startTime: Temporal.PlainTime) =>
  Math.abs(shiftStart.value.until(startTime).total("minutes")) <= MAX_MINUTES_APART;

const hasMatch = (shiftData:EmptyShift) => {
  return startsNearby(shiftData.startTime)
    && shiftData.locationId !== props.locationId
    && shiftData.days[dayOfWeek.value]
    && (
      (!shiftData.available_from || shiftData.available_from <= formattedDate.value)
      &&
      (!shiftData.available_to || shiftData.available_to >= formattedDate.value)
    );
};

const shiftsForTime = computed(() => {
  return props.emptyShiftsForTime
    ?.filter((shiftData) => hasMatch(shiftData))
    ?.map(({ location, locationId, shiftId, currentVolunteers, startTime, endTime }) => {
      const label = `${location}: ${formatTime(startTime)} - ${formatTime(endTime)}`;

      const volunteers = currentVolunteers.map((volunteer) => {
        const prefix = volunteer.gender === "male" ? "Bro" : "Sis";
        return `${prefix} ${volunteer.name}`;
      });
      return { label, volunteers, newLocationId: locationId, newShiftId: shiftId };
    });
});

const moveTooltip = computed(() => shiftsForTime.value?.length === 0
  ? "No other locations available"
  : `Move ${props.volunteer.name} to another shift`);

const movePopover = templateRef("movePop");
const toggle = (e: Event) => movePopover.value && movePopover.value.toggle(e);

const id = useId();
const moveButton = templateRef("moveButton");
const select = () => {
  if (!model.value) return;
  emit("update", { target: (moveButton.value as HTMLElement), selection: model.value as Selection });

  movePopover.value && movePopover.value.hide();
};
</script>

<template>
  <div class="relative">
    <button ref="moveButton"
            :id
            v-tooltip="moveTooltip"
            type="button"
            class="p-button p-component p-button-warn"
            @click="toggle">
      <span class="iconify mdi--account-arrow-right"/>
      Move
    </button>

    <PPopover ref="movePop">
      <PListbox v-model="model"
                :options="shiftsForTime"
                optionLabel="label"
                class="scroll-edge-scope-y scroll-gradient-y relative before:from-[var(--p-popover-background)] after:from-[var(--p-popover-background)] before:dark:from-[var(--p-popover-background)] after:dark:from-[var(--p-popover-background)]"
                :pt="{ listContainer: { class: 'scroll-edge-source-y' } }"
                listStyle="max-height:300px"
                @click="select">
        <template #option="{ option }">
          <div class="flex flex-col text-sm">
            <div class="font-bold">{{ option.label }}</div>
            <ul class="pl-3 text-xs">
              <li v-for="volunteer in option.volunteers" :key="volunteer" class="list-disc">
                {{ volunteer }}
              </li>
            </ul>
          </div>
        </template>
      </PListbox>
    </PPopover>
  </div>
</template>

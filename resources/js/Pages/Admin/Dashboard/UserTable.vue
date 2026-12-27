<script setup lang="ts">
import { usePage } from "@inertiajs/vue3";
import { Menu as VMenu } from "floating-vue";
import { Temporal } from "temporal-polyfill";
import { computed, inject, ref, watchEffect } from "vue";
import QuestionCircle from "@/Components/Icons/QuestionCircle.vue";
import WarningBadge from "@/Components/WarningBadge.vue";
import { numberOfWeeks } from "@/Composables/useAvailabilityActions";
import useToast from "@/Composables/useToast";
import FilledShiftsIndicator from "@/Pages/Admin/Dashboard/FilledShiftsIndicator.vue";
import PreferredLocations from "@/Pages/Admin/Dashboard/PreferredLocations.vue";
import { useGlobalState } from "@/store";
import { formatTime, shortMonthName, weekdayName } from "@/Utils/dates";
import { EnableUserAvailability } from "@/Utils/provide-inject-keys";
import { requestFailureMessage } from "@/Utils/requestFailure";
import type { Location, Shift } from "@/Composables/useLocationFilter";
import type { AssignVolunteerPayload } from "@/types/types";

/** The seven day counts a volunteer's availability is expressed in. */
type DayName = "sunday" | "monday" | "tuesday" | "wednesday" | "thursday" | "friday" | "saturday";
type DayCounts = Record<DayName, number>;

const props = withDefaults(defineProps<{
  // Both come from the modal's own selection, which starts empty.
  shift: Shift | undefined;
  location: Location | undefined;
  date: Temporal.PlainDate;
  isVisible?: boolean;
  textFilter?: string;
  mainFilters: {
    doShowFilteredVolunteers: boolean;
    doShowOnlyResponsibleBros: boolean;
    doHidePublishers: boolean;
    doShowOnlyElders: boolean;
    doShowOnlyMinisterialServants: boolean;
    doShowOnlyThoseWhoChoseLocation: boolean;
  };
}>(), {
  isVisible: false,
  textFilter: "",
});

const emit = defineEmits<{
  assignVolunteer: [payload: AssignVolunteerPayload];
}>();

const state = useGlobalState();
const columnFilters = computed(() => state.value["columnFilters"]);
const enableUserAvailability = inject(EnableUserAvailability);
const canChooseLocations = !!usePage().props.enableUserLocationChoices;
const volunteers = ref<App.Data.ExtendedUserData[]>([]);

const shiftDayKey = computed(() => weekdayName(props.date).toLowerCase());

const tableHeaders = computed(() => {
  const headers = [
    {
      text: "ID",
      value: "id",
      sortable: true,
      width: "10%",
    },
    {
      text: "Name",
      value: "name",
      sortable: true,
    },
  ];
  if (columnFilters.value.responsibleBrother.value) {
    headers.push({
      text: "Resp?",
      value: "responsibleBrother",
      sortable: true,
    });
  }
  if (columnFilters.value.gender.value) {
    headers.push({
      text: "Gender",
      value: "gender",
      sortable: true,
    });
  }
  if (columnFilters.value.appointment.value) {
    headers.push({
      text: "Appointment",
      value: "appointment",
      sortable: true,
    });
  }
  if (columnFilters.value.servingAs.value) {
    headers.push({
      text: "Serving As",
      value: "servingAs",
      sortable: true,
    });
  }
  if (columnFilters.value.maritalStatus.value) {
    headers.push({
      text: "Marital Status",
      value: "maritalStatus",
      sortable: true,
    });
  }
  if (columnFilters.value.birthYear.value) {
    headers.push({
      text: "Birth Year",
      value: "birthYear",
      sortable: true,
    });
  }
  if (columnFilters.value.mobilePhone.value) {
    headers.push({
      text: "Phone",
      value: "mobilePhone",
      sortable: false,
    });
  }
  headers.push({
    text: "Last Shift",
    value: "lastShift",
    sortable: true,
  });
  if (columnFilters.value.lastLocation.value) {
    headers.push({
      text: "Last Location",
      value: "lastLocation",
      sortable: true,
    });
  }
  if (canChooseLocations && columnFilters.value.preferredLocations.value) {
    headers.push({
      text: "Preferred Locations",
      value: "preferredLocations",
      sortable: false,
    });
  }
  if (columnFilters.value.comments.value) {
    headers.push({
      text: "Comments",
      value: "comments",
      sortable: true,
    });
  }
  if (enableUserAvailability && columnFilters.value.weeksPerMonth.value) {
    headers.push({
      text: "Weeks/Month",
      value: "weeksPerMonth",
      sortable: true,
    });
  }
  if (enableUserAvailability) {
    headers.push({
      text: "Availability",
      value: "filledShifts",
      sortable: true,
    });
  }
  headers.push({
    text: "",
    value: "action",
    sortable: false,
  });
  return headers;
});

const tableRows = computed(() => {
  return volunteers.value.map((volunteer) => {
    const prefix = volunteer.gender === "male" ? "Bro" : "Sis";
    // A day the volunteer never answered for comes back absent rather than zero.
    const daysAvailable: DayCounts = {
      sunday: volunteer.num_sundays ?? 0,
      monday: volunteer.num_mondays ?? 0,
      tuesday: volunteer.num_tuesdays ?? 0,
      wednesday: volunteer.num_wednesdays ?? 0,
      thursday: volunteer.num_thursdays ?? 0,
      friday: volunteer.num_fridays ?? 0,
      saturday: volunteer.num_saturdays ?? 0,
    };
    const daysAlreadyRostered: DayCounts = {
      sunday: Math.min(volunteer.filled_sundays ?? 0, daysAvailable.sunday),
      monday: Math.min(volunteer.filled_mondays ?? 0, daysAvailable.monday),
      tuesday: Math.min(volunteer.filled_tuesdays ?? 0, daysAvailable.tuesday),
      wednesday: Math.min(volunteer.filled_wednesdays ?? 0, daysAvailable.wednesday),
      thursday: Math.min(volunteer.filled_thursdays ?? 0, daysAvailable.thursday),
      friday: Math.min(volunteer.filled_fridays ?? 0, daysAvailable.friday),
      saturday: Math.min(volunteer.filled_saturdays ?? 0, daysAvailable.saturday),
    };

    const numDaysKey = `num_${shiftDayKey.value}s` as keyof App.Data.ExtendedUserData;
    const weeksPerMonth = (volunteer[numDaysKey] as number | undefined) ?? 0;

    return {
      id: volunteer.id,
      name: `${prefix} ${volunteer.name}`,
      gender: volunteer.gender,
      comments: volunteer.availability_comments,
      lastShift: volunteer.last_shift_date ? volunteer.last_shift_date : null,
      lastShiftTime: volunteer.last_shift_start_time ? volunteer.last_shift_start_time : null,
      filledShifts: calcShiftPercentage(daysAlreadyRostered, daysAvailable),
      weeksPerMonth,
      responsibleBrother: volunteer.responsible_brother,
      appointment: volunteer.appointment,
      servingAs: volunteer.serving_as,
      maritalStatus: volunteer.marital_status,
      birthYear: volunteer.birth_year,
      mobilePhone: volunteer.mobile_phone,
      lastLocation: volunteer.last_location_name ?? null,
      // Not as text: the search box looks through every value here, so "an" would find everyone with "Any".
      preferredLocations: volunteer.roster_locations ?? [],
      isOnHoliday: Boolean(volunteer.is_on_holiday),
      daysAlreadyRostered,
      daysAvailable,
    };
  });
});

const calcShiftPercentage = (daysRostered: DayCounts, daysAvailable: DayCounts) => {
  if (!daysAvailable) {
    return 0;
  }
  let sumOfDaysRostered = 0;
  let sumOfDaysAvailable = 0;
  for (const day of Object.keys(daysAvailable) as DayName[]) {
    if (!daysAvailable[day]) {
      continue;
    }
    // Not using Array.reduce because we're only calculating based on the days a volunteer is available
    sumOfDaysRostered += daysRostered[day];
    sumOfDaysAvailable += daysAvailable[day];
    if (sumOfDaysRostered > sumOfDaysAvailable) {
      sumOfDaysRostered = sumOfDaysAvailable;
    }
  }
  if (sumOfDaysAvailable === 0) {
    return 0;
  }
  return Math.round((sumOfDaysRostered / sumOfDaysAvailable) * 100);
};

const assignVolunteer = (volunteerId: number, volunteerName: string, isOnHoliday: boolean) => {
  // The button only exists inside a row of the table the modal opened for a
  // shift, so neither can be missing by the time it is pressed.
  if (!props.location || !props.shift) {
    return;
  }
  emit("assignVolunteer", { volunteerId, volunteerName, location: props.location, shift: props.shift, isOnHoliday });
};

const bodyRowClassNameFunction = (item: { gender?: string }) =>
  item.gender === "male"
    ? "bg-blue-100 hover:bg-blue-200 dark:bg-blue-900/40 dark:hover:bg-blue-900/60 transition duration-150 hover:ease-in"
    : "bg-pink-100 hover:bg-pink-200 dark:bg-fuchsia-900/40 dark:hover:bg-fuchsia-900/60 transition duration-150 hover:ease-in";
const bodyItemClassNameFunction = (column: string) => {
  if (column === "action") return "!text-right";
  return "";
};

const formatShiftDate = (shiftDate: string | null, shiftTime: string | null) => {
  if (!shiftDate) {
    return "Never";
  }
  const date = Temporal.PlainDate.from(shiftDate);
  const day = `${shortMonthName(date)} ${date.day}, ${date.year}`;

  return shiftTime ? `${day}, ${formatTime(shiftTime).replace(" ", "")}` : day;
};

const toast = useToast();

watchEffect(async () => {
  if (!props.isVisible || !props.shift) {
    return;
  }
  try {
    const response = await axios.get<App.Data.ExtendedUserData[]>(route("admin.available-users-for-shift", props.shift.id), {
      params: {
        date: props.date.toString(),
        showAll: props.mainFilters.doShowFilteredVolunteers ? 0 : 1,
        showOnlyResponsibleBros: props.mainFilters.doShowOnlyResponsibleBros ? 1 : 0,
        hidePublishers: props.mainFilters.doHidePublishers ? 1 : 0,
        showOnlyElders: props.mainFilters.doShowOnlyElders ? 1 : 0,
        showOnlyMinisterialServants: props.mainFilters.doShowOnlyMinisterialServants ? 1 : 0,
        showOnlyThoseWhoChoseLocation: props.mainFilters.doShowOnlyThoseWhoChoseLocation ? 1 : 0,
      },
    });
    volunteers.value = response.data;
  } catch (e) {
    console.error(e);
    if (requestFailureMessage(e)) return;
    toast.error("Unable to load volunteers, a critical error has occurred.");
  }
});

const hasDaysAvailable = (daysAvailable: DayCounts) => Object.values(daysAvailable).some((day) => day > 0);
</script>

<template>
  <div class="volunteers">
    <easy-data-table :headers="tableHeaders"
                     :items="tableRows"
                     :search-value="textFilter"
                     :filter-options="[]"
                     :show-hover="false"
                     :body-row-class-name="bodyRowClassNameFunction"
                     :body-item-class-name="bodyItemClassNameFunction">
      <template #header-responsibleBrother="header">
        <v-menu class="mr-1 inline-block">
          <span><QuestionCircle /></span>

          <template #popper>
            <div class="max-w-[300px]">Is volunteer a 'trained responsible brother'?</div>
          </template>
        </v-menu>
        {{ header['text'] }}
      </template>

      <template #header-filledShifts="header">
        <v-menu class="mr-1 inline-block">
          <span><QuestionCircle /></span>

          <template #popper>
            <div class="max-w-[300px]">
              <p class="text-sm font-bold">Diagram Explanation</p>
              <div class="flex gap-x-1 mt-2 mb-3">
                <small class="self-center text-center text-xs border-slate-500 border-r pr-1 mr-2 w-8">
                  %<br>62
                </small>

                <template v-for="(days, key) in { tu: { a: 3, f: 2 }, fr: { a: 1, f: 0 }, sa:{ a: 4, f: 3 } }"
                          :key="key">
                  <small v-if="days" class="block text-center">
                    <span>{{ key }}</span><br>
                    <FilledShiftsIndicator :available="days.a" :filled="days.f" />
                  </small>
                </template>
              </div>
              <p class="text-sm mb-3">
                In this example, the above volunteer has been rostered on
                62% of the shifts he's made himself available for. Each month, he's made himself
                available for 3 Tuesdays, 1 Friday and 4 Saturdays, but <em>this month</em>
                (i.e. the month selected in the calendar) he's only been rostered on for 2
                Tuesdays and 3 Saturdays.
              </p>
              <p class="text-sm">
                Note, the percentage figure does not take into account extra
                shifts the volunteer has taken outside of his 'regular' availability. In the
                example above, if the volunteer accepted an extra shift on a Sunday, this wont
                affect the percentage.
              </p>
            </div>
          </template>
        </v-menu>
        {{ header['text'] }}
      </template>

      <template #item-name="{ name, comments, isOnHoliday }">
        {{ name }}
        <WarningBadge v-if="isOnHoliday" class="ms-1" label="On holiday" data-testid="on-holiday-label" />
        <div v-if="!columnFilters.comments.value && comments"
             class="ms-0.5 text-xs italic text-neutral-900 dark:text-neutral-200">
          <div>{{ comments }}</div>
        </div>
      </template>

      <template #item-comments="{ comments }">
        <span class="text-xs italic text-neutral-900 dark:text-neutral-200">{{ comments }}</span>
      </template>

      <template #item-responsibleBrother="{ responsibleBrother }">
        <span v-if="responsibleBrother" class="text-green-500">Yes</span>
        <span v-else class="text-gray-500">No</span>
      </template>

      <template #item-appointment="{ appointment }">
        {{ appointment }}
      </template>

      <template #item-servingAs="{ servingAs }">
        {{ servingAs }}
      </template>

      <template #item-maritalStatus="{ maritalStatus }">
        {{ maritalStatus }}
      </template>

      <template #item-birthYear="{ birthYear }">
        {{ birthYear }}
      </template>

      <template #item-lastLocation="{ lastLocation }">
        {{ lastLocation ?? "Never" }}
      </template>

      <template #item-preferredLocations="{ preferredLocations }">
        <PreferredLocations :locations="preferredLocations" :current-location-id="location?.id" />
      </template>

      <template #item-mobilePhone="{ mobilePhone }">
        <div class="flex flex-wrap justify-center">
          <small class="text-xs w-full text-center">{{ mobilePhone }}</small>
          <a :href="`tel:${mobilePhone}`" class="block p-2">
            <img src="/images/phone.svg"
                 class="max-w-16 max-h-16 dark:invert"
                 alt="Phone" />
          </a>
          <a :href="`sms:${mobilePhone}`" class="block p-2">
            <img src="/images/sms.svg"
                 class="max-w-16 max-h-16 dark:invert"
                 alt="SMS" />
          </a>
        </div>
      </template>

      <template #item-lastShift="{ lastShift, lastShiftTime }">
        {{ formatShiftDate(lastShift, lastShiftTime) }}
      </template>

      <template #item-weeksPerMonth="{ weeksPerMonth }">
        <span v-if="weeksPerMonth > 0">{{ numberOfWeeks[weeksPerMonth as keyof typeof numberOfWeeks] }}</span>
        <span v-else class="italic text-gray-500">Not set</span>
      </template>

      <template #item-filledShifts="{ daysAlreadyRostered, daysAvailable, filledShifts }">
        <div class="flex gap-x-1">
          <small v-if="!hasDaysAvailable(daysAvailable)" class="italic pl-5">Not set</small>

          <template v-else>
            <small class="self-center text-center text-xs border-slate-500 border-r pr-1 mr-2 w-8">
              %<br>{{ filledShifts }}
            </small>

            <template v-for="(days, key) in daysAvailable" :key="key">
              <small v-if="days" class="block text-center">
                <span>{{ String(key).substring(0, 2) }}</span><br>
                <FilledShiftsIndicator :available="days" :filled="daysAlreadyRostered[key]" />
              </small>
            </template>
          </template>
        </div>
      </template>

      <template #item-action="{ id, name, isOnHoliday }">
        <PButton severity="info" @click="assignVolunteer(id, name, isOnHoliday)">
          <span class="iconify mdi--user-add"/>
        </PButton>
      </template>
    </easy-data-table>
  </div>
</template>

<style lang="scss">
.volunteers .data-table table {
  border-spacing: 0 2px;

  thead th {
    @apply select-none;
  }
}

.phone-actions {
  width: 16px;
  height: 16px;
  max-width: 16px;
  max-height: 16px;
  @apply bg-slate-700 dark:bg-slate-400 bg-no-repeat block;

  &.phone {
    mask: url('/images/phone.svg');
  }

  &.sms {
    mask: url('/images/sms.svg');
  }
}
</style>

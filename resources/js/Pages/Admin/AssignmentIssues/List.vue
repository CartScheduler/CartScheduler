<script setup lang="ts">
import { Link } from "@inertiajs/vue3";
import { Temporal } from "temporal-polyfill";
import { computed, ref } from "vue";
import { formatDayMonth, formatTime, shortWeekdayName } from "@/Utils/dates";

type Issue = App.Data.AssignmentIssueData;
type SortColumn = "shift" | "location" | "volunteer" | "reason" | "provenance";
type SortDirection = "asc" | "desc";

const { issues } = defineProps<{
  issues: Issue[];
}>();

/** "Mon 15 Sep 2025" */
const formatDate = (value: string) => {
  const date = Temporal.PlainDate.from(value);

  return `${shortWeekdayName(date)} ${formatDayMonth(date)} ${date.year}`;
};
const formatShortDate = (value: string) => formatDayMonth(Temporal.PlainDate.from(value));

const holidayRange = (issue: Issue) => {
  if (!issue.holiday_start || !issue.holiday_end) {
    return "";
  }
  return issue.holiday_start === issue.holiday_end
    ? formatShortDate(issue.holiday_start)
    : `${formatShortDate(issue.holiday_start)} – ${formatShortDate(issue.holiday_end)}`;
};

/** Not for a self-booking: the volunteer is already named in the row. */
const assignedByName = (issue: Issue) => issue.assignment_source === "self" ? undefined : issue.assigned_by_name;

const provenance = (issue: Issue) => {
  if (!issue.assignment_source_label) {
    return "Unknown";
  }
  const name = assignedByName(issue);
  return name
    ? `${issue.assignment_source_label} (${name})`
    : issue.assignment_source_label;
};

/** The shift's date and start time, which sort correctly as text. */
const shiftKey = (issue: Issue) => `${issue.shift_date} ${issue.start_time}`;

const columns: { key: SortColumn; label: string }[] = [
  { key: "shift", label: "Shift" },
  { key: "location", label: "Location" },
  { key: "volunteer", label: "Volunteer" },
  { key: "reason", label: "Reason" },
  { key: "provenance", label: "Assigned" },
];

const sortValues: Record<SortColumn, (issue: Issue) => string> = {
  shift: shiftKey,
  location: (issue) => issue.location_name,
  volunteer: (issue) => issue.volunteer_name,
  reason: (issue) => `${issue.reason_label} ${issue.holiday_start ?? ""}`,
  // Groups by source (Admin, Self-booked, then Unknown last), then by who made the assignment. The leading rank
  // puts Unknown last; a symbol would not, because localeCompare sorts punctuation before letters.
  provenance: (issue) => issue.assignment_source_label
    ? `0 ${issue.assignment_source_label} ${assignedByName(issue) ?? ""}`
    : "1",
};

const sortColumn = ref<SortColumn>("shift");
const sortDirection = ref<SortDirection>("asc");

const sortBy = (column: SortColumn) => {
  if (sortColumn.value === column) {
    sortDirection.value = sortDirection.value === "asc" ? "desc" : "asc";
    return;
  }
  sortColumn.value = column;
  sortDirection.value = "asc";
};

const sortedIssues = computed(() => {
  const sortValue = sortValues[sortColumn.value];
  const direction = sortDirection.value === "asc" ? 1 : -1;

  return issues
    .map((issue) => ({ issue, value: sortValue(issue), shift: shiftKey(issue) }))
    .sort((a, b) => {
      const byColumn = a.value.localeCompare(b.value, undefined, { sensitivity: "base" });
      // Rows that tie stay in shift order, nearest first, whichever way the column is sorted.
      return byColumn !== 0 ? byColumn * direction : a.shift.localeCompare(b.shift);
    })
    .map(({ issue }) => issue);
});

const ariaSort = (column: SortColumn) => {
  if (sortColumn.value !== column) {
    return "none";
  }
  return sortDirection.value === "asc" ? "ascending" : "descending";
};
</script>

<template>
  <PageHeader title="Assignment Issues">
    <div class="flex justify-between">
      <h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">Assignment Issues</h2>
      <BackButton class="mx-3" :href="route('admin.dashboard')" />
    </div>
  </PageHeader>
  <div class="bg-panel dark:bg-panel-dark border-neutral-300/75 dark:border-neutral-800 sm:border sm:rounded-lg sm:p-6">
    <p class="text-sm text-gray-600 dark:text-gray-400">
      Volunteers who are assigned to a shift they can no longer do. Assign a replacement on the dashboard;
      an issue leaves this list once the volunteer is removed from the shift, or their holiday changes.
      Moving them to another shift on the same day does not clear it.
    </p>

    <p v-if="issues.length === 0" class="mt-6 font-medium" data-testid="no-issues">No assignment issues.</p>

    <div v-else class="stacked-table mt-6" role="region" aria-label="Assignment Issues" tabindex="0">
      <table class="w-full text-sm text-left">
        <thead class="border-b border-neutral-300/75 dark:border-neutral-700">
          <tr>
            <th v-for="column in columns"
                :key="column.key"
                scope="col"
                class="py-2 pe-4 font-semibold whitespace-nowrap"
                :aria-sort="ariaSort(column.key)">
              <button type="button"
                      class="inline-flex items-center gap-1 hover:underline"
                      :data-testid="`sort-${column.key}`"
                      @click="sortBy(column.key)">
                {{ column.label }}
                <span v-if="sortColumn === column.key"
                      class="iconify"
                      :class="sortDirection === 'asc' ? 'mdi--arrow-up' : 'mdi--arrow-down'"
                      aria-hidden="true" />
              </button>
            </th>
            <th scope="col" class="py-2 pe-4 font-semibold">Also on this shift</th>
            <th scope="col" class="py-2"><span class="sr-only">Actions</span></th>
          </tr>
        </thead>
        <tbody class="divide-y divide-neutral-300/75 dark:divide-neutral-800">
          <tr v-for="issue in sortedIssues" :key="issue.id" class="align-top" data-testid="assignment-issue">
            <th scope="row" class="py-3 pe-4 font-normal whitespace-nowrap">
              <div class="font-semibold">{{ formatDate(issue.shift_date) }}</div>
              <div>{{ formatTime(issue.start_time) }} – {{ formatTime(issue.end_time) }}</div>
            </th>
            <td class="py-3 pe-4" data-label="Location">{{ issue.location_name }}</td>
            <td class="py-3 pe-4" data-label="Volunteer">
              <div class="font-semibold">{{ issue.volunteer_name }}</div>
              <div><a :href="`tel:${issue.volunteer_phone}`">{{ issue.volunteer_phone }}</a></div>
              <div><a :href="`mailto:${issue.volunteer_email}`">{{ issue.volunteer_email }}</a></div>
            </td>
            <td class="py-3 pe-4" data-label="Reason">
              <div v-if="holidayRange(issue)" class="font-semibold leading-tight">{{ holidayRange(issue) }}</div>
              <div class="leading-tight">
                {{ issue.holiday_description ? `${issue.reason_label}: ${issue.holiday_description}` : issue.reason_label }}
              </div>
            </td>
            <td class="py-3 pe-4" data-label="Assigned" data-testid="provenance">{{ provenance(issue) }}</td>
            <td class="py-3 pe-4" data-label="Also on this shift">
              {{ issue.other_volunteers.length ? issue.other_volunteers.join(", ") : "Nobody" }}
            </td>
            <td class="py-3 text-right">
              <PButton :as="Link"
                       :href="route('admin.dashboard', { date: issue.shift_date, shift: issue.shift_id, volunteer: issue.volunteer_id })"
                       label="Reassign"
                       icon="iconify mdi--account-switch-outline"
                       size="small"
                       severity="info"
                       variant="outlined"
                       class="whitespace-nowrap !no-underline" />
            </td>
          </tr>
        </tbody>
      </table>
    </div>
  </div>
</template>

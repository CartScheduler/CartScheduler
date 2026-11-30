<script setup lang="ts">
import { format, parse, parseISO } from "date-fns";

defineProps<{
  issues: App.Data.AssignmentIssueData[];
}>();

const formatDate = (date: string) => format(parseISO(date), "EEE d MMM yyyy");
const formatShortDate = (date: string) => format(parseISO(date), "d MMM");
const formatTime = (time: string) => format(parse(time, "HH:mm:ss", new Date()), "h:mm a");

const holidayRange = (issue: App.Data.AssignmentIssueData) => {
  if (!issue.holiday_start || !issue.holiday_end) {
    return "";
  }
  return issue.holiday_start === issue.holiday_end
    ? formatShortDate(issue.holiday_start)
    : `${formatShortDate(issue.holiday_start)} – ${formatShortDate(issue.holiday_end)}`;
};

const provenance = (issue: App.Data.AssignmentIssueData) => {
  if (!issue.assignment_source_label) {
    return "Unknown";
  }
  return issue.assigned_by_name
    ? `${issue.assignment_source_label} (${issue.assigned_by_name})`
    : issue.assignment_source_label;
};
</script>

<template>
  <PageHeader title="Assignment issues">
    <div class="flex justify-between">
      <h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">Assignment issues</h2>
      <BackButton class="mx-3" :href="route('admin.dashboard')" />
    </div>
  </PageHeader>
  <div class="bg-panel dark:bg-panel-dark border border-neutral-300/75 dark:border-neutral-800 sm:rounded-lg sm:p-6">
    <p class="text-sm text-gray-600 dark:text-gray-400">
      Volunteers who are assigned to a shift they can no longer do. Assign a replacement on the dashboard;
      an issue leaves this list once the volunteer is moved or removed, or their holiday changes.
    </p>

    <p v-if="issues.length === 0" class="mt-6 font-medium" data-testid="no-issues">No assignment issues.</p>

    <ul v-else class="mt-6 flex flex-col">
      <li v-for="(issue, index) in issues"
          :key="issue.id"
          class="grid gap-3 sm:grid-cols-[12rem_1fr_auto]"
          :class="{ 'border-t border-neutral-300/75 dark:border-neutral-800 pt-4 mt-4': index > 0 }"
          data-testid="assignment-issue">
        <div>
          <div class="font-semibold">{{ formatDate(issue.shift_date) }}</div>
          <div class="text-sm">{{ formatTime(issue.start_time) }} – {{ formatTime(issue.end_time) }}</div>
          <div class="text-sm">{{ issue.location_name }}</div>
        </div>
        <div class="text-sm flex flex-col gap-1">
          <div>
            <span class="font-semibold text-base">{{ issue.volunteer_name }}</span>
            <span class="ms-2 inline-flex items-center rounded-full px-2 text-xs font-semibold bg-amber-500 text-amber-950">
              {{ issue.reason_label }}<template v-if="holidayRange(issue)">: {{ holidayRange(issue) }}</template>
            </span>
          </div>
          <div v-if="issue.holiday_description" class="italic">{{ issue.holiday_description }}</div>
          <div>
            <a :href="`tel:${issue.volunteer_phone}`">{{ issue.volunteer_phone }}</a>
            ·
            <a :href="`mailto:${issue.volunteer_email}`">{{ issue.volunteer_email }}</a>
          </div>
          <div>Assigned: {{ provenance(issue) }}</div>
          <div>
            Also on this shift:
            {{ issue.other_volunteers.length ? issue.other_volunteers.join(", ") : "nobody" }}
          </div>
        </div>
        <div class="sm:self-center">
          <Link :href="route('admin.dashboard', { date: issue.shift_date })"
                class="inline-flex items-center gap-1 underline">
            <span class="iconify mdi--account-switch-outline" />
            Reassign
          </Link>
        </div>
      </li>
    </ul>
  </div>
</template>

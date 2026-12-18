<script setup lang="ts">
import { computed, ref } from "vue";
import WarningBadge from "@/Components/WarningBadge.vue";
import SendRecipientsDialog from "./SendRecipientsDialog.vue";

const props = defineProps<{
  recipients: App.Data.EmailTemplateRecipientData;
  preview?: App.Data.EmailSendPreviewData | null | undefined;
}>();

const showRecipients = ref(false);

/** Shifts in the Release Period the next send skips, whatever the reason. */
const notEmailedShiftCount = computed(() => [
  ...props.preview?.disabled_volunteers ?? [],
  ...props.preview?.on_holiday ?? [],
  ...props.preview?.opted_out ?? [],
  ...props.preview?.already_emailed ?? [],
].reduce((total, volunteer) => total + volunteer.assignment_count, 0));

/** Whether anyone has a shift in the Release Period, emailed or not. */
const hasAssignedVolunteers = computed(() => (props.preview?.recipients.length ?? 0) > 0 || notEmailedShiftCount.value > 0);

/** A Shift Reminder covers one date; the release email covers a Release Period. */
const noShiftsLabel = computed(() => props.preview?.period_start === props.preview?.period_end
  ? "No volunteers have shifts on this date yet"
  : "No volunteers have shifts in this Release Period yet");

const countLabel = (count: number, singular: string, plural: string) => `${count} ${count === 1 ? singular : plural}`;
</script>

<template>
  <dl class="min-w-0">
    <dt class="text-xs font-medium uppercase tracking-wide text-gray-500 dark:text-gray-400">Recipients</dt>
    <dd v-if="preview" class="mt-1 text-sm">
      <p v-if="preview.recipients.length === 0" class="font-medium text-neutral-800 dark:text-neutral-200">
        {{ hasAssignedVolunteers ? "No volunteers will be emailed" : noShiftsLabel }}
      </p>
      <button v-else
              type="button"
              class="flex items-center gap-1 font-medium text-indigo-600 hover:text-indigo-800 dark:text-indigo-400 dark:hover:text-indigo-300"
              aria-haspopup="dialog"
              @click="showRecipients = true">
        <span>{{ countLabel(preview.recipients.length, "volunteer", "volunteers") }}</span>
        <span class="iconify mdi--table-eye text-base" aria-hidden="true" />
      </button>
      <button v-if="notEmailedShiftCount > 0"
              type="button"
              class="mt-1.5 block text-left hover:opacity-80"
              aria-haspopup="dialog"
              @click="showRecipients = true">
        <WarningBadge :label="`${countLabel(notEmailedShiftCount, 'assigned shift', 'assigned shifts')} won't be emailed`" />
      </button>
      <p class="mt-2 text-xs text-gray-500 dark:text-gray-400">
        Based on current assignments {{ preview.period_start === preview.period_end ? "on" : "between" }} {{ preview.period_label }}.
      </p>
      <SendRecipientsDialog v-model:visible="showRecipients"
                            :preview="preview" />
    </dd>
    <dd v-else class="mt-1 text-sm text-neutral-800 dark:text-neutral-200">
      {{ recipients.summary }}
    </dd>
  </dl>
</template>

<script setup lang="ts">
import { breakpointsTailwind, useBreakpoints } from "@vueuse/core";
import { computed, ref, watch } from "vue";
import { statusToneTextClass } from "@/Utils/notificationStatusTone";

const { preview } = defineProps<{
  preview: App.Data.ShiftAssignmentsReleasedPreviewData;
}>();

const visible = defineModel<boolean>("visible", { required: true });

/** A bottom sheet suits a phone; on anything wider the dialog floats in the centre. */
const isMobile = useBreakpoints(breakpointsTailwind).smaller("sm");

const search = ref("");

type Status = "emailed" | "disabled" | "on-holiday" | "opted-out" | "already-emailed";

const statusLabels: Record<Status, string> = {
  "emailed": "Will be emailed",
  "disabled": "Account disabled",
  "on-holiday": "On holiday",
  "opted-out": "Opted out",
  "already-emailed": "Already emailed",
};

const rows = computed(() => [
  ...preview.recipients.map((volunteer) => ({ ...volunteer, status: "emailed" as Status })),
  ...preview.disabled_volunteers.map((volunteer) => ({ ...volunteer, status: "disabled" as Status })),
  ...preview.on_holiday.map((volunteer) => ({ ...volunteer, status: "on-holiday" as Status })),
  ...preview.opted_out.map((volunteer) => ({ ...volunteer, status: "opted-out" as Status })),
  ...preview.already_emailed.map((volunteer) => ({ ...volunteer, status: "already-emailed" as Status })),
].sort((first, second) =>
  // Anyone the send skips comes first, as they are the ones an admin may need to act on.
  Number(first.status === "emailed") - Number(second.status === "emailed")
  || first.name.localeCompare(second.name, undefined, { sensitivity: "base" })));

const filteredRows = computed(() => {
  const term = search.value.trim().toLowerCase();
  return term
    ? rows.value.filter((row) => row.name.toLowerCase().includes(term) || row.email.toLowerCase().includes(term))
    : rows.value;
});

watch(visible, (isVisible) => {
  if (isVisible) {
    search.value = "";
  }
});
</script>

<template>
  <Dialog v-model:visible="visible"
          dismissable-mask
          class="sm:w-full sm:max-w-3xl"
          :position="isMobile ? 'bottom' : 'center'">
    <template #header>
      <h3 class="text-xl font-semibold">Recipients</h3>
    </template>

    <!-- A fixed height keeps the dialog still while searching; only the table scrolls. -->
    <div class="flex h-[min(36rem,70dvh)] flex-col gap-3">
      <PInputText v-model="search"
                  type="search"
                  placeholder="Search by name or email"
                  aria-label="Search volunteers"
                  autocomplete="off"
                  fluid />

      <div class="min-h-0 flex-1 overflow-y-auto overscroll-contain rounded-md border std-border">
        <table class="w-full text-left text-sm">
          <thead class="sticky top-0 bg-neutral-100 text-xs uppercase text-gray-500 dark:bg-slate-800 dark:text-gray-400">
            <tr>
              <th scope="col" class="px-3 py-2">Name</th>
              <th scope="col" class="px-3 py-2">Email</th>
              <th scope="col" class="px-3 py-2 text-right">Shifts</th>
              <th scope="col" class="px-3 py-2">Status</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-neutral-200 dark:divide-neutral-700">
            <tr v-for="row in filteredRows" :key="`${row.status}-${row.email}`">
              <td class="px-3 py-2 text-neutral-800 dark:text-neutral-200">{{ row.name }}</td>
              <td class="px-3 py-2 text-gray-600 dark:text-gray-400 break-all">{{ row.email }}</td>
              <td class="px-3 py-2 text-right tabular-nums">{{ row.assignment_count }}</td>
              <td class="px-3 py-2">
                <span class="whitespace-nowrap font-medium"
                      :class="statusToneTextClass[row.status === 'emailed' ? 'success' : 'warning']"
                      :data-status="row.status">
                  {{ statusLabels[row.status] }}
                </span>
              </td>
            </tr>
          </tbody>
        </table>
        <p v-if="filteredRows.length === 0" class="px-3 py-4 text-sm text-gray-500 dark:text-gray-400">
          No volunteers match your search.
        </p>
      </div>
    </div>
  </Dialog>
</template>

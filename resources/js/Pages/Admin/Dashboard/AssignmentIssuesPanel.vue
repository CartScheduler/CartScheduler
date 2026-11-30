<script setup lang="ts">
import { Link } from "@inertiajs/vue3";

const { counts } = defineProps<{
  counts: App.Data.AssignmentIssueCountsData;
}>();
</script>

<template>
  <Link :href="route('admin.assignment-issues')"
        class="card grid grid-cols-[2fr_3fr] gap-4 items-center cursor-pointer subtle-zoom transition-[transform,background-color,color] duration-300"
        data-testid="assignment-issues-panel">
    <div class="text-6xl font-semibold justify-self-center tabular-nums"
         :class="{ 'text-amber-600 dark:text-amber-400': counts.open > 0 }">
      {{ counts.open }}
    </div>
    <div class="col-start-2">
      <div class="font-black">Assignment issues</div>
      <div v-if="counts.open === 0">No assignment issues.</div>

      <template v-else>
        <div>Volunteers assigned to a shift they can no longer do.</div>
        <div class="text-sm font-semibold mt-1" data-testid="assignment-issues-next-7-days">
          {{ counts.next_7_days }} in the next 7 days
        </div>
      </template>
    </div>
  </Link>
</template>

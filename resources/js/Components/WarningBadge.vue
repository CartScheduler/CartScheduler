<script setup lang="ts">
const { label, showIcon = true } = defineProps<{
  label: string | number;
  /** Off for a bare count, such as the number beside a menu item. */
  showIcon?: boolean;
}>();
</script>

<template>
  <span class="inline-flex shrink-0 items-center gap-1 rounded-full border border-amber-500 px-2 py-0.5 text-xs font-medium text-amber-700 dark:border-amber-500 dark:text-amber-300"
        data-status="warning">
    <span v-if="showIcon" class="iconify mdi--alert-outline" aria-hidden="true" />
    {{ label }}
  </span>
</template>

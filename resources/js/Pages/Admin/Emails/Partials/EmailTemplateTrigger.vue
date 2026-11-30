<script setup lang="ts">
defineProps<{
  trigger: App.Data.EmailTemplateTriggerData;
  preview?: App.Data.ShiftAssignmentsReleasedPreviewData | null | undefined;
}>();
</script>

<template>
  <div class="min-w-0">
    <dl v-if="preview">
      <dt class="text-xs font-medium uppercase tracking-wide text-gray-500 dark:text-gray-400">Sent when</dt>
      <dd class="mt-1 font-medium text-neutral-800 dark:text-neutral-200">{{ preview.sends_at_label }}</dd>
    </dl>
    <p v-if="preview" class="mt-3 flex items-start gap-1.5 text-sm text-gray-600 dark:text-gray-400">
      <span class="iconify mdi--repeat mt-0.5 shrink-0 text-base" aria-hidden="true" />
      <span>{{ trigger.summary }}</span>
    </p>
    <dl v-else>
      <dt class="text-xs font-medium uppercase tracking-wide text-gray-500 dark:text-gray-400">Sent when</dt>
      <dd class="mt-1 text-sm text-neutral-800 dark:text-neutral-200">{{ trigger.summary }}</dd>
    </dl>
  </div>
</template>

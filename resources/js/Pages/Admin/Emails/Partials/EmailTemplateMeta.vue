<script setup lang="ts">
import { Deferred } from "@inertiajs/vue3";
import { computed } from "vue";
import WarningBadge from "@/Components/WarningBadge.vue";
import EmailTemplateRecipients from "./EmailTemplateRecipients.vue";
import EmailTemplateTrigger from "./EmailTemplateTrigger.vue";

const { template, sendPreview, settingsOnPage = false } = defineProps<{
  template: App.Data.EmailTemplateData;
  /** Undefined while loading, null for emails that have no scheduled send to preview. */
  sendPreview?: App.Data.EmailSendPreviewData | null | undefined;
  settingsOnPage?: boolean;
}>();

const isDisabled = computed(() => template.trigger?.enabled === false);

const disabledHelp = computed(() => settingsOnPage
  ? "This email is turned off. Turn it on in Reminder Settings above."
  : "This email is turned off. Contact your IT team to enable it.");
</script>

<template>
  <section v-if="template.trigger || template.description || template.recipients"
           class="card bg-panel dark:bg-panel-dark sm:p-5">
    <div v-if="isDisabled" class="mb-4 flex justify-end">
      <WarningBadge v-tooltip.top="disabledHelp"
                    class="cursor-help"
                    label="Disabled" />
    </div>

    <Deferred v-if="template.trigger || template.recipients" data="sendPreview">
      <template #fallback>
        <div class="grid gap-4 sm:grid-cols-2 animate-pulse" aria-hidden="true">
          <div v-for="label in ['Recipients', 'Sent when']" :key="label">
            <div class="text-xs font-medium uppercase tracking-wide text-gray-500 dark:text-gray-400">{{ label }}</div>
            <div class="mt-2 h-4 w-40 rounded bg-neutral-200 dark:bg-slate-700" />
          </div>
        </div>
      </template>

      <div class="grid gap-4 sm:grid-cols-2">
        <EmailTemplateRecipients v-if="template.recipients"
                                 :recipients="template.recipients"
                                 :preview="sendPreview" />
        <EmailTemplateTrigger v-if="template.trigger"
                              :trigger="template.trigger"
                              :preview="sendPreview" />
      </div>
    </Deferred>
    <p v-else class="text-sm text-gray-600 dark:text-gray-400">
      {{ template.description }}
    </p>
  </section>
</template>

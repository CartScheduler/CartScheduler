<script setup lang="ts">
import { router } from "@inertiajs/vue3";
import EmailTemplateForm from "./Partials/EmailTemplateForm.vue";
import ShiftReminderSettingsForm from "./Partials/ShiftReminderSettingsForm.vue";

defineProps<{
  template: App.Data.EmailTemplateData;
  sendPreview?: App.Data.EmailSendPreviewData | null;
  reminderSettings?: App.Data.ShiftReminderSettingsData | null;
}>();

const listRouteAction = () => {
  router.visit(route("admin.emails.index"));
};
</script>

<template>
  <PageHeader :title="`Edit ${template.name}`">
    <div class="flex justify-between">
      <h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">{{ template.name }}</h2>
      <BackButton class="mx-3" outline @click.prevent="listRouteAction" />
    </div>
  </PageHeader>
  <div class="max-w-7xl mx-auto pb-10 sm:pt-10 sm:px-6 lg:px-8 flex flex-col gap-6">
    <ShiftReminderSettingsForm v-if="reminderSettings" :settings="reminderSettings" />
    <EmailTemplateForm :template="template"
                       :send-preview="sendPreview"
                       :settings-on-page="!!reminderSettings"
                       @cancel="listRouteAction" />
  </div>
</template>

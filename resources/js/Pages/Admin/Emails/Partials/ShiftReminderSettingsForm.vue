<script setup lang="ts">
import { useForm } from "@inertiajs/vue3";
import { computed } from "vue";
import useToast from "@/Composables/useToast";
import JetInputError from "@/Jetstream/InputError.vue";
import JetLabel from "@/Jetstream/Label.vue";

const { settings } = defineProps<{
  settings: App.Data.ShiftReminderSettingsData;
}>();

const toast = useToast();

const form = useForm({
  enabled: settings.enabled,
  send_at: settings.send_at,
  days_before: settings.days_before,
});

/** The schedule in words, so an admin can check it reads the way they meant before saving. */
const scheduleSummary = computed(() => {
  const days = form.days_before === 1 ? "the next day" : `${form.days_before} days later`;
  return `Every day at ${form.send_at || "the chosen time"}, volunteers are reminded of their shifts ${days}.`;
});

const submit = () => {
  // The redirect reloads the page, so the preview and the on/off badge follow the new settings.
  form.put(route("admin.emails.shift-reminder-settings.update"), {
    preserveScroll: true,
    onSuccess: () => form.defaults(),
    onError: () => toast.error("Reminder settings could not be saved.", "Not Saved!", { group: "bottom" }),
  });
};
</script>

<template>
  <form class="card bg-panel dark:bg-panel-dark sm:p-5" @submit.prevent="submit">
    <h3 class="text-base font-semibold text-neutral-800 dark:text-neutral-200">Reminder Settings</h3>

    <div class="mt-4 grid gap-4 sm:grid-cols-3">
      <div>
        <JetLabel for="shift-reminders-enabled" value="Send reminders" :form error-key="enabled" />
        <PToggleSwitch v-model="form.enabled" input-id="shift-reminders-enabled" class="mt-2" />
        <JetInputError :message="form.errors.enabled" class="mt-2" />
      </div>

      <div>
        <JetLabel for="shift-reminders-send-at" value="Time of day" :form error-key="send_at" />
        <PInputText id="shift-reminders-send-at"
                    v-model="form.send_at"
                    type="time"
                    class="mt-1"
                    fluid />
        <JetInputError :message="form.errors.send_at" class="mt-2" />
      </div>

      <div>
        <JetLabel for="shift-reminders-days-before" value="Days before the shift" :form error-key="days_before" />
        <PInputNumber v-model="form.days_before"
                      input-id="shift-reminders-days-before"
                      class="mt-1"
                      :min="1"
                      :max="14"
                      :use-grouping="false"
                      :max-fraction-digits="0"
                      show-buttons
                      fluid />
        <JetInputError :message="form.errors.days_before" class="mt-2" />
      </div>
    </div>

    <p class="mt-4 text-sm text-gray-600 dark:text-gray-400">
      {{ scheduleSummary }}
      Times are in the app's timezone. If the server misses the time, the reminders go out as soon after it as
      they can that day.
    </p>

    <div class="mt-4 flex justify-end">
      <PButton label="Save Reminder Settings"
               type="submit"
               :loading="form.processing"
               :disabled="!form.isDirty" />
    </div>
  </form>
</template>

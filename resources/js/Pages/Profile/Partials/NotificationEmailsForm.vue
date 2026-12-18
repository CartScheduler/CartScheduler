<script setup lang="ts">
import { router } from "@inertiajs/vue3";
import { ref } from "vue";
import useToast from "@/Composables/useToast";
import JetFormSection from "@/Jetstream/FormSection.vue";

const { receivesNotificationEmails } = defineProps<{
  receivesNotificationEmails: boolean;
}>();

const toast = useToast();

const isOn = ref(receivesNotificationEmails);
const isSaving = ref(false);

/**
 * Saved as soon as it is flipped, like the display preferences, so the toast is
 * the confirmation a Save button would otherwise give. Anything short of a
 * successful save puts the switch back, so it never shows a choice that was not
 * stored. That is checked in onFinish: Inertia calls onError only for validation
 * errors, not for an expired session, a server error or a lost connection.
 */
const onToggled = (receives: boolean) => {
  isOn.value = receives;
  isSaving.value = true;
  let wasSaved = false;

  router.put(route("update.user.notification-emails"), { receives_notification_emails: receives }, {
    preserveScroll: true,
    preserveState: true,
    onSuccess: () => {
      wasSaved = true;
      toast.success(
        receives
          ? "You will be emailed about your shifts again."
          : "You won't be emailed about your shifts. Account emails, such as password resets, still come through.",
        "Saved",
      );
    },
    onFinish: () => {
      isSaving.value = false;
      if (!wasSaved) {
        isOn.value = !receives;
        toast.error("Your email setting could not be saved. Please try again.");
      }
    },
  });
};
</script>

<template>
  <JetFormSection>
    <template #title>
      Email Notifications
    </template>

    <template #description>
      Choose whether we email you about your shifts.
    </template>

    <template #form>
      <div class="col-span-6">
        <label class="flex cursor-pointer items-start gap-3">
          <PToggleSwitch :model-value="isOn"
                         :disabled="isSaving"
                         class="mt-0.5 shrink-0"
                         @update:model-value="onToggled($event)" />
          <span>
            <span class="block text-neutral-900 dark:text-neutral-100">
              Receive notification emails
            </span>
            <span class="block text-sm text-neutral-600 dark:text-neutral-300">
              Emails about your shifts, such as when your shift assignments are released. Emails about your
              account, such as password resets, are always sent.
            </span>
          </span>
        </label>
      </div>
    </template>
  </JetFormSection>
</template>

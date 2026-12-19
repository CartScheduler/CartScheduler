<script setup lang="ts">
import { nextTick, reactive, ref, useTemplateRef } from "vue";
import JetDialogModal from "./DialogModal.vue";
import JetInput from "./Input.vue";
import JetInputError from "./InputError.vue";
import JetSecondaryButton from "./SecondaryButton.vue";

const emit = defineEmits(["confirmed"]);

defineProps({
  title: {
    type: String,
    default: "Confirm Password",
  },
  content: {
    type: String,
    default: "For your security, please confirm your password to continue.",
  },
  button: {
    type: String,
    default: "Confirm",
  },
});

const confirmingPassword = ref(false);

/**
 * `ref="passwordInput"` in the template creates no binding under `<script
 * setup>`, so the focus call in the failure branch below was reaching an
 * undeclared name and throwing instead of refocusing the field.
 */
const passwordInput = useTemplateRef("passwordInput");

const form = reactive({
  password: "",
  error: "",
  processing: false,
});

const startConfirmingPassword = () => {
  void axios.get(route("password.confirmation")).then((response) => {
    if (response.data.confirmed) {
      emit("confirmed");
    } else {
      confirmingPassword.value = true;
    }
  });
};

const confirmPassword = () => {
  form.processing = true;

  axios.post(route("password.confirm"), {
    password: form.password,
  }).then(() => {
    form.processing = false;

    closeModal();
    void nextTick().then(() => emit("confirmed"));

  }).catch((error) => {
    form.processing = false;
    form.error = error.response?.data?.errors?.password?.[0] ?? "";
    passwordInput.value?.focus();
  });
};

const closeModal = () => {
  confirmingPassword.value = false;
  form.password = "";
  form.error = "";
};
</script>

<template>
  <span>
    <span @click="startConfirmingPassword">
      <slot/>
    </span>

    <JetDialogModal :show="confirmingPassword" @close="closeModal">
      <template #title>
        {{ title }}
      </template>

      <template #content>
        {{ content }}

        <div class="mt-4">
          <JetInput ref="passwordInput"
                    v-model="form.password"
                    type="password"
                    class="mt-1 block w-3/4"
                    placeholder="Password"
                    @keyup.enter="confirmPassword"/>

          <JetInputError :message="form.error" class="mt-2"/>
        </div>
      </template>

      <template #footer>
        <JetSecondaryButton @click="closeModal">
          Cancel
        </JetSecondaryButton>

        <PButton class="ml-3"
                 :class="{ 'opacity-25': form.processing }"
                 :disabled="form.processing"
                 @click="confirmPassword">
          {{ button }}
        </PButton>
      </template>
    </JetDialogModal>
  </span>
</template>

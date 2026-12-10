import { fireEvent, render, screen } from "@testing-library/vue";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { reactive } from "vue";
import ShiftReminderSettingsForm from "@/Pages/Admin/Emails/Partials/ShiftReminderSettingsForm.vue";

type VisitOptions = { onSuccess?: () => void; onError?: () => void };

const formPut = vi.hoisted(() => vi.fn());
const toast = vi.hoisted(() => ({ add: vi.fn() }));

/** A small stand-in for Inertia's form: enough state for the component, and `put` recorded. */
vi.mock("@inertiajs/vue3", async () => {
  const { reactive: makeReactive } = await import("vue");
  return {
    useForm: (data: Record<string, unknown>) => {
      const defaults: Record<string, unknown> = { ...data };
      const form: Record<string, unknown> = {
        ...data,
        errors: {},
        processing: false,
        put: (...args: unknown[]) => formPut(...args),
        defaults: () => Object.keys(defaults).forEach((key) => {
          defaults[key] = form[key];
        }),
      };
      // A getter, not a copied value, so it follows the fields the way Inertia's does.
      Object.defineProperty(form, "isDirty", {
        get: (): boolean => Object.keys(defaults).some((key) => form[key] !== defaults[key]),
      });

      return makeReactive(form);
    },
  };
});

vi.mock("primevue/usetoast", () => ({ useToast: () => toast }));

const stubs = {
  JetLabel: { props: ["value"], template: "<label>{{ value }}</label>" },
  JetInputError: { props: ["message"], template: "<p v-if='message'>{{ message }}</p>" },
  PToggleSwitch: {
    props: ["modelValue"],
    emits: ["update:modelValue"],
    template: "<button type='button' role='switch' :aria-checked='String(modelValue)'"
      + " @click=\"$emit('update:modelValue', !modelValue)\" />",
  },
  PInputText: {
    props: ["modelValue"],
    emits: ["update:modelValue"],
    template: "<input aria-label='Time of day' :value='modelValue' @input=\"$emit('update:modelValue', $event.target.value)\" />",
  },
  PInputNumber: {
    props: ["modelValue"],
    emits: ["update:modelValue"],
    template: "<input aria-label='Days before the shift' :value='modelValue' @input=\"$emit('update:modelValue', Number($event.target.value))\" />",
  },
  PButton: {
    props: ["label", "disabled", "type"],
    template: "<button :type='type' :disabled='disabled'>{{ label }}</button>",
  },
};

const settings = reactive({ enabled: false, send_at: "17:00", days_before: 2 });

const renderForm = () => render(ShiftReminderSettingsForm, { props: { settings }, global: { stubs } });

const saveButton = () => screen.getByRole("button", { name: "Save Reminder Settings" });

const scheduleWords = /Every day at 17:00, volunteers are reminded of their shifts 2 days later\./;
const nextDayWords = /reminded of their shifts the next day\./;

beforeEach(() => {
  vi.clearAllMocks();
  vi.stubGlobal("route", (name: string) => `/${name}`);
});

afterEach(() => {
  vi.unstubAllGlobals();
});

describe("Shift reminder settings form", () => {
  it("describes the schedule in words", () => {
    renderForm();

    expect(screen.getByText(scheduleWords)).toBeTruthy();
  });

  it("says the next day when reminders go one day before", async () => {
    renderForm();

    await fireEvent.update(screen.getByLabelText("Days before the shift"), "1");

    expect(screen.getByText(nextDayWords)).toBeTruthy();
  });

  it("only allows saving once something has changed", async () => {
    renderForm();

    expect(saveButton().hasAttribute("disabled")).toBe(true);

    await fireEvent.click(screen.getByRole("switch"));

    expect(saveButton().hasAttribute("disabled")).toBe(false);
  });

  it("saves the settings to the reminder settings route", async () => {
    renderForm();

    await fireEvent.click(screen.getByRole("switch"));
    await fireEvent.update(screen.getByLabelText("Time of day"), "18:30");
    await fireEvent.click(saveButton());

    expect(formPut).toHaveBeenCalledWith("/admin.emails.shift-reminder-settings.update", expect.anything());
  });

  it("warns when the settings could not be saved", async () => {
    renderForm();

    await fireEvent.click(screen.getByRole("switch"));
    await fireEvent.click(saveButton());
    (formPut.mock.lastCall?.[1] as VisitOptions).onError?.();

    expect(toast.add).toHaveBeenCalledWith(expect.objectContaining({ severity: "error" }));
  });
});

import { fireEvent, render, screen } from "@testing-library/vue";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import NotificationEmailsForm from "@/Pages/Profile/Partials/NotificationEmailsForm.vue";

type VisitOptions = { onSuccess?: () => void; onError?: () => void; onFinish?: () => void };

const routerPut = vi.hoisted(() => vi.fn());
const toast = vi.hoisted(() => ({ add: vi.fn() }));

vi.mock("@inertiajs/vue3", () => ({
  router: { put: (...args: unknown[]) => routerPut(...args) },
}));

vi.mock("primevue/usetoast", () => ({ useToast: () => toast }));

const stubs = {
  PToggleSwitch: {
    props: ["modelValue", "disabled"],
    emits: ["update:modelValue"],
    template: "<button role='switch' :aria-checked='String(modelValue)' :disabled='disabled'"
      + " @click=\"$emit('update:modelValue', !modelValue)\" />",
  },
};

const renderForm = (receivesNotificationEmails: boolean) =>
  render(NotificationEmailsForm, { props: { receivesNotificationEmails }, global: { stubs } });

/** The options passed to the last `router.put`, so a test can finish the visit as the server would. */
const lastVisit = () => routerPut.mock.lastCall?.[2] as VisitOptions;

const toggle = () => screen.getByRole("switch");

const alwaysSent = /password resets, are always sent/;

beforeEach(() => {
  vi.clearAllMocks();
  vi.stubGlobal("route", (name: string) => `/${name}`);
});

afterEach(() => {
  vi.unstubAllGlobals();
});

describe("Notification emails form", () => {
  it("shows the saved setting", () => {
    renderForm(false);

    expect(toggle().getAttribute("aria-checked")).toBe("false");
    expect(screen.getByText("Receive notification emails")).toBeTruthy();
  });

  it("says account emails are always sent", () => {
    renderForm(true);

    expect(screen.getByText(alwaysSent)).toBeTruthy();
  });

  it("saves as soon as it is turned off, and confirms", async () => {
    renderForm(true);

    await fireEvent.click(toggle());

    expect(routerPut).toHaveBeenCalledWith(
      "/update.user.notification-emails",
      { receives_notification_emails: false },
      expect.objectContaining({ preserveScroll: true }),
    );
    expect(toggle().getAttribute("aria-checked")).toBe("false");
    expect(toggle().hasAttribute("disabled")).toBe(true);

    lastVisit().onSuccess?.();
    lastVisit().onFinish?.();

    expect(toast.add).toHaveBeenCalledWith(expect.objectContaining({
      severity: "success",
      detail: expect.stringContaining("won't be emailed about your shifts"),
    }));
    await vi.waitFor(() => expect(toggle().hasAttribute("disabled")).toBe(false));
  });

  it("puts the switch back when the save fails without a validation error, such as an expired session", async () => {
    // Inertia calls onError only for validation errors; a 419, a 500 or a lost connection only reach onFinish.
    renderForm(true);

    await fireEvent.click(toggle());
    lastVisit().onFinish?.();

    await vi.waitFor(() => expect(toggle().getAttribute("aria-checked")).toBe("true"));
    expect(toast.add).toHaveBeenCalledWith(expect.objectContaining({ severity: "error" }));
    expect(toggle().hasAttribute("disabled")).toBe(false);
  });

  it("shows one error, not two, when the save fails validation", async () => {
    renderForm(true);

    await fireEvent.click(toggle());
    lastVisit().onError?.();
    lastVisit().onFinish?.();

    await vi.waitFor(() => expect(toggle().getAttribute("aria-checked")).toBe("true"));
    expect(toast.add).toHaveBeenCalledTimes(1);
  });

  it("puts the switch back when the save fails", async () => {
    renderForm(true);

    await fireEvent.click(toggle());
    lastVisit().onError?.();
    lastVisit().onFinish?.();

    await vi.waitFor(() => expect(toggle().getAttribute("aria-checked")).toBe("true"));
    expect(toast.add).toHaveBeenCalledWith(expect.objectContaining({ severity: "error" }));
  });
});

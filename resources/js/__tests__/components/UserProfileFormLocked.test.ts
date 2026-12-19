import { render, screen, within } from "@testing-library/vue";
import Button from "primevue/button";
import PrimeVue from "primevue/config";
import InputText from "primevue/inputtext";
import SelectButton from "primevue/selectbutton";
import { describe, expect, it, vi } from "vitest";
import DangerButton from "@/Components/Form/Buttons/DangerButton.vue";
import DisabledReason from "@/Components/Form/DisabledReason.vue";
import UserProfileForm from "@/Pages/Admin/Users/Partials/UserProfileForm.vue";

vi.mock("@/Utils/precognitiveForm.js", async () => {
  const { reactive } = await import("vue");
  return {
    default: (_settings: unknown, inputs: Record<string, unknown>) => reactive({
      ...inputs,
      errors: {},
      isDirty: false,
      processing: false,
      validate: vi.fn(),
    }),
  };
});
vi.mock("@/Utils/blockNavigation", () => ({ default: () => ({ resetNavigationBlock: vi.fn() }) }));
vi.mock("@/Composables/useToast", () => ({ default: () => ({}) }));
vi.mock("primevue", () => ({ useConfirm: () => ({ require: vi.fn() }) }));
vi.mock("@inertiajs/vue3", () => ({ router: { visit: vi.fn(), delete: vi.fn() } }));

const renderForm = (props: { accessLocked?: boolean; deleteBlockedReason?: string | null }) => render(UserProfileForm, {
  props: {
    action: "edit",
    user: { id: 1, name: "Ann", email: "ann@example.com", role: "admin", is_enabled: true, is_unrestricted: true },
    ...props,
  },
  global: {
    plugins: [PrimeVue],
    // The app build registers these automatically.
    components: { DangerButton, DisabledReason, PButton: Button, PInputText: InputText, PSelectButton: SelectButton },
    mocks: { route: vi.fn() },
    directives: { tooltip: () => {} },
    stubs: {
      JetFormSection: { template: "<div><slot name='form' /><slot name='actions' /></div>" },
      SpouseSelectDialog: true,
      SpouseDetailsDialog: true,
      PConfirmPopup: true,
    },
  },
});

const settings = ["email", "role", "account status", "system access"];
const reasonFor = (setting: string) => `You are not authorised to change ${setting} for this user.`;

describe("UserProfileForm for a user the viewer may not manage", () => {
  it.each(settings)("disables %s and says why", (setting) => {
    renderForm({ accessLocked: true });

    const wrapper = screen.getByRole("group", { name: reasonFor(setting) });
    const controls = wrapper.querySelectorAll<HTMLInputElement | HTMLButtonElement>("input, button");

    expect(wrapper.getAttribute("tabindex")).toBe("0");
    expect(controls.length).toBeGreaterThan(0);
    controls.forEach((control) => expect(control.disabled).toBe(true));
  });

  it("leaves the other fields editable", () => {
    renderForm({ accessLocked: true });

    expect(document.querySelector<HTMLInputElement>("#name")?.disabled).toBe(false);
    expect(document.querySelector<HTMLInputElement>("#mobile-phone")?.disabled).toBe(false);
  });

  it("disables Delete and says why", () => {
    const reason = "You are not authorised to delete this user.";
    renderForm({ deleteBlockedReason: reason });

    const button = within(screen.getByRole("group", { name: reason })).getByRole<HTMLButtonElement>("button", { name: "Delete" });
    expect(button.disabled).toBe(true);
  });

  it("leaves everything enabled when nothing is locked", () => {
    renderForm({ accessLocked: false, deleteBlockedReason: null });

    settings.forEach((setting) => expect(screen.queryByRole("group", { name: reasonFor(setting) })).toBeNull());
    expect(document.querySelector<HTMLInputElement>("#email")?.disabled).toBe(false);
    expect(screen.getByRole<HTMLButtonElement>("button", { name: "Delete" }).disabled).toBe(false);
  });
});

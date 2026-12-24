import { fireEvent, render } from "@testing-library/vue";
import PrimeVue from "primevue/config";
import PDatePicker from "primevue/datepicker";
import { beforeEach, describe, expect, it, vi } from "vitest";
import { setDevice } from "@/__tests__/utils/deviceTimeZone";
import Shift from "@/Pages/Admin/Locations/Partials/Shift.vue";
import NotificationsList from "@/Pages/Admin/Notifications/List.vue";
import { primeVueOptions } from "@/primevue-options";

const visit = vi.hoisted(() => vi.fn());
vi.mock("@inertiajs/vue3", () => ({
  Link: { template: "<a><slot /></a>" },
  router: { get: visit, on: vi.fn() },
  usePage: () => ({ props: { shiftAvailability: { timezone: "Australia/Perth" } } }),
}));
vi.mock("primevue", () => ({ useConfirm: () => ({ require: vi.fn() }) }));
vi.mock("@/Composables/useToast", () => ({ default: () => ({ success: vi.fn(), error: vi.fn() }) }));
vi.mock("@/Composables/useDarkMode", () => ({ useDarkMode: () => ({ isDarkMode: { value: false } }) }));

const slotStub = { template: "<div><slot /></div>" };
const global = {
  plugins: [[PrimeVue, primeVueOptions()]] as [typeof PrimeVue, ReturnType<typeof primeVueOptions>][],
  components: { PDatePicker },
  mocks: { route: (name: string) => name },
  stubs: {
    teleport: true, transition: true, PSelect: true, PCheckbox: true, PButton: true, PConfirmPopup: true, Datepicker: true,
    JetLabel: slotStub, JetInputError: slotStub, JetSectionBorder: slotStub, PInputText: true, PageHeader: slotStub,
  },
};

/** Opens a picker and presses its Today button. */
const pressToday = async (container: Element, inputId: string) => {
  const input = container.querySelector(`[id="${inputId}"]`)!;
  await fireEvent.focus(input);
  await fireEvent.click(input);
  const today = [...container.querySelectorAll("button")].find((button) => button.textContent?.trim() === "Today");
  await fireEvent.click(today!);
  await fireEvent.blur(input);
};

beforeEach(() => {
  visit.mockReset();
  vi.stubGlobal("matchMedia", () => ({ matches: false, addEventListener: vi.fn(), removeEventListener: vi.fn() }));
  vi.stubGlobal("route", (name: string) => name);
  // It is 11 pm on 15 September in Perth, but already the 16th on this device.
  setDevice("Australia/Brisbane", "2025-09-15T15:00:00Z");
});

describe("the Today button", () => {
  it.each(["available_from", "available_to"])("chooses the site's today for a shift's %s", async (field) => {
    const shift = { id: 1, location_id: 1, start_time: "09:00:00", end_time: "12:00:00", is_enabled: true } as App.Data.ShiftAdminData;
    const { container } = render(Shift, { props: { modelValue: shift, days: [], index: 0, errors: {} }, global });
    const input = container.querySelector(`input[id^="${field.replace("_", "-")}-"]`)!;

    await pressToday(container, input.id);

    expect(shift).toHaveProperty(field, "2025-09-15");
  });

  it.each(["from", "to"])("chooses the site's today to filter notifications: %s", async (field) => {
    const { container } = render(NotificationsList, {
      props: {
        logs: { data: [], links: [], total: 0, from: null, to: null, current_page: 1, last_page: 1, prev_page_url: null, next_page_url: null },
        filters: { status: null, type: null, channel: null, search: null, period: null, from: null, to: null, resolution: null },
        stats: {}, options: { types: [], channels: [], statuses: [], periods: [] },
      } as never,
      global,
    });

    await pressToday(container, `notification-${field}`);

    expect(visit.mock.lastCall?.[1]).toMatchObject({ [field]: "2025-09-15" });
  });
});

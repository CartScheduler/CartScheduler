import { fireEvent, render, screen } from "@testing-library/vue";
import { beforeEach, describe, expect, it, vi } from "vitest";
import { nextTick } from "vue";
import { setDevice } from "@/__tests__/utils/deviceTimeZone";
import AppLayout from "@/Layouts/AppLayout.vue";
import AvailabilityReminder from "@/Layouts/Components/AvailabilityReminder.vue";
import { useGlobalState } from "@/store";

vi.mock("@bugsnag/js", () => ({ default: { setUser: vi.fn() } }));
vi.mock("@inertiajs/vue3", () => ({
  router: { visit: vi.fn() },
  usePage: () => ({
    url: "/dashboard",
    props: { auth: { user: { id: 1, name: "Alice" } }, enableUserAvailability: true, needsToUpdateAvailability: true },
  }),
}));

const isShown = async () => {
  render(AppLayout, {
    global: {
      stubs: {
        NavBar: { template: "<nav />" },
        PToast: { template: "<div />" },
        ObtrusiveNotification: { props: ["modelValue"], template: "<p v-if='modelValue'>Reminder</p>" },
      },
    },
  });
  await nextTick();
  return screen.queryByText("Reminder") !== null;
};

describe("the reminder to update availability", () => {
  beforeEach(() => {
    vi.stubGlobal("route", () => ({ current: () => "dashboard" }));
    setDevice("America/Los_Angeles", "2025-09-15T12:00:00Z");
  });

  it.each([
    ["was never put off", undefined, true],
    ["was put off less than two days ago", "2025-09-13T12:00:01Z", false],
    ["was put off two days ago", "2025-09-13T12:00:00.000Z", true],
    ["has a saved value that cannot be read", "[object Object]", true],
  ])("when it %s", async (_name, dismissedOn, expected) => {
    useGlobalState().value.dismissedAvailabilityOn = dismissedOn;

    expect(await isShown()).toBe(expected);
  });

  it("remembers the moment it was put off", async () => {
    render(AvailabilityReminder, { global: { stubs: { PButton: { template: "<button><slot /></button>" } } } });

    await fireEvent.click(screen.getByText("I'll check later"));

    expect(useGlobalState().value.dismissedAvailabilityOn).toBe("2025-09-15T12:00:00Z");
  });
});

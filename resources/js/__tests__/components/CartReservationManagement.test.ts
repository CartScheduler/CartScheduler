import { fireEvent, render, screen } from "@testing-library/vue";
import axios from "axios";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import CartReservationManagement from "@/Pages/Admin/Dashboard/CartReservationManagement.vue";
import type { Temporal } from "temporal-polyfill";

/** Captures the options handed to PrimeVue's confirm service. */
const confirmRequire = vi.hoisted(() => vi.fn());
const toast = vi.hoisted(() => ({
  warning: vi.fn(),
  error: vi.fn(),
  success: vi.fn(),
  info: vi.fn(),
}));

const routerReload = vi.hoisted(() => vi.fn());
const pageProps = vi.hoisted(() => ({
  shiftAvailability: { timezone: "Australia/Melbourne" },
  enableUserAvailability: true as boolean | undefined,
}));

vi.mock("@inertiajs/vue3", () => ({
  router: { reload: routerReload },
  usePage: () => ({ props: pageProps }),
}));

vi.mock("primevue", () => ({
  useConfirm: () => ({ require: confirmRequire }),
}));

vi.mock("@/Composables/useToast", () => ({ default: () => toast }));

vi.mock("axios", () => ({
  default: {
    get: vi.fn(() => Promise.resolve({ data: shiftsPayload() })),
    delete: vi.fn(() => Promise.resolve({ data: {} })),
    put: vi.fn(() => Promise.resolve({ data: {} })),
  },
  isAxiosError: () => false,
}));

const route = vi.hoisted(() => vi.fn((name: string) => `/${name}`));
vi.stubGlobal("route", route);

const volunteer = {
  id: 31,
  uuid: "vol-31",
  name: "Alice Volunteer",
  gender: "female",
  mobile_phone: "0412 345 678",
};

const assignLocation = { id: 7, name: "Town Square" };
const assignShift = { id: 5, start_time: "09:00:00" };

/** What the stubbed volunteer picker emits when its buttons are pressed. */
const assignPayloads = [
  { volunteerId: 41, volunteerName: "Holly Away", location: assignLocation, shift: assignShift, isOnHoliday: true },
  { volunteerId: 42, volunteerName: "Harry Home", location: assignLocation, shift: assignShift, isOnHoliday: false },
];

const shiftsPayload = () => ({
  locations: [{
    id: 7,
    name: "Town Square",
    description: "<p>North entry</p>",
    min_volunteers: 1,
    max_volunteers: 2,
    requires_brother: false,
    shifts: [{
      id: 5,
      start_time: "09:00:00",
      end_time: "11:00:00",
      available_from: null,
      available_to: null,
      js_days: [true, true, true, true, true, true, true],
      volunteers: [volunteer],
    }],
  }],
  shifts: {},
  freeShifts: {},
  maxDateReservation: "2030-01-01",
});

/** The date each calendar was given when it mounted: PrimeVue shows that month and keeps showing it. */
const datesThePickerMountedWith: Temporal.PlainDate[] = [];

const stubs = {
  DatePicker: {
    props: ["date", "isReady"],
    setup: (props: Record<string, unknown>) => {
      datesThePickerMountedWith.push(props["date"] as Temporal.PlainDate);
    },
    template: "<div data-testid='date-picker' :data-ready='String(isReady)' />",
  },
  ComponentSpinner: { template: "<div><slot /></div>" },
  Accordion: { props: ["modelValue"], template: "<div data-testid='accordion' :data-open='modelValue'><slot /></div>" },
  AccordionPanel: { template: "<div><slot name='title' /><slot /></div>" },
  MoveUserField: { template: "<div />" },
  // Stands in for the volunteer picker: one button per payload it should emit.
  UserActionsModal: {
    emits: ["assignVolunteer"],
    setup: () => ({ assignPayloads }),
    template: `<div>
      <button v-for="payload in assignPayloads" :key="payload.volunteerId"
              @click="$emit('assignVolunteer', payload)">Assign {{ payload.volunteerName }}</button>
    </div>`,
  },
  PConfirmDialog: { template: "<div />" },
  User: { template: "<div />" },
  EmptySlot: { template: "<div />" },
  PButton: {
    props: ["label"],
    template: "<button @click=\"$emit('click')\">{{ label }}</button>",
  },
};

/** The date the delete is sent for, which is "today" and so cannot be pinned. */
const ISO_DATE = /^\d{4}-\d{2}-\d{2}$/;

/** Lets queued promise callbacks run without leaning on timers. */
const flush = () => new Promise((resolve) => setTimeout(resolve, 0));

type ManagementProps = {
  openOnDate?: string | null;
  openOnAssignment?: { shiftId: number; volunteerId: number } | null;
};

const renderManagement = async (props: ManagementProps = {}) => {
  const utils = render(CartReservationManagement, {
    props,
    global: { directives: { tooltip: () => {} }, stubs },
  });

  // onMounted kicks off the first fetch; the accordion needs it to resolve.
  await flush();

  return utils;
};

/** Walks the real chain: Remove button → promptRemoveVolunteer → confirmRemove. */
const pressRemove = async () => {
  await fireEvent.click(screen.getByText("Remove"));

  const options = confirmRequire.mock.calls.at(-1)?.[0] as { accept: () => void } | undefined;
  if (!options) {
    throw new Error("The Remove button did not raise a confirmation.");
  }

  return options;
};

describe("CartReservationManagement", () => {
  // The component fires this work with `void removeVolunteer()`, so a throw
  // inside it never reaches the caller — it surfaces as an unhandled rejection
  // and vitest reports it beside the run rather than failing the test. Watching
  // for it here is what turns the crash into an assertion.
  const rejections: unknown[] = [];
  const recordRejection = (reason: unknown) => rejections.push(reason);

  beforeEach(() => {
    vi.clearAllMocks();
    rejections.length = 0;
    process.on("unhandledRejection", recordRejection);
  });

  afterEach(() => {
    process.off("unhandledRejection", recordRejection);
  });

  it("asks for confirmation before removing anyone", async () => {
    await renderManagement();

    await pressRemove();

    const options = confirmRequire.mock.calls.at(-1)?.[0] as { message: string };
    // Naming both sides is what makes the dialog checkable at a glance.
    expect(options.message).toContain("Alice Volunteer");
    expect(options.message).toContain("Town Square");
  });

  it("removes the volunteer once the confirmation is accepted", async () => {
    const axios = (await import("axios")).default;
    await renderManagement();

    const options = await pressRemove();
    options.accept();
    await flush();

    expect(axios.delete).toHaveBeenCalledWith("/admin/toggle-shift-for-user", {
      data: {
        do_reserve: false,
        user: 31,
        location: 7,
        shift: 5,
        date: expect.stringMatching(ISO_DATE),
      },
    });
    expect(toast.warning).toHaveBeenCalledTimes(1);
  });

  it("survives the confirmation being accepted twice", async () => {
    const axios = (await import("axios")).default;
    await renderManagement();

    const options = await pressRemove();

    // First press runs to completion, and its `finally` clears the selection.
    options.accept();
    await flush();

    // Second press — a double-tap, or a dialog that did not close in time.
    // Reading the selection through `!` here dereferenced undefined and threw
    // after the delete had already succeeded, so the admin saw a crash for an
    // operation that had worked.
    options.accept();
    await flush();

    expect(rejections).toEqual([]);
    expect(axios.delete).toHaveBeenCalledTimes(1);
    expect(toast.warning).toHaveBeenCalledTimes(1);
    expect(toast.error).not.toHaveBeenCalled();
  });
});

describe("CartReservationManagement: assigning a volunteer", () => {
  beforeEach(() => {
    vi.clearAllMocks();
  });

  it("assigns a volunteer who is not on holiday without asking", async () => {
    const axios = (await import("axios")).default;
    await renderManagement();

    await fireEvent.click(screen.getByText("Assign Harry Home"));
    await flush();

    expect(confirmRequire).not.toHaveBeenCalled();
    expect(axios.put).toHaveBeenCalledWith("/admin/toggle-shift-for-user", expect.objectContaining({ user: 42, do_reserve: true }));
  });

  it("asks for confirmation before assigning a volunteer who is on holiday", async () => {
    const axios = (await import("axios")).default;
    await renderManagement();

    await fireEvent.click(screen.getByText("Assign Holly Away"));
    await flush();

    expect(axios.put).not.toHaveBeenCalled();
    const options = confirmRequire.mock.calls.at(-1)?.[0] as { message: string; header: string; accept: () => void };
    expect(options.header).toBe("Volunteer is on holiday");
    expect(options.message).toContain("Holly Away is on holiday");

    options.accept();
    await flush();

    expect(axios.put).toHaveBeenCalledWith("/admin/toggle-shift-for-user", expect.objectContaining({ user: 41, do_reserve: true }));
  });
});

describe("CartReservationManagement: a date without shifts", () => {
  it("uncovers the calendar, so another date can be picked", async () => {
    vi.mocked(axios.get).mockResolvedValueOnce({ data: { ...shiftsPayload(), locations: [] } });

    await renderManagement();

    expect(screen.getByTestId("date-picker").getAttribute("data-ready")).toBe("true");
  });
});

describe("CartReservationManagement: opening on a date", () => {
  beforeEach(() => {
    vi.clearAllMocks();
    datesThePickerMountedWith.length = 0;
  });

  afterEach(() => {
    vi.useRealTimers();
  });

  it("opens on the requested date, which the calendar starts on, and fetches it once", async () => {
    await renderManagement({ openOnDate: "2030-05-10" });

    expect(route).toHaveBeenCalledTimes(1);
    expect(route).toHaveBeenCalledWith("admin.assigned-shifts", "2030-05-10");
    // Set before the calendar mounts, so it shows May 2030 rather than snapping back to this month.
    expect(datesThePickerMountedWith).toHaveLength(1);
    expect(datesThePickerMountedWith[0]?.toString()).toBe("2030-05-10");
  });

  it("fetches once when the requested date is today", async () => {
    vi.useFakeTimers({ toFake: ["Date"] });
    vi.setSystemTime(new Date("2030-05-10T09:00:00+10:00"));

    await renderManagement({ openOnDate: "2030-05-10" });

    expect(route).toHaveBeenCalledTimes(1);
    expect(route).toHaveBeenCalledWith("admin.assigned-shifts", "2030-05-10");
  });

  it("opens on today when the requested date cannot be read", async () => {
    vi.useFakeTimers({ toFake: ["Date"] });
    vi.setSystemTime(new Date("2030-05-10T09:00:00+10:00"));

    await renderManagement({ openOnDate: "not-a-date" });

    expect(route).toHaveBeenCalledTimes(1);
    expect(route).toHaveBeenCalledWith("admin.assigned-shifts", "2030-05-10");
  });

  it("opens on today without a requested date, and never touches the URL or history", async () => {
    vi.useFakeTimers({ toFake: ["Date"] });
    vi.setSystemTime(new Date("2030-05-10T09:00:00+10:00"));
    const historyLength = window.history.length;

    await renderManagement();

    expect(route).toHaveBeenCalledTimes(1);
    expect(route).toHaveBeenCalledWith("admin.assigned-shifts", "2030-05-10");
    expect(window.history.length).toBe(historyLength);
  });
});

describe("CartReservationManagement: assignment issue counts", () => {
  beforeEach(() => {
    vi.clearAllMocks();
    pageProps.enableUserAvailability = true;
  });

  const expectCountsReloaded = () => expect(routerReload).toHaveBeenCalledWith({ only: ["assignmentIssues", "assignmentIssueCount"] });

  it("reloads the counts after a volunteer is assigned", async () => {
    await renderManagement();

    await fireEvent.click(screen.getByText("Assign Harry Home"));
    await flush();

    expectCountsReloaded();
  });

  it("reloads the counts after a volunteer is removed", async () => {
    await renderManagement();

    const options = await pressRemove();
    options.accept();
    await flush();

    expectCountsReloaded();
  });

  it("does not reload when user availability is disabled, because there are no counts", async () => {
    pageProps.enableUserAvailability = undefined;
    await renderManagement();

    await fireEvent.click(screen.getByText("Assign Harry Home"));
    await flush();

    expect(routerReload).not.toHaveBeenCalled();
  });
});

describe("CartReservationManagement: opening on an assignment", () => {
  beforeEach(() => {
    vi.clearAllMocks();
    HTMLElement.prototype.scrollIntoView = vi.fn();
  });

  const highlightedRow = (container: Element) => container.querySelector<HTMLElement>("[data-highlighted]");

  it("opens the location, and highlights and focuses the volunteer", async () => {
    vi.useFakeTimers({ toFake: ["setTimeout"] });
    try {
      const view = render(CartReservationManagement, {
        props: { openOnDate: "2030-01-01", openOnAssignment: { shiftId: 5, volunteerId: 31 } },
        global: { directives: { tooltip: () => {} }, stubs },
      });
      // Past the panel opening, but not the second after which the loading spinner shows.
      await vi.advanceTimersByTimeAsync(600);

      expect(screen.getByTestId("accordion").dataset["open"]).toBe("7");
      const row = highlightedRow(view.container);
      expect(row?.textContent).toContain("Alice Volunteer");
      expect(row?.scrollIntoView).toHaveBeenCalledOnce();
      expect(document.activeElement).toBe(row);
    } finally {
      vi.useRealTimers();
    }
  });

  it("only shows the day when the volunteer is no longer on the shift", async () => {
    const { container } = await renderManagement({ openOnDate: "2030-01-01", openOnAssignment: { shiftId: 5, volunteerId: 99 } });

    expect(screen.getByTestId("accordion").dataset["open"]).toBeUndefined();
    expect(highlightedRow(container)).toBeNull();
  });

  it("highlights nobody when opened normally", async () => {
    const { container } = await renderManagement();

    expect(screen.getByTestId("accordion").dataset["open"]).toBeUndefined();
    expect(highlightedRow(container)).toBeNull();
  });
});

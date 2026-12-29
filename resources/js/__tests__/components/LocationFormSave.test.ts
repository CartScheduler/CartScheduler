import { router } from "@inertiajs/vue3";
import { fireEvent, render, screen } from "@testing-library/vue";
import { flushPromises } from "@vue/test-utils";
import { beforeEach, describe, expect, it, vi } from "vitest";
import LocationForm from "@/Pages/Admin/Locations/Partials/LocationForm.vue";
import type { Page } from "@inertiajs/core";

vi.stubGlobal("route", (name: string) => name);
vi.mock("@/Composables/useToast", () => ({ default: () => ({ error: vi.fn(), success: vi.fn() }) }));
vi.mock("@/Pages/Admin/Locations/Partials/LocationData.vue", () => ({ default: { template: "<div />" } }));
vi.mock("@/Pages/Admin/Locations/Partials/Shift.vue", () => ({
  default: {
    props: ["modelValue"],
    template: "<div><input v-model='modelValue.start_time' aria-label='Start' /></div>",
  },
}));

type SentShift = { id?: number; start_time: string };

const button = {
  props: ["label"],
  emits: ["click"],
  template: "<button type='button' @click=\"$emit('click', $event)\">{{ label }}</button>",
};

const stubs = {
  PButton: button,
  DangerButton: button,
  CancelButton: button,
  SubmitButton: { ...button, template: "<button type='button' @click=\"$emit('click', $event)\">Update</button>" },
};

const savedShift = (id: number, startTime: string) => ({ id, start_time: startTime }) as App.Data.ShiftAdminData;

const locationWith = (shifts: App.Data.ShiftAdminData[]): App.Data.LocationAdminData => ({
  id: 7,
  name: "Main Street",
  requires_brother: false,
  is_enabled: true,
  shifts,
});

/** Stands in for the server: gives new shifts an ID and sorts by start time, as the edit page does. */
const saveShifts = (shifts: SentShift[]) => {
  let nextId = 100;
  return shifts
    .map((shift) => savedShift(shift.id ?? nextId++, shift.start_time))
    .sort((a, b) => a.start_time.localeCompare(b.start_time));
};

/** Opens the edit page. `sent` collects the shifts in each save, and `failNext` makes one save fail. */
const openEditPage = (shifts: App.Data.ShiftAdminData[]) => {
  const sent: SentShift[][] = [];
  const server = { failNext: false };
  const { rerender } = render(LocationForm, {
    props: { location: locationWith(shifts), maxVolunteers: 4, action: "edit" },
    global: { stubs },
  });

  vi.spyOn(router, "put").mockImplementation((_url, data, options) => {
    const payload = (data as unknown as { shifts: SentShift[] }).shifts.map((shift) => ({ ...shift }));
    sent.push(payload);
    if (server.failNext) {
      server.failNext = false;
      void options?.onError?.({ name: "Required" });
    } else {
      // Inertia keeps the page open and gives it the new location, without
      // waiting for it to render before it reports success.
      void rerender({ location: locationWith(saveShifts(payload)) });
      void options?.onSuccess?.({} as Page);
    }
  });

  return { sent, server };
};

const press = async (name: string) => {
  await fireEvent.click(screen.getByRole("button", { name }));
  await flushPromises();
};

const startTimes = () => screen.queryAllByLabelText<HTMLInputElement>("Start").map((input) => input.value);

describe("Saving a location's shifts", () => {
  beforeEach(() => {
    vi.restoreAllMocks();
  });

  it("does not add a new shift again when the location is saved again", async () => {
    const { sent } = openEditPage([savedShift(5, "09:00:00")]);

    await press("Add New Shift");
    await press("Update");
    await press("Update");

    expect(sent[0]?.map(({ id }) => id)).toEqual([undefined, 5]);
    expect(sent[1]?.map(({ id }) => id)).toEqual([100, 5]);
  });

  it("saves changes made to a new shift after it was first saved", async () => {
    const { sent } = openEditPage([]);

    await press("Add New Shift");
    await press("Update");
    await fireEvent.update(screen.getByLabelText("Start"), "13:00:00");
    await press("Update");

    expect(sent[1]).toEqual([{ id: 100, start_time: "13:00:00" }]);
  });

  it("keeps a new shift on the page when the save fails", async () => {
    const { sent, server } = openEditPage([savedShift(5, "09:00:00")]);

    await press("Add New Shift");
    server.failNext = true;
    await press("Update");
    expect(startTimes()).toEqual(["00:00:00", "09:00:00"]);

    await press("Update");
    expect(sent[1]?.map(({ id }) => id)).toEqual([undefined, 5]);
  });
});

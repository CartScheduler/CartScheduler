import { render } from "@testing-library/vue";
import { format } from "date-fns";
import PrimeVue from "primevue/config";
import Listbox from "primevue/listbox";
import { describe, expect, it } from "vitest";
import MoveUserField from "@/Pages/Admin/Dashboard/MoveUserField.vue";
import type { EmptyShift } from "@/Composables/useLocationFilter";

/** Shifts and the calendar use the same day, 15 September 2025 unless told otherwise. */
const at = (time: string, date = "2025-09-15") => new Date(`${date}T${time}:00`);

const everyDay: EmptyShift["days"] = [true, true, true, true, true, true, true];

const emptyShift = (overrides: Partial<EmptyShift> = {}): EmptyShift => ({
  startTime: at("09:00"),
  endTime: at("12:00"),
  location: "Harbour",
  locationId: 2,
  shiftId: 20,
  currentVolunteers: [],
  days: everyDay,
  available_from: undefined,
  available_to: undefined,
  ...overrides,
});

/** The shifts offered to someone on a 9:00 am shift at location 1, on Monday 15 September 2025 unless told otherwise. */
const offered = (shifts: EmptyShift[], { date = "2025-09-15", start = "09:00:00" } = {}) => {
  let labels: string[] = [];
  render(MoveUserField, {
    props: {
      volunteer: { id: 1, name: "Alice", gender: "female" } as App.Data.UserData,
      date: at("12:00", date),
      shift: { id: 10, start_time: start } as never,
      locationId: 1,
      emptyShiftsForTime: shifts.map((emptyShift) => ({
        ...emptyShift,
        startTime: at(format(emptyShift.startTime, "HH:mm"), date),
      })),
    },
    global: {
      directives: { tooltip: {} },
      stubs: {
        PPopover: { template: "<div><slot /></div>" },
        PListbox: {
          props: ["options"],
          setup: (props: Record<string, unknown>) => {
            labels = (props["options"] as { label: string }[]).map(({ label }) => label);
          },
          template: "<div />",
        },
      },
    },
  });
  return labels;
};

describe("MoveUserField", () => {
  it("shows where and when each shift is", () => {
    expect(offered([emptyShift({ startTime: at("09:15"), endTime: at("12:30") })]))
      .toEqual(["Harbour: 9:15 AM - 12:30 PM"]);
  });

  it.each([
    ["08:29", false],
    ["08:30", true],
    ["09:00", true],
    ["09:30", true],
    ["09:31", false],
  ])("a shift starting at %s is offered: %s", (startTime, isOffered) => {
    expect(offered([emptyShift({ startTime: at(startTime) })])).toHaveLength(isOffered ? 1 : 0);
  });

  it("does not offer an early shift to someone on a late one", () => {
    expect(offered([emptyShift({ startTime: at("00:10") })], { start: "23:50:00" })).toEqual([]);
  });

  it("does not offer the location they are already at", () => {
    expect(offered([emptyShift({ locationId: 1 })])).toEqual([]);
  });

  it("offers a shift only on the weekdays it runs", () => {
    const sundaysOnly = emptyShift({ days: [true, false, false, false, false, false, false] });
    const mondaysOnly = emptyShift({ days: [false, true, false, false, false, false, false] });

    expect(offered([sundaysOnly])).toHaveLength(0);
    expect(offered([mondaysOnly])).toHaveLength(1);
    expect(offered([sundaysOnly], { date: "2025-09-14" })).toHaveLength(1);
  });

  it.each([
    ["2025-09-14", 0],
    ["2025-09-15", 1],
    ["2025-09-17", 1],
    ["2025-09-18", 0],
  ])("offers a shift only between its first and last dates: on %s, %i", (date, count) => {
    expect(offered([emptyShift({ available_from: "2025-09-15", available_to: "2025-09-17" })], { date })).toHaveLength(count);
  });

  it("fades the top and bottom of the list by how far it is scrolled", () => {
    const { container } = render(MoveUserField, {
      props: {
        volunteer: { id: 1, name: "Alice", gender: "female" } as App.Data.UserData,
        date: at("12:00"),
        shift: { id: 10, start_time: "09:00:00" } as never,
        locationId: 1,
        emptyShiftsForTime: [emptyShift()],
      },
      global: {
        plugins: [PrimeVue],
        directives: { tooltip: {} },
        stubs: { PPopover: { template: "<div><slot /></div>" }, PListbox: Listbox },
      },
    });

    // The fades follow the element that scrolls, which PrimeVue renders inside the list box.
    const host = container.querySelector(".scroll-gradient-y.scroll-edge-scope-y")!;
    const scroller = host.querySelector(".scroll-edge-source-y") as HTMLElement;
    expect(scroller.style.maxHeight).toBe("300px");
    expect(scroller.querySelectorAll("[role=option]")).toHaveLength(1);
  });
});

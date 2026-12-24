import axios from "axios";
import { Temporal } from "temporal-polyfill";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { effectScope, nextTick, ref } from "vue";
import useLocationFilter from "@/Composables/useLocationFilter";
import useRosteredLocations from "@/Pages/Components/Dashboard/composables/useRosteredLocations";
import useShiftMarkers from "@/Pages/Components/Dashboard/composables/useShiftMarkers";
import type { EffectScope } from "vue";

vi.mock("axios", () => ({ default: { get: vi.fn() } }));
vi.mock("@inertiajs/vue3", () => ({ usePage: () => ({ props: { auth: { user: { id: 1 } } } }) }));
vi.stubGlobal("route", vi.fn((name: string, date: string) => `${name}/${date}`));

const DAY_ONLY = { params: { day_only: 1 } };

const location = (id: number) => ({
  id,
  name: `Location ${id}`,
  max_volunteers: 2,
  requires_brother: false,
  shifts: [{
    id: id * 10,
    start_time: "09:00:00",
    end_time: "12:00:00",
    available_from: null,
    available_to: null,
    js_days: [true, true, true, true, true, true, true],
    volunteers: [],
  }],
});

const ownShift = (date: string, locationId: number) => ({
  [date]: { [locationId * 10]: [{ volunteer_id: 1, location_id: locationId, start_time: "09:00:00", end_time: "12:00:00" }] },
});

const freePlaces = (volunteerCount: number) => ({ volunteer_count: volunteerCount, max_allowed: 2, has_availability: volunteerCount < 2 });

const day = (locationId: number, maxDateReservation: string | undefined = "2025-10-31", freeShifts = {}) => ({
  data: { locations: [location(locationId)], freeShifts, maxDateReservation },
});

const everything = (locationId: number, volunteerCount = 0, maxDateReservation: string | undefined = "2025-10-31") => ({
  data: {
    ...day(locationId, maxDateReservation).data,
    shifts: { ...ownShift("2025-09-16", 1), ...ownShift("2025-09-20", 2) },
    freeShifts: { "2025-09-15": freePlaces(volunteerCount), "2025-10-20": freePlaces(0) },
  },
});

const deferred = () => {
  let resolve!: (value: unknown) => void;
  const promise = new Promise((res) => resolve = res);
  return { promise, resolve };
};

/** Lets the watchers and the mocked requests finish. */
const settle = async () => {
  for (let i = 0; i < 10; i++) {
    await nextTick();
  }
};

describe("useLocationFilter requests", () => {
  const timezone = ref("Australia/Melbourne");
  const get = vi.mocked(axios.get);
  let scope: EffectScope;

  const setup = (canAdmin = false) => scope.run(() => useLocationFilter(timezone, canAdmin))!;
  const pick = async (filter: ReturnType<typeof setup>, date: string) => {
    filter.date.value = Temporal.PlainDate.from(date);
    await settle();
  };
  const returnToPage = async () => {
    document.dispatchEvent(new Event("visibilitychange"));
    await settle();
  };

  beforeEach(() => {
    vi.useFakeTimers();
    vi.setSystemTime(new Date("2025-09-15T12:00:00+10:00"));
    get.mockReset();
    scope = effectScope();
  });

  afterEach(() => {
    scope.stop();
    vi.useRealTimers();
  });

  it("asks only for the day when a volunteer picks another date, and updates that month's free places", async () => {
    const filter = setup();
    get.mockResolvedValueOnce(everything(1)).mockResolvedValueOnce(day(2, undefined, { "2025-10-20": freePlaces(2) }));

    await filter.getShifts();
    const ownShifts = filter.serverDates.value;
    await pick(filter, "2025-10-20");

    expect(get.mock.calls).toEqual([["shifts/2025-09-15", undefined], ["shifts/2025-10-20", DAY_ONLY]]);
    expect(filter.locations.value.map((l) => l.id)).toEqual([2]);
    expect(filter.freeShifts.value).toEqual({ "2025-09-15": freePlaces(0), "2025-10-20": freePlaces(2) });
    expect(filter.serverDates.value).toBe(ownShifts);
  });

  it("asks for everything each time an admin picks a date", async () => {
    const filter = setup(true);
    get.mockResolvedValue(everything(1));

    await filter.getShifts();
    await pick(filter, "2025-09-20");
    await pick(filter, "2025-10-01");
    await pick(filter, "2025-10-02");

    expect(get.mock.calls.map(([path, config]) => [path, config !== undefined])).toEqual([
      ["admin.assigned-shifts/2025-09-15", false],
      ["admin.assigned-shifts/2025-09-20", false],
      ["admin.assigned-shifts/2025-10-01", false],
      ["admin.assigned-shifts/2025-10-02", false],
    ]);
  });

  it("marks the volunteer's own locations on each date they pick", async () => {
    const filter = setup();
    const rostered = scope.run(() => useRosteredLocations({
      locations: filter.locations as never,
      date: filter.date,
      serverDates: filter.serverDates,
      shiftMarkers: useShiftMarkers(filter.serverDates),
      shiftView: ref("calendar"),
    }))!;
    get.mockResolvedValueOnce(everything(1)).mockResolvedValueOnce(day(1)).mockResolvedValueOnce(day(2)).mockResolvedValueOnce(day(1));

    await filter.getShifts();
    await settle();
    expect([...rostered.userShiftLocations]).toEqual([]);

    await pick(filter, "2025-09-16");
    expect([...rostered.userShiftLocations]).toEqual([1]);
    expect(rostered.expandedAccordionPanelIndex.value).toBe(1);

    await pick(filter, "2025-09-20");
    expect([...rostered.userShiftLocations]).toEqual([2]);
    expect(rostered.expandedAccordionPanelIndex.value).toBe(2);

    await pick(filter, "2025-09-21");
    expect([...rostered.userShiftLocations]).toEqual([]);
  });

  it("ignores a slow response for a date the person has moved away from", async () => {
    const filter = setup();
    const slow = deferred();
    get.mockResolvedValueOnce(everything(1)).mockReturnValueOnce(slow.promise as never).mockResolvedValueOnce(day(3));

    await filter.getShifts();
    await pick(filter, "2025-09-16");
    await pick(filter, "2025-09-17");
    slow.resolve(day(2));
    await settle();

    expect(filter.locations.value.map((l) => l.id)).toEqual([3]);
    expect(filter.loadedDate.value.day).toBe(17);
  });

  it("still uses the calendar from a slow response, but not its locations", async () => {
    const filter = setup();
    const slow = deferred();
    get.mockResolvedValueOnce(everything(1)).mockReturnValueOnce(slow.promise as never).mockResolvedValueOnce(day(3));

    await filter.getShifts();
    const refresh = filter.getShifts(false);
    await pick(filter, "2025-09-17");
    slow.resolve(everything(2, 1));
    await refresh;

    expect(filter.locations.value.map((l) => l.id)).toEqual([3]);
    expect(filter.freeShifts.value?.["2025-09-15"]?.volunteer_count).toBe(1);
  });

  it("keeps the loader until the newest request finishes", async () => {
    const filter = setup();
    const first = deferred();
    const second = deferred();
    get.mockResolvedValueOnce(everything(1)).mockReturnValueOnce(first.promise as never).mockReturnValueOnce(second.promise as never);

    await filter.getShifts();
    await pick(filter, "2025-09-16");
    await pick(filter, "2025-09-17");
    vi.advanceTimersByTime(1000);
    first.resolve(day(2));
    await settle();
    expect(filter.isLoading.value).toBe(true);

    second.resolve(day(3));
    await settle();
    expect(filter.isLoading.value).toBe(false);
  });

  it("asks for everything again after the calendar failed to load", async () => {
    const filter = setup();
    get.mockRejectedValueOnce(new Error("network down")).mockResolvedValueOnce(everything(1));

    await expect(filter.getShifts()).rejects.toThrow("network down");
    await pick(filter, "2025-09-16");

    expect(get).toHaveBeenLastCalledWith("shifts/2025-09-16", undefined);
    expect(filter.freeShifts.value).toBeDefined();
  });

  it("reloads the calendar when more dates have been released", async () => {
    const filter = setup();
    get.mockResolvedValueOnce(everything(1))
      .mockResolvedValueOnce(day(2, "2025-11-30"))
      .mockResolvedValueOnce(everything(2, 1, "2025-11-30"));

    await filter.getShifts();
    await pick(filter, "2025-09-16");

    expect(get).toHaveBeenCalledTimes(3);
    expect(get).toHaveBeenLastCalledWith("shifts/2025-09-16", undefined);
    expect(filter.maxReservationDate.value?.month).toBe(11);
  });

  it("refreshes when someone comes back to the page after a minute", async () => {
    const filter = setup();
    get.mockResolvedValueOnce(everything(1)).mockResolvedValueOnce(everything(1, 2));
    await filter.getShifts();

    vi.advanceTimersByTime(59_000);
    await returnToPage();
    expect(get).toHaveBeenCalledTimes(1);

    vi.advanceTimersByTime(1000);
    await returnToPage();
    expect(get).toHaveBeenCalledTimes(2);
    expect(get).toHaveBeenLastCalledWith("shifts/2025-09-15", undefined);
    expect(filter.freeShifts.value?.["2025-09-15"]?.volunteer_count).toBe(2);
  });
});

import axios from "axios";
import { Temporal } from "temporal-polyfill";
import { describe, expect, it, vi } from "vitest";
import { effectScope, nextTick, ref } from "vue";
import { setDevice } from "@/__tests__/utils/deviceTimeZone";
import useLocationFilter from "@/Composables/useLocationFilter";

vi.mock("axios", () => ({ default: { get: vi.fn() } }));
vi.stubGlobal("route", vi.fn((name: string, date: string) => `${name}/${date}`));

const DEVICES = [
  "Australia/Perth",
  "Australia/Brisbane",
  "Australia/Lord_Howe",
  "Pacific/Kiritimati",
  "Pacific/Pago_Pago",
  "Asia/Kathmandu",
  "Europe/London",
  "America/St_Johns",
  "America/Los_Angeles",
  "UTC",
];
const SITES = ["Australia/Perth", "Australia/Melbourne", "America/New_York"];
const everyPair = SITES.flatMap((site) => DEVICES.map((device) => ({ site, device })));

const response = () => ({
  data: {
    locations: [{
      id: 1,
      name: "Town Square",
      max_volunteers: 2,
      requires_brother: false,
      shifts: [{
        id: 10,
        start_time: "09:00:00",
        end_time: "12:00:00",
        available_from: "2025-09-17",
        available_to: "2025-09-20",
        js_days: [true, true, true, true, true, true, true],
        volunteers: [],
      }],
    }],
    shifts: {},
    freeShifts: {},
    maxDateReservation: "2025-10-31",
  },
});

const setup = (site: string) => effectScope().run(() => useLocationFilter(ref(site)))!;

describe("a device in another time zone than the site", () => {
  it.each(everyPair)("can book up to the last day: site $site, device $device", async ({ site, device }) => {
    setDevice(device, "2025-09-15T04:00:00Z");
    vi.mocked(axios.get).mockImplementation(async () => response());
    const filter = setup(site);

    await filter.getShifts();

    expect(filter.maxReservationDate.value?.toString()).toBe("2025-10-31");
  });

  it.each(everyPair)("sees a shift only on the days it runs: site $site, device $device", async ({ site, device }) => {
    setDevice(device, "2025-09-15T04:00:00Z");
    vi.mocked(axios.get).mockImplementation(async () => response());
    const filter = setup(site);
    await filter.getShifts();

    const daysSeen: number[] = [];
    for (let day = 15; day <= 22; day++) {
      filter.date.value = Temporal.PlainDate.from({ year: 2025, month: 9, day });
      for (let tick = 0; tick < 10; tick++) {
        await nextTick();
      }
      if (filter.locations.value.length) {
        daysSeen.push(day);
      }
    }

    expect(daysSeen).toEqual([17, 18, 19, 20]);
  });

  it.each([
    // 11 pm on the 15th in Perth. It is already the 16th in Brisbane.
    { device: "Australia/Brisbane", now: "2025-09-15T15:00:00Z", today: "2025-09-15" },
    // 1 am on the 16th in Perth. It is still the 15th in Los Angeles.
    { device: "America/Los_Angeles", now: "2025-09-15T17:00:00Z", today: "2025-09-16" },
    { device: "Pacific/Kiritimati", now: "2025-12-31T15:59:00Z", today: "2025-12-31" },
    { device: "Pacific/Pago_Pago", now: "2025-12-31T16:00:00Z", today: "2026-01-01" },
  ])("opens on the site's date, not the device's: $device at $now", async ({ device, now, today }) => {
    setDevice(device, now);
    vi.mocked(axios.get).mockImplementation(async () => response());
    const filter = setup("Australia/Perth");

    await filter.getShifts();

    expect(axios.get).toHaveBeenLastCalledWith(`shifts/${today}`, undefined);
  });
});

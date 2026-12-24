import { render } from "@testing-library/vue";
import PrimeVue from "primevue/config";
import PDatePicker from "primevue/datepicker";
import { Temporal } from "temporal-polyfill";
import { beforeEach, describe, expect, it, vi } from "vitest";
import { defineComponent, nextTick } from "vue";
import { setDevice } from "@/__tests__/utils/deviceTimeZone";
import ComponentSpinner from "@/Components/ComponentSpinner.vue";
import DatePicker from "@/Pages/Components/Dashboard/DatePicker.vue";
import { primeVueOptions } from "@/primevue-options";

const page = vi.hoisted(() => ({ props: { isUnrestricted: true, shiftAvailability: { timezone: "Australia/Perth" } } }));
vi.mock("@inertiajs/vue3", () => ({ router: { on: vi.fn() }, usePage: () => page }));

const day = (value: string) => Temporal.PlainDate.from(value);
const freePlaces = (hasAvailability: boolean) => ({ volunteer_count: 1, max_allowed: 2, has_availability: hasAvailability });

/** The real picker, which keeps the date it is told to move to, as the dashboard does. */
const renderPicker = (date: string, props: Record<string, unknown> = {}) => {
  const picked: string[] = [];
  const utils = render(DatePicker, {
    props: {
      date: day(date),
      "onUpdate:date": (value: Temporal.PlainDate) => {
        picked.push(value.toString());
        void utils.rerender({ date: value });
      },
      ...props,
    },
    global: { plugins: [[PrimeVue, primeVueOptions()]], components: { ComponentSpinner, PDatePicker } },
  });
  const settle = async () => {
    for (let tick = 0; tick < 5; tick++) {
      await nextTick();
    }
  };
  const press = async (direction: "left" | "right") => {
    utils.container.querySelector<HTMLElement>(`button.mdi--chevron-${direction}-circle-outline`)?.click();
    await settle();
  };
  const pick = async (dayOfMonth: string) => {
    const cells = [...utils.container.querySelectorAll<HTMLElement>("td:not(.p-datepicker-other-month) .p-datepicker-day")];
    cells.find((cell) => cell.textContent?.trim() === dayOfMonth)?.click();
    await settle();
  };
  const daysMatching = (selector: string) =>
    Array.from(utils.container.querySelectorAll(selector), (cell) => cell.textContent?.trim());
  const canPress = (direction: "left" | "right") =>
    !!utils.container.querySelector(`button.mdi--chevron-${direction}-circle-outline`);
  const title = () => utils.container.querySelector(".p-datepicker-title")?.textContent?.trim();

  return { picked, press, pick, daysMatching, canPress, title };
};

beforeEach(() => {
  page.props.isUnrestricted = true;
  vi.stubGlobal("matchMedia", () => ({ matches: false, addEventListener: vi.fn(), removeEventListener: vi.fn() }));
});

// It is 15 September in Perth in both, but already the 16th in Brisbane.
describe.each(["Australia/Brisbane", "America/Los_Angeles"])("the calendar on a device in %s", (device) => {
  beforeEach(() => setDevice(device, "2025-09-15T15:00:00Z"));

  it("picks the day that was pressed", async () => {
    const { picked, pick } = renderPicker("2025-09-15", { maxDate: day("2025-10-31") });

    await pick("30");

    expect(picked).toEqual(["2025-09-30"]);
  });

  it("goes forward to the first of the month, and back to the last", async () => {
    const { picked, press, canPress } = renderPicker("2025-09-20", { maxDate: day("2025-11-10") });
    expect(canPress("left")).toBe(false);

    await press("right");
    await press("left");

    expect(picked).toEqual(["2025-10-01", "2025-09-30"]);
  });

  it("does not go past the last date that can be booked, or before today", async () => {
    const { picked, press, canPress, title } = renderPicker("2025-09-15", { maxDate: day("2025-10-31") });

    await press("right");

    expect(picked).toEqual(["2025-10-01"]);
    expect(title()).toBe("October2025");
    expect(canPress("right")).toBe(false);
    expect(canPress("left")).toBe(true);
  });

  it("crosses the end of a year", async () => {
    const { picked, press } = renderPicker("2025-12-20", { maxDate: day("2026-02-28") });

    await press("right");
    await press("left");

    expect(picked).toEqual(["2026-01-01", "2025-12-31"]);
  });

  it("shows six months back and six ahead to admins", async () => {
    const back = renderPicker("2025-03-10", { canViewHistorical: true });
    const ahead = renderPicker("2026-03-10", { canViewHistorical: true });

    expect([back.canPress("left"), back.canPress("right")]).toEqual([false, true]);
    expect([ahead.canPress("left"), ahead.canPress("right")]).toEqual([true, false]);

    await ahead.pick("31");
    expect(ahead.picked).toEqual(["2026-03-31"]);
  });

  it("allows any later date until the last one is known", () => {
    expect(renderPicker("2025-09-15").canPress("right")).toBe(true);
  });

  it("only lets people pick from the site's today to the last date", () => {
    const { daysMatching } = renderPicker("2025-09-15", { maxDate: day("2025-09-18") });

    expect(daysMatching(".p-datepicker-day:not(.p-disabled)")).toEqual(["15", "16", "17", "18"]);
  });

  it("marks the site's today, the user's shifts and the days with free places", () => {
    const { daysMatching } = renderPicker("2025-09-20", {
      maxDate: day("2025-10-31"),
      shiftMarkers: [{ date: day("2025-09-22"), type: "line", color: "#0E9F6E", locations: [1] }],
      freeShifts: { "2025-09-15": freePlaces(false), "2025-09-24": freePlaces(true), "2025-10-01": freePlaces(true) },
    });

    expect(daysMatching(".site-today")).toEqual(["15"]);
    expect(daysMatching(".marker-date")).toEqual(["22"]);
    expect(daysMatching(".highlighted-date")).toEqual(["24", "1"]);
    expect(daysMatching(".p-datepicker-day-selected")).toEqual(["20"]);
  });
});

describe("the site's today", () => {
  /** Whether the app-wide options mark a day, given whether PrimeVue thinks it is today. PrimeVue counts months from 0. */
  const isMarked = (date: { day: number; month: number; year: number }, today = false) => {
    const { day: dayOptions } = (primeVueOptions().pt as { datepicker: { day: (options: unknown) => { class: object } } }).datepicker;

    return dayOptions({ context: { date, today } }).class;
  };

  beforeEach(() => setDevice("Australia/Brisbane", "2025-09-30T15:00:00Z"));

  it("is only that day of that month and year, and not the device's today", () => {
    expect(isMarked({ day: 30, month: 8, year: 2025 })).toEqual({ "site-today": true });
    expect(isMarked({ day: 1, month: 9, year: 2025 }, true)).toEqual({ "site-today": false });
    expect(isMarked({ day: 30, month: 9, year: 2025 })).toEqual({ "site-today": false });
    expect(isMarked({ day: 30, month: 8, year: 2026 })).toEqual({ "site-today": false });
  });

  it("is the device's today on a page that is not sent the site's time zone", () => {
    const { props } = page;
    page.props = {} as typeof props;

    expect(isMarked({ day: 1, month: 9, year: 2025 }, true)).toEqual({ "site-today": true });
    expect(isMarked({ day: 30, month: 8, year: 2025 })).toEqual({ "site-today": false });

    page.props = props;
  });
});

describe("moving to a month with the keyboard", () => {
  it.each([
    ["before today", { month: 8, year: 2025 }, "2025-09-15"],
    ["after the last date", { month: 12, year: 2025 }, "2025-10-20"],
    ["in the range", { month: 10, year: 2025 }, "2025-10-01"],
  ])("stays in the range: %s", (_name, month, expected) => {
    setDevice("Australia/Brisbane", "2025-09-15T15:00:00Z");
    let changeMonth: (value: { month: number; year: number }) => void = () => {};
    const { emitted } = render(DatePicker, {
      props: { date: day("2025-09-20"), maxDate: day("2025-10-20") },
      global: {
        components: { ComponentSpinner },
        stubs: {
          PDatePicker: defineComponent({
            emits: ["month-change"],
            setup(_props, { emit }) {
              changeMonth = (value) => emit("month-change", value);
              return () => null;
            },
          }),
        },
      },
    });

    changeMonth(month);

    expect(String(emitted<[Temporal.PlainDate]>("update:date")[0]?.[0])).toBe(expected);
  });
});

import { render } from "@testing-library/vue";
import PrimeVue from "primevue/config";
import PDatePicker from "primevue/datepicker";
import { Temporal } from "temporal-polyfill";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import ComponentSpinner from "@/Components/ComponentSpinner.vue";
import DatePicker from "@/Pages/Components/Dashboard/DatePicker.vue";
import { primeVueOptions } from "@/primevue-options";
import type { DateMark } from "@/types/types";

const pageProps = vi.hoisted(() => ({ isUnrestricted: false, shiftAvailability: { timezone: "Australia/Melbourne" } }));

vi.mock("@inertiajs/vue3", () => ({
  router: { on: vi.fn() },
  usePage: () => ({ props: pageProps }),
}));

beforeEach(() => {
  pageProps.isUnrestricted = false;
  vi.useFakeTimers({ now: new Date("2026-12-20T10:00:00+11:00"), toFake: ["Date"] });
  // The picker listens for a screen-size query, and jsdom has no matchMedia.
  vi.stubGlobal("matchMedia", () => ({
    matches: false,
    addEventListener: vi.fn(),
    removeEventListener: vi.fn(),
  }));
});

afterEach(() => {
  vi.useRealTimers();
  vi.unstubAllGlobals();
});

const markOn = (iso: string) => ({ date: Temporal.PlainDate.from(iso), locations: [] }) as unknown as DateMark;

/** The real picker, because which days it fills in is the subject. */
const renderPicker = (date: string, shiftMarkers: DateMark[] = []) => render(DatePicker, {
  props: { date: Temporal.PlainDate.from(date), shiftMarkers },
  global: {
    plugins: [[PrimeVue, primeVueOptions()]],
    components: { ComponentSpinner, PDatePicker },
  },
});

const daysMatching = (container: Element, selector: string) =>
  Array.from(container.querySelectorAll(selector), (day) => day.textContent?.trim());

const outlinedDays = (container: Element) => daysMatching(container, ".viewed-date");
const filledDays = (container: Element) => daysMatching(container, ".p-datepicker-day-selected");

describe("the day being viewed", () => {
  it("is outlined when a restricted user is not rostered on it", () => {
    const { container } = renderPicker("2026-12-20", [markOn("2026-12-24")]);

    expect(outlinedDays(container)).toEqual(["20"]);
    expect(filledDays(container)).toEqual([]);
  });

  it("is filled in, not outlined, when a restricted user is rostered on it", () => {
    const { container } = renderPicker("2026-12-24", [markOn("2026-12-24")]);

    expect(outlinedDays(container)).toEqual([]);
    expect(filledDays(container)).toEqual(["24"]);
  });

  it("is filled in, not outlined, for an unrestricted user", () => {
    pageProps.isUnrestricted = true;

    const { container } = renderPicker("2026-12-20");

    expect(outlinedDays(container)).toEqual([]);
    expect(filledDays(container)).toEqual(["20"]);
  });

  it("moves with the user to another month", async () => {
    const { container, rerender } = renderPicker("2026-12-20");

    await rerender({ date: Temporal.PlainDate.from("2027-01-01") });

    expect(outlinedDays(container)).toEqual(["1"]);
  });
});

describe("days of the neighbouring months", () => {
  const pickableDays = (container: Element) => daysMatching(container, ".p-datepicker-day:not(.p-disabled)");

  it("can only be picked by a restricted user when they are rostered on them", () => {
    // December 2026's last week runs on to 3 January.
    const { container } = renderPicker("2026-12-20", [markOn("2026-12-24"), markOn("2027-01-02")]);

    expect(pickableDays(container)).toEqual(["24", "2"]);
  });

  it("can be picked by an unrestricted user", () => {
    pageProps.isUnrestricted = true;

    const { container } = renderPicker("2026-12-31");

    expect(pickableDays(container).slice(-4)).toEqual(["31", "1", "2", "3"]);
  });
});

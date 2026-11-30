import { render } from "@testing-library/vue";
import PrimeVue from "primevue/config";
import PDatePicker from "primevue/datepicker";
import { beforeEach, describe, expect, it, vi } from "vitest";
import { primeVueOptions } from "@/primevue-options";

/** The picker listens for a screen-size query, and jsdom has no matchMedia. */
beforeEach(() => {
  vi.stubGlobal("matchMedia", (query: string) => ({
    matches: false,
    media: query,
    onchange: null,
    addEventListener: vi.fn(),
    removeEventListener: vi.fn(),
    addListener: vi.fn(),
    removeListener: vi.fn(),
    dispatchEvent: vi.fn(),
  }));
});

/** The weekday headings across the top of the month grid, in order. */
const weekdayHeadingsIn = (container: Element) => Array.from(
  container.querySelectorAll("thead th[scope='col']"),
  (heading) => heading.textContent?.trim(),
);

describe("calendar week start", () => {
  it("starts every calendar's week on Monday", () => {
    // Australian calendars start on Monday. PrimeVue starts on Sunday unless
    // the app's options say otherwise, so this renders a plain picker with
    // only the app-wide options to prove they are what set it.
    const { container } = render(PDatePicker, {
      props: { inline: true, modelValue: new Date("2026-11-30T12:00:00") },
      global: { plugins: [[PrimeVue, primeVueOptions]] },
    });

    expect(weekdayHeadingsIn(container)).toEqual(["Mo", "Tu", "We", "Th", "Fr", "Sa", "Su"]);
  });
});

import { router } from "@inertiajs/vue3";
import { render } from "@testing-library/vue";
import PrimeVue from "primevue/config";
import PDatePicker from "primevue/datepicker";
import { beforeEach, describe, expect, it, vi } from "vitest";
import { followSiteWeekStart, primeVueOptions } from "@/primevue-options";
import type { App } from "vue";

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

const renderCalendar = (weekStartsOn?: number) => render(PDatePicker, {
  props: { inline: true, modelValue: new Date("2026-11-30T12:00:00") },
  global: { plugins: [[PrimeVue, primeVueOptions(weekStartsOn)]] },
});

describe("calendar week start", () => {
  it("starts every calendar's week on Monday until the site's setting is known", () => {
    // PrimeVue starts on Sunday unless the app's options say otherwise, so this
    // renders a plain picker with only the app-wide options to prove they set it.
    const { container } = renderCalendar();

    expect(weekdayHeadingsIn(container)).toEqual(["Mo", "Tu", "We", "Th", "Fr", "Sa", "Su"]);
  });

  it("starts the week on the day the site's setting names", () => {
    const { container } = renderCalendar(0);

    expect(weekdayHeadingsIn(container)).toEqual(["Su", "Mo", "Tu", "We", "Th", "Fr", "Sa"]);
  });

  it("follows a changed setting on the next visit, without reloading", () => {
    let onNavigate: ((event: { detail: { page: { props: Record<string, unknown> } } }) => void) | undefined;
    vi.spyOn(router, "on").mockImplementation(((_type: string, callback: typeof onNavigate) => {
      onNavigate = callback;
      return () => undefined;
    }) as typeof router.on);
    const locale = { firstDayOfWeek: 1 };
    const app = { config: { globalProperties: { $primevue: { config: { locale } } } } } as unknown as App;

    followSiteWeekStart(app);
    onNavigate?.({ detail: { page: { props: { weekStartsOn: 6 } } } });

    expect(locale.firstDayOfWeek).toBe(6);
  });
});

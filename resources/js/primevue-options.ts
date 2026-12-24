import { router, usePage } from "@inertiajs/vue3";
import { defaultOptions } from "primevue/config";
import { Temporal } from "temporal-polyfill";
import PrimeVuePreset from "./primevue-customisations.js";
import type { PrimeVueConfiguration, PrimeVueLocaleOptions } from "primevue/config";
import type { App } from "vue";

/** Monday, as Date.getDay() numbers it. Used until the site's own setting is known. */
export const DEFAULT_WEEK_STARTS_ON = 1;

type DayContext = { date: { day: number; month: number; year: number }; today: boolean };

/** PrimeVue marks the device's today, which can be another day than the site's. */
const isSiteToday = ({ date, today }: DayContext): boolean => {
  // Not every page is sent the site's time zone.
  const timeZone = (usePage().props as Partial<ReturnType<typeof usePage>["props"]> | undefined)?.shiftAvailability?.timezone;
  if (!timeZone) {
    return today;
  }
  const siteToday = Temporal.Now.plainDateISO(timeZone);

  return siteToday.day === date.day && siteToday.month === date.month + 1 && siteToday.year === date.year;
};

/**
 * The options the app installs PrimeVue with. They live here, not inline in
 * `main.ts`, so tests can install PrimeVue exactly as the app does.
 *
 * @param weekStartsOn The site's "Week starts on" setting, shared with every
 * page as `weekStartsOn`. PrimeVue's own default is Sunday (0).
 */
export const primeVueOptions = (weekStartsOn: number = DEFAULT_WEEK_STARTS_ON): PrimeVueConfiguration => ({
  locale: {
    // PrimeVue always ships a default locale; its type just marks it optional.
    ...defaultOptions.locale as PrimeVueLocaleOptions,
    firstDayOfWeek: weekStartsOn,
  },
  pt: {
    datepicker: {
      day: ({ context }: { context: DayContext }) => ({ class: { "site-today": isSiteToday(context) } }),
    },
  },
  theme: {
    preset: PrimeVuePreset,
    options: {
      darkModeSelector: ".dark",
      cssLayer: {
        name: "primevue",
        order: "tailwind-base, primevue, tailwind-utilities",
      },
    },
  },
});

/**
 * Keeps every calendar on the site's week start after each visit, so a change
 * an admin saves applies without reloading the page.
 */
export const followSiteWeekStart = (app: App): (() => void) => router.on("navigate", (event) => {
  const weekStartsOn = event.detail.page.props["weekStartsOn"];
  // PrimeVue does not type its global property, so it is read by key.
  const primevue = app.config.globalProperties["$primevue"] as { config: PrimeVueConfiguration } | undefined;
  const locale = primevue?.config.locale;
  if (typeof weekStartsOn === "number" && locale) {
    locale.firstDayOfWeek = weekStartsOn;
  }
});

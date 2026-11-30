import { defaultOptions } from "primevue/config";
import PrimeVuePreset from "./primevue-customisations.js";
import type { PrimeVueConfiguration, PrimeVueLocaleOptions } from "primevue/config";

/**
 * The options the app installs PrimeVue with. They live here, not inline in
 * `main.ts`, so tests can install PrimeVue exactly as the app does.
 */
export const primeVueOptions: PrimeVueConfiguration = {
  locale: {
    // PrimeVue always ships a default locale; its type just marks it optional.
    ...defaultOptions.locale as PrimeVueLocaleOptions,
    // Weeks start on Monday in Australia. PrimeVue's default is Sunday (0).
    firstDayOfWeek: 1,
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
};

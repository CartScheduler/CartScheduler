import { render } from "@testing-library/vue";
import { Temporal } from "temporal-polyfill";
import { beforeEach, describe, expect, it, vi } from "vitest";
import { setDevice } from "@/__tests__/utils/deviceTimeZone";
import DateRange from "@/Components/Form/DateRange.vue";
import DatePicker from "@/Pages/Components/Dashboard/DatePicker.vue";
import LocationDetails from "@/Pages/Components/Dashboard/LocationDetails.vue";
import ReportForm from "@/Pages/Components/Dashboard/ReportForm.vue";
import ShiftList from "@/Pages/Components/Dashboard/ShiftList.vue";
import { fromPickerDate } from "@/Utils/pickerDate";

vi.mock("@inertiajs/vue3", () => ({
  usePage: () => ({ props: { isUnrestricted: true, shiftAvailability: { timezone: "Australia/Perth" } } }),
}));

vi.mock("@/Composables/useToast", () => ({ default: () => ({ success: vi.fn(), error: vi.fn() }) }));

const PDatePicker = {
  props: ["inputId", "minDate", "maxDate"],
  template: "<i class='picker' :data-min='day(minDate)' :data-max='day(maxDate)' />",
  methods: { day: (date?: Date) => date ? fromPickerDate(date).toString() : "none" },
};
const passThrough = { template: "<div><slot /></div>" };
const global = {
  stubs: { PDatePicker, ComponentSpinner: passThrough, JetLabel: true, JetInputError: true, ShiftDetailOverlay: true },
  directives: { tooltip: {} },
};
const firstDays = (container: Element) =>
  Array.from(container.querySelectorAll<HTMLElement>(".picker"), (picker) => picker.dataset["min"]);

const shiftsOn = (...dates: string[]) => Object.fromEntries(dates.map((date) => [date, {
  1: [{ volunteer_id: 1, location_id: 1, location_name: "Town Square", start_time: "09:00:00", end_time: "12:00:00" }],
}])) as unknown as App.Data.AvailableShiftsData["shifts"];

/** Each device's own date differs from the date in Perth. */
const cases = [
  { device: "Australia/Brisbane", now: "2025-09-15T15:00:00Z", today: "2025-09-15", tomorrow: "2025-09-16" },
  { device: "America/Los_Angeles", now: "2025-09-15T17:00:00Z", today: "2025-09-16", tomorrow: "2025-09-17" },
];

describe.each(cases)("with a Perth site and a device in $device", ({ device, now, today, tomorrow }) => {
  beforeEach(() => setDevice(device, now));

  it("lets people book from the site's today", () => {
    const { container } = render(DatePicker, { props: { date: Temporal.PlainDate.from(today) }, global });

    expect(firstDays(container)).toEqual([today]);
  });

  it("starts a holiday from the site's today", () => {
    const { container } = render(DateRange, { global });

    expect(firstDays(container)).toEqual([today, tomorrow]);
  });

  it("calls the site's today Today on the timeline", () => {
    const { container } = render(ShiftList, {
      props: { markerDates: shiftsOn(today, tomorrow), locations: [], isRestricted: false },
      global,
    });

    const days = Array.from(container.querySelectorAll("dt span:first-child"), (day) => day.textContent);
    expect(days).toEqual(["Today", "Tomorrow"]);
  });

  it("calls the site's today Today on a shift", () => {
    const { container } = render(LocationDetails, {
      props: {
        location: { id: 1, name: "Town Square", description: "", max_volunteers: 1, freeShifts: 0, filterShifts: [{
          id: 1, start_time: "09:00:00", end_time: "12:00:00", volunteers: [], freeShifts: 0,
        }] } as never,
        date: Temporal.PlainDate.from(today),
        isRestricted: false,
        user: { id: 1 } as never,
      },
      global,
    });

    expect(container.textContent).toContain("Today");
  });

  it("shows the shift's own date on a report", () => {
    const { container } = render(ReportForm, {
      props: { report: {
        shift_id: 1, shift_date: "2025-09-15", start_time: "09:00:00", end_time: "12:00:00", location_name: "Town Square",
      } as never },
      global: { ...global, renderStubDefaultSlot: true, stubs: {
        ...global.stubs, PCheckbox: true, PInputNumber: true, PTextarea: true, SubmitButton: true, ReportTags: true,
      } },
    });

    expect(container.textContent).toContain("Mon, 15th September 2025");
  });
});

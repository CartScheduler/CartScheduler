import { Temporal } from "temporal-polyfill";
import { describe, expect, it } from "vitest";
import { ref } from "vue";
import { setDevice } from "@/__tests__/utils/deviceTimeZone";
import dateStringToDateObject from "@/Utils/dateStringToDateObject";
import { toPickerDate } from "@/Utils/pickerDate";

const makeShift = (dates: Partial<App.Data.ShiftAdminData> = {}) => ref({ ...dates } as App.Data.ShiftAdminData);

describe("dateStringToDateObject", () => {
  it.each(["America/Los_Angeles", "Pacific/Kiritimati", "UTC"])("gives the picker the same day on a device in %s", (device) => {
    setDevice(device, "2025-09-01T00:00:00Z");
    const shift = makeShift({ available_from: "2025-09-10", available_to: "2025-09-20" });

    const from = dateStringToDateObject(shift, "available_from").value;
    const to = dateStringToDateObject(shift, "available_to").value;

    expect([from?.getFullYear(), from?.getMonth(), from?.getDate()]).toEqual([2025, 8, 10]);
    expect(to?.getDate()).toBe(20);
  });

  it("is undefined without a date", () => {
    expect(dateStringToDateObject(makeShift(), "available_from").value).toBeUndefined();
    expect(dateStringToDateObject(makeShift(), "available_to").value).toBeUndefined();
  });

  it("saves the picked day as a plain date, on the key it was made for", () => {
    const shift = makeShift({ available_to: "2025-09-20" });

    dateStringToDateObject(shift, "available_from").value = toPickerDate(Temporal.PlainDate.from("2025-09-10"));

    expect(shift.value).toEqual({ available_from: "2025-09-10", available_to: "2025-09-20" });
  });

  it("removes the key when the date is cleared", () => {
    const shift = makeShift({ available_to: "2025-09-20" });

    dateStringToDateObject(shift, "available_to").value = undefined;

    expect(shift.value).not.toHaveProperty("available_to");
  });
});

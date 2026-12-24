import { computed } from "vue";
import { parsePlainDate } from "@/Utils/dates";
import { fromPickerDate, toPickerDate } from "@/Utils/pickerDate";
import type { WritableComputedRef, Ref } from "vue";

type DateKey = keyof Pick<App.Data.ShiftAdminData, "available_from" | "available_to">;

/** A shift's date as a PrimeVue date picker needs it. */
export default function(shift: Ref<App.Data.ShiftAdminData>, dateKey: DateKey): WritableComputedRef<Date | undefined> {
  return computed<Date | undefined>({
    get: () => {
      const date = parsePlainDate(shift.value[dateKey]);

      return date && toPickerDate(date);
    },
    set: (value: Date | undefined) => {
      if (!value) {
        // The key is optional, so clearing it means removing it. Assigning
        // `undefined` is a different thing, and one the type does not allow.
        delete shift.value[dateKey];
        return;
      }
      shift.value[dateKey] = fromPickerDate(value).toString();
    },
  });
}

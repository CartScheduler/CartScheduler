import { describe, expect, it, vi } from "vitest";
import { effectScope, nextTick, shallowRef } from "vue";
import { setDevice } from "@/__tests__/utils/deviceTimeZone";
import useShiftMarkers from "@/Pages/Components/Dashboard/composables/useShiftMarkers";

vi.mock("@inertiajs/vue3", () => ({ usePage: () => ({ props: { auth: { user: { id: 1 } } } }) }));

const shift = (volunteerId: number, locationId: number) =>
  ({ volunteer_id: volunteerId, location_id: locationId }) as App.Data.UserShiftData;

describe("useShiftMarkers", () => {
  it.each(["America/Los_Angeles", "Pacific/Kiritimati"])("marks the dates of the user's own shifts on a device in %s", async (device) => {
    setDevice(device, "2025-09-15T00:00:00Z");
    const scope = effectScope();
    const markers = scope.run(() => useShiftMarkers(shallowRef({
      "2025-09-15": { 10: [shift(1, 7), shift(2, 8)], 11: [shift(1, 9)] },
      "2025-09-16": { 10: [shift(2, 7)] },
      "2025-12-31": { 10: [shift(1, 7)] },
    })))!;
    await nextTick();

    expect(markers.value.map(({ date, locations }) => [date.toString(), locations])).toEqual([
      ["2025-09-15", [7, 9]],
      ["2025-12-31", [7]],
    ]);
    scope.stop();
  });
});

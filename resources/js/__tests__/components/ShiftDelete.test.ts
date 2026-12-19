import { fireEvent, render } from "@testing-library/vue";
import { flushPromises } from "@vue/test-utils";
import { AxiosError } from "axios";
import { beforeEach, describe, expect, it, vi } from "vitest";
import Shift from "@/Pages/Admin/Locations/Partials/Shift.vue";
import type { InternalAxiosRequestConfig } from "axios";

const toast = vi.hoisted(() => ({ error: vi.fn(), success: vi.fn() }));
const axiosDelete = vi.hoisted(() => vi.fn());

vi.stubGlobal("axios", { delete: axiosDelete });
vi.stubGlobal("route", (name: string) => name);
vi.mock("@/Composables/useToast", () => ({ default: () => toast }));
vi.mock("@vuepic/vue-datepicker", () => ({ default: { template: "<div />" } }));
// Answers "Yes" to the confirmation
vi.mock("primevue", () => ({
  useConfirm: () => ({ require: ({ accept }: { accept: () => void }) => accept() }),
}));

const failure = (status: number, message: string) => {
  const config = {} as InternalAxiosRequestConfig;
  return new AxiosError("Request failed", undefined, config, undefined, {
    status, statusText: "", headers: {}, data: { message }, config,
  });
};

const deleteShift = async () => {
  const { container, emitted } = render(Shift, {
    props: {
      days: [],
      index: 2,
      errors: {},
      modelValue: { id: 5, start_time: "09:00:00", end_time: "12:00:00" } as App.Data.ShiftAdminData,
    },
    global: {
      stubs: {
        PButton: { template: "<button data-testid='delete' />" },
        PCheckbox: true,
        PToggleSwitch: true,
        PInputNumber: true,
      },
    },
  });
  await fireEvent.click(container.querySelector("[data-testid='delete']") as HTMLElement);
  await flushPromises();
  return emitted()["delete"];
};

describe("Deleting a shift", () => {
  beforeEach(() => {
    vi.clearAllMocks();
  });

  it("removes it from the list once deleted", async () => {
    axiosDelete.mockResolvedValueOnce({});
    expect(await deleteShift()).toEqual([[2]]);
  });

  it("keeps it in the list, and says why, when the server refuses", async () => {
    axiosDelete.mockRejectedValueOnce(failure(403, "Not allowed"));
    expect(await deleteShift()).toBeUndefined();
    expect(toast.error).toHaveBeenCalledWith("Not allowed", "Error!", { timeout: 4000 });
  });

  it("keeps it in the list when the request fails", async () => {
    axiosDelete.mockRejectedValueOnce(failure(500, "Server Error"));
    expect(await deleteShift()).toBeUndefined();
    expect(toast.error).not.toHaveBeenCalled();
  });
});

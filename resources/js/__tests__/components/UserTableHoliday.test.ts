import { fireEvent, render, screen } from "@testing-library/vue";
import { Temporal } from "temporal-polyfill";
import { beforeEach, describe, expect, it, vi } from "vitest";
import { ref } from "vue";
import UserTable from "@/Pages/Admin/Dashboard/UserTable.vue";
import { EnableUserAvailability } from "@/Utils/provide-inject-keys";

vi.mock("@/store", () => {
  const off = { value: false };
  return {
    useGlobalState: () => ref({
      columnFilters: new Proxy({}, { get: () => off }),
    }),
  };
});

vi.mock("@inertiajs/vue3", () => ({ usePage: () => ({ props: {} }) }));
vi.mock("@/Composables/useToast", () => ({ default: () => ({ error: vi.fn() }) }));

const volunteers = [
  { id: 1, name: "Away Volunteer", gender: "female", is_on_holiday: true },
  { id: 2, name: "Home Volunteer", gender: "male", is_on_holiday: false },
  // A site with user availability disabled sends no flag at all.
  { id: 3, name: "Unknown Volunteer", gender: "male" },
];

const axiosGet = vi.fn(() => Promise.resolve({ data: volunteers }));

/** Renders each row's name and action slots, which is all these tests need from the table. */
const EasyDataTable = {
  props: ["items"],
  template: `
    <div>
      <div v-for="item in items" :key="item.id" :data-testid="'row-' + item.id">
        <slot name="item-name" v-bind="item" />
        <slot name="item-action" v-bind="item" />
      </div>
    </div>
  `,
};

const flush = () => new Promise((resolve) => setTimeout(resolve, 0));

const renderTable = async () => {
  const utils = render(UserTable, {
    props: {
      shift: { id: 5 } as never,
      location: { id: 7, name: "Town Square" } as never,
      date: Temporal.PlainDate.from("2023-01-10"),
      isVisible: true,
      mainFilters: {
        doShowFilteredVolunteers: false,
        doShowOnlyResponsibleBros: false,
        doHidePublishers: false,
        doShowOnlyElders: false,
        doShowOnlyMinisterialServants: false,
        doShowOnlyThoseWhoChoseLocation: false,
      },
    },
    global: {
      provide: { [EnableUserAvailability as symbol]: true },
      stubs: {
        EasyDataTable,
        VMenu: { template: "<span><slot /></span>" },
        PButton: { emits: ["click"], template: "<button @click=\"$emit('click')\"><slot /></button>" },
      },
    },
  });
  await flush();
  return utils;
};

beforeEach(() => {
  vi.stubGlobal("route", (name: string) => `/${name}`);
  vi.stubGlobal("axios", { get: axiosGet });
  axiosGet.mockClear();
});

describe("UserTable holiday flag", () => {
  it("labels only the volunteers who are on holiday on the shift date", async () => {
    await renderTable();

    expect(screen.getByTestId("row-1").querySelector("[data-testid='on-holiday-label']")?.textContent?.trim()).toBe("On holiday");
    expect(screen.getByTestId("row-2").querySelector("[data-testid='on-holiday-label']")).toBeNull();
    expect(screen.getByTestId("row-3").querySelector("[data-testid='on-holiday-label']")).toBeNull();
  });

  it("tells the dashboard whether the volunteer being assigned is on holiday", async () => {
    const { emitted } = await renderTable();

    await fireEvent.click(screen.getByTestId("row-1").querySelector("button") as HTMLElement);
    await fireEvent.click(screen.getByTestId("row-2").querySelector("button") as HTMLElement);
    await fireEvent.click(screen.getByTestId("row-3").querySelector("button") as HTMLElement);

    const payloads = (emitted()["assignVolunteer"] as [{ volunteerId: number; isOnHoliday: boolean }][]).map(([payload]) => payload);
    expect(payloads.map(({ volunteerId, isOnHoliday }) => [volunteerId, isOnHoliday])).toEqual([
      [1, true],
      [2, false],
      [3, false],
    ]);
  });
});

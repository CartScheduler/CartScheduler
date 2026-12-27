import { render, screen } from "@testing-library/vue";
import { Temporal } from "temporal-polyfill";
import { beforeEach, describe, expect, it, vi } from "vitest";
import UserTableOptionalFields from "@/Components/UserTableOptionalFields.vue";
import PreferredLocations from "@/Pages/Admin/Dashboard/PreferredLocations.vue";
import UserTable from "@/Pages/Admin/Dashboard/UserTable.vue";
import { useGlobalState } from "@/store";

const pageProps = vi.hoisted(() => ({ enableUserLocationChoices: undefined as boolean | undefined }));
vi.mock("@inertiajs/vue3", () => ({ usePage: () => ({ props: pageProps }) }));
vi.mock("@/Composables/useToast", () => ({ default: () => ({ error: vi.fn() }) }));

const locations = ["Airport", "Beach", "Library", "Market", "Station"].map((name, index) => ({ id: index + 1, name }));
const listed = (selector: string) => Array.from(document.querySelectorAll(selector), (item) => item.textContent?.trim());

describe("Preferred Locations column", () => {
  it("shows three locations and keeps the rest behind a count, with the one being filled first", () => {
    render(PreferredLocations, { props: { locations, currentLocationId: 5 } });

    expect(listed("ul:not(details ul) li")).toEqual(["Station", "Airport", "Beach"]);
    expect(listed("li.font-bold")).toEqual(["Station"]);
    expect(screen.getByText("+2 more")).toBeTruthy();
    expect(listed("details li")).toEqual(["Library", "Market"]);
  });

  it("has nothing to expand when there are only three", () => {
    render(PreferredLocations, { props: { locations: locations.slice(0, 3), currentLocationId: 5 } });

    expect(listed("li")).toEqual(["Airport", "Beach", "Library"]);
    expect(listed("li.font-bold")).toEqual([]);
    expect(document.querySelector("details")).toBeNull();
  });

  it("shows Any for a volunteer who has not chosen any", () => {
    render(PreferredLocations, { props: { locations: [], currentLocationId: 5 } });

    expect(screen.getByText("Any")).toBeTruthy();
  });
});

describe("Extra Columns", () => {
  const offeredColumns = () => {
    render(UserTableOptionalFields, {
      global: {
        stubs: {
          PButton: { template: "<button />" },
          PPopover: { template: "<div><slot /></div>" },
          PListbox: { props: ["options"], template: "<ul><li v-for='option in options' :key='option.key'>{{ option.name }}</li></ul>" },
        },
      },
    });
    return listed("li");
  };

  beforeEach(() => localStorage.clear());

  it("offers Preferred Locations only when volunteers can choose locations", () => {
    pageProps.enableUserLocationChoices = true;
    expect(offeredColumns()).toContain("Preferred Locations");
  });

  it("leaves Preferred Locations out when location choices are off", () => {
    pageProps.enableUserLocationChoices = undefined;
    const columns = offeredColumns();
    expect(columns).toContain("Last Location");
    expect(columns).not.toContain("Preferred Locations");
  });
});

describe("Preferred Locations in the volunteer table", () => {
  const renderTable = async () => {
    vi.stubGlobal("route", (name: string) => `/${name}`);
    vi.stubGlobal("axios", { get: () => Promise.resolve({ data: [
      { id: 1, name: "Chose Several", gender: "male", roster_locations: locations },
      { id: 2, name: "Chose None", gender: "male", roster_locations: [] },
    ] }) });
    render(UserTable, {
      props: {
        shift: { id: 5 } as never,
        location: { id: 5, name: "Station" } as never,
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
        stubs: {
          EasyDataTable: {
            props: ["headers", "items"],
            template: `
              <div>
                <b v-for="header in headers" :key="header.value">{{ header.text }}</b>
                <p v-for="item in items" :key="item.id" :data-searched="Object.values(item).join(' ')">
                  <slot name="item-preferredLocations" v-bind="item" />
                </p>
              </div>
            `,
          },
        },
      },
    });
    await new Promise((resolve) => setTimeout(resolve, 0));
  };

  it.each([
    { canChoose: true, isColumnOn: true, isShown: true },
    { canChoose: true, isColumnOn: false, isShown: false },
    { canChoose: undefined, isColumnOn: true, isShown: false },
  ])("shows the column only when it is on and locations can be chosen: %o", async ({ canChoose, isColumnOn, isShown }) => {
    pageProps.enableUserLocationChoices = canChoose;
    useGlobalState().value.columnFilters.preferredLocations.value = isColumnOn;
    await renderTable();

    expect(listed("b").includes("Preferred Locations")).toBe(isShown);
  });

  it("shows each volunteer's locations without adding them to the name search", async () => {
    await renderTable();

    expect(listed("li.font-bold")).toEqual(["Station"]);
    const [several, none] = document.querySelectorAll("p");
    expect(none?.textContent?.trim()).toBe("Any");
    expect(several?.dataset["searched"]).not.toContain("Station");
    expect(none?.dataset["searched"]).not.toContain("Any");
  });
});

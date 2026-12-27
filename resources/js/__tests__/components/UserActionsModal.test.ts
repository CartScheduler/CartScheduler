import { fireEvent, render, screen } from "@testing-library/vue";
import { Temporal } from "temporal-polyfill";
import { beforeEach, describe, expect, it, vi } from "vitest";
import UserActionsModal from "@/Pages/Admin/Dashboard/UserActionsModal.vue";
import { EnableUserAvailability } from "@/Utils/provide-inject-keys";

const pageProps = vi.hoisted(() => ({ enableUserLocationChoices: undefined as boolean | undefined }));
vi.mock("@inertiajs/vue3", () => ({ usePage: () => ({ props: pageProps }) }));

vi.mock("@/Composables/useToast", () => ({ default: () => ({ error: vi.fn() }) }));

type Get = (url: string, config: { params: Record<string, unknown> }) => Promise<{ data: never[] }>;
const axiosGet = vi.fn<Get>(() => Promise.resolve({ data: [] }));

const renderModal = (isAvailabilityEnabled = true) => render(UserActionsModal, {
  props: {
    show: true,
    date: Temporal.PlainDate.from("2023-01-10"),
    shift: { id: 5 } as never,
    location: { id: 7, name: "Town Square" } as never,
  },
  global: {
    provide: { [EnableUserAvailability as symbol]: isAvailabilityEnabled },
    stubs: {
      PDialog: { template: "<div><slot name='header' /><slot /></div>" },
      EasyDataTable: { template: "<div />" },
      UserTableOptionalFields: { template: "<div />" },
      VMenu: { template: "<span><slot /><slot name='popper' /></span>" },
      JetToggle: {
        props: ["modelValue"],
        emits: ["update:modelValue"],
        template: "<button @click=\"$emit('update:modelValue', !modelValue)\"><slot /></button>",
      },
    },
  },
});

const lastParams = () => axiosGet.mock.calls.at(-1)?.[1].params;
const CHOSE_LOCATION = /Chose Location/;

beforeEach(() => {
  vi.stubGlobal("route", (name: string) => `/${name}`);
  vi.stubGlobal("axios", { get: axiosGet });
  axiosGet.mockClear();
});

describe("Volunteer picker: Chose Location filter", () => {
  it("is on to begin with, and can be turned off", async () => {
    pageProps.enableUserLocationChoices = true;
    renderModal();

    expect(lastParams()).toMatchObject({ showOnlyThoseWhoChoseLocation: 1, showAll: 0 });

    await fireEvent.click(screen.getByRole("button", { name: CHOSE_LOCATION }));

    expect(lastParams()).toMatchObject({ showOnlyThoseWhoChoseLocation: 0, showAll: 0 });
  });

  it("is offered while availability is turned off", () => {
    pageProps.enableUserLocationChoices = true;
    renderModal(false);

    expect(screen.getByRole("button", { name: CHOSE_LOCATION })).toBeTruthy();
  });

  it("is not offered when volunteers can't choose locations", () => {
    pageProps.enableUserLocationChoices = undefined;
    renderModal();

    expect(screen.queryByRole("button", { name: CHOSE_LOCATION })).toBeNull();
  });
});

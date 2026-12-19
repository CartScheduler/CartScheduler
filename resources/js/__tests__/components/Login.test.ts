import { fireEvent, render, screen } from "@testing-library/vue";
import { flushPromises } from "@vue/test-utils";
import { AxiosError } from "axios";
import { beforeEach, describe, expect, it, vi } from "vitest";
import AuthLayout from "@/Layouts/AuthLayout.vue";
import Login from "@/Pages/Auth/Login.vue";
import type { AxiosResponse, InternalAxiosRequestConfig } from "axios";

const toast = vi.hoisted(() => ({ error: vi.fn() }));
const post = vi.hoisted(() => vi.fn());

vi.stubGlobal("axios", { post });
vi.stubGlobal("route", (name: string) => name);
vi.mock("@/Composables/useToast", () => ({ default: () => toast }));
vi.mock("@bugsnag/js", () => ({ default: { setUser: vi.fn() } }));
vi.mock("@inertiajs/vue3", () => ({
  Link: { template: "<a><slot /></a>" },
  usePage: () => ({ props: { auth: {}, jetstream: {} } }),
}));

const failWith = (status: number, headers = {}, data = {}) => {
  const config = {} as InternalAxiosRequestConfig;
  const response: AxiosResponse = { status, statusText: "", headers, data, config };
  post.mockRejectedValueOnce(new AxiosError("Request failed", undefined, config, undefined, response));
};

const logIn = async () => {
  const { container } = render(Login, {
    props: { canResetPassword: false },
    global: {
      mocks: { route: (name: string) => name },
      stubs: { Head: true, PInputText: true, PPassword: true, PCheckbox: true, PButton: true },
    },
  });
  await fireEvent.submit(container.querySelector("form") as HTMLFormElement);
  await flushPromises();
};

describe("Login", () => {
  beforeEach(() => {
    vi.clearAllMocks();
    vi.spyOn(console, "error").mockImplementation(() => {});
  });

  it("says how long to wait after too many attempts", async () => {
    failWith(429, { "retry-after": "42" });
    await logIn();

    expect(screen.getByRole("alert").textContent).toContain("Too many attempts. Please try again in 42 seconds.");
    // The shared handler shows the toast
    expect(toast.error).not.toHaveBeenCalled();
  });

  it("asks the user to check their details when they are wrong", async () => {
    failWith(422, {}, { message: "These credentials do not match our records." });
    await logIn();

    expect(screen.getByRole("alert").textContent).toContain("Please check your details and try again.");
    expect(toast.error).toHaveBeenCalledWith("These credentials do not match our records.");
  });
});

describe("AuthLayout", () => {
  it("has somewhere to show messages", () => {
    const { container } = render(AuthLayout, {
      global: { stubs: { CSLogo: true, ComponentSpinner: true, PToast: { props: ["group"], template: "<i :data-toasts='group' />" } } },
    });

    const groups = Array.from(container.querySelectorAll<HTMLElement>("[data-toasts]"), (el) => el.dataset["toasts"]);
    expect(groups).toEqual(["default", "center", "bottom"]);
  });
});

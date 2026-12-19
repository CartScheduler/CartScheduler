import axios, { AxiosError, CanceledError } from "axios";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { handleFailedRequests } from "@/handle-failed-requests";
import type { InternalAxiosRequestConfig } from "axios";

const toast = { error: vi.fn(), success: vi.fn(), warning: vi.fn(), message: vi.fn() };

/** Answers the next request the way axios would, without a network. */
const request = (status: number, headers: Record<string, string> = {}, data: unknown = {}) => axios.get("/test", {
  adapter: (config: InternalAxiosRequestConfig) => {
    const response = { status, statusText: "", headers, data, config };
    return Promise.reject(new AxiosError("Request failed", undefined, config, undefined, response));
  },
});
const failWith = (error: Error) => axios.get("/test", { adapter: () => Promise.reject(error) });

/** Raises the event Inertia sends before it opens a response it does not recognise in an overlay. */
const isOverlayStopped = (status: number) => !document.dispatchEvent(new CustomEvent("inertia:invalid", {
  cancelable: true,
  detail: { response: { status, headers: {} } },
}));

describe("handleFailedRequests", () => {
  let stop: () => void;
  const openLogin = vi.fn();

  beforeEach(() => {
    vi.clearAllMocks();
    stop = handleFailedRequests(toast, openLogin);
  });

  afterEach(() => {
    stop();
    vi.useRealTimers();
    vi.unstubAllEnvs();
  });

  it.each([
    ["429 with a wait", 429, { "retry-after": "42" }, "Too many attempts. Please try again in 42 seconds."],
    ["429 with one second left", 429, { "retry-after": "1" }, "Too many attempts. Please try again in 1 second."],
    ["429 without a wait", 429, {}, "Too many attempts. Please wait a moment and try again."],
    ["419", 419, {}, "Your session has expired. Please refresh the page."],
    ["500", 500, {}, "Something went wrong on our side. Please try again."],
    ["503", 503, {}, "Something went wrong on our side. Please try again."],
  ])("shows a message for %s, and still rejects", async (_name, status, headers, message) => {
    await expect(request(status, headers as Record<string, string>)).rejects.toThrow();

    expect(toast.error).toHaveBeenCalledExactlyOnceWith(message, "Sorry!", { life: 8000 });
  });

  it("shows a message when there is no response", async () => {
    await expect(failWith(new AxiosError("Network Error", AxiosError.ERR_NETWORK))).rejects.toThrow();

    expect(toast.error).toHaveBeenCalledWith(
      "Could not reach the server. Check your connection and try again.", "Sorry!", { life: 8000 },
    );
  });

  it.each([403, 404, 422])("leaves a %i for the page to explain", async (status) => {
    await expect(request(status)).rejects.toThrow();

    expect(toast.error).not.toHaveBeenCalled();
    expect(isOverlayStopped(status)).toBe(false);
  });

  it("says the user was signed out, then opens the login page once", async () => {
    vi.useFakeTimers();
    await Promise.allSettled([request(401), request(401)]);

    expect(toast.error).toHaveBeenCalledExactlyOnceWith(
      "You have been signed out. Taking you to the login page…", "Sorry!", { life: 8000 },
    );
    expect(openLogin).not.toHaveBeenCalled();

    vi.advanceTimersByTime(3000);
    expect(openLogin).toHaveBeenCalledTimes(1);
  });

  it.each([403, 419, 429, 500])("does not open the login page for a %i", async (status) => {
    vi.useFakeTimers();
    await Promise.allSettled([request(status)]);

    vi.advanceTimersByTime(10_000);
    expect(openLogin).not.toHaveBeenCalled();
  });

  it("says nothing about cancelled requests, or ones aborted by leaving the page", async () => {
    await expect(failWith(new CanceledError())).rejects.toThrow();
    await expect(failWith(new AxiosError("Request aborted", AxiosError.ECONNABORTED))).rejects.toThrow();

    expect(toast.error).not.toHaveBeenCalled();
  });

  it("shows one message for requests that fail together, and again for a later one", async () => {
    vi.useFakeTimers();
    await Promise.allSettled([request(500), request(500)]);
    expect(toast.error).toHaveBeenCalledTimes(1);

    vi.advanceTimersByTime(3000);
    await Promise.allSettled([request(500)]);
    expect(toast.error).toHaveBeenCalledTimes(2);
  });

  it("stops Inertia's overlay for failures it has shown, except server errors in development", () => {
    vi.stubEnv("DEV", true);
    expect(isOverlayStopped(429)).toBe(true);
    expect(isOverlayStopped(500)).toBe(false);

    vi.stubEnv("DEV", false);
    expect(isOverlayStopped(500)).toBe(true);
  });

  it("asks an outdated page to refresh", async () => {
    vi.useFakeTimers();
    void request(400, {}, { message: "ENDPOINT UPDATED: moved" });
    await vi.waitFor(() => expect(toast.error).toHaveBeenCalledWith(
      expect.stringContaining("outdated version"), "Uh Oh!", { group: "center" },
    ));
  });
});

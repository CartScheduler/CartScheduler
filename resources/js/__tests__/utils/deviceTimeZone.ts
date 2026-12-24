import { afterEach, vi } from "vitest";

const originalTimeZone = process.env["TZ"] ?? "UTC";

/** Sets the device's time zone and clock. Both are put back after each test. */
export const setDevice = (timeZone: string, now: string) => {
  process.env["TZ"] = timeZone;
  vi.useFakeTimers({ now: new Date(now), toFake: ["Date"] });
};

afterEach(() => {
  process.env["TZ"] = originalTimeZone;
  vi.useRealTimers();
});

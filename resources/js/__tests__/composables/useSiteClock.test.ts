import { describe, expect, it, vi } from "vitest";
import { setDevice } from "@/__tests__/utils/deviceTimeZone";
import useSiteClock from "@/Composables/useSiteClock";

const site = vi.hoisted(() => ({ timezone: "" }));
vi.mock("@inertiajs/vue3", () => ({ usePage: () => ({ props: { shiftAvailability: site } }) }));

describe("useSiteClock", () => {
  it.each([
    ["Australia/Perth", "2025-09-15T15:59:59Z", "2025-09-15"],
    ["Australia/Perth", "2025-09-15T16:00:00Z", "2025-09-16"],
    ["America/New_York", "2025-09-16T03:59:59Z", "2025-09-15"],
    ["Pacific/Kiritimati", "2025-12-31T10:00:00Z", "2026-01-01"],
    ["Pacific/Pago_Pago", "2026-01-01T10:59:59Z", "2025-12-31"],
  ])("knows today in %s at %s", (timezone, now, today) => {
    site.timezone = timezone;
    setDevice("Asia/Tokyo", now);

    expect(useSiteClock().siteToday().toString()).toBe(today);
  });

  it("moves on to the next day while the page is open", () => {
    site.timezone = "Australia/Perth";
    setDevice("Asia/Tokyo", "2025-09-15T15:59:59Z");
    const { siteToday } = useSiteClock();
    expect(siteToday().toString()).toBe("2025-09-15");

    vi.setSystemTime(new Date("2025-09-15T16:00:00Z"));
    expect(siteToday().toString()).toBe("2025-09-16");
  });

  it.each([
    ["Australia/Perth", "2025-09-15T09:05:00+08:00", "15 Sep 2025, 9:05 AM"],
    ["Australia/Perth", "2025-12-31T18:00:00Z", "1 Jan 2026, 2:00 AM"],
    // 2:30 am happens twice when daylight saving ends. The offset tells them apart, but both read 2:30.
    ["Australia/Melbourne", "2026-04-04T15:30:00Z", "5 Apr 2026, 2:30 AM"],
    ["Australia/Melbourne", "2026-04-04T16:30:00Z", "5 Apr 2026, 2:30 AM"],
    ["Australia/Melbourne", "2025-10-04T16:00:00Z", "5 Oct 2025, 3:00 AM"],
  ])("shows a moment in %s time: %s", (timezone, moment, expected) => {
    site.timezone = timezone;
    setDevice("America/Los_Angeles", "2025-09-15T00:00:00Z");

    expect(useSiteClock().formatMoment(moment)).toBe(expected);
  });
});

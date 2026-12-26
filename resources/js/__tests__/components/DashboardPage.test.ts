import { render, screen } from "@testing-library/vue";
import { describe, expect, it } from "vitest";
import { nextTick } from "vue";
import Dashboard from "@/Pages/Dashboard.vue";

const REPORTS_BUTTON = /2 Reports Outstanding/;

const renderDashboard = (outstandingReports: number) => render(Dashboard, {
  global: {
    stubs: {
      PageHeader: { template: "<header><slot /></header>" },
      PButton: { template: "<button><slot /></button>" },
      AnimatedBell: true,
      CartReservation: true,
      ReportsModal: {
        emits: ["hasOutstandingReports"],
        template: "<div />",
        mounted() {
          (this as unknown as { $emit: (name: string, count: number) => void }).$emit("hasOutstandingReports", outstandingReports);
        },
      },
    },
  },
});

describe("Dashboard page header", () => {
  it("is marked empty on a phone when there are no outstanding reports, so the layout hides it", async () => {
    const { container } = renderDashboard(0);
    await nextTick();

    expect(container.querySelector("header [data-empty-on-mobile]")).toBeTruthy();
  });

  it("is kept on a phone when it holds the outstanding reports button", async () => {
    const { container } = renderDashboard(2);
    await nextTick();

    expect(screen.getByText(REPORTS_BUTTON)).toBeTruthy();
    expect(container.querySelector("[data-empty-on-mobile]")).toBeNull();
  });
});

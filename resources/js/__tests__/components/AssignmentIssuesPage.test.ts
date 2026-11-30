import { render, screen, within } from "@testing-library/vue";
import { beforeEach, describe, expect, it, vi } from "vitest";
import List from "@/Pages/Admin/AssignmentIssues/List.vue";
import AssignmentIssuesPanel from "@/Pages/Admin/Dashboard/AssignmentIssuesPanel.vue";

vi.mock("@inertiajs/vue3", () => ({
  Link: { props: ["href"], template: "<a :href='href'><slot /></a>" },
}));

/** Stands in for Ziggy: renders the route name and any params as a query string. */
const route = (name: string, params?: Record<string, string>) =>
  `/${name}${params ? `?${new URLSearchParams(params).toString()}` : ""}`;

const stubs = {
  PageHeader: { template: "<div><slot /></div>" },
  BackButton: { template: "<a />" },
  Link: { props: ["href"], template: "<a :href='href'><slot /></a>" },
};

const issue = (overrides: Partial<App.Data.AssignmentIssueData> = {}): App.Data.AssignmentIssueData => ({
  id: 1,
  reason: "holiday",
  reason_label: "Holiday",
  shift_date: "2023-01-10",
  start_time: "09:00:00",
  end_time: "11:00:00",
  location_name: "Main Street",
  volunteer_id: 31,
  volunteer_name: "Jane Holiday",
  volunteer_email: "jane@example.test",
  volunteer_phone: "0400 000 000",
  holiday_start: "2023-01-09",
  holiday_end: "2023-01-17",
  holiday_description: "Trip north",
  assignment_source: "admin",
  assignment_source_label: "Admin",
  assigned_by_name: "Admin Person",
  other_volunteers: ["Bob Colleague", "Carol Colleague"],
  ...overrides,
} as App.Data.AssignmentIssueData);

/** Builds an issue without the given optional fields, as the server sends them when they are null. */
const issueWithout = (...keys: (keyof App.Data.AssignmentIssueData)[]) => {
  const result: Partial<App.Data.AssignmentIssueData> = issue();
  keys.forEach((key) => delete result[key]);
  return result as App.Data.AssignmentIssueData;
};

const HOLIDAY_RANGE = /Holiday: 9 Jan – 17 Jan/;
const OTHER_VOLUNTEERS = /Also on this shift:\s+Bob Colleague, Carol Colleague/;
const ONE_DAY_HOLIDAY = /Holiday: 10 Jan$/;
const NOBODY_ELSE = /Also on this shift:\s+nobody/;

const renderList = (issues: App.Data.AssignmentIssueData[]) =>
  render(List, { props: { issues }, global: { stubs, mocks: { route } } });

beforeEach(() => {
  vi.stubGlobal("route", route);
});

describe("Assignment issues page", () => {
  it("shows an empty state when there are no issues", () => {
    renderList([]);

    expect(screen.getByTestId("no-issues").textContent).toContain("No assignment issues.");
    expect(screen.queryAllByTestId("assignment-issue")).toHaveLength(0);
  });

  it("shows the shift, the volunteer, the holiday and who else is on the shift", () => {
    renderList([issue()]);

    const row = within(screen.getByTestId("assignment-issue"));
    expect(row.getByText("Tue 10 Jan 2023")).toBeTruthy();
    expect(row.getByText("9:00 AM – 11:00 AM")).toBeTruthy();
    expect(row.getByText("Main Street")).toBeTruthy();
    expect(row.getByText("Jane Holiday")).toBeTruthy();
    expect(row.getByText(HOLIDAY_RANGE)).toBeTruthy();
    expect(row.getByText("Trip north")).toBeTruthy();
    expect(row.getByText("0400 000 000").getAttribute("href")).toBe("tel:0400 000 000");
    expect(row.getByText("jane@example.test").getAttribute("href")).toBe("mailto:jane@example.test");
    expect(row.getByText("Assigned: Admin (Admin Person)")).toBeTruthy();
    expect(row.getByText(OTHER_VOLUNTEERS)).toBeTruthy();
  });

  it("shows a one-day holiday as a single date", () => {
    renderList([issue({ holiday_start: "2023-01-10", holiday_end: "2023-01-10" })]);

    expect(screen.getByText(ONE_DAY_HOLIDAY)).toBeTruthy();
  });

  it("shows Unknown provenance for assignments made before it was recorded", () => {
    renderList([issueWithout("assignment_source", "assignment_source_label", "assigned_by_name")]);

    expect(screen.getByText("Assigned: Unknown")).toBeTruthy();
  });

  it("shows the source alone when the user who assigned the shift has been deleted", () => {
    renderList([issueWithout("assigned_by_name")]);

    expect(screen.getByText("Assigned: Admin")).toBeTruthy();
  });

  it("says nobody else is on the shift when the volunteer is alone", () => {
    renderList([issue({ other_volunteers: [] })]);

    expect(screen.getByText(NOBODY_ELSE)).toBeTruthy();
  });

  it("links each issue to the admin dashboard on the shift date", () => {
    renderList([issue(), issue({ id: 2, shift_date: "2023-01-16" })]);

    const links = screen.getAllByText("Reassign").map((element) => element.closest("a")?.getAttribute("href"));
    expect(links).toEqual(["/admin.dashboard?date=2023-01-10", "/admin.dashboard?date=2023-01-16"]);
  });
});

describe("Assignment issues dashboard panel", () => {
  const renderPanel = (counts: App.Data.AssignmentIssueCountsData) =>
    render(AssignmentIssuesPanel, { props: { counts }, global: { mocks: { route } } });

  it("shows the open count and the count for the next 7 days, and links to the page", () => {
    renderPanel({ open: 3, next_7_days: 1 });

    const panel = screen.getByTestId("assignment-issues-panel");
    expect(panel.getAttribute("href")).toBe("/admin.assignment-issues");
    expect(panel.textContent).toContain("3");
    expect(screen.getByTestId("assignment-issues-next-7-days").textContent).toContain("1 in the next 7 days");
  });

  it("stays visible with a clear message when there are no issues", () => {
    renderPanel({ open: 0, next_7_days: 0 });

    expect(screen.getByTestId("assignment-issues-panel").textContent).toContain("No assignment issues.");
    expect(screen.queryByTestId("assignment-issues-next-7-days")).toBeNull();
  });
});

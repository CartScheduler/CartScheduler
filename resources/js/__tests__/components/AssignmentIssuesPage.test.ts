import { fireEvent, render, screen, within } from "@testing-library/vue";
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
  PButton: {
    props: ["as", "href", "label"],
    template: "<component :is='as' :href='href'>{{ label }}</component>",
  },
  PageHeader: { template: "<div><slot /></div>" },
  BackButton: { template: "<a />" },
  Link: { props: ["href"], template: "<a :href='href'><slot /></a>" },
};

const issue = (overrides: Partial<App.Data.AssignmentIssueData> = {}): App.Data.AssignmentIssueData => ({
  id: 1,
  reason: "holiday",
  reason_label: "Holiday",
  shift_date: "2023-01-10",
  shift_id: 5,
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

const HOLIDAY_RANGE = "9 Jan – 17 Jan";
const ONE_DAY_HOLIDAY = "10 Jan";
const EVE_OR_FAY = /Eve|Fay/;
const SORT_TEST_NAMES = /^(Ann|Bea|Cal|Dee)$/;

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
    expect(row.getByText("Holiday: Trip north")).toBeTruthy();
    expect(row.getByText("0400 000 000").getAttribute("href")).toBe("tel:0400 000 000");
    expect(row.getByText("jane@example.test").getAttribute("href")).toBe("mailto:jane@example.test");
    expect(row.getByTestId("provenance").textContent).toBe("Admin (Admin Person)");
    expect(row.getByText("Bob Colleague, Carol Colleague")).toBeTruthy();
  });

  it("shows a one-day holiday as a single date", () => {
    renderList([issue({ holiday_start: "2023-01-10", holiday_end: "2023-01-10" })]);

    expect(screen.getByText(ONE_DAY_HOLIDAY)).toBeTruthy();
  });

  it("shows Unknown provenance for assignments made before it was recorded", () => {
    renderList([issueWithout("assignment_source", "assignment_source_label", "assigned_by_name")]);

    expect(screen.getByTestId("provenance").textContent).toBe("Unknown");
  });

  it("shows the source alone when the user who assigned the shift has been deleted", () => {
    renderList([issueWithout("assigned_by_name")]);

    expect(screen.getByTestId("provenance").textContent).toBe("Admin");
  });

  it("shows only the reason when the holiday has no description", () => {
    renderList([issueWithout("holiday_description")]);

    expect(screen.getByText("Holiday", { selector: "td div" })).toBeTruthy();
  });

  it("leaves the volunteer's name out when they booked the shift themselves", () => {
    renderList([issue({ assignment_source: "self", assignment_source_label: "Self-booked", assigned_by_name: "Jane Holiday" })]);

    expect(screen.getByTestId("provenance").textContent).toBe("Self-booked");
  });

  it("says nobody else is on the shift when the volunteer is alone", () => {
    renderList([issue({ other_volunteers: [] })]);

    expect(screen.getByText("Nobody")).toBeTruthy();
  });

  it("labels each value, for the cards that replace the table's columns on a phone", () => {
    renderList([issue()]);

    const row = screen.getByTestId("assignment-issue");
    const labels = Array.from(row.querySelectorAll("td[data-label]"), (cell) => cell.getAttribute("data-label"));
    expect(labels).toEqual(["Location", "Volunteer", "Reason", "Assigned", "Also on this shift"]);
    expect(within(row).getByRole("rowheader").textContent).toContain("Tue 10 Jan 2023");
  });

  it("links each issue to its volunteer's shift on the admin dashboard", () => {
    renderList([issue(), issue({ id: 2, shift_date: "2023-01-16" })]);

    const links = screen.getAllByText("Reassign").map((element) => element.closest("a")?.getAttribute("href"));
    expect(links).toEqual([
      "/admin.dashboard?date=2023-01-10&shift=5&volunteer=31",
      "/admin.dashboard?date=2023-01-16&shift=5&volunteer=31",
    ]);
  });
});

describe("Assignment issues page: sorting", () => {
  const adminByZed = issue({ id: 1, shift_date: "2023-01-12", assigned_by_name: "Zed Admin", volunteer_name: "Ann" });
  const adminByAmy = issue({ id: 2, shift_date: "2023-01-11", assigned_by_name: "Amy Admin", volunteer_name: "Cal" });
  const selfBooked = issue({
    id: 3,
    shift_date: "2023-01-10",
    assignment_source: "self",
    assignment_source_label: "Self-booked",
    assigned_by_name: "Bea",
    volunteer_name: "Bea",
  });
  const unknown = issueWithout("assignment_source", "assignment_source_label", "assigned_by_name");
  unknown.id = 4;
  unknown.shift_date = "2023-01-09";
  unknown.volunteer_name = "Dee";

  const renderedIds = () => screen.getAllByTestId("assignment-issue")
    .map((row) => within(row).getByTestId("provenance").textContent);
  const header = (key: string) => screen.getByTestId(`sort-${key}`).closest("th") as HTMLElement;

  it("starts in shift order, nearest first", () => {
    renderList([adminByZed, adminByAmy, selfBooked, unknown]);

    expect(renderedIds()).toEqual(["Unknown", "Self-booked", "Admin (Amy Admin)", "Admin (Zed Admin)"]);
    expect(header("shift").getAttribute("aria-sort")).toBe("ascending");
  });

  it("groups by provenance, then by who made the assignment, with Unknown last", async () => {
    renderList([unknown, selfBooked, adminByZed, adminByAmy]);

    await fireEvent.click(screen.getByTestId("sort-provenance"));

    expect(renderedIds()).toEqual(["Admin (Amy Admin)", "Admin (Zed Admin)", "Self-booked", "Unknown"]);
    expect(header("provenance").getAttribute("aria-sort")).toBe("ascending");
    expect(header("shift").getAttribute("aria-sort")).toBe("none");
  });

  it("reverses the provenance order on a second click", async () => {
    renderList([unknown, selfBooked, adminByZed, adminByAmy]);

    await fireEvent.click(screen.getByTestId("sort-provenance"));
    await fireEvent.click(screen.getByTestId("sort-provenance"));

    expect(renderedIds()).toEqual(["Unknown", "Self-booked", "Admin (Zed Admin)", "Admin (Amy Admin)"]);
    expect(header("provenance").getAttribute("aria-sort")).toBe("descending");
  });

  it("keeps rows with the same provenance in shift order", async () => {
    const earlier = issue({ id: 5, shift_date: "2023-01-03", volunteer_name: "Eve" });
    const later = issue({ id: 6, shift_date: "2023-01-20", volunteer_name: "Fay" });
    renderList([later, earlier]);

    await fireEvent.click(screen.getByTestId("sort-provenance"));

    const names = screen.getAllByTestId("assignment-issue").map((row) => within(row).getByText(EVE_OR_FAY).textContent);
    expect(names).toEqual(["Eve", "Fay"]);
  });

  it("sorts by volunteer name", async () => {
    renderList([unknown, selfBooked, adminByZed, adminByAmy]);

    await fireEvent.click(screen.getByTestId("sort-volunteer"));

    const names = screen.getAllByTestId("assignment-issue")
      .map((row) => within(row).getByText(SORT_TEST_NAMES, { selector: "div" }).textContent);
    expect(names).toEqual(["Ann", "Bea", "Cal", "Dee"]);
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

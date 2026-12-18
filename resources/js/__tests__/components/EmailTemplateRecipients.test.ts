import { fireEvent, render, screen, within } from "@testing-library/vue";
import { afterEach, describe, expect, it } from "vitest";
import Dialog from "@/Components/Dialog.vue";
import EmailTemplateRecipients from "@/Pages/Admin/Emails/Partials/EmailTemplateRecipients.vue";

const nextSendButtonName = /volunteers?$/;
const nextSendTwoVolunteers = /2 volunteers/;
const fourShiftsNotEmailed = /4 assigned shifts won't be emailed/;
const wontBeEmailed = /won't be emailed/;
const twoShiftsNotEmailed = /2 assigned shifts won't be emailed/;

const ruleText = "Volunteers with shifts in the next Release Period.";

const recipients: App.Data.EmailTemplateRecipientData = { summary: ruleText };

const preview = (overrides: Partial<App.Data.EmailSendPreviewData> = {}): App.Data.EmailSendPreviewData => ({
  sends_at: "2023-02-06T12:30:00+00:00",
  sends_at_label: "Mon 6 Feb 2023, 12:30 PM UTC",
  period_start: "13 February 2023",
  period_end: "19 February 2023",
  period_label: "Mon 13 Feb 2023 – Sun 19 Feb 2023",
  enabled: true,
  recipients: [
    { name: "Alice Archer", email: "alice@example.com", assignment_count: 2 },
    { name: "Bob Baker", email: "bob@example.com", assignment_count: 1 },
  ],
  disabled_volunteers: [],
  on_holiday: [],
  opted_out: [],
  already_emailed: [],
  ...overrides,
});

const renderRecipients = (previewData?: App.Data.EmailSendPreviewData) =>
  render(EmailTemplateRecipients, {
    props: { recipients, preview: previewData },
    global: {
      components: { Dialog },
      directives: { tooltip: () => {} },
      stubs: {
        PInputText: {
          props: ["modelValue"],
          emits: ["update:modelValue"],
          template: "<input :value='modelValue' @input=\"$emit('update:modelValue', $event.target.value)\" />",
        },
      },
    },
  });

const getDialog = () => document.body.querySelector("dialog") as HTMLDialogElement;
const tableRows = () => Array.from(getDialog().querySelectorAll("tbody tr"), (row) =>
  Array.from(row.querySelectorAll("td"), (cell) => cell.textContent?.trim()));

afterEach(() => {
  document.body.innerHTML = "";
});

describe("EmailTemplateRecipients", () => {
  it("opens the recipients in a table instead of listing them on the page", async () => {
    renderRecipients(preview());

    expect(getDialog().open).toBe(false);

    await fireEvent.click(screen.getByRole("button", { name: nextSendTwoVolunteers }));

    expect(getDialog().open).toBe(true);
    expect(tableRows()).toEqual([
      ["Alice Archer", "alice@example.com", "2", "Will be emailed"],
      ["Bob Baker", "bob@example.com", "1", "Will be emailed"],
    ]);
  });

  it("shows nothing above the table but the search box, leaving the space for the table", async () => {
    renderRecipients(preview({ enabled: false }));
    await fireEvent.click(screen.getByRole("button", { name: nextSendTwoVolunteers }));

    expect(getDialog().querySelector("dl")).toBeNull();
    expect(within(getDialog()).queryByText(ruleText)).toBeNull();
    expect(within(getDialog()).queryByText("Would be sent if enabled")).toBeNull();
    expect(within(getDialog()).getByRole("searchbox", { name: "Search volunteers" })).toBeTruthy();
  });

  it("has only the header close button, no footer", async () => {
    renderRecipients(preview());
    await fireEvent.click(screen.getByRole("button", { name: nextSendTwoVolunteers }));

    expect(within(getDialog()).getAllByRole("button", { name: "Close" })).toHaveLength(1);
    expect(getDialog().querySelector("footer")).toBeNull();
  });

  it("lists volunteers who will not be emailed first, then everyone by name ignoring case", async () => {
    renderRecipients(preview({
      recipients: [
        { name: "Zed Zimmer", email: "zed@example.com", assignment_count: 1 },
        { name: "anna de Vries", email: "anna@example.com", assignment_count: 1 },
      ],
      disabled_volunteers: [{ name: "Bob Baker", email: "bob@example.com", assignment_count: 1 }],
      on_holiday: [{ name: "carl Cole", email: "carl@example.com", assignment_count: 1 }],
      already_emailed: [{ name: "Ada Archer", email: "ada@example.com", assignment_count: 1 }],
    }));
    await fireEvent.click(screen.getByRole("button", { name: nextSendTwoVolunteers }));

    expect(tableRows().map(([name, , , status]) => [name, status])).toEqual([
      ["Ada Archer", "Already emailed"],
      ["Bob Baker", "Account disabled"],
      ["carl Cole", "On holiday"],
      ["anna de Vries", "Will be emailed"],
      ["Zed Zimmer", "Will be emailed"],
    ]);
  });

  it("filters the table by name or email", async () => {
    renderRecipients(preview());
    await fireEvent.click(screen.getByRole("button", { name: nextSendTwoVolunteers }));

    await fireEvent.update(within(getDialog()).getByRole("searchbox", { name: "Search volunteers" }), "BOB@");

    expect(tableRows()).toEqual([["Bob Baker", "bob@example.com", "1", "Will be emailed"]]);
  });

  it("says when no volunteer matches the search", async () => {
    renderRecipients(preview());
    await fireEvent.click(screen.getByRole("button", { name: nextSendTwoVolunteers }));

    await fireEvent.update(within(getDialog()).getByRole("searchbox", { name: "Search volunteers" }), "zed");

    expect(tableRows()).toEqual([]);
    expect(within(getDialog()).getByText("No volunteers match your search.")).toBeTruthy();
  });

  it("lists everyone not being emailed in the table, with the reason", async () => {
    renderRecipients(preview({
      disabled_volunteers: [{ name: "Dan Disabled", email: "dan@example.com", assignment_count: 1 }],
      on_holiday: [{ name: "Hana Holiday", email: "hana@example.com", assignment_count: 1 }],
      opted_out: [{ name: "Owen Optout", email: "owen@example.com", assignment_count: 1 }],
      already_emailed: [{ name: "Erin Emailed", email: "erin@example.com", assignment_count: 1 }],
    }));

    expect(getDialog().open).toBe(false);

    const notEmailed = screen.getByRole("button", { name: fourShiftsNotEmailed });
    expect(notEmailed.querySelector("[data-status='warning']")).not.toBeNull();

    await fireEvent.click(notEmailed);

    expect(getDialog().open).toBe(true);
    expect(tableRows()).toContainEqual(["Dan Disabled", "dan@example.com", "1", "Account disabled"]);
    expect(tableRows()).toContainEqual(["Hana Holiday", "hana@example.com", "1", "On holiday"]);
    expect(tableRows()).toContainEqual(["Owen Optout", "owen@example.com", "1", "Opted out"]);
    expect(tableRows()).toContainEqual(["Erin Emailed", "erin@example.com", "1", "Already emailed"]);
  });

  it("hides the not-emailed line when every assigned shift will be emailed", () => {
    renderRecipients(preview());

    expect(screen.queryByText(wontBeEmailed)).toBeNull();
  });

  it("says on the page, not in the pop-up, which shifts the list covers", async () => {
    renderRecipients(preview());
    const note = "Based on current assignments between Mon 13 Feb 2023 – Sun 19 Feb 2023.";

    expect(screen.getAllByText(note).filter((element) => !getDialog().contains(element))).toHaveLength(1);
    expect(screen.queryByText("Additional assignments made before the send will be included.")).toBeNull();

    await fireEvent.click(screen.getByRole("button", { name: nextSendTwoVolunteers }));

    expect(within(getDialog()).queryByText(note)).toBeNull();
  });

  it("shows no status pill", () => {
    renderRecipients(preview());

    expect(screen.queryByText("System generated")).toBeNull();
  });

  it("shows the rule when there is no next send to preview", () => {
    const { container } = renderRecipients();

    expect(container.querySelector("dt")?.textContent?.trim()).toBe("Recipients");
    expect(screen.getByText(ruleText)).toBeTruthy();
  });

  it("says nobody will be emailed when no volunteers have shifts in the Release Period", () => {
    renderRecipients(preview({ recipients: [] }));

    expect(screen.getByText("No volunteers have shifts in this Release Period yet")).toBeTruthy();
    expect(screen.queryByRole("button", { name: nextSendButtonName })).toBeNull();
  });

  it("talks about the date, not a Release Period, when the send covers one date", () => {
    renderRecipients(preview({
      recipients: [],
      period_start: "8 February 2023",
      period_end: "8 February 2023",
      period_label: "Wed 8 Feb 2023",
    }));

    expect(screen.getByText("No volunteers have shifts on this date yet")).toBeTruthy();
    expect(screen.getByText("Based on current assignments on Wed 8 Feb 2023.")).toBeTruthy();
  });

  it("says nobody will be emailed, not that nobody has shifts, when every volunteer is skipped", () => {
    renderRecipients(preview({
      recipients: [],
      already_emailed: [{ name: "Alice Archer", email: "alice@example.com", assignment_count: 2 }],
    }));

    expect(screen.getByText("No volunteers will be emailed")).toBeTruthy();
    expect(screen.queryByText("No volunteers have shifts in this Release Period yet")).toBeNull();
    expect(screen.getByText(twoShiftsNotEmailed)).toBeTruthy();
  });

  it("says which day the list covers when the Release Period is one day", () => {
    renderRecipients(preview({
      period_start: "14 February 2023",
      period_end: "14 February 2023",
      period_label: "Tue 14 Feb 2023",
    }));

    expect(screen.getByText("Based on current assignments on Tue 14 Feb 2023.")).toBeTruthy();
  });
});

import { render, screen } from "@testing-library/vue";
import { describe, expect, it } from "vitest";
import EmailTemplateTrigger from "@/Pages/Admin/Emails/Partials/EmailTemplateTrigger.vue";

const trigger: App.Data.EmailTemplateTriggerData = {
  type: "system",
  enabled: true,
  summary: "Sent every Monday at 12:30 PM (UTC). Each email covers one week of shifts, 1 week ahead.",
};

const preview = (overrides: Partial<App.Data.ShiftAssignmentsReleasedPreviewData> = {}): App.Data.ShiftAssignmentsReleasedPreviewData => ({
  sends_at: "2023-02-06T12:30:00+00:00",
  sends_at_label: "Mon 6 Feb 2023, 12:30 PM UTC",
  period_start: "13 February 2023",
  period_end: "19 February 2023",
  period_label: "Mon 13 Feb 2023 – Sun 19 Feb 2023",
  enabled: true,
  recipients: [],
  disabled_volunteers: [],
  on_holiday: [],
  opted_out: [],
  already_emailed: [],
  ...overrides,
});

const renderTrigger = (props: { trigger?: App.Data.EmailTemplateTriggerData; preview?: App.Data.ShiftAssignmentsReleasedPreviewData }) =>
  render(EmailTemplateTrigger, {
    props: { trigger, ...props },
    global: { directives: { tooltip: () => {} } },
  });

const terms = (container: Element) => Array.from(container.querySelectorAll("dt"), (term) =>
  [term.textContent?.trim(), term.nextElementSibling?.textContent?.trim()]);

describe("EmailTemplateTrigger", () => {
  it("shows when the next send goes out, with the schedule underneath", () => {
    const { container } = renderTrigger({ preview: preview() });

    expect(terms(container)).toEqual([
      ["Sent when", "Mon 6 Feb 2023, 12:30 PM UTC"],
    ]);
    expect(screen.getByText(trigger.summary)).toBeTruthy();
  });

  it("shows the schedule as when it is sent when there is no next send to preview", () => {
    const { container } = renderTrigger({});

    expect(terms(container)).toEqual([["Sent when", trigger.summary]]);
  });

  it("shows no status pills", () => {
    renderTrigger({ preview: preview() });

    expect(screen.queryByText("System")).toBeNull();
    expect(screen.queryByText("Enabled")).toBeNull();
  });
});

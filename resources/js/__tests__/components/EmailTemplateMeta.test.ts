import { render, screen } from "@testing-library/vue";
import { describe, expect, it, vi } from "vitest";
import EmailTemplateMeta from "@/Pages/Admin/Emails/Partials/EmailTemplateMeta.vue";

vi.mock("@inertiajs/vue3", () => ({
  Deferred: { template: "<div><slot /></div>" },
}));

const template = (overrides: Partial<App.Data.EmailTemplateData> = {}): App.Data.EmailTemplateData => ({
  id: 1,
  key: "shift-assignments-released",
  name: "Shift Assignments Released",
  subject: "",
  body: "",
  description: "",
  is_system: true,
  updated_at: "2023-02-01T10:00:00+00:00",
  placeholders: [],
  trigger: { type: "system", enabled: true, summary: "Sent every Monday at 12:30 PM (UTC). Each email covers one week of shifts, 1 week ahead." },
  recipients: { summary: "Volunteers with shifts in the next Release Period." },
  ...overrides,
});

const preview: App.Data.ShiftAssignmentsReleasedPreviewData = {
  sends_at: "2023-02-06T12:30:00+00:00",
  sends_at_label: "Mon 6 Feb 2023, 12:30 PM UTC",
  period_start: "13 February 2023",
  period_end: "19 February 2023",
  period_label: "Mon 13 Feb 2023 – Sun 19 Feb 2023",
  enabled: true,
  recipients: [{ name: "Alice Archer", email: "alice@example.com", assignment_count: 2 }],
  disabled_volunteers: [],
  on_holiday: [],
  opted_out: [],
  already_emailed: [],
};

const renderMeta = (props: { template: App.Data.EmailTemplateData; releasePreview?: App.Data.ShiftAssignmentsReleasedPreviewData | null }) =>
  render(EmailTemplateMeta, {
    props,
    global: {
      directives: { tooltip: { mounted: (element: HTMLElement, binding: { value: string }) => {
        element.dataset["tooltip"] = binding.value;
      } } },
      stubs: { ReleaseRecipientsDialog: true },
    },
  });

const columnLabels = (container: Element) => Array.from(container.querySelectorAll("dt"), (term) => term.textContent?.trim());

describe("EmailTemplateMeta", () => {
  it("shows the next send in one card, without a heading: who, then when", () => {
    const { container } = renderMeta({ template: template(), releasePreview: preview });

    expect(screen.queryByRole("heading", { name: "Next send" })).toBeNull();
    expect(columnLabels(container)).toEqual(["Recipients", "Sent when"]);
  });

  it("shows a Disabled pill that says who can turn the email on, only when it is off", () => {
    renderMeta({ template: template({ trigger: { type: "system", enabled: false, summary: "Every Monday." } }), releasePreview: preview });

    const badge = screen.getByText("Disabled").closest("[data-status]") as HTMLElement;
    expect(badge.dataset["status"]).toBe("warning");
    expect(badge.dataset["tooltip"]).toBe("This email is turned off. Contact your IT team to enable it.");
  });

  it("shows no pill while the email is enabled", () => {
    renderMeta({ template: template(), releasePreview: preview });

    expect(screen.queryByText("Disabled")).toBeNull();
    expect(screen.queryByText("Enabled")).toBeNull();
  });

  it("describes when and to whom for an email with no next send to preview", () => {
    const { container } = renderMeta({
      template: template({
        key: "user-account-created",
        trigger: { type: "system", enabled: true, summary: "Sent when an administrator creates a new user account." },
        recipients: { summary: "The user whose account was created." },
      }),
      releasePreview: null,
    });

    expect(screen.queryByRole("heading", { name: "Next send" })).toBeNull();
    expect(columnLabels(container)).toEqual(["Recipients", "Sent when"]);
  });
});

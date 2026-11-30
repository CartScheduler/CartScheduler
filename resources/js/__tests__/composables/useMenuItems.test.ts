import { beforeEach, describe, expect, it, vi } from "vitest";
import { reactive } from "vue";
import useMenuItems from "@/Layouts/Components/Composables/useMenuItems";
import type { MenuItem } from "@/Layouts/Components/Composables/useNavEvents";

const page = vi.hoisted(() => ({ props: {} as Record<string, unknown> }));

vi.mock("@inertiajs/vue3", () => ({
  router: { post: vi.fn() },
  usePage: () => page,
}));

const adminSubmenu = (): MenuItem[] => {
  const { mainMenuItems } = useMenuItems();
  return mainMenuItems.value.find((item) => item.label === "Administration")?.submenu ?? [];
};

const assignmentIssuesItem = () => adminSubmenu().find((item) => item.label === "Assignment issues");

beforeEach(() => {
  vi.stubGlobal("route", (name: string) => `/${name}`);
  page.props = reactive({
    pagePermissions: { canAdmin: true },
    enableUserAvailability: true,
    assignmentIssueCount: 3,
  });
});

describe("useMenuItems: Assignment issues", () => {
  it("adds the Assignment issues page to the admin menu with the open count", () => {
    expect(assignmentIssuesItem()).toMatchObject({
      href: "/admin.assignment-issues",
      routeName: "admin.assignment-issues",
      badge: 3,
    });
  });

  it("shows a count of zero when the server sends none", () => {
    delete page.props["assignmentIssueCount"];

    expect(assignmentIssuesItem()?.badge).toBe(0);
  });

  it("leaves the item out while user availability is disabled", () => {
    page.props["enableUserAvailability"] = undefined;

    expect(assignmentIssuesItem()).toBeUndefined();
    expect(adminSubmenu().length).toBeGreaterThan(0);
  });
});

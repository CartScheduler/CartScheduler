import { render } from "@testing-library/vue";
import { describe, expect, it, vi } from "vitest";
import { computed, ref } from "vue";
import NavSubmenu from "@/Layouts/Components/NavSubmenu.vue";
import type { MenuItem } from "@/Layouts/Components/Composables/useNavEvents";

vi.mock("@inertiajs/vue3", () => ({
  Link: { props: ["href"], template: "<a :href='href'><slot /></a>" },
}));

vi.mock("@/Composables/useCurrentPageInfo", () => ({
  default: () => ({ routeName: ref("admin.users.index") }),
}));

const openSubmenus = ref<Record<string, boolean>>({ Administration: true });

vi.mock("@/Layouts/Components/Composables/useNavEvents", () => ({
  default: () => ({
    openSubmenus,
    submenuOpen: (label: unknown) => computed(() => openSubmenus.value[String(label)]),
    toggleSubmenu: vi.fn(),
    closeNav: vi.fn(),
    addEscapeHandler: vi.fn(),
    removeEscapeHandler: vi.fn(),
  }),
}));

const item: MenuItem & { submenu: MenuItem[] } = {
  label: "Administration",
  icon: "iconify mdi--cog",
  isDropdown: true,
  submenu: [
    { label: "Users", href: "/admin/users", routeName: "admin.users.index" },
    { label: "Locations", href: "/admin/locations", routeName: "admin.locations.index" },
  ],
};

const renderSubmenu = (menuItem = item, showAsInline = false) => render(NavSubmenu, {
  props: { item: menuItem, popUpPosition: "start", showAsInline },
  global: {
    stubs: {
      NavMenuTransition: { template: "<div><slot /></div>" },
    },
  },
});

describe("NavSubmenu", () => {
  it("lets the page show through the panel in both colour schemes", () => {
    const { container } = renderSubmenu();

    const panel = container.querySelector("ul") as HTMLElement;
    expect(panel.textContent).toContain("Locations");

    // Light mode was fully opaque while dark mode was translucent, so the two
    // schemes read as different components.
    expect(panel.classList.contains("sm:bg-white/70")).toBe(true);
    expect(panel.classList.contains("sm:bg-white")).toBe(false);
    expect(panel.classList.contains("sm:dark:bg-neutral-700/60")).toBe(true);

    // Transparency without the blur would just make the menu hard to read.
    expect(panel.classList.contains("sm:backdrop-blur-sm")).toBe(true);
  });

  it("shows a count beside an item that has open items", () => {
    const { container } = renderSubmenu({
      ...item,
      submenu: [
        { label: "Assignment Issues", href: "/admin/assignment-issues", routeName: "admin.assignment-issues", badge: 4 },
        ...item.submenu,
      ],
    });

    const link = container.querySelector("a[href='/admin/assignment-issues']") as HTMLElement;
    const badge = link.querySelector("[aria-label='4 open']");
    expect(badge?.textContent?.trim()).toBe("4");
  });

  it("shows no count when there is nothing open", () => {
    const { container } = renderSubmenu({
      ...item,
      submenu: [
        { label: "Assignment Issues", href: "/admin/assignment-issues", routeName: "admin.assignment-issues", badge: 0 },
      ],
    });

    const link = container.querySelector("a[href='/admin/assignment-issues']") as HTMLElement;
    expect(link.textContent?.trim()).toBe("Assignment Issues");
    expect(link.querySelector("[aria-label$='open']")).toBeNull();
  });

  it("shows a dot instead of the count in the phone menu, and still tells screen readers the number", () => {
    const { container, getByTestId } = renderSubmenu({
      ...item,
      submenu: [
        { label: "Assignment Issues", icon: "iconify", href: "/admin/assignment-issues", routeName: "admin.assignment-issues", badge: 4 },
      ],
    }, true);

    const link = container.querySelector("a[href='/admin/assignment-issues']") as HTMLElement;
    expect(getByTestId("badge-dot")).toBeTruthy();
    expect(link.querySelector("[data-status='warning']")).toBeNull();
    expect(link.querySelector(".sr-only")?.textContent).toBe("(4 open)");
  });

  it("shows no dot in the phone menu when there is nothing open", () => {
    const { container, queryByTestId } = renderSubmenu({
      ...item,
      submenu: [
        { label: "Assignment Issues", icon: "iconify", href: "/admin/assignment-issues", routeName: "admin.assignment-issues", badge: 0 },
      ],
    }, true);

    expect(queryByTestId("badge-dot")).toBeNull();
    expect(container.querySelector(".sr-only")).toBeNull();
  });
});

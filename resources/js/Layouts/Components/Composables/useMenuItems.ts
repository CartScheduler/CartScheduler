import { router, usePage } from "@inertiajs/vue3";
import { breakpointsTailwind, useBreakpoints } from "@vueuse/core";
import { computed } from "vue";
import type { MenuItem } from "@/Layouts/Components/Composables/useNavEvents";

export default () => {

  type Permissions = {
    canAdmin?: boolean;
    canEditSettings?: boolean;
  };

  const page = usePage();

  const breakpoints = useBreakpoints(breakpointsTailwind);
  const isNotMobile = breakpoints.greaterOrEqual("sm");

  const permissions = computed(() => page.props.pagePermissions as Permissions);
  const hasAdminMenu = computed(() => permissions.value?.canAdmin);

  const logout = () => {
    router.post(route("logout"));
  };

  const mainMenuItems = computed(() => {
    const items: MenuItem[] = [{
      label: "Dashboard",
      icon: "iconify mdi--calendar-month-outline",
      routeName: "dashboard",
      href: route("dashboard"),
    }];

    if (!permissions.value?.canAdmin) return items;

    const adminSubmenu: MenuItem[] = [
      {
        label: "Admin Dashboard",
        icon: "iconify mdi--view-dashboard-variant-outline",
        routeName: "admin.dashboard",
        href: route("admin.dashboard"),
      },
      ...(page.props.enableUserAvailability
        ? [{
          label: "Assignment issues",
          icon: "iconify mdi--account-alert-outline",
          routeName: "admin.assignment-issues",
          href: route("admin.assignment-issues"),
          badge: page.props.assignmentIssueCount ?? 0,
        }]
        : []),
      {
        label: "Users",
        icon: "iconify mdi--user-group-outline",
        routeName: "admin.users.index",
        href: route("admin.users.index"),
      },
      {
        label: "Locations",
        icon: "iconify mdi--map-marker-multiple-outline",
        routeName: "admin.locations.index",
        href: route("admin.locations.index"),
      },
      {
        label: "Reports",
        icon: "iconify mdi--graph-line",
        routeName: "admin.reports.index",
        href: route("admin.reports.index"),
      },
      {
        label: "Exports",
        icon: "iconify mdi--file-export-outline",
        routeName: "admin.exports",
        href: route("admin.exports"),
      },
    ];
    if (permissions.value?.canEditSettings) {
      adminSubmenu.push({
        label: "Emails",
        icon: "iconify mdi--email-outline",
        routeName: "admin.emails.index",
        href: route("admin.emails.index"),
      });
      adminSubmenu.push({
        label: "Notifications",
        icon: "iconify mdi--email-fast-outline",
        routeName: "admin.notifications.index",
        href: route("admin.notifications.index"),
      });
      adminSubmenu.push({
        label: "Queue",
        icon: "iconify mdi--tray-full",
        routeName: "admin.queue.index",
        href: route("admin.queue.index"),
      });
      adminSubmenu.push({
        label: "Settings",
        icon: "iconify mdi--settings-outline",
        routeName: "admin.settings",
        href: route("admin.settings"),
      });
    }
    items.push({
      label: "Administration",
      icon: "iconify mdi--administrator",
      isDropdown: true,
      submenu: adminSubmenu,
    });
    return items;
  });

  const userNavMenuItems = computed(() => {
    if (!page.props.auth || !page.props.auth.user) return [];
    const items: MenuItem[] = [
      { label: "Profile", icon: "iconify mdi--user", routeName: "profile.show", href: route("profile.show") },
    ];

    // Everything on the preferences page changes how the dashboard behaves on a
    // phone, so there is nothing to go there for on a wider screen.
    if (!isNotMobile.value) {
      items.push({
        label: "Preferences",
        icon: "iconify mdi--settings-outline",
        routeName: "user.preferences",
        href: route("user.preferences"),
      });
    }
    if (page.props.enableUserAvailability) {
      items.push({
        label: "Availability",
        icon: "iconify mdi--calendar-multiselect-outline",
        routeName: "user.availability",
        href: route("user.availability"),
      });
    }
    items.push({ label: "Log Out", icon: "iconify mdi--logout-variant", command: () => logout() });
    return items;
  });

  return {
    hasAdminMenu,
    mainMenuItems,
    userNavMenuItems,
  };
};

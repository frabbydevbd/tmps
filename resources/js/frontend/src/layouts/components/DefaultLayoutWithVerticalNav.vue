<script setup>
import navItems from "@/navigation/vertical";

// Components
import AppBreadcrumb from "@/layouts/components/AppBreadcrumb.vue";
import NavBarNotifications from "@/layouts/components/NavBarNotifications.vue";
import NavSearchBar from "@/layouts/components/NavSearchBar.vue";
import UserProfile from "@/layouts/components/UserProfile.vue";
import TimerPill from "@/views/pages/time-tracking/TimerPill.vue";

// @layouts plugin
import { usePermissionStore } from "@/store/Permission";
import { VerticalNavLayout } from "@layouts";
import TheCustomizer from "@/@core/components/TheCustomizer.vue";

const permissions = usePermissionStore();

// permissions.getPermissions();
const permissionNavItems = computed(() => {
  const navItemsData = [];
  const permission = permissions.getPermission;

  const checkPermission = (item, type = "access") => {
    if (!item.permission) return true;

    if (
      typeof item.permission === "object" &&
      !Array.isArray(item.permission)
    ) {
      return Object.entries(item.permission).some(([key, value]) => {
        return permission[key]?.[value || type];
      });
    }

    if (Array.isArray(item.permission)) {
      return item.permission.some((perm) => {
        return permission[perm]?.[type];
      });
    }

    if (item.permission_name === "create") {
      return permission[item.permission]?.create;
    }
    return permission[item.permission]?.[type];
  };

  const processChildren = (childrenItems) => {
    const children = [];
    childrenItems.forEach((child) => {
      if (child.children && child.children.length > 0) {
        const nestedChild = {
          title: child.title,
          icon: child.icon,
          children: processChildren(child.children),
        };
        if (nestedChild.children.length > 0) children.push(nestedChild);
      } else if (checkPermission(child)) {
        children.push(child);
      }
    });
    return children;
  };

  navItems.forEach((item) => {
    if (item.children && item.children.length > 0) {
      const navItemWithChildren = {
        title: item.title,
        icon: item.icon,
        children: processChildren(item.children),
      };
      if (navItemWithChildren.children.length > 0) {
        navItemsData.push(navItemWithChildren);
      }
    } else if (checkPermission(item)) {
      navItemsData.push(item);
    }
  });

  return navItemsData;
});

// Quick "New" menu in the top bar; each target page opens its create form.
const newItems = computed(() => {
  const permission = permissions.getPermission;

  return [
    permission.task?.create && { title: "Task", icon: "tabler-checkbox", to: { name: "task-task", query: { new: "1" } } },
    permission.project?.create && { title: "Project", icon: "tabler-briefcase", to: { name: "project-project", query: { new: "1" } } },
    permission.meeting?.create && { title: "Meeting", icon: "tabler-calendar-plus", to: { name: "meeting-meeting", query: { new: "1" } } },
  ].filter(Boolean);
});
</script>

<template>
  <VerticalNavLayout :nav-items="permissionNavItems" class="app-shell">
    <!-- 👉 Top bar -->
    <template #navbar="{ toggleVerticalOverlayNavActive }">
      <div class="app-topbar">
        <IconBtn
          id="vertical-nav-toggle-btn"
          class="d-lg-none"
          size="small"
          @click="toggleVerticalOverlayNavActive(true)"
        >
          <VIcon size="22" icon="tabler-menu-2" />
        </IconBtn>

        <AppBreadcrumb />

        <VSpacer />

        <NavSearchBar class="d-none d-md-flex" />

        <TimerPill />

        <VMenu v-if="newItems.length" location="bottom end">
          <template #activator="{ props: menuProps }">
            <VBtn v-bind="menuProps" size="small" prepend-icon="tabler-plus" class="app-topbar__new">
              New
            </VBtn>
          </template>
          <VList min-width="200">
            <VListItem
              v-for="item in newItems"
              :key="item.title"
              :prepend-icon="item.icon"
              :title="item.title"
              :to="item.to"
            />
          </VList>
        </VMenu>

        <NavBarNotifications />

        <UserProfile />
      </div>
    </template>

    <!-- 👉 Pages -->
    <slot />

    <!-- 👉 Customizer -->
    <TheCustomizer />
  </VerticalNavLayout>
</template>

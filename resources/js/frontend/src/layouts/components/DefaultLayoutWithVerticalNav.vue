<script setup>
import navItems from "@/navigation/vertical";
import logoDark from "@images/logodark.png";

// Components
import AppBreadcrumb from "@/layouts/components/AppBreadcrumb.vue";
import NavSearchBar from "@/layouts/components/NavSearchBar.vue";
import SidebarUser from "@/layouts/components/SidebarUser.vue";

// @layouts plugin
import { usePermissionStore } from "@/store/Permission";
import { VerticalNavLayout } from "@layouts";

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
  ].filter(Boolean);
});
</script>

<template>
  <VerticalNavLayout :nav-items="permissionNavItems" class="app-shell">
    <!-- 👉 Brand -->
    <template #vertical-nav-header>
      <RouterLink to="/" class="app-brand">
        <img :src="logoDark" alt="Creative Business Group" class="app-brand__logo">
        <span class="app-brand__caption">Work Management</span>
      </RouterLink>
    </template>

    <!-- 👉 Signed-in user -->
    <template #after-vertical-nav-items>
      <SidebarUser />
    </template>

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
      </div>
    </template>

    <!-- 👉 Pages -->
    <slot />
  </VerticalNavLayout>
</template>

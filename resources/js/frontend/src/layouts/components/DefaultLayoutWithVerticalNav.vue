<script setup>
import navItems from "@/navigation/vertical";
import { themeConfig } from "@themeConfig";

// Components
import Footer from "@/layouts/components/Footer.vue";
import NavSearchBar from "@/layouts/components/NavSearchBar.vue";
import NavbarShortcuts from "@/layouts/components/NavbarShortcuts.vue";
import NavbarThemeSwitcher from "@/layouts/components/NavbarThemeSwitcher.vue";
import UserProfile from "@/layouts/components/UserProfile.vue";
import NavBarI18n from "@core/components/I18n.vue";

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
</script>

<template>
  <VerticalNavLayout :nav-items="permissionNavItems">
    <!-- 👉 navbar -->
    <template #navbar="{ toggleVerticalOverlayNavActive }">
      <div class="d-flex h-100 align-center">
        <IconBtn
          id="vertical-nav-toggle-btn"
          class="ms-n3 d-lg-none"
          @click="toggleVerticalOverlayNavActive(true)"
        >
          <VIcon size="26" icon="tabler-menu-2" />
        </IconBtn>

        <NavSearchBar class="ms-lg-n3" />

        <VSpacer />

        <NavBarI18n
          v-if="
            themeConfig.app.i18n.enable &&
            themeConfig.app.i18n.langConfig?.length
          "
          :languages="themeConfig.app.i18n.langConfig"
        />
        <NavbarThemeSwitcher />
        <NavbarShortcuts class="me-2" />
        <UserProfile />
      </div>
    </template>

    <!-- 👉 Pages -->
    <slot />

    <!-- 👉 Footer -->
    <template #footer>
      <Footer />
    </template>

    <!-- 👉 Customizer -->
    <TheCustomizer />
  </VerticalNavLayout>
</template>

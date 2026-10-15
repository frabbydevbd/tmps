<script setup>
import navItems from "@/navigation/horizontal";
import { themeConfig } from "@themeConfig";
import { useTheme } from "vuetify";

// Components
import Footer from "@/layouts/components/Footer.vue";
import NavbarThemeSwitcher from "@/layouts/components/NavbarThemeSwitcher.vue";
import NavSearchBar from "@/layouts/components/NavSearchBar.vue";
import UserProfile from "@/layouts/components/UserProfile.vue";
import NavBarI18n from "@core/components/I18n.vue";
import { HorizontalNavLayout } from "@layouts";
import { VNodeRenderer } from "@layouts/components/VNodeRenderer";
import { usePermissionStore } from "@/store/Permission";
import TheCustomizer from "@/@core/components/TheCustomizer.vue";

const permissions = usePermissionStore();
const vuetifyTheme = useTheme();
const theme = computed(() => vuetifyTheme.global.name.value);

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
  <HorizontalNavLayout :nav-items="permissionNavItems">
    <!-- 👉 navbar -->
    <template #navbar>
      <RouterLink to="/" class="app-logo d-flex align-center gap-x-3">
        <VNodeRenderer
          :nodes="
            theme == 'dark' ? themeConfig.app.logoDark : themeConfig.app.logo
          "
        />

        <h1
          class="app-title font-weight-bold leading-normal text-xl text-capitalize"
        >
          {{ themeConfig.app.title }}
        </h1>
      </RouterLink>
      <VSpacer />
      <NavSearchBar trigger-btn-class="ms-lg-n3" />
      <NavBarI18n
        v-if="
          themeConfig.app.i18n.enable && themeConfig.app.i18n.langConfig?.length
        "
        :languages="themeConfig.app.i18n.langConfig"
      />

      <NavbarThemeSwitcher class="me-2" />
      <UserProfile />
    </template>

    <!-- 👉 Pages -->
    <slot />

    <!-- 👉 Footer -->
    <template #footer>
      <Footer />
    </template>

    <!-- 👉 Customizer -->
    <TheCustomizer />
  </HorizontalNavLayout>
</template>

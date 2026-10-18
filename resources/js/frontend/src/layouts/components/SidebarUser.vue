<script setup>
import { useAuthStore } from "@/store/Auth";
import { useProfileStore } from "@/store/features/profile/Profile";
import ChangePasswordForm from "@/views/pages/employee/profile/ChangePasswordForm.vue";

// Signed-in user at the foot of the sidebar, with the account menu.
const route = useRoute();
const router = useRouter();
const authStore = useAuthStore();
const profileStore = useProfileStore();
const user = computed(() => authStore.getUser);

const initials = computed(() =>
  (user.value?.name ?? "?")
    .split(" ")
    .filter(Boolean)
    .slice(0, 2)
    .map((part) => part[0].toUpperCase())
    .join(""),
);

const logout = () => authStore.logout(router, route);
</script>

<template>
  <ChangePasswordForm />
  <VMenu location="top start" offset="8" width="240">
    <template #activator="{ props: menuProps }">
      <button v-bind="menuProps" type="button" class="sidebar-user">
        <span class="sidebar-user__avatar">{{ initials }}</span>
        <span class="sidebar-user__text">
          <span class="sidebar-user__name">{{ user?.name }}</span>
          <span class="sidebar-user__role">{{ [user?.designation, user?.role].filter(Boolean).join(" · ") }}</span>
        </span>
        <VIcon icon="tabler-selector" size="16" class="sidebar-user__chevron" />
      </button>
    </template>
    <VList>
      <VListItem to="/profile" prepend-icon="tabler-user" title="Profile" />
      <VListItem prepend-icon="tabler-lock" title="Change password" @click="profileStore.isDialogVisible = true" />
      <VDivider class="my-1" />
      <VListItem prepend-icon="tabler-logout" title="Log out" @click="logout" />
    </VList>
  </VMenu>
</template>

<style scoped>
.sidebar-user {
  display: flex;
  align-items: center;
  border-block-start: 1px solid #26272d;
  gap: 10px;
  inline-size: 100%;
  padding-block: 12px;
  padding-inline: 14px;
  text-align: start;
}

.sidebar-user:hover {
  background: #1f2026;
}

.sidebar-user__avatar {
  display: flex;
  flex: 0 0 auto;
  align-items: center;
  justify-content: center;
  border-radius: 50%;
  background: #3a3b44;
  block-size: 28px;
  color: #fff;
  font-size: 11px;
  font-weight: 600;
  inline-size: 28px;
}

.sidebar-user__text {
  display: flex;
  flex: 1;
  flex-direction: column;
  line-height: 1.25;
  min-inline-size: 0;
}

.sidebar-user__name {
  color: #e7e7ea;
  font-size: 12.5px;
  font-weight: 500;
}

.sidebar-user__role {
  overflow: hidden;
  color: #71737d;
  font-size: 11px;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.sidebar-user__chevron {
  color: #71737d;
}
</style>

<script setup>
import { usePermissionStore } from "@/store/Permission";
import RoleList from "@/views/pages/setting/role/RoleList.vue";
const permission = usePermissionStore();
const rolePermission = computed(() => permission.getPermission.role);

definePage({
  meta: {
    requiresAuth: true,
    title: "HRM - Role Management",
  },
});
</script>

<template>
  <div v-if="rolePermission?.access">
    <RoleList />
  </div>
</template>

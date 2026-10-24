<script setup>
import { usePermissionStore } from "@/store/Permission.js";
import Reports from "@/views/pages/report/Reports.vue";

const permission = usePermissionStore();
const reportPermission = computed(() => permission.getPermission.report);

definePage({
  meta: {
    requiresAuth: true,
    title: "Reports",
  },
});
</script>

<template>
  <Reports v-if="reportPermission?.access" />
</template>

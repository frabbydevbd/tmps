<script setup>
import { usePermissionStore } from "@/store/Permission.js";
import IntegrationSettings from "@/views/pages/setting/integration/IntegrationSettings.vue";

const permission = usePermissionStore();
const integrationPermission = computed(() => permission.getPermission.integration);

definePage({
  meta: {
    requiresAuth: true,
    title: "HRM - Integrations",
  },
});
</script>

<template>
  <IntegrationSettings v-if="integrationPermission?.access" />
</template>

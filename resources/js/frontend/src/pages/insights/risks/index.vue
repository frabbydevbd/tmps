<script setup>
import { usePermissionStore } from "@/store/Permission.js";
import RiskCenter from "@/views/pages/insights/RiskCenter.vue";

const permission = usePermissionStore();
const taskPermission = computed(() => permission.getPermission.task);

definePage({
  meta: {
    requiresAuth: true,
    title: "Risks",
  },
});
</script>

<template>
  <RiskCenter v-if="taskPermission?.access" />
</template>

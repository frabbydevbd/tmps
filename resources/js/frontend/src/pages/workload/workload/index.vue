<script setup>
import { usePermissionStore } from "@/store/Permission.js";
import WorkloadList from "@/views/pages/workload/workload/WorkloadList.vue";

const permission = usePermissionStore();
const workloadPermission = computed(() => permission.getPermission.workload);

definePage({
  meta: {
    requiresAuth: true,
    title: "Team Workload",
  },
});
</script>

<template>
  <WorkloadList v-if="workloadPermission?.access" />
</template>

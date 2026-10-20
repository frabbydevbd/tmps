<script setup>
import { usePermissionStore } from "@/store/Permission.js";
import ProjectPortfolio from "@/views/pages/project/portfolio/ProjectPortfolio.vue";

const permission = usePermissionStore();
const projectPermission = computed(() => permission.getPermission.project);

definePage({
  meta: {
    requiresAuth: true,
    title: "Portfolio",
  },
});
</script>

<template>
  <ProjectPortfolio v-if="projectPermission?.access" />
</template>

<script setup>
import { usePermissionStore } from "@/store/Permission.js";
import ProjectList from "@/views/pages/project/project/ProjectList.vue";

const permission = usePermissionStore();
const projectPermission = computed(() => permission.getPermission.project);

definePage({
  meta: {
    requiresAuth: true,
    title: "Projects",
  },
});
</script>

<template>
  <ProjectList v-if="projectPermission?.access" />
</template>

<script setup>
import { usePermissionStore } from "@/store/Permission.js";
import ProjectDetail from "@/views/pages/project/project/ProjectDetail.vue";

const route = useRoute("project-project-id");
const permission = usePermissionStore();
const projectPermission = computed(() => permission.getPermission.project);

definePage({
  meta: {
    requiresAuth: true,
    title: "Project Details",
  },
});
</script>

<template>
  <ProjectDetail v-if="projectPermission?.access" :project-id="route.params.id" />
</template>

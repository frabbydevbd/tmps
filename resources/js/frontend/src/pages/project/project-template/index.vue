<script setup>
import { usePermissionStore } from "@/store/Permission.js";
import ProjectTemplateList from "@/views/pages/project/project-template/ProjectTemplateList.vue";

const permission = usePermissionStore();
const templatePermission = computed(() => permission.getPermission.projectTemplate);

definePage({
  meta: {
    requiresAuth: true,
    title: "Project Templates",
  },
});
</script>

<template>
  <ProjectTemplateList v-if="templatePermission?.access" />
</template>

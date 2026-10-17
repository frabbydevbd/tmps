<script setup>
import { usePermissionStore } from "@/store/Permission.js";
import TaskTemplateList from "@/views/pages/task/task-template/TaskTemplateList.vue";

const permission = usePermissionStore();
const templatePermission = computed(() => permission.getPermission.taskTemplate);

definePage({
  meta: {
    requiresAuth: true,
    title: "Task Templates",
  },
});
</script>

<template>
  <TaskTemplateList v-if="templatePermission?.access" />
</template>

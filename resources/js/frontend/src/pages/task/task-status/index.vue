<script setup>
import { usePermissionStore } from "@/store/Permission.js";
import TaskStatusList from "@/views/pages/task/task-status/TaskStatusList.vue";

const permission = usePermissionStore();
const taskStatusPermission = computed(
  () => permission.getPermission.taskStatus,
);

definePage({
  meta: {
    requiresAuth: true,
    title: "Task Status Management",
  },
});
</script>

<template>
  <TaskStatusList v-if="taskStatusPermission?.access" />
</template>

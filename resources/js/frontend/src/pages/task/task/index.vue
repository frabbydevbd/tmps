<script setup>
import { usePermissionStore } from "@/store/Permission.js";
import TaskList from "@/views/pages/task/task/TaskList.vue";

const permission = usePermissionStore();
const taskPermission = computed(() => permission.getPermission.task);

definePage({
  meta: {
    requiresAuth: true,
    title: "Tasks",
  },
});
</script>

<template>
  <TaskList v-if="taskPermission?.access" />
</template>

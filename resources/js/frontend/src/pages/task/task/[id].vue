<script setup>
import { usePermissionStore } from "@/store/Permission.js";
import TaskDetail from "@/views/pages/task/task/TaskDetail.vue";

const route = useRoute("task-task-id");
const permission = usePermissionStore();
const taskPermission = computed(() => permission.getPermission.task);

definePage({
  meta: {
    requiresAuth: true,
    title: "Task Details",
  },
});
</script>

<template>
  <TaskDetail v-if="taskPermission?.access" :task-id="route.params.id" />
</template>

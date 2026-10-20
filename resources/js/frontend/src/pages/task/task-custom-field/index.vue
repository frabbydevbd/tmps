<script setup>
import { usePermissionStore } from "@/store/Permission.js";
import TaskCustomFieldList from "@/views/pages/task/task-custom-field/TaskCustomFieldList.vue";

const permission = usePermissionStore();
const fieldPermission = computed(() => permission.getPermission.taskCustomField);

definePage({
  meta: {
    requiresAuth: true,
    title: "Task Custom Fields",
  },
});
</script>

<template>
  <TaskCustomFieldList v-if="fieldPermission?.access" />
</template>

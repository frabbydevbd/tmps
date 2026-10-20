<script setup>
import { usePermissionStore } from "@/store/Permission.js";
import MyWork from "@/views/pages/my-work/MyWork.vue";

const permission = usePermissionStore();
const taskPermission = computed(() => permission.getPermission.task);

definePage({
  meta: {
    requiresAuth: true,
    title: "My Work",
  },
});
</script>

<template>
  <MyWork v-if="taskPermission?.access" />
</template>

<script setup>
import { usePermissionStore } from "@/store/Permission.js";
import TimeLocks from "@/views/pages/time-tracking/TimeLocks.vue";

const permission = usePermissionStore();
const lockPermission = computed(() => permission.getPermission.timeLock);

definePage({
  meta: {
    requiresAuth: true,
    title: "Time Locks",
  },
});
</script>

<template>
  <TimeLocks v-if="lockPermission?.access" />
</template>

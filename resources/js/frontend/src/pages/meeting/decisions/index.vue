<script setup>
import { usePermissionStore } from "@/store/Permission.js";
import DecisionLog from "@/views/pages/meeting/meeting/DecisionLog.vue";

const permission = usePermissionStore();
const meetingPermission = computed(() => permission.getPermission.meeting);

definePage({
  meta: {
    requiresAuth: true,
    title: "Decision Log",
  },
});
</script>

<template>
  <DecisionLog v-if="meetingPermission?.access" />
</template>

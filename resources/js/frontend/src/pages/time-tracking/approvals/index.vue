<script setup>
import { usePermissionStore } from "@/store/Permission.js";
import TimesheetApprovals from "@/views/pages/time-tracking/TimesheetApprovals.vue";

const permission = usePermissionStore();
const timesheetPermission = computed(() => permission.getPermission.timesheet);

definePage({
  meta: {
    requiresAuth: true,
    title: "Timesheet Approvals",
  },
});
</script>

<template>
  <TimesheetApprovals v-if="timesheetPermission?.access" />
</template>

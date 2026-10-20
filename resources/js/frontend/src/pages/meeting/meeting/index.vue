<script setup>
import { usePermissionStore } from "@/store/Permission.js";
import MeetingList from "@/views/pages/meeting/meeting/MeetingList.vue";

const permission = usePermissionStore();
const meetingPermission = computed(() => permission.getPermission.meeting);

definePage({
  meta: {
    requiresAuth: true,
    title: "Meetings",
  },
});
</script>

<template>
  <MeetingList v-if="meetingPermission?.access" />
</template>

<script setup>
import { usePermissionStore } from "@/store/Permission.js";
import MeetingDetail from "@/views/pages/meeting/meeting/MeetingDetail.vue";

const route = useRoute("meeting-meeting-id");
const permission = usePermissionStore();
const meetingPermission = computed(() => permission.getPermission.meeting);

definePage({
  meta: {
    requiresAuth: true,
    title: "Meeting Details",
  },
});
</script>

<template>
  <MeetingDetail v-if="meetingPermission?.access" :meeting-id="route.params.id" />
</template>

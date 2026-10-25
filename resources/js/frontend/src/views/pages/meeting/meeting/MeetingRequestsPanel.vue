<script setup>
import { useMeetingStore } from "@/store/features/meeting/Meeting.js";
import MeetingRequestProgress from "@/views/pages/meeting/meeting/MeetingRequestProgress.vue";
import { dayLabel, localDate, localTime } from "@/views/pages/meeting/meeting/meetingDisplay.js";

/**
 * Open meeting requests at the top of Meetings: those waiting for the user's
 * answer, with quick replies, and the user's own requests with how people
 * answered and a way to confirm.
 */
const meetingStore = useMeetingStore();
const requests = computed(() => meetingStore.requests);
const busyId = ref(null);

onMounted(() => meetingStore.fetchRequests().catch(() => {}));

const when = (meeting) => `${dayLabel(localDate(meeting.starts_at))} · ${localTime(meeting.starts_at)}–${localTime(meeting.ends_at)}`;
const run = async (meeting, action) => {
  busyId.value = meeting.id;
  try {
    if (action === "decline") await meetingStore.declineRequest(meeting);
    else await meetingStore.respond({ ...meeting, status: "requested" }, action, { askScope: false });
    await meetingStore.get().catch(() => {});
  } catch {
    // The store shows what went wrong.
  } finally {
    busyId.value = null;
  }
};
</script>

<template>
  <div v-if="requests.waiting_for_me.length || requests.my_requests.length" class="requests mb-3">
    <VCard v-if="requests.waiting_for_me.length" class="requests__card">
      <VCardItem class="py-3">
        <template #prepend>
          <VAvatar color="primary" variant="tonal" rounded size="32"><VIcon icon="tabler-mail-question" size="18" /></VAvatar>
        </template>
        <VCardTitle class="text-body-1 font-weight-semibold">Asked to you</VCardTitle>
        <VCardSubtitle>Not on your calendar until confirmed</VCardSubtitle>
      </VCardItem>
      <VDivider />
      <div v-for="meeting in requests.waiting_for_me" :key="meeting.id" class="request-row">
        <RouterLink :to="{ name: 'meeting-meeting-id', params: { id: meeting.id } }" class="min-w-0 flex-grow-1 text-decoration-none">
          <div class="text-body-2 font-weight-medium text-high-emphasis text-truncate">{{ meeting.title }}</div>
          <div class="text-caption text-medium-emphasis">
            {{ when(meeting) }} · {{ meeting.organizer?.name }}<template v-if="meeting.is_series"> · recurring</template>
          </div>
          <div class="text-caption" :class="meeting.my_rsvp === 'invited' ? 'text-primary' : 'text-medium-emphasis'">
            <template v-if="meeting.my_rsvp === 'invited'">{{ meeting.request.mode === "auto" ? "Accepting confirms it." : `${meeting.organizer?.name ?? "The organizer"} confirms once people answer.` }}</template>
            <template v-else>You said {{ meeting.my_rsvp === "tentative" ? "maybe" : meeting.my_rsvp }} · waiting for {{ meeting.organizer?.name ?? "the organizer" }}</template>
          </div>
        </RouterLink>
        <div class="d-flex gap-1 flex-shrink-0">
          <VBtn size="small" variant="flat" color="success" :loading="busyId === meeting.id" :disabled="meeting.my_rsvp === 'accepted'" @click="run(meeting, 'accepted')">Accept</VBtn>
          <VBtn size="small" variant="tonal" :disabled="busyId === meeting.id || meeting.my_rsvp === 'tentative'" @click="run(meeting, 'tentative')">Maybe</VBtn>
          <VBtn size="small" variant="text" color="error" :disabled="busyId === meeting.id" @click="run(meeting, 'decline')">Decline</VBtn>
        </div>
      </div>
    </VCard>

    <VCard v-if="requests.my_requests.length" class="requests__card">
      <VCardItem class="py-3">
        <template #prepend>
          <VAvatar color="warning" variant="tonal" rounded size="32"><VIcon icon="tabler-send" size="18" /></VAvatar>
        </template>
        <VCardTitle class="text-body-1 font-weight-semibold">Your requests</VCardTitle>
        <VCardSubtitle>Calendars and call links are set up when you confirm</VCardSubtitle>
      </VCardItem>
      <VDivider />
      <RouterLink v-for="meeting in requests.my_requests" :key="meeting.id" :to="{ name: 'meeting-meeting-id', params: { id: meeting.id } }" class="request-row text-decoration-none">
        <div class="min-w-0 flex-grow-1">
          <div class="d-flex align-center gap-2">
            <span class="text-body-2 font-weight-medium text-high-emphasis text-truncate">{{ meeting.title }}</span>
            <VChip v-if="meeting.request.mode === 'organizer' && meeting.request.all_answered" size="x-small" color="success" variant="tonal">Everyone answered</VChip>
          </div>
          <div class="text-caption text-medium-emphasis mb-1">{{ when(meeting) }}<template v-if="meeting.is_series"> · recurring</template></div>
          <MeetingRequestProgress :request="meeting.request" />
        </div>
        <span class="text-caption text-primary flex-shrink-0">{{ meeting.request.mode === "auto" ? "Confirms on accept" : "Review" }} <VIcon icon="tabler-chevron-right" size="14" /></span>
      </RouterLink>
    </VCard>
  </div>
</template>

<style scoped>
.requests {
  display: grid;
  gap: 12px;
  grid-template-columns: repeat(auto-fit, minmax(380px, 1fr));
}

.request-row {
  display: flex;
  align-items: center;
  border-block-end: 1px solid var(--wm-line);
  color: inherit;
  gap: 12px;
  padding-block: 10px;
  padding-inline: 20px;
}

.request-row:last-child {
  border-block-end: none;
}

a.request-row:hover {
  background: rgba(var(--v-theme-on-surface), 0.03);
}

@media (max-width: 600px) {
  .requests {
    grid-template-columns: 1fr;
  }

  .request-row {
    flex-wrap: wrap;
  }
}
</style>

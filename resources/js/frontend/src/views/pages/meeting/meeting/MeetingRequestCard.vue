<script setup>
import { useMeetingStore } from "@/store/features/meeting/Meeting.js";
import MeetingRequestProgress from "@/views/pages/meeting/meeting/MeetingRequestProgress.vue";

/**
 * A meeting that is still a request. Invited people answer here; the people
 * running it see who answered what and confirm or withdraw it. Nothing is on
 * calendars and no call link exists until it is confirmed.
 */
const props = defineProps({
  meeting: { type: Object, required: true },
});
const meetingStore = useMeetingStore();

const request = computed(() => props.meeting.request ?? {});
const organizerName = computed(() => props.meeting.organizer?.name ?? "The organizer");
const isOrganizerSide = computed(() => !!props.meeting.abilities?.manage);
const isInvitee = computed(() => !isOrganizerSide.value && !!props.meeting.my_rsvp);
const isAuto = computed(() => request.value.mode === "auto");
const otherName = computed(() => [...(request.value.accepted_names ?? []), ...(request.value.tentative_names ?? []), ...(request.value.declined ?? []).map((row) => row.name), ...(request.value.waiting_names ?? [])][0] ?? "the other person");
const callName = computed(() => ({ zoom: "Zoom", google_meet: "Google Meet" })[props.meeting.conference_provider] ?? null);

const title = computed(() => {
  if (isInvitee.value) {
    if (props.meeting.my_rsvp === "invited") return `${organizerName.value} asked you to this meeting`;

    return `You said ${props.meeting.my_rsvp === "tentative" ? "maybe" : props.meeting.my_rsvp === "accepted" ? "yes" : "no"} · waiting for ${organizerName.value} to confirm`;
  }
  if (isAuto.value) return `Waiting for ${otherName.value} to accept`;

  return request.value.all_answered ? "Everyone answered · ready to decide" : "Waiting for answers";
});
const explanation = computed(() => {
  const setUp = `It goes on calendars${callName.value ? ` and the ${callName.value} link is made` : ""}`;
  if (isInvitee.value) {
    return isAuto.value ? `${setUp} as soon as you accept. Declining closes the request.` : `${organizerName.value} confirms once people answer. ${setUp} then.`;
  }

  return isAuto.value
    ? `${setUp} automatically when ${otherName.value} accepts. If they decline, the request closes.`
    : `Nothing is on anyone's calendar yet. ${setUp} when you confirm.`;
});

const busy = ref(null);
const answer = async (value) => {
  busy.value = value;
  try {
    if (value === "declined") await meetingStore.declineRequest(props.meeting);
    else await meetingStore.respond(props.meeting, value, { askScope: false });
  } catch {
    // The store shows what went wrong.
  } finally {
    busy.value = null;
  }
};

const dialog = reactive({ open: false, dropDeclined: true, note: "", busy: false });
const openConfirm = () => Object.assign(dialog, { open: true, dropDeclined: (request.value.counts?.declined ?? 0) > 0, note: "" });
const confirm = async () => {
  dialog.busy = true;
  try {
    await meetingStore.confirmRequest(props.meeting, { drop_declined: dialog.dropDeclined, note: dialog.note.trim() || null });
    dialog.open = false;
  } catch {
    // The store shows what went wrong.
  } finally {
    dialog.busy = false;
  }
};
</script>

<template>
  <VCard class="request-card" :class="{ 'is-ready': isOrganizerSide && request.all_answered }">
    <VCardText>
      <div class="d-flex align-start gap-3">
        <VAvatar :color="isOrganizerSide && request.all_answered ? 'success' : 'primary'" variant="tonal" rounded size="40">
          <VIcon :icon="isInvitee ? 'tabler-mail-question' : request.all_answered ? 'tabler-checklist' : 'tabler-hourglass'" size="22" />
        </VAvatar>
        <div class="min-w-0 flex-grow-1">
          <div class="text-caption text-primary font-weight-medium">Meeting request{{ meeting.series_id ? " · recurring, answered once for all" : "" }}</div>
          <div class="text-h6">{{ title }}</div>
          <p class="text-body-2 text-medium-emphasis mb-0">{{ explanation }}</p>
        </div>
      </div>

      <div v-if="request.counts" class="mt-4">
        <MeetingRequestProgress :request="request" />
        <div v-if="isOrganizerSide && !isAuto" class="answers">
          <div v-if="request.accepted_names?.length"><VIcon icon="tabler-circle-check" size="15" color="success" /> {{ request.accepted_names.join(", ") }}</div>
          <div v-if="request.tentative_names?.length"><VIcon icon="tabler-help-circle" size="15" color="warning" /> {{ request.tentative_names.join(", ") }}</div>
          <div v-for="row in request.declined ?? []" :key="row.name"><VIcon icon="tabler-circle-x" size="15" color="error" /> {{ row.name }}<span v-if="row.note" class="text-medium-emphasis"> — “{{ row.note }}”</span></div>
          <div v-if="request.waiting_names?.length" class="text-medium-emphasis"><VIcon icon="tabler-clock" size="15" /> Not answered: {{ request.waiting_names.join(", ") }}</div>
        </div>
      </div>

      <div v-if="isInvitee" class="d-flex flex-wrap gap-2 mt-4">
        <VBtn variant="flat" color="success" prepend-icon="tabler-check" :loading="busy === 'accepted'" :disabled="meeting.my_rsvp === 'accepted'" @click="answer('accepted')">Accept</VBtn>
        <VBtn variant="tonal" prepend-icon="tabler-help" :loading="busy === 'tentative'" :disabled="meeting.my_rsvp === 'tentative'" @click="answer('tentative')">Maybe</VBtn>
        <VBtn variant="text" color="error" prepend-icon="tabler-x" :loading="busy === 'declined'" @click="answer('declined')">Decline…</VBtn>
      </div>

      <div v-else-if="isOrganizerSide" class="d-flex flex-wrap align-center gap-2 mt-4">
        <VBtn v-if="meeting.abilities?.confirm" variant="flat" :color="request.all_answered || isAuto ? 'success' : 'primary'" prepend-icon="tabler-calendar-check" @click="openConfirm">
          {{ isAuto ? "Confirm without waiting" : "Confirm meeting" }}
        </VBtn>
        <VBtn variant="outlined" prepend-icon="tabler-calendar-time" @click="meetingStore.openForm(meeting)">Change time</VBtn>
        <VSpacer />
        <VBtn variant="text" color="error" prepend-icon="tabler-calendar-x" @click="meetingStore.cancel(meeting)">Withdraw request</VBtn>
      </div>
    </VCardText>

    <VDialog v-model="dialog.open" max-width="480">
      <VCard title="Confirm meeting">
        <VCardText class="d-flex flex-column gap-3">
          <p class="text-body-2 mb-0">
            {{ request.counts?.accepted ?? 0 }} of {{ request.total }} accepted.
            It goes on everyone's calendar<template v-if="callName"> and the {{ callName }} link is made</template>; everyone is told.
          </p>
          <VCheckbox
            v-if="request.counts?.declined"
            v-model="dialog.dropDeclined"
            hide-details
            density="compact"
            :label="`Leave out the ${request.counts.declined} ${request.counts.declined === 1 ? 'person' : 'people'} who declined`"
          />
          <AppTextarea v-model="dialog.note" label="Note for everyone (optional)" rows="2" auto-grow counter="1000" />
        </VCardText>
        <VCardActions class="px-6 pb-5">
          <VSpacer />
          <VBtn variant="text" @click="dialog.open = false">Cancel</VBtn>
          <VBtn variant="flat" color="success" prepend-icon="tabler-calendar-check" :loading="dialog.busy" @click="confirm">Confirm</VBtn>
        </VCardActions>
      </VCard>
    </VDialog>
  </VCard>
</template>

<style scoped>
.request-card {
  border: 1px dashed rgba(var(--v-theme-primary), 0.5);
  background: rgba(var(--v-theme-primary), 0.03);
}

.request-card.is-ready {
  border-color: rgba(var(--v-theme-success), 0.6);
  background: rgba(var(--v-theme-success), 0.04);
}

.answers {
  display: flex;
  flex-direction: column;
  font-size: 13px;
  gap: 4px;
  margin-block-start: 10px;
}

.answers > div {
  display: flex;
  align-items: center;
  gap: 6px;
}
</style>

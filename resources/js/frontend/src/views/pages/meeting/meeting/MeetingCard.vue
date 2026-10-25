<script setup>
import { useMeetingStore } from "@/store/features/meeting/Meeting.js";
import AvatarStack from "@/views/pages/project/project/AvatarStack.vue";
import {
  RSVP,
  describeRecurrence,
  durationLabel,
  isLive,
  isPast,
  localTime,
  meetingType,
  responseSummary,
} from "@/views/pages/meeting/meeting/meetingDisplay.js";

const props = defineProps({
  meeting: { type: Object, required: true },
});

const meetingStore = useMeetingStore();
const router = useRouter();

const type = computed(() => meetingType(props.meeting.type?.value));
const people = computed(() => (props.meeting.participants ?? []).map((row) => row.employee));
const past = computed(() => isPast(props.meeting));
const live = computed(() => isLive(props.meeting));
const canRespond = computed(() => props.meeting.abilities?.respond && !past.value && props.meeting.status !== "cancelled");
const isRequest = computed(() => props.meeting.status === "requested");
const subtitle = computed(() =>
  [
    props.meeting.project ? props.meeting.project.code : null,
    props.meeting.location,
    props.meeting.online_url ? "Online" : null,
    props.meeting.organizer ? `Organized by ${props.meeting.organizer.name}` : null,
  ]
    .filter(Boolean)
    .join(" · "),
);

// Agenda and action items load when the card opens.
const isOpen = ref(false);
const details = ref(null);
const toggle = async () => {
  isOpen.value = !isOpen.value;
  if (isOpen.value && !details.value) {
    try {
      details.value = (await $api(`/meeting/meeting/${props.meeting.id}`)).data;
    } catch {
      details.value = { agenda: [], action_items: [] };
    }
  }
};

const respond = (response) => meetingStore.respond(props.meeting, response).catch(() => {});
const open = () => router.push({ name: "meeting-meeting-id", params: { id: props.meeting.id } });
</script>

<template>
  <VCard class="meeting-card" :class="{ 'is-cancelled': props.meeting.status === 'cancelled', 'is-past': past, 'is-request': isRequest }">
    <div class="card-head" role="button" tabindex="0" @click="toggle" @keydown.enter="toggle">
      <div class="time-block" :class="`time-block--${type.color}`">
        <span class="time-block__time">{{ localTime(props.meeting.starts_at) }}</span>
        <span class="time-block__duration">{{ durationLabel(props.meeting.duration_minutes) }}</span>
      </div>

      <div class="flex-grow-1 min-w-0">
        <div class="d-flex flex-wrap align-center gap-2">
          <RouterLink :to="{ name: 'meeting-meeting-id', params: { id: props.meeting.id } }" class="card-title text-high-emphasis" @click.stop>
            {{ props.meeting.title }}
          </RouterLink>
          <VChip size="x-small" :color="type.color" variant="tonal">{{ type.title }}</VChip>
          <VChip v-if="props.meeting.series_id" size="x-small" variant="outlined" prepend-icon="tabler-repeat">Recurring</VChip>
          <VChip v-if="props.meeting.visibility?.value === 'confidential'" size="x-small" variant="outlined" prepend-icon="tabler-lock">Confidential</VChip>
          <VChip v-if="live" size="x-small" color="error" variant="flat">Now</VChip>
          <VChip v-if="props.meeting.status === 'cancelled'" size="x-small" color="error" variant="tonal">Cancelled</VChip>
          <VChip v-if="isRequest" size="x-small" color="primary" variant="tonal" prepend-icon="tabler-send">Request · not confirmed</VChip>
        </div>
        <div class="text-body-2 text-medium-emphasis text-truncate mt-1">{{ subtitle }}</div>
        <div class="d-flex flex-wrap align-center gap-2 mt-2">
          <AvatarStack :people="people" :max="5" />
          <span class="text-caption text-medium-emphasis">{{ responseSummary(props.meeting) }}</span>
          <VSpacer />
          <div v-if="canRespond" class="rsvp" @click.stop>
            <button
              v-for="(option, value) in { accepted: RSVP.accepted, tentative: RSVP.tentative, declined: RSVP.declined }"
              :key="value"
              type="button"
              class="rsvp__btn"
              :class="{ [`is-${option.color}`]: props.meeting.my_rsvp === value }"
              @click="respond(value)"
            >
              {{ { accepted: "Yes", tentative: "Maybe", declined: "No" }[value] }}
            </button>
          </div>
          <span v-else-if="props.meeting.my_rsvp && props.meeting.my_rsvp !== 'invited'" class="text-caption" :class="`text-${RSVP[props.meeting.my_rsvp].color}`">
            <VIcon :icon="RSVP[props.meeting.my_rsvp].icon" size="14" /> {{ RSVP[props.meeting.my_rsvp].title }}
          </span>
        </div>
      </div>

      <VIcon :icon="isOpen ? 'tabler-chevron-up' : 'tabler-chevron-down'" size="18" class="text-disabled flex-shrink-0" />
    </div>

    <VExpandTransition>
      <div v-if="isOpen" class="card-body">
        <VProgressLinear v-if="!details" indeterminate height="2" />
        <template v-else>
          <div>
            <div class="body-label">Agenda</div>
            <div v-for="item in details.agenda" :key="item.id" class="agenda-line">
              <span class="agenda-line__minutes">{{ item.duration_minutes ? `${item.duration_minutes}m` : "" }}</span>
              <span class="flex-grow-1">{{ item.title }}</span>
              <span v-if="item.owner" class="text-caption text-medium-emphasis">{{ item.owner.name }}</span>
            </div>
            <div v-if="!details.agenda?.length" class="text-body-2 text-disabled">No agenda yet.</div>
            <div v-if="describeRecurrence(details.series)" class="text-caption text-medium-emphasis mt-3">
              <VIcon icon="tabler-repeat" size="13" /> {{ describeRecurrence(details.series) }}
            </div>
          </div>
          <div>
            <div class="body-label">Action items → tasks</div>
            <div v-for="item in details.action_items" :key="item.id" class="action-line">
              <span class="flex-grow-1">{{ item.title }}</span>
              <RouterLink v-if="item.task?.can_view" :to="{ name: 'task-task-id', params: { id: item.task.id } }" class="font-mono text-caption">{{ item.task.code }}</RouterLink>
              <span v-else-if="item.task" class="font-mono text-caption text-medium-emphasis">{{ item.task.code }}</span>
              <span v-else class="text-caption text-warning">Open</span>
            </div>
            <div v-if="!details.action_items?.length" class="text-body-2 text-disabled">None yet.</div>
            <VBtn variant="text" size="small" class="mt-2 px-0" append-icon="tabler-arrow-right" @click="open">Open meeting</VBtn>
          </div>
        </template>
      </div>
    </VExpandTransition>
  </VCard>
</template>

<style scoped>
.card-head {
  display: flex;
  align-items: flex-start;
  cursor: pointer;
  gap: 14px;
  padding: 14px 16px;
}

.card-head:hover {
  background: rgba(var(--v-theme-on-surface), 0.02);
}

.time-block {
  display: flex;
  flex: 0 0 4.25rem;
  flex-direction: column;
  align-items: center;
  border-radius: 8px;
  background: rgba(var(--v-theme-on-surface), 0.04);
  border-inline-start: 3px solid rgba(var(--v-theme-on-surface), 0.2);
  padding-block: 6px;
}

.time-block--primary { border-inline-start-color: rgb(var(--v-theme-primary)); }
.time-block--success { border-inline-start-color: rgb(var(--v-theme-success)); }
.time-block--info { border-inline-start-color: rgb(var(--v-theme-info)); }
.time-block--warning { border-inline-start-color: rgb(var(--v-theme-warning)); }
.time-block--error { border-inline-start-color: rgb(var(--v-theme-error)); }

.time-block__time {
  font-family: var(--font-mono);
  font-size: 13px;
  font-weight: 600;
}

.time-block__duration {
  color: rgba(var(--v-theme-on-surface), 0.55);
  font-size: 10.5px;
}

.card-title {
  font-size: 14px;
  font-weight: 650;
  letter-spacing: -0.01em;
  text-decoration: none;
}

.card-title:hover {
  color: rgb(var(--v-theme-primary)) !important;
}

.is-cancelled .card-title {
  text-decoration: line-through;
}

.is-past {
  opacity: 0.85;
}

.rsvp {
  display: flex;
  overflow: hidden;
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  border-radius: 7px;
}

.rsvp__btn {
  font-size: 12px;
  font-weight: 500;
  padding-block: 2px;
  padding-inline: 10px;
}

.rsvp__btn + .rsvp__btn {
  border-inline-start: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
}

.rsvp__btn:hover {
  background: rgba(var(--v-theme-on-surface), 0.04);
}

.rsvp__btn.is-success { background: rgba(var(--v-theme-success), 0.14); color: rgb(var(--v-theme-success)); }
.rsvp__btn.is-warning { background: rgba(var(--v-theme-warning), 0.16); color: rgb(var(--v-theme-warning)); }
.rsvp__btn.is-error { background: rgba(var(--v-theme-error), 0.12); color: rgb(var(--v-theme-error)); }

.card-body {
  display: grid;
  border-block-start: 1px solid rgba(var(--v-border-color), 0.08);
  background: rgba(var(--v-theme-on-surface), 0.015);
  gap: 18px;
  grid-template-columns: minmax(0, 1fr) minmax(0, 1fr);
  padding: 14px 16px;
}

@media (max-width: 700px) {
  .card-body {
    grid-template-columns: minmax(0, 1fr);
  }
}

.body-label {
  color: rgba(var(--v-theme-on-surface), 0.55);
  font-size: 10.5px;
  font-weight: 600;
  letter-spacing: 0.07em;
  margin-block-end: 8px;
  text-transform: uppercase;
}

.agenda-line {
  display: flex;
  align-items: baseline;
  font-size: 13px;
  gap: 9px;
  margin-block-end: 6px;
}

.agenda-line__minutes {
  flex: 0 0 2rem;
  color: rgba(var(--v-theme-on-surface), 0.45);
  font-family: var(--font-mono);
  font-size: 11px;
}

.action-line {
  display: flex;
  align-items: center;
  border: 1px solid rgba(var(--v-border-color), 0.1);
  border-radius: 8px;
  background: rgb(var(--v-theme-surface));
  font-size: 13px;
  gap: 9px;
  margin-block-end: 6px;
  padding-block: 7px;
  padding-inline: 10px;
}
.meeting-card.is-request {
  border: 1px dashed rgba(var(--v-theme-primary), 0.45);
  box-shadow: none;
}
</style>

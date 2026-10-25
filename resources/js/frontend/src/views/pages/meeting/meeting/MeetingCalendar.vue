<script setup>
import { addDays, localDate, localTime, meetingType, todayKey } from "@/views/pages/meeting/meeting/meetingDisplay.js";

// One week, Monday first, with each day's meetings in time order.
const props = defineProps({
  meetings: { type: Array, default: () => [] },
  weekStart: { type: String, required: true },
  canCreate: { type: Boolean, default: false },
});
const emit = defineEmits(["create"]);

const days = computed(() =>
  Array.from({ length: 7 }, (_, index) => {
    const key = addDays(props.weekStart, index);
    const date = new Date(`${key}T00:00:00`);

    return {
      key,
      weekday: date.toLocaleDateString(undefined, { weekday: "short" }),
      number: date.getDate(),
      isToday: key === todayKey(),
      isWeekend: [0, 6].includes(date.getDay()),
      meetings: props.meetings
        .filter((meeting) => localDate(meeting.starts_at) === key)
        .sort((a, b) => a.starts_at.localeCompare(b.starts_at)),
    };
  }),
);
</script>

<template>
  <VCard class="calendar">
    <div class="calendar__grid">
      <div v-for="day in days" :key="day.key" class="calendar__head" :class="{ 'is-today': day.isToday, 'is-weekend': day.isWeekend }">
        <span class="calendar__weekday">{{ day.weekday }}</span>
        <span class="calendar__number">{{ day.number }}</span>
      </div>
      <div
        v-for="day in days"
        :key="`${day.key}-cell`"
        class="calendar__cell"
        :class="{ 'is-weekend': day.isWeekend }"
        @dblclick.self="props.canCreate && emit('create', day.key)"
      >
        <RouterLink
          v-for="meeting in day.meetings"
          :key="meeting.id"
          :to="{ name: 'meeting-meeting-id', params: { id: meeting.id } }"
          class="event"
          :class="[`event--${meetingType(meeting.type?.value).color}`, { 'is-cancelled': meeting.status === 'cancelled', 'is-pending': meeting.my_rsvp === 'invited', 'is-request': meeting.status === 'requested' }]"
        >
          <span class="event__time">{{ localTime(meeting.starts_at) }}–{{ localTime(meeting.ends_at) }}</span>
          <span class="event__title">{{ meeting.title }}</span>
          <span class="event__meta">
            {{ meeting.participants?.length ?? 0 }} people
            <template v-if="meeting.my_rsvp === 'invited'"> · reply needed</template>
          </span>
        </RouterLink>
        <button v-if="props.canCreate" type="button" class="calendar__add" @click="emit('create', day.key)">
          <VIcon icon="tabler-plus" size="14" />
        </button>
      </div>
    </div>
  </VCard>
</template>

<style scoped>
.calendar {
  overflow-x: auto;
}

.calendar__grid {
  display: grid;
  grid-template-columns: repeat(7, minmax(9.5rem, 1fr));
  min-inline-size: 66rem;
}

.calendar__head {
  display: flex;
  flex-direction: column;
  align-items: center;
  border-block-end: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  background: rgba(var(--v-theme-on-surface), 0.02);
  border-inline-end: 1px solid rgba(var(--v-border-color), 0.07);
  padding-block: 8px;
}

.calendar__weekday {
  color: rgba(var(--v-theme-on-surface), 0.55);
  font-size: 11px;
  font-weight: 600;
  letter-spacing: 0.06em;
  text-transform: uppercase;
}

.calendar__number {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  border-radius: 50%;
  block-size: 28px;
  font-size: 15px;
  font-weight: 600;
  inline-size: 28px;
}

.calendar__head.is-today .calendar__number {
  background: rgb(var(--v-theme-primary));
  color: rgb(var(--v-theme-on-primary));
}

.calendar__cell {
  position: relative;
  display: flex;
  flex-direction: column;
  border-inline-end: 1px solid rgba(var(--v-border-color), 0.07);
  gap: 6px;
  min-block-size: 30rem;
  padding: 8px;
}

.is-weekend {
  background: rgba(var(--v-theme-on-surface), 0.015);
}

.calendar__add {
  align-self: center;
  border: 1px dashed rgba(var(--v-border-color), 0.25);
  border-radius: 6px;
  color: rgba(var(--v-theme-on-surface), 0.4);
  inline-size: 100%;
  opacity: 0;
  padding-block: 2px;
  transition: opacity 0.15s ease;
}

.calendar__cell:hover .calendar__add {
  opacity: 1;
}

.event {
  display: flex;
  flex-direction: column;
  border-radius: 7px;
  background: rgba(var(--v-theme-secondary), 0.08);
  border-inline-start: 3px solid rgb(var(--v-theme-secondary));
  color: rgba(var(--v-theme-on-surface), 0.9);
  gap: 1px;
  padding-block: 6px;
  padding-inline: 8px;
  text-decoration: none;
}

.event:hover {
  filter: brightness(0.97);
}

.event--primary { background: rgba(var(--v-theme-primary), 0.08); border-inline-start-color: rgb(var(--v-theme-primary)); }
.event--success { background: rgba(var(--v-theme-success), 0.1); border-inline-start-color: rgb(var(--v-theme-success)); }
.event--info { background: rgba(var(--v-theme-info), 0.08); border-inline-start-color: rgb(var(--v-theme-info)); }
.event--warning { background: rgba(var(--v-theme-warning), 0.12); border-inline-start-color: rgb(var(--v-theme-warning)); }
.event--error { background: rgba(var(--v-theme-error), 0.08); border-inline-start-color: rgb(var(--v-theme-error)); }

.event.is-pending {
  border-style: dashed;
  border-width: 1px 1px 1px 3px;
}

.event.is-cancelled {
  opacity: 0.55;
  text-decoration: line-through;
}

.event__time {
  font-family: var(--font-mono);
  font-size: 10.5px;
  opacity: 0.75;
}

.event__title {
  font-size: 12px;
  font-weight: 600;
  line-height: 1.35;
}

.event__meta {
  font-size: 11px;
  opacity: 0.75;
}
/* Not confirmed yet: outlined, so it reads as a hold rather than a booking. */
.event.is-request {
  border: 1px dashed currentColor;
  background: transparent !important;
}
</style>

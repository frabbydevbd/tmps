<script setup>
import { useMeetingStore } from "@/store/features/meeting/Meeting.js";
import { useMyWorkStore } from "@/store/features/my-work/MyWork.js";
import { formatHours } from "@/store/features/workload/Workload.js";
import {
  ATTENDANCE,
  RSVP,
  dayLabel,
  durationLabel,
  isLive,
  localDate,
  localTime,
  meetingType,
  shortDate,
  todayKey,
} from "@/views/pages/meeting/meeting/meetingDisplay.js";
import { useDisplay } from "vuetify";

const store = useMyWorkStore();
const meetingStore = useMeetingStore();
const router = useRouter();
const { smAndDown } = useDisplay();

const record = computed(() => store.meetings);
const totals = computed(() => record.value?.totals ?? {});

const stats = computed(() => [
  { title: "Coming up", value: totals.value.upcoming ?? 0, hint: formatHours(totals.value.upcoming_minutes ?? 0), icon: "tabler-calendar-event", color: "primary" },
  { title: "Waiting for your reply", value: totals.value.pending_rsvp ?? 0, icon: "tabler-mail-question", color: "warning" },
  {
    title: "Attended, last 30 days",
    value: `${totals.value.attended ?? 0}/${totals.value.past ?? 0}`,
    hint: formatHours(totals.value.past_minutes ?? 0),
    icon: "tabler-user-check",
    color: "success",
  },
  { title: "Open action items", value: totals.value.open_action_items ?? 0, icon: "tabler-checklist", color: "info" },
]);

// Long lists start short; recurring standups would otherwise fill the page.
const PREVIEW = 6;
const showAllUpcoming = ref(false);
const showAllPast = ref(false);
const upcomingShown = computed(() => {
  const all = record.value?.upcoming ?? [];

  return showAllUpcoming.value ? all : all.slice(0, PREVIEW);
});
const pastShown = computed(() => {
  const all = record.value?.past ?? [];

  return showAllPast.value ? all : all.slice(0, PREVIEW);
});

// Upcoming meetings grouped by the local day they start.
const upcomingDays = computed(() => {
  const days = new Map();
  upcomingShown.value.forEach((meeting) => {
    const key = localDate(meeting.starts_at);
    if (!days.has(key)) days.set(key, []);
    days.get(key).push(meeting);
  });

  return [...days.entries()].map(([key, meetings]) => ({
    key,
    label: dayLabel(key),
    meetings,
    minutes: meetings.filter((meeting) => meeting.status !== "cancelled").reduce((sum, meeting) => sum + meeting.duration_minutes, 0),
  }));
});

const rsvpOf = (meeting) => RSVP[meeting.my_rsvp] ?? null;
const attendanceOf = (meeting) => ATTENDANCE.find((item) => item.value === meeting.my_attendance);
const canRespond = (meeting) => meeting.abilities?.respond && meeting.status !== "cancelled";
const subtitle = (meeting) =>
  [
    meeting.project?.code,
    meeting.location,
    meeting.online_url ? "Online" : null,
    meeting.organizer ? `by ${meeting.organizer.name}` : null,
  ]
    .filter(Boolean)
    .join(" · ");

const respond = async (meeting, response) => {
  const result = await meetingStore.respond(meeting, response).catch(() => null);
  if (result) store.fetchMeetings();
};

const openMeeting = (meeting) => router.push({ name: "meeting-meeting-id", params: { id: meeting.id } });

const dueHint = (item) => {
  if (!item.due_date) return null;
  const today = todayKey();
  if (item.due_date < today) return { text: `Overdue · ${shortDate(item.due_date)}`, color: "error" };
  if (item.due_date === today) return { text: "Due today", color: "warning" };

  return { text: `Due ${shortDate(item.due_date)}`, color: "secondary" };
};

onMounted(() => {
  if (!store.meetings) store.fetchMeetings();
});
</script>

<template>
  <div class="d-flex flex-column gap-3">
    <VCard>
      <VCardText class="meeting-stats">
        <div v-for="stat in stats" :key="stat.title" class="d-flex align-center gap-3">
          <VAvatar :color="stat.color" variant="tonal" rounded size="38">
            <VIcon :icon="stat.icon" size="20" />
          </VAvatar>
          <div class="d-flex flex-column">
            <span class="text-h6 font-weight-bold">
              {{ stat.value }}
              <span v-if="stat.hint" class="stat-hint">{{ stat.hint }}</span>
            </span>
            <span class="text-caption text-medium-emphasis">{{ stat.title }}</span>
          </div>
        </div>
      </VCardText>
    </VCard>

    <VSkeletonLoader v-if="store.isMeetingsLoading && !record" type="list-item-three-line@4" class="rounded-lg" />

    <template v-else-if="record">
      <div :class="{ 'is-refreshing': store.isMeetingsLoading }" class="d-flex flex-column gap-3">
        <!-- Action items -->
        <VCard v-if="record.action_items.length" class="meeting-group">
          <div class="meeting-group__header">
            <VIcon icon="tabler-checklist" size="16" class="text-medium-emphasis" />
            <h2 class="meeting-group__title">My action items</h2>
            <span class="meeting-group__count">{{ record.action_items.length }}</span>
            <span class="meeting-group__meta">From meetings, not yet done</span>
          </div>
          <div
            v-for="item in record.action_items"
            :key="item.id"
            class="meeting-line meeting-line--wrap"
            role="button"
            tabindex="0"
            @click="openMeeting(item.meeting)"
            @keydown.enter="openMeeting(item.meeting)"
          >
            <VIcon :icon="item.task ? 'tabler-subtask' : 'tabler-square'" size="18" class="text-medium-emphasis" />
            <div class="meeting-line__body">
              <span class="meeting-line__title">{{ item.title }}</span>
              <span class="meeting-line__sub">
                From <span class="code-key">{{ item.meeting?.code }}</span> {{ item.meeting?.title }}
                · {{ shortDate(localDate(item.meeting.starts_at, item.meeting.timezone)) }}
              </span>
            </div>
            <span class="meeting-line__chips">
            <RouterLink
              v-if="item.task?.can_view"
              :to="{ name: 'task-task-id', params: { id: item.task.id } }"
              class="text-decoration-none"
              @click.stop
            >
              <VChip size="x-small" variant="tonal" :color="item.task.status?.color">
                {{ item.task.code }} · {{ item.task.status?.name }}
              </VChip>
            </RouterLink>
            <VChip v-else-if="item.task" size="x-small" variant="outlined">{{ item.task.code }}</VChip>
            <VChip v-else size="x-small" variant="outlined">Not a task yet</VChip>
            <VChip v-if="dueHint(item)" size="x-small" variant="tonal" :color="dueHint(item).color">{{ dueHint(item).text }}</VChip>
            </span>
          </div>
        </VCard>

        <!-- Coming up -->
        <VCard v-if="!upcomingDays.length" class="text-center pa-8">
          <VAvatar color="primary" variant="tonal" size="52" class="mb-3">
            <VIcon icon="tabler-calendar-off" size="26" />
          </VAvatar>
          <h5 class="text-h6 mb-1">Nothing scheduled in the next two weeks</h5>
          <p class="text-medium-emphasis mb-0">Meetings you organize, chair or are invited to appear here.</p>
        </VCard>

        <VCard v-else class="meeting-group">
          <div class="meeting-group__header">
            <VIcon icon="tabler-calendar-event" size="16" class="text-medium-emphasis" />
            <h2 class="meeting-group__title">Coming up</h2>
            <span class="meeting-group__count">{{ record.upcoming.length }}</span>
            <span class="meeting-group__meta">Next two weeks · {{ formatHours(totals.upcoming_minutes ?? 0) }}</span>
          </div>
          <template v-for="day in upcomingDays" :key="day.key">
            <div class="meeting-day">
              <span class="meeting-group__dot" :class="{ 'is-today': day.key === todayKey() }" />
              <span class="meeting-day__label">{{ day.label }}</span>
              <span class="meeting-day__meta">{{ formatHours(day.minutes) }}</span>
            </div>
            <div
              v-for="meeting in day.meetings"
              :key="meeting.id"
              class="meeting-line"
              :class="{ 'is-cancelled': meeting.status === 'cancelled' }"
              role="button"
              tabindex="0"
              @click="openMeeting(meeting)"
              @keydown.enter="openMeeting(meeting)"
            >
              <div class="meeting-line__time" :class="`meeting-line__time--${meetingType(meeting.type?.value).color}`">
                <span>{{ localTime(meeting.starts_at) }}</span>
                <span class="meeting-line__duration">{{ durationLabel(meeting.duration_minutes) }}</span>
              </div>
              <div class="meeting-line__body">
                <div class="d-flex align-center gap-2 min-w-0">
                  <span class="meeting-line__title">{{ meeting.title }}</span>
                  <VChip v-if="isLive(meeting) && meeting.status !== 'cancelled'" size="x-small" color="error" variant="flat">Now</VChip>
                  <VChip v-if="meeting.status === 'cancelled'" size="x-small" color="error" variant="tonal">Cancelled</VChip>
                  <VIcon v-if="meeting.series_id" icon="tabler-repeat" size="14" class="text-medium-emphasis" />
                </div>
                <span class="meeting-line__sub">{{ subtitle(meeting) }}</span>
              </div>
              <template v-if="!smAndDown">
                <VBtn
                  v-if="meeting.online_url && meeting.status !== 'cancelled'"
                  size="small"
                  variant="text"
                  prepend-icon="tabler-video"
                  :href="meeting.online_url"
                  target="_blank"
                  rel="noopener"
                  @click.stop
                >
                  Join
                </VBtn>
              </template>
              <VMenu v-if="canRespond(meeting)" location="bottom end">
                <template #activator="{ props: menuProps }">
                  <VChip
                    v-bind="menuProps"
                    size="small"
                    :color="rsvpOf(meeting)?.color"
                    variant="tonal"
                    :prepend-icon="rsvpOf(meeting)?.icon"
                    append-icon="tabler-chevron-down"
                    @click.stop
                  >
                    {{ meeting.my_rsvp === "invited" ? "Reply" : rsvpOf(meeting)?.title }}
                  </VChip>
                </template>
                <VList density="compact">
                  <VListItem
                    v-for="value in ['accepted', 'tentative', 'declined']"
                    :key="value"
                    :active="meeting.my_rsvp === value"
                    @click="respond(meeting, value)"
                  >
                    <template #prepend>
                      <VIcon :icon="RSVP[value].icon" :color="RSVP[value].color" size="18" class="me-2" />
                    </template>
                    <VListItemTitle>{{ RSVP[value].title }}</VListItemTitle>
                  </VListItem>
                </VList>
              </VMenu>
            </div>
          </template>
          <button
            v-if="record.upcoming.length > PREVIEW"
            type="button"
            class="meeting-more"
            @click="showAllUpcoming = !showAllUpcoming"
          >
            {{ showAllUpcoming ? "Show fewer" : `Show all ${record.upcoming.length} meetings` }}
          </button>
        </VCard>

        <!-- Recent record -->
        <VCard class="meeting-group">
          <div class="meeting-group__header">
            <VIcon icon="tabler-history" size="16" class="text-medium-emphasis" />
            <h2 class="meeting-group__title">Last 30 days</h2>
            <span class="meeting-group__count">{{ record.past.length }}</span>
            <span class="meeting-group__meta">{{ formatHours(totals.past_minutes ?? 0) }} in meetings</span>
          </div>
          <p v-if="!record.past.length" class="text-medium-emphasis text-body-2 pa-4 mb-0">No meetings in the last 30 days.</p>
          <div
            v-for="meeting in pastShown"
            :key="meeting.id"
            class="meeting-line"
            role="button"
            tabindex="0"
            @click="openMeeting(meeting)"
            @keydown.enter="openMeeting(meeting)"
          >
            <div class="meeting-line__date">
              <span>{{ shortDate(localDate(meeting.starts_at)) }}</span>
              <span class="meeting-line__duration">{{ localTime(meeting.starts_at) }}</span>
            </div>
            <div class="meeting-line__body">
              <span class="meeting-line__title">{{ meeting.title }}</span>
              <span class="meeting-line__sub">
                {{ [meeting.project?.code, meetingType(meeting.type?.value).title, durationLabel(meeting.duration_minutes)].filter(Boolean).join(" · ") }}
              </span>
            </div>
            <span v-if="!smAndDown" class="meeting-line__icons">
              <span v-if="meeting.notes" title="Has notes"><VIcon icon="tabler-notes" size="15" /></span>
              <span v-if="meeting.action_items_count" :title="`${meeting.action_items_count} action items`">
                <VIcon icon="tabler-checklist" size="15" />{{ meeting.action_items_count }}
              </span>
            </span>
            <VChip v-if="attendanceOf(meeting)" size="x-small" variant="tonal" :color="attendanceOf(meeting).color">
              {{ attendanceOf(meeting).title }}
            </VChip>
            <VChip v-else size="x-small" variant="outlined">Not recorded</VChip>
          </div>
          <button
            v-if="record.past.length > PREVIEW"
            type="button"
            class="meeting-more"
            @click="showAllPast = !showAllPast"
          >
            {{ showAllPast ? "Show fewer" : `Show all ${record.past.length} meetings` }}
          </button>
        </VCard>
      </div>
    </template>
  </div>
</template>

<style scoped>
.meeting-stats {
  display: grid;
  gap: 16px;
  grid-template-columns: repeat(auto-fit, minmax(140px, 1fr));
}

@media (max-width: 599px) {
  .meeting-stats {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }

  .meeting-line--wrap {
    flex-wrap: wrap;
  }

  .meeting-line--wrap .meeting-line__chips {
    flex-basis: 100%;
    padding-inline-start: 30px;
  }
}

.meeting-line__chips {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 6px;
}

.stat-hint {
  color: var(--wm-muted);
  font-family: var(--font-mono);
  font-size: 11.5px;
  font-weight: 400;
  margin-inline-start: 4px;
}

.is-refreshing {
  opacity: 0.6;
  transition: opacity 0.2s;
}

.meeting-group {
  overflow: hidden;
}

.meeting-group__header {
  display: flex;
  align-items: center;
  border-block-end: 1px solid var(--wm-line);
  background: rgba(var(--v-theme-on-surface), 0.02);
  gap: 9px;
  padding-block: 10px;
  padding-inline: 15px;
}

.meeting-group__dot {
  flex: 0 0 auto;
  border-radius: 50%;
  background: rgba(var(--v-theme-on-surface), 0.3);
  block-size: 7px;
  inline-size: 7px;
}

.meeting-group__dot.is-today {
  background: rgb(var(--v-theme-primary));
}

.meeting-group__title {
  margin: 0;
  font-size: 12.5px;
  font-weight: 600;
}

.meeting-group__count {
  color: var(--wm-muted);
  font-family: var(--font-mono);
  font-size: 11px;
}

.meeting-group__meta {
  color: var(--wm-muted);
  font-size: 11.5px;
  margin-inline-start: auto;
}

.meeting-day {
  display: flex;
  align-items: center;
  border-block-end: 1px solid rgba(var(--v-theme-on-surface), 0.05);
  background: rgba(var(--v-theme-on-surface), 0.015);
  gap: 8px;
  padding-block: 6px;
  padding-inline: 15px;
}

.meeting-day__label {
  font-size: 11.5px;
  font-weight: 600;
}

.meeting-day__meta {
  color: var(--wm-muted);
  font-family: var(--font-mono);
  font-size: 10.5px;
  margin-inline-start: auto;
}

.meeting-more {
  border-block-start: 1px solid rgba(var(--v-theme-on-surface), 0.05);
  color: rgb(var(--v-theme-primary));
  font-size: 12px;
  font-weight: 600;
  inline-size: 100%;
  padding-block: 9px;
}

.meeting-more:hover {
  background: rgba(var(--v-theme-primary), 0.04);
}

.meeting-line {
  display: flex;
  align-items: center;
  border-block-end: 1px solid rgba(var(--v-theme-on-surface), 0.05);
  cursor: pointer;
  gap: 12px;
  min-block-size: 52px;
  padding-block: 8px;
  padding-inline: 15px 10px;
}

.meeting-line:last-child {
  border-block-end: none;
}

.meeting-line:hover,
.meeting-line:focus-visible {
  background: rgba(var(--v-theme-on-surface), 0.03);
  outline: none;
}

.meeting-line.is-cancelled .meeting-line__title {
  color: var(--wm-muted);
  text-decoration: line-through;
}

.meeting-line__time,
.meeting-line__date {
  display: flex;
  flex: 0 0 auto;
  flex-direction: column;
  font-family: var(--font-mono);
  font-size: 12px;
  font-weight: 600;
  inline-size: 58px;
  line-height: 1.3;
}

.meeting-line__time {
  border-inline-start: 3px solid rgba(var(--v-theme-primary), 0.6);
  padding-inline-start: 8px;
}

.meeting-line__time--info { border-color: rgb(var(--v-theme-info)); }
.meeting-line__time--success { border-color: rgb(var(--v-theme-success)); }
.meeting-line__time--warning { border-color: rgb(var(--v-theme-warning)); }
.meeting-line__time--error { border-color: rgb(var(--v-theme-error)); }
.meeting-line__time--secondary { border-color: rgb(var(--v-theme-secondary)); }

.meeting-line__duration {
  color: var(--wm-muted);
  font-size: 10.5px;
  font-weight: 400;
}

.meeting-line__body {
  display: flex;
  flex: 1;
  flex-direction: column;
  min-inline-size: 0;
}

.meeting-line__title {
  overflow: hidden;
  font-size: 13px;
  font-weight: 500;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.meeting-line__sub {
  overflow: hidden;
  color: var(--wm-muted);
  font-size: 11.5px;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.meeting-line__icons {
  display: flex;
  align-items: center;
  color: var(--wm-muted);
  font-family: var(--font-mono);
  font-size: 11px;
  gap: 8px;
}
</style>

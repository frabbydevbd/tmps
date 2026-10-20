<script setup>
import { useMyWorkStore } from "@/store/features/my-work/MyWork.js";
import { useTaskStore } from "@/store/features/task/Task.js";
import { formatHours } from "@/store/features/workload/Workload.js";
import { describeChanges, eventOf } from "@/views/pages/task/task/taskActivity.js";
import { ATTENDANCE, durationLabel, timeRange } from "@/views/pages/meeting/meeting/meetingDisplay.js";

const store = useMyWorkStore();
const taskStore = useTaskStore();

const history = computed(() => store.history);
const totals = computed(() => history.value?.totals ?? {});
const expanded = ref([]);
const ACTIVITY_PREVIEW = 5;

const formatDay = (date, options) => new Date(`${date}T00:00:00`).toLocaleDateString(undefined, options);
const rangeLabel = computed(() => {
  const { from, to } = history.value?.window ?? {};

  return from ? `${formatDay(from, { day: "numeric", month: "short" })} – ${formatDay(to, { day: "numeric", month: "short", year: "numeric" })}` : "";
});
const time = (value) => new Date(value).toLocaleTimeString(undefined, { hour: "numeric", minute: "2-digit" });

const stats = computed(() => [
  { title: "Completed", value: totals.value.completed ?? 0, icon: "tabler-circle-check", color: "success" },
  { title: "On time", value: totals.value.on_time_percent === null || totals.value.on_time_percent === undefined ? "—" : `${totals.value.on_time_percent}%`, icon: "tabler-clock-check", color: "info" },
  { title: "Logged", value: formatHours(totals.value.logged_minutes ?? 0), icon: "tabler-clock", color: "primary" },
  ...(totals.value.meetings === undefined
    ? []
    : [{ title: "In meetings", value: formatHours(totals.value.meeting_minutes ?? 0), icon: "tabler-users-group", color: "secondary" }]),
  { title: "Active days", value: totals.value.active_days ?? 0, icon: "tabler-calendar-event", color: "warning" },
]);

const ROLES = { organizer: "Organized", chair: "Chaired", participant: null };
const attendanceOf = (meeting) => ATTENDANCE.find((item) => item.value === meeting.attendance);

const daySummary = (day) =>
  [
    day.completed.length ? `${day.completed.length} completed` : null,
    day.meetings?.length ? `${day.meetings.length} meeting${day.meetings.length === 1 ? "" : "s"}` : null,
    day.logged_minutes ? `${formatHours(day.logged_minutes)} logged` : null,
    day.activities.length ? `${day.activities.length} change${day.activities.length === 1 ? "" : "s"}` : null,
  ]
    .filter(Boolean)
    .join(" · ");

const visibleActivities = (day) =>
  expanded.value.includes(day.date) ? day.activities : day.activities.slice(0, ACTIVITY_PREVIEW);

const toggleDay = (date) => {
  expanded.value = expanded.value.includes(date) ? expanded.value.filter((item) => item !== date) : [...expanded.value, date];
};

const isLatestWindow = computed(() => !store.historyTo);
</script>

<template>
  <div class="d-flex flex-column gap-3">
    <VCard>
      <VCardText class="d-flex flex-wrap align-center gap-3">
        <div class="d-flex align-center gap-1">
          <IconBtn aria-label="Earlier" @click="store.shiftHistory(-1)"><VIcon icon="tabler-chevron-left" /></IconBtn>
          <IconBtn aria-label="Later" :disabled="isLatestWindow" @click="store.shiftHistory(1)"><VIcon icon="tabler-chevron-right" /></IconBtn>
        </div>
        <div>
          <h2 class="text-h6 mb-0">{{ rangeLabel }}</h2>
          <span class="text-caption text-medium-emphasis">Two weeks of your work</span>
        </div>
      </VCardText>
      <VDivider />
      <VCardText>
        <div class="history-stats">
          <div v-for="stat in stats" :key="stat.title" class="d-flex align-center gap-3">
            <VAvatar :color="stat.color" variant="tonal" rounded size="38">
              <VIcon :icon="stat.icon" size="20" />
            </VAvatar>
            <div class="d-flex flex-column">
              <span class="text-h6 font-weight-bold">{{ stat.value }}</span>
              <span class="text-caption text-medium-emphasis">{{ stat.title }}</span>
            </div>
          </div>
        </div>
      </VCardText>
    </VCard>

    <VSkeletonLoader v-if="store.isHistoryLoading && !history" type="list-item-three-line@4" class="rounded-lg" />

    <VCard v-else-if="!history?.days?.length" class="text-center pa-10">
      <VAvatar color="primary" variant="tonal" size="56" class="mb-3">
        <VIcon icon="tabler-history" size="28" />
      </VAvatar>
      <h5 class="text-h5 mb-1">No activity in these two weeks</h5>
      <p class="text-medium-emphasis mb-0">Completed tasks, meetings, logged time and task changes you make appear here.</p>
    </VCard>

    <div v-else class="history-timeline" :class="{ 'is-refreshing': store.isHistoryLoading }">
      <section v-for="day in history.days" :key="day.date" class="history-day">
        <div class="history-day__marker" />
        <VCard class="flex-grow-1">
          <div class="history-day__header">
            <h3 class="history-day__title">{{ formatDay(day.date, { weekday: "long", day: "numeric", month: "long" }) }}</h3>
            <span class="text-caption text-medium-emphasis">{{ daySummary(day) }}</span>
          </div>

          <div v-if="day.completed.length" class="history-block">
            <div class="history-block__label">Completed</div>
            <div v-for="task in day.completed" :key="task.id" class="history-item" role="button" tabindex="0" @click="taskStore.openDrawer(task.id)" @keydown.enter="taskStore.openDrawer(task.id)">
              <VIcon icon="tabler-circle-check-filled" color="success" size="18" />
              <span class="code-key">{{ task.code }}</span>
              <span class="history-item__text">{{ task.title }}</span>
              <VChip v-if="task.project" size="x-small" variant="tonal">{{ task.project.name }}</VChip>
              <VChip size="x-small" variant="tonal" :color="task.on_time ? 'success' : 'warning'">
                {{ task.on_time ? "On time" : "Late" }}
              </VChip>
            </div>
          </div>

          <div v-if="day.meetings?.length" class="history-block">
            <div class="history-block__label">Meetings</div>
            <RouterLink
              v-for="meeting in day.meetings"
              :key="meeting.id"
              :to="{ name: 'meeting-meeting-id', params: { id: meeting.id } }"
              class="history-item history-item--link"
            >
              <VIcon icon="tabler-users-group" color="secondary" size="18" />
              <span class="code-key">{{ meeting.code }}</span>
              <span class="history-item__text">
                <span class="history-item__title">{{ meeting.title }}</span>
                <span class="history-item__changes">
                  {{ [meeting.project?.name, durationLabel(meeting.duration_minutes)].filter(Boolean).join(" · ") }}
                </span>
              </span>
              <VChip v-if="ROLES[meeting.role]" size="x-small" variant="outlined">{{ ROLES[meeting.role] }}</VChip>
              <VChip v-if="attendanceOf(meeting)" size="x-small" variant="tonal" :color="attendanceOf(meeting).color">
                {{ attendanceOf(meeting).title }}
              </VChip>
              <span class="history-item__time">{{ timeRange(meeting) }}</span>
            </RouterLink>
          </div>

          <div v-if="day.logged_minutes" class="history-block">
            <div class="history-block__label">Time</div>
            <div class="history-item">
              <VIcon icon="tabler-clock" color="primary" size="18" />
              <span class="history-item__text">
                Logged <strong>{{ formatHours(day.logged_minutes) }}</strong> in {{ day.entry_count }} entr{{ day.entry_count === 1 ? "y" : "ies" }}
              </span>
            </div>
          </div>

          <div v-if="day.activities.length" class="history-block">
            <div class="history-block__label">Changes</div>
            <div
              v-for="activity in visibleActivities(day)"
              :key="activity.id"
              class="history-item"
              role="button"
              tabindex="0"
              @click="activity.task && taskStore.openDrawer(activity.task.id)"
              @keydown.enter="activity.task && taskStore.openDrawer(activity.task.id)"
            >
              <VIcon :icon="eventOf(activity).icon" :color="eventOf(activity).color" size="18" />
              <span class="history-item__text">
                You {{ eventOf(activity).label }}
                <span class="code-key">{{ activity.task?.code }}</span>
                {{ activity.task?.title }}
                <span v-if="describeChanges(activity.changes).length" class="history-item__changes">
                  {{ describeChanges(activity.changes).join(" · ") }}
                </span>
              </span>
              <span class="history-item__time">{{ time(activity.created_at) }}</span>
            </div>
            <VBtn
              v-if="day.activities.length > ACTIVITY_PREVIEW"
              size="small"
              variant="text"
              class="ms-9 mb-2"
              @click="toggleDay(day.date)"
            >
              {{ expanded.includes(day.date) ? "Show less" : `Show ${day.activities.length - ACTIVITY_PREVIEW} more` }}
            </VBtn>
          </div>
        </VCard>
      </section>

      <p v-if="history.activities_truncated" class="text-caption text-medium-emphasis text-center mb-0">
        Only the latest changes are shown for this period.
      </p>
    </div>
  </div>
</template>

<style scoped>
.history-stats {
  display: grid;
  gap: 16px;
  grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
}

.is-refreshing {
  opacity: 0.6;
}

.history-timeline {
  display: flex;
  flex-direction: column;
  gap: 12px;
}

.history-day {
  position: relative;
  display: flex;
  gap: 14px;
}

.history-day::before {
  position: absolute;
  background: var(--wm-line);
  content: "";
  inline-size: 2px;
  inset-block: 22px -14px;
  inset-inline-start: 5px;
}

.history-day:last-of-type::before {
  display: none;
}

.history-day__marker {
  z-index: 1;
  flex: 0 0 auto;
  border: 2px solid rgb(var(--v-theme-primary));
  border-radius: 50%;
  background: rgb(var(--v-theme-surface));
  block-size: 12px;
  inline-size: 12px;
  margin-block-start: 16px;
}

.history-day__header {
  display: flex;
  flex-wrap: wrap;
  align-items: baseline;
  border-block-end: 1px solid var(--wm-line);
  gap: 4px 12px;
  padding-block: 12px;
  padding-inline: 16px;
}

.history-day__title {
  margin: 0;
  font-size: 13.5px;
  font-weight: 600;
}

.history-block {
  padding-block: 6px;
}

.history-block + .history-block {
  border-block-start: 1px solid rgba(var(--v-theme-on-surface), 0.05);
}

.history-block__label {
  color: var(--wm-muted);
  font-size: 10.5px;
  font-weight: 600;
  letter-spacing: 0.08em;
  padding-block: 4px;
  padding-inline: 16px;
  text-transform: uppercase;
}

.history-item {
  display: flex;
  align-items: center;
  font-size: 13px;
  gap: 10px;
  padding-block: 6px;
  padding-inline: 16px;
}

.history-item[role="button"] {
  cursor: pointer;
}

.history-item[role="button"]:hover,
.history-item[role="button"]:focus-visible,
.history-item--link:hover,
.history-item--link:focus-visible {
  background: rgba(var(--v-theme-on-surface), 0.03);
  outline: none;
}

.history-item--link {
  color: inherit;
  text-decoration: none;
}

.history-item__text {
  flex: 1;
  min-inline-size: 0;
}

.history-item__title {
  display: block;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.history-item__changes {
  display: block;
  overflow: hidden;
  color: var(--wm-muted);
  font-size: 11.5px;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.history-item__time {
  color: var(--wm-muted);
  font-family: var(--font-mono);
  font-size: 11px;
  white-space: nowrap;
}
</style>

<script setup>
import { usePermissionStore } from "@/store/Permission.js";
import { useMyWorkStore } from "@/store/features/my-work/MyWork.js";
import { useTaskStore } from "@/store/features/task/Task.js";
import { formatHours } from "@/store/features/workload/Workload.js";
import MyWorkGoals from "@/views/pages/my-work/MyWorkGoals.vue";
import MyWorkHistory from "@/views/pages/my-work/MyWorkHistory.vue";
import MyWorkMeetings from "@/views/pages/my-work/MyWorkMeetings.vue";
import MyWorkTasks from "@/views/pages/my-work/MyWorkTasks.vue";
import MyWorkTimesheet from "@/views/pages/my-work/MyWorkTimesheet.vue";
import MyWorkWeekChart from "@/views/pages/my-work/MyWorkWeekChart.vue";
import TimeEntryDialog from "@/views/pages/my-work/TimeEntryDialog.vue";
import TaskDrawer from "@/views/pages/task/task/TaskDrawer.vue";
import { durationLabel, isLive, localTime } from "@/views/pages/meeting/meeting/meetingDisplay.js";

const store = useMyWorkStore();
const taskStore = useTaskStore();
const permission = usePermissionStore();
const timePermission = computed(() => permission.getPermission.timeEntry);
const meetingPermission = computed(() => permission.getPermission.meeting);
const route = useRoute();
const router = useRouter();

const TABS = computed(() => [
  { value: "tasks", title: "Tasks", icon: "tabler-list-check" },
  ...(meetingPermission.value?.access ? [{ value: "meetings", title: "Meetings", icon: "tabler-users-group" }] : []),
  { value: "timesheet", title: "Timesheet", icon: "tabler-clock" },
  { value: "history", title: "History", icon: "tabler-history" },
]);

const tab = computed({
  get: () => (TABS.value.some((item) => item.value === route.query.tab) ? route.query.tab : "tasks"),
  set: (value) => router.replace({ query: { ...route.query, tab: value === "tasks" ? undefined : value } }),
});

const overview = computed(() => store.overview);
const counts = computed(() => overview.value?.counts ?? {});
const week = computed(() => overview.value?.week ?? {});
const today = computed(() => overview.value?.today ?? {});
const meetingsToday = computed(() => overview.value?.meetings_today ?? null);
const nextMeeting = computed(() => meetingsToday.value?.next ?? null);
const openNextMeeting = () => router.push({ name: "meeting-meeting-id", params: { id: nextMeeting.value.id } });

const subtitle = computed(() => {
  if (!overview.value) return "";

  return [
    overview.value.employee.name,
    overview.value.employee.designation?.name,
    `${counts.value.assigned} assigned`,
    `${formatHours(week.value.logged_minutes)} logged of ${formatHours(week.value.capacity_minutes)} this week`,
  ]
    .filter(Boolean)
    .join(" · ");
});

const kpis = computed(() => [
  { title: "Open & assigned", value: counts.value.assigned, icon: "tabler-list-check", color: "primary", to: { involvement: "assigned" } },
  { title: "Due today", value: counts.value.due_today, icon: "tabler-calendar-due", color: "warning", to: { involvement: "assigned" } },
  { title: "Overdue", value: counts.value.overdue, icon: "tabler-alert-triangle", color: "error", to: { involvement: "assigned" } },
  { title: "Waiting for my review", value: counts.value.reviewing, icon: "tabler-eye-check", color: "info", to: { involvement: "reviewing" } },
  { title: "Done this week", value: counts.value.completed_this_week, icon: "tabler-circle-check", color: "success", tab: "history" },
]);

const openKpi = (kpi) => {
  if (kpi.tab) {
    tab.value = kpi.tab;

    return;
  }
  tab.value = "tasks";
  if (store.search.involvement !== kpi.to.involvement) {
    store.search.involvement = kpi.to.involvement;
    store.fetchTasks();
  }
};

const focusText = computed(() => {
  const due = counts.value.due_today ?? 0;
  const overdue = counts.value.overdue ?? 0;
  const parts = [`${due} task${due === 1 ? "" : "s"} due today`];
  if (overdue) parts.push(`${overdue} overdue`);
  if (meetingsToday.value?.count) {
    const count = meetingsToday.value.count;
    parts.push(`${count} meeting${count === 1 ? "" : "s"} (${durationLabel(meetingsToday.value.minutes)})`);
  }
  if (!today.value.capacity_minutes) return `${parts.join(", ")}. Today is not a working day for you.`;

  return `${parts.join(", ")}. ${formatHours(today.value.planned_minutes)} of work is planned against ${formatHours(today.value.capacity_minutes)} of capacity.`;
});

const todayProgress = computed(() =>
  today.value.capacity_minutes ? Math.min(100, Math.round((today.value.logged_minutes / today.value.capacity_minutes) * 100)) : 0,
);

const loadTab = (value) => {
  if (value === "tasks" && !store.tasks) store.fetchTasks();
  if (value === "history" && !store.history) store.fetchHistory();
};

watch(tab, loadTab);

// The drawer can change status, dates or estimates, so refresh what it may have moved.
watch(
  () => taskStore.drawerTaskId,
  (id, previous) => {
    if (!id && previous) {
      store.fetchOverview();
      if (store.tasks) store.fetchTasks();
      if (store.history) store.fetchHistory();
    }
  },
);

onMounted(async () => {
  await store.fetchOverview();
  if (store.overviewError) return;
  store.fetchTimesheet();
  loadTab(tab.value);
});
</script>

<template>
  <div>
    <div class="page-header">
      <div>
        <h1 class="page-header__title">My work</h1>
        <p class="page-header__subtitle">
          <template v-if="subtitle">{{ subtitle }}</template>
          <VSkeletonLoader v-else-if="store.isOverviewLoading" type="text" width="320" class="bg-transparent" />
        </p>
      </div>
      <div v-if="!store.overviewError" class="page-header__actions">
        <div class="segmented" role="tablist" aria-label="My work sections">
          <button
            v-for="item in TABS"
            :key="item.value"
            type="button"
            role="tab"
            :aria-selected="tab === item.value"
            :class="{ 'is-active': tab === item.value }"
            @click="tab = item.value"
          >
            <VIcon :icon="item.icon" size="15" class="me-1" />{{ item.title }}
          </button>
        </div>
        <VBtn v-if="timePermission?.create" prepend-icon="tabler-clock-plus" @click="store.openEntry()">Log time</VBtn>
      </div>
    </div>

    <VAlert v-if="store.overviewError" type="info" variant="tonal" class="mb-4">
      {{ store.overviewError }}
    </VAlert>

    <template v-else>
      <div class="kpi-strip mb-4">
        <button v-for="kpi in kpis" :key="kpi.title" type="button" class="kpi" @click="openKpi(kpi)">
          <VAvatar :color="kpi.color" variant="tonal" rounded size="36">
            <VIcon :icon="kpi.icon" size="20" />
          </VAvatar>
          <span class="d-flex flex-column align-start">
            <span class="kpi__value">{{ kpi.value ?? "–" }}</span>
            <span class="kpi__title">{{ kpi.title }}</span>
          </span>
        </button>
      </div>

      <div class="my-work-grid">
        <div class="my-work-main">
          <MyWorkTasks v-if="tab === 'tasks'" />
          <MyWorkMeetings v-else-if="tab === 'meetings'" />
          <MyWorkTimesheet v-else-if="tab === 'timesheet'" />
          <MyWorkHistory v-else />
        </div>

        <aside class="my-work-side">
          <div class="focus-card">
            <span class="focus-card__eyebrow">Today</span>
            <p class="focus-card__text">{{ focusText }}</p>
            <div v-if="today.capacity_minutes" class="d-flex flex-column gap-1">
              <div class="d-flex justify-space-between focus-card__meta">
                <span>Logged today</span>
                <span>{{ formatHours(today.logged_minutes) }} / {{ formatHours(today.capacity_minutes) }}</span>
              </div>
              <div class="focus-card__track"><div class="focus-card__bar" :style="{ width: `${todayProgress}%` }" /></div>
            </div>
            <div
              v-if="nextMeeting"
              class="focus-card__meeting"
              role="link"
              tabindex="0"
              @click="openNextMeeting"
              @keydown.enter="openNextMeeting"
            >
              <VIcon icon="tabler-users-group" size="16" />
              <span class="focus-card__meeting-time">{{ isLive(nextMeeting) ? "Now" : localTime(nextMeeting.starts_at) }}</span>
              <span class="focus-card__meeting-title">{{ nextMeeting.title }}</span>
              <a
                v-if="nextMeeting.online_url"
                :href="nextMeeting.online_url"
                target="_blank"
                rel="noopener"
                class="focus-card__join"
                @click.stop
              >Join</a>
            </div>
            <div class="d-flex flex-wrap gap-2">
              <VBtn v-if="timePermission?.create" size="small" variant="flat" color="primary" prepend-icon="tabler-clock-plus" @click="store.openEntry()">
                Log time
              </VBtn>
              <VBtn v-if="counts.overdue" size="small" variant="outlined" class="focus-card__ghost" @click="openKpi(kpis[2])">
                See overdue
              </VBtn>
            </div>
          </div>

          <VCard v-if="tab !== 'timesheet' && store.timesheet">
            <VCardItem>
              <VCardTitle class="text-body-1 font-weight-semibold">This week</VCardTitle>
              <template #append>
                <VBtn size="small" variant="text" append-icon="tabler-arrow-right" @click="tab = 'timesheet'">Timesheet</VBtn>
              </template>
            </VCardItem>
            <VDivider />
            <VCardText>
              <MyWorkWeekChart :days="store.timesheet.days" :height="72" compact @select="tab = 'timesheet'" />
              <div class="week-summary">
                <span>Billable <strong>{{ formatHours(store.timesheet.totals.billable_minutes) }}</strong></span>
                <span>Internal <strong>{{ formatHours(store.timesheet.totals.non_billable_minutes) }}</strong></span>
                <span class="ms-auto">Planned <strong>{{ formatHours(store.timesheet.totals.planned_minutes) }}</strong></span>
              </div>
            </VCardText>
          </VCard>

          <MyWorkGoals :goals="overview?.goals ?? []" />
        </aside>
      </div>
    </template>

    <TaskDrawer />
    <TimeEntryDialog />
  </div>
</template>

<style scoped>
.kpi-strip {
  display: grid;
  gap: 12px;
  grid-template-columns: repeat(auto-fit, minmax(170px, 1fr));
}

.kpi {
  display: flex;
  align-items: center;
  border: 1px solid var(--wm-line);
  border-radius: 10px;
  background: rgb(var(--v-theme-surface));
  gap: 12px;
  padding-block: 12px;
  padding-inline: 14px;
  text-align: start;
  transition: border-color 0.15s;
}

.kpi:hover {
  border-color: rgba(var(--v-theme-primary), 0.5);
}

.kpi__value {
  font-size: 20px;
  font-weight: 700;
  letter-spacing: -0.015em;
  line-height: 1.2;
}

.kpi__title {
  color: var(--wm-muted);
  font-size: 12px;
}

.my-work-grid {
  display: grid;
  align-items: start;
  gap: 16px;
  grid-template-columns: minmax(0, 1fr);
}

@media (min-width: 1280px) {
  .my-work-grid {
    grid-template-columns: minmax(0, 1.62fr) minmax(0, 1fr);
  }
}

.my-work-main,
.my-work-side {
  display: flex;
  flex-direction: column;
  gap: 16px;
  min-inline-size: 0;
}

.focus-card {
  display: flex;
  flex-direction: column;
  border-radius: 10px;
  background: #16171b;
  color: #c7c8cf;
  gap: 12px;
  padding-block: 16px;
  padding-inline: 16px;
}

.focus-card__eyebrow {
  color: #7e808b;
  font-size: 11px;
  font-weight: 600;
  letter-spacing: 0.07em;
  text-transform: uppercase;
}

.focus-card__text {
  margin: 0;
  font-size: 13px;
  line-height: 1.5;
}

.focus-card__meta {
  color: #9a9ca6;
  font-family: var(--font-mono);
  font-size: 11.5px;
}

.focus-card__track {
  overflow: hidden;
  border-radius: 3px;
  background: #2a2b31;
  block-size: 5px;
}

.focus-card__bar {
  border-radius: 3px;
  background: rgb(var(--v-theme-primary));
  block-size: 100%;
}

.focus-card__meeting {
  display: flex;
  align-items: center;
  border: 1px solid #2f3037;
  border-radius: 8px;
  background: #1f2025;
  color: #e4e5ea;
  font-size: 12.5px;
  gap: 8px;
  padding-block: 8px;
  cursor: pointer;
  padding-inline: 10px;
}

.focus-card__meeting:hover,
.focus-card__meeting:focus-visible {
  border-color: #4a4b55;
  outline: none;
}

.focus-card__meeting-time {
  color: #a9abb6;
  font-family: var(--font-mono);
  font-size: 11.5px;
}

.focus-card__meeting-title {
  overflow: hidden;
  flex: 1;
  min-inline-size: 0;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.focus-card__join {
  color: rgb(var(--v-theme-primary));
  font-weight: 600;
  text-decoration: none;
}

.focus-card__ghost {
  border-color: #3a3b44 !important;
  color: #fff !important;
}

.week-summary {
  display: flex;
  flex-wrap: wrap;
  border-block-start: 1px solid var(--wm-line);
  color: var(--wm-muted);
  font-size: 12px;
  gap: 10px;
  margin-block-start: 12px;
  padding-block-start: 10px;
}

.week-summary strong {
  color: rgb(var(--v-theme-on-surface));
}
</style>

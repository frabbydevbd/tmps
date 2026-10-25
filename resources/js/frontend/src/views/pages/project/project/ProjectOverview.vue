<script setup>
import { useProjectStore } from "@/store/features/project/Project.js";
import AvatarStack from "@/views/pages/project/project/AvatarStack.vue";
import ProjectDependencies from "@/views/pages/project/project/ProjectDependencies.vue";
import ProjectSummaryCard from "@/views/pages/project/project/ProjectSummaryCard.vue";
import { daysUntil, describeChanges, eventOf, isClosedProject, projectHealth, shortDate } from "@/views/pages/project/project/projectDisplay.js";
import InlineEditText from "@/views/pages/task/task/InlineEditText.vue";
import { avatarColor, formatDateTime, initials, timeAgo } from "@/views/pages/task/task/taskDisplay.js";

const props = defineProps({
  project: { type: Object, required: true },
  canEdit: { type: Boolean, default: false },
});
const emit = defineEmits(["go"]);

const projectStore = useProjectStore();
const stats = computed(() => props.project.task_stats ?? {});
const health = computed(() => projectHealth(props.project));
const people = computed(() => [props.project.manager, ...(props.project.members ?? [])].filter(Boolean));

const endStat = computed(() => {
  const days = daysUntil(props.project.planned_end_date);
  if (days === null) return { value: "—", unit: "", foot: "No planned end yet", color: null };
  if (isClosedProject(props.project)) return { value: shortDate(props.project.planned_end_date), unit: "", foot: "Planned end", color: null };
  if (days < 0) return { value: -days, unit: `day${days === -1 ? "" : "s"} late`, foot: `Planned end ${shortDate(props.project.planned_end_date)}`, color: "error" };

  return { value: days, unit: `day${days === 1 ? "" : "s"} left`, foot: `Ends ${shortDate(props.project.planned_end_date)}`, color: days <= 14 ? "warning" : null };
});

const statCards = computed(() => [
  { label: "Progress", value: stats.value.percent ?? "—", unit: stats.value.percent === null ? "" : "%", foot: `${stats.value.done ?? 0} of ${(stats.value.total ?? 0) - (stats.value.cancelled ?? 0)} tasks done` },
  { label: "Open tasks", value: stats.value.open ?? 0, unit: "", foot: `${stats.value.in_progress ?? 0} in progress or review` },
  { label: "Overdue", value: stats.value.overdue ?? 0, unit: "", foot: "Open tasks past their due date", color: stats.value.overdue ? "error" : null },
  { label: "Blocked", value: stats.value.blocked ?? 0, unit: "", foot: "Waiting on unfinished tasks", color: stats.value.blocked ? "warning" : null },
  { label: "Schedule", ...endStat.value },
]);

// Share of each task state, for the stacked bar.
const breakdown = computed(() => {
  const total = stats.value.total || 0;
  const waiting = Math.max((stats.value.open ?? 0) - (stats.value.in_progress ?? 0), 0);

  return [
    { key: "done", label: "Done", value: stats.value.done ?? 0, color: "success" },
    { key: "in_progress", label: "In progress / review", value: stats.value.in_progress ?? 0, color: "info" },
    { key: "waiting", label: "Not started", value: waiting, color: "secondary" },
    { key: "cancelled", label: "Cancelled", value: stats.value.cancelled ?? 0, color: "error" },
  ].map((item) => ({ ...item, share: total ? (item.value * 100) / total : 0 }));
});

const fields = computed(() => [
  { label: "Manager", value: props.project.manager?.name ?? "—" },
  { label: "Company", value: props.project.company?.name ?? "—" },
  { label: "Department", value: props.project.department?.name ?? "—" },
  { label: "Branch", value: props.project.branch?.name ?? "—" },
  { label: "Planned", value: `${shortDate(props.project.planned_start_date) ?? "—"} → ${shortDate(props.project.planned_end_date) ?? "—"}` },
  {
    label: "Actual",
    value: props.project.actual_start_date
      ? `${shortDate(props.project.actual_start_date)} → ${shortDate(props.project.actual_end_date) ?? "ongoing"}`
      : "Not started",
  },
]);

// Open tasks per person, scaled to the busiest one.
const workload = computed(() => {
  const byEmployee = Object.fromEntries((props.project.member_stats ?? []).map((row) => [row.employee_id, row]));
  const rows = people.value.map((person) => ({ person, stats: byEmployee[person.id] ?? { open: 0, done: 0, overdue: 0 } }));
  const busiest = Math.max(1, ...rows.map((row) => row.stats.open));

  return rows.map((row) => ({ ...row, share: (row.stats.open * 100) / busiest }));
});

const recentActivities = computed(() => (projectStore.activities.data ?? []).slice(0, 5));

// The next open milestones by target date.
const upcomingMilestones = computed(() =>
  projectStore.milestones.filter((milestone) => milestone.project_id === props.project.id && !milestone.is_completed).slice(0, 4),
);
const milestoneHint = (milestone) => {
  const days = daysUntil(milestone.due_date);
  if (days === null) return { text: "No date", color: "secondary" };
  if (days < 0) return { text: `${-days}d late`, color: "error" };

  return { text: days === 0 ? "Today" : `${days}d`, color: days <= 7 ? "warning" : "secondary" };
};
onMounted(() => projectStore.fetchMilestones(props.project.id));

const saveDescription = (value, resolve, reject) =>
  projectStore.patch(props.project, { description: value || null }).then(resolve, reject);
</script>

<template>
  <div class="d-flex flex-column gap-3">
    <div class="stat-grid">
      <VCard v-for="card in statCards" :key="card.label" class="pa-4">
        <div class="stat-label">{{ card.label }}</div>
        <div class="d-flex align-baseline gap-1 my-1">
          <span class="stat-value" :class="card.color ? `text-${card.color}` : 'text-high-emphasis'">{{ card.value }}</span>
          <span class="text-caption text-medium-emphasis">{{ card.unit }}</span>
        </div>
        <div class="text-caption text-medium-emphasis">{{ card.foot }}</div>
      </VCard>
    </div>

    <div class="overview-columns">
      <div class="d-flex flex-column gap-3 min-w-0">
        <ProjectSummaryCard :project-id="props.project.id" />

        <VCard>
          <VCardText>
            <div class="d-flex align-center gap-2 mb-3">
              <h6 class="text-h6">About this project</h6>
              <VChip v-if="props.project.department" size="x-small" variant="tonal">{{ props.project.department.name }}</VChip>
              <VSpacer />
              <VBtn v-if="props.canEdit" variant="text" size="small" @click="emit('go', 'settings')">Edit</VBtn>
            </div>
            <InlineEditText
              :model-value="props.project.description"
              :editable="props.canEdit"
              multiline
              placeholder="Describe the goal, scope and anything the team should know…"
              empty-text="No description yet."
              display-class="text-body-1 description"
              @save="saveDescription"
            />
            <div class="field-grid mt-4 pt-4">
              <div v-for="field in fields" :key="field.label">
                <div class="field-label">{{ field.label }}</div>
                <div class="text-body-2 font-weight-medium text-high-emphasis">{{ field.value }}</div>
              </div>
            </div>
          </VCardText>
        </VCard>

        <VCard>
          <VCardText>
            <div class="d-flex align-center gap-2 mb-3">
              <h6 class="text-h6">Task breakdown</h6>
              <span class="text-caption text-medium-emphasis">{{ stats.total ?? 0 }} task{{ stats.total === 1 ? "" : "s" }}, archived ones left out</span>
              <VSpacer />
              <VBtn variant="text" size="small" @click="emit('go', 'tasks')">View tasks</VBtn>
            </div>
            <div v-if="stats.total" class="stacked-bar mb-4">
              <div
                v-for="item in breakdown.filter((part) => part.value)"
                :key="item.key"
                :class="`bg-${item.color}`"
                :style="{ inlineSize: `${item.share}%` }"
              />
            </div>
            <div class="breakdown-grid">
              <div v-for="item in breakdown" :key="item.key" class="d-flex align-center gap-2">
                <VIcon icon="tabler-circle-filled" :color="item.color" size="10" />
                <span class="text-body-2 flex-grow-1">{{ item.label }}</span>
                <span class="font-mono text-body-2 font-weight-medium">{{ item.value }}</span>
              </div>
            </div>
          </VCardText>
        </VCard>
        <ProjectDependencies :project="props.project" />
      </div>

      <div class="d-flex flex-column gap-3 min-w-0">
        <VCard>
          <VCardItem class="py-3">
            <VCardTitle class="text-h6">Health</VCardTitle>
            <template #append>
              <VChip v-if="health" size="small" :color="health.color" variant="tonal">{{ health.label }}</VChip>
            </template>
          </VCardItem>
          <VDivider />
          <VList v-if="health" density="compact" class="py-1">
            <VListItem v-for="reason in health.details" :key="reason.code + reason.message">
              <template #prepend>
                <VIcon
                  :icon="reason.severity === 'on_track' ? 'tabler-circle-check' : reason.severity === 'off_track' ? 'tabler-alert-octagon' : 'tabler-alert-triangle'"
                  :color="reason.severity === 'on_track' ? 'success' : reason.severity === 'off_track' ? 'error' : 'warning'"
                  size="18"
                  class="me-2"
                />
              </template>
              <VListItemTitle class="text-body-2 text-wrap">{{ reason.message }}</VListItemTitle>
            </VListItem>
          </VList>
          <VCardText v-else class="text-body-2 text-medium-emphasis">
            Health is shown for open projects only.
          </VCardText>
        </VCard>

        <VCard>
          <VCardItem class="py-3">
            <VCardTitle class="text-h6">Milestones</VCardTitle>
            <VCardSubtitle>
              {{ props.project.milestone_stats?.completed ?? 0 }} of {{ props.project.milestone_stats?.total ?? 0 }} completed
            </VCardSubtitle>
            <template #append>
              <VBtn variant="text" size="small" @click="emit('go', 'milestones')">View all</VBtn>
            </template>
          </VCardItem>
          <VDivider />
          <div v-for="milestone in upcomingMilestones" :key="milestone.id" class="workload-row">
            <div class="d-flex align-center gap-2 mb-1">
              <VIcon icon="tabler-flag" size="16" :color="milestone.is_overdue ? 'error' : 'primary'" />
              <span class="text-body-2 font-weight-medium text-truncate flex-grow-1">{{ milestone.name }}</span>
              <span class="font-mono text-caption" :class="`text-${milestoneHint(milestone).color}`">{{ milestoneHint(milestone).text }}</span>
            </div>
            <VProgressLinear :model-value="milestone.task_stats?.percent ?? 0" :color="milestone.is_overdue ? 'error' : 'primary'" height="5" rounded />
          </div>
          <VCardText v-if="!upcomingMilestones.length" class="text-body-2 text-medium-emphasis">
            {{ props.project.milestone_stats?.total ? "Every milestone is completed." : "No milestones yet." }}
          </VCardText>
        </VCard>

        <VCard>
          <VCardItem class="py-3">
            <VCardTitle class="text-h6">Workload</VCardTitle>
            <VCardSubtitle>Open tasks assigned in this project</VCardSubtitle>
            <template #append>
              <AvatarStack :people="people" :max="4" />
            </template>
          </VCardItem>
          <VDivider />
          <div v-for="row in workload" :key="row.person.id" class="workload-row">
            <div class="d-flex align-center gap-2 mb-1">
              <VAvatar :color="avatarColor(row.person.id)" variant="tonal" size="24">
                <span class="avatar-initials">{{ initials(row.person.name) }}</span>
              </VAvatar>
              <span class="text-body-2 font-weight-medium text-truncate flex-grow-1">{{ row.person.name }}</span>
              <span v-if="row.stats.overdue" class="text-caption text-error">{{ row.stats.overdue }} overdue</span>
              <span class="font-mono text-caption">{{ row.stats.open }} open</span>
            </div>
            <VProgressLinear :model-value="row.share" :color="row.stats.overdue ? 'warning' : 'primary'" height="5" rounded />
          </div>
          <VCardText v-if="!workload.length" class="text-body-2 text-medium-emphasis">No people on this project yet.</VCardText>
        </VCard>

        <VCard>
          <VCardItem class="py-3">
            <VCardTitle class="text-h6">Recent activity</VCardTitle>
            <template #append>
              <VBtn variant="text" size="small" @click="emit('go', 'activity')">View all</VBtn>
            </template>
          </VCardItem>
          <VDivider />
          <div v-for="activity in recentActivities" :key="activity.id" class="activity-row">
            <VAvatar :color="avatarColor(activity.user?.id)" variant="tonal" size="24">
              <span class="avatar-initials">{{ initials(activity.user?.name ?? "System") }}</span>
            </VAvatar>
            <div class="text-body-2 min-w-0">
              <span class="font-weight-medium text-high-emphasis">{{ activity.user?.name ?? "System" }}</span>
              {{ eventOf(activity).label }}
              <span class="text-disabled">
                · {{ timeAgo(activity.created_at) }}
                <VTooltip activator="parent">{{ formatDateTime(activity.created_at) }}</VTooltip>
              </span>
              <div v-for="line in describeChanges(activity.changes).slice(0, 2)" :key="line" class="text-caption text-medium-emphasis text-truncate">
                {{ line }}
              </div>
            </div>
          </div>
          <VCardText v-if="!recentActivities.length" class="text-body-2 text-medium-emphasis">No activity yet.</VCardText>
        </VCard>
      </div>
    </div>
  </div>
</template>

<style scoped>
.stat-grid {
  display: grid;
  gap: 12px;
  grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
}

.stat-label,
.field-label {
  color: rgba(var(--v-theme-on-surface), 0.55);
  font-size: 11px;
  font-weight: 600;
  letter-spacing: 0.05em;
  text-transform: uppercase;
}

.stat-value {
  font-family: var(--font-mono);
  font-size: 22px;
  font-weight: 600;
  line-height: 1.2;
}

.overview-columns {
  display: grid;
  align-items: start;
  gap: 12px;
  grid-template-columns: minmax(0, 1.5fr) minmax(0, 1fr);
}

@media (max-width: 1099px) {
  .overview-columns {
    grid-template-columns: minmax(0, 1fr);
  }
}

.field-grid {
  display: grid;
  border-block-start: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  gap: 12px;
  grid-template-columns: repeat(auto-fit, minmax(160px, 1fr));
}

.stacked-bar {
  display: flex;
  overflow: hidden;
  border-radius: 4px;
  block-size: 8px;
  gap: 2px;
}

.breakdown-grid {
  display: grid;
  gap: 8px 24px;
  grid-template-columns: repeat(auto-fit, minmax(190px, 1fr));
}

.workload-row {
  border-block-end: 1px solid rgba(var(--v-border-color), 0.07);
  padding-block: 10px;
  padding-inline: 16px;
}

.activity-row {
  display: flex;
  align-items: flex-start;
  gap: 10px;
  padding-block: 8px;
  padding-inline: 16px;
}

.avatar-initials {
  font-size: 10px;
  font-weight: 600;
}

:deep(.description) {
  white-space: pre-line;
}
</style>

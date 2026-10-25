<script setup>
import { usePermissionStore } from "@/store/Permission.js";
import { projectStatus, useProjectStore } from "@/store/features/project/Project.js";
import { useTaskStore } from "@/store/features/task/Task.js";
import AvatarStack from "@/views/pages/project/project/AvatarStack.vue";
import MeetingList from "@/views/pages/meeting/meeting/MeetingList.vue";
import ProjectActivity from "@/views/pages/project/project/ProjectActivity.vue";
import ProjectBudget from "@/views/pages/project/project/ProjectBudget.vue";
import ProjectHealthPill from "@/views/pages/project/project/ProjectHealthPill.vue";
import ProjectMembers from "@/views/pages/project/project/ProjectMembers.vue";
import ProjectMilestones from "@/views/pages/project/project/ProjectMilestones.vue";
import ProjectOverview from "@/views/pages/project/project/ProjectOverview.vue";
import ProjectSettings from "@/views/pages/project/project/ProjectSettings.vue";
import ProjectStatusPill from "@/views/pages/project/project/ProjectStatusPill.vue";
import { badgeStyle, badgeText, shortDate } from "@/views/pages/project/project/projectDisplay.js";
import TaskList from "@/views/pages/task/task/TaskList.vue";
import { timeAgo } from "@/views/pages/task/task/taskDisplay.js";

const props = defineProps({
  projectId: { type: [String, Number], required: true },
});

const route = useRoute();
const router = useRouter();
const permission = usePermissionStore();
const projectPermission = computed(() => permission.getPermission.project);
const taskPermission = computed(() => permission.getPermission.task);
const meetingPermission = computed(() => permission.getPermission.meeting);
const budgetPermission = computed(() => permission.getPermission.projectBudget);

const projectStore = useProjectStore();
const taskStore = useTaskStore();
const project = computed(() => projectStore.project);

// Breadcrumb: "… / {name}  CODE".
const { setPageCrumb } = usePageCrumb();
watch(project, (value) => setPageCrumb(value?.name, value?.code), { immediate: true });
const notFound = ref(false);

const isArchived = computed(() => !!project.value?.archived_at);
const canEdit = computed(() => !!(projectPermission.value?.edit && project.value?.abilities?.manage && !isArchived.value));
const canAddTask = computed(() => taskPermission.value?.create && !isArchived.value && !["completed", "cancelled"].includes(project.value?.status?.value));
const people = computed(() => [project.value?.manager, ...(project.value?.members ?? [])].filter(Boolean));
const stats = computed(() => project.value?.task_stats ?? {});

// Task tabs show the project's tasks in one layout each.
const TASK_TABS = { board: "board", tasks: "list", timeline: "timeline" };
const tabs = computed(() => [
  { value: "overview", title: "Overview" },
  { value: "board", title: "Board" },
  { value: "tasks", title: "Tasks" },
  { value: "timeline", title: "Timeline" },
  { value: "milestones", title: "Plan", count: project.value?.milestone_stats?.total },
  ...(budgetPermission.value?.access ? [{ value: "budget", title: "Budget" }] : []),
  ...(meetingPermission.value?.access ? [{ value: "meetings", title: "Meetings" }] : []),
  { value: "members", title: "Members", count: people.value.length },
  { value: "activity", title: "Activity", count: projectStore.activities.meta?.total },
  { value: "settings", title: "Settings" },
]);
const tab = computed({
  get: () => (tabs.value.some((item) => item.value === route.query.tab) ? route.query.tab : "overview"),
  set: (value) =>
    router.replace({ query: { ...route.query, tab: value === "overview" ? undefined : value, task: undefined, milestone: undefined } }),
});
const taskLayout = computed(() => TASK_TABS[tab.value] ?? null);

const headerMeta = computed(() => {
  const value = project.value;
  if (!value) return "";

  return [
    value.department?.name,
    value.manager ? `Managed by ${value.manager.name}` : null,
    value.planned_start_date || value.planned_end_date
      ? `${shortDate(value.planned_start_date) ?? "—"} → ${shortDate(value.planned_end_date) ?? "—"}`
      : null,
    `Updated ${timeAgo(value.updated_at)}`,
  ]
    .filter(Boolean)
    .join(" · ");
});

const progressColor = computed(() => {
  if (stats.value.percent >= 100) return "success";

  return stats.value.overdue ? "warning" : "primary";
});

// "Tasks" on a milestone opens the task list filtered to it.
const openMilestoneTasks = (milestone) =>
  router.replace({ query: { ...route.query, tab: "tasks", task: undefined, milestone: milestone.id } });

const addTask = async () => {
  if (!taskLayout.value) tab.value = "tasks";
  await nextTick();
  taskStore.openQuickCreate();
};

const load = async () => {
  notFound.value = false;
  try {
    await projectStore.fetchProject(props.projectId);
    await projectStore.fetchActivities(props.projectId);
  } catch {
    notFound.value = true;
  }
};

const copyLink = async () => {
  await navigator.clipboard?.writeText(window.location.href);
  succesAlert("Link copied.");
};

onMounted(load);
watch(() => props.projectId, load);
</script>

<template>
  <div>
    <VCard v-if="projectStore.isProjectLoading && !project">
      <VSkeletonLoader type="heading, subtitle, paragraph, table-row@3" />
    </VCard>

    <VCard v-else-if="notFound" class="text-center pa-10">
      <VAvatar color="warning" variant="tonal" size="64" class="mb-4">
        <VIcon icon="tabler-lock-question" size="32" />
      </VAvatar>
      <h5 class="text-h5 mb-1">Project unavailable</h5>
      <p class="text-medium-emphasis mb-4">This project does not exist, or you do not have access to it.</p>
      <VBtn :to="{ name: 'project-project' }" prepend-icon="tabler-arrow-left">Back to projects</VBtn>
    </VCard>

    <template v-else-if="project">
      <VCard class="mb-3 project-header">
        <div class="d-flex flex-wrap align-start gap-4 pa-4 pb-3">
          <span class="code-badge" :style="badgeStyle(project)">{{ badgeText(project) }}</span>

          <div class="flex-grow-1 min-w-0" style="flex-basis: 16rem">
            <div class="d-flex flex-wrap align-center gap-2 mb-1">
              <h1 class="project-title text-high-emphasis">{{ project.name }}</h1>
              <VMenu v-if="canEdit && project.allowed_statuses?.length">
                <template #activator="{ props: menuProps }">
                  <ProjectStatusPill v-bind="menuProps" :status="project.status" clickable />
                </template>
                <VList density="compact">
                  <VListSubheader>Move to</VListSubheader>
                  <VListItem v-for="option in project.allowed_statuses" :key="option.value" @click="projectStore.changeStatus(project, option)">
                    <template #prepend>
                      <VIcon :icon="projectStatus(option.value).icon" :color="projectStatus(option.value).color" size="18" class="me-2" />
                    </template>
                    <VListItemTitle>{{ option.label }}</VListItemTitle>
                  </VListItem>
                </VList>
              </VMenu>
              <ProjectStatusPill v-else :status="project.status" />
              <ProjectHealthPill :project="project" />
              <VChip v-if="isArchived" size="x-small" variant="outlined" prepend-icon="tabler-archive">Archived</VChip>
            </div>
            <div class="text-body-2 text-medium-emphasis">
              <span class="font-mono">{{ project.code }}</span> · {{ headerMeta }}
            </div>
          </div>

          <div class="header-progress">
            <div class="d-flex align-baseline gap-2 mb-1">
              <span class="progress-value">{{ stats.percent === null || stats.percent === undefined ? "—" : `${stats.percent}%` }}</span>
              <span class="text-caption text-medium-emphasis">
                {{ stats.done ?? 0 }} of {{ (stats.total ?? 0) - (stats.cancelled ?? 0) }} tasks done
              </span>
            </div>
            <VProgressLinear :model-value="stats.percent ?? 0" :color="progressColor" height="6" rounded />
          </div>

          <div class="d-flex align-center gap-2">
            <AvatarStack :people="people" :max="4" size="28" class="me-1" />
            <VBtn variant="outlined" color="secondary" density="compact" prepend-icon="tabler-link" @click="copyLink">Share</VBtn>
            <VBtn variant="outlined" color="secondary" density="compact" prepend-icon="tabler-settings" @click="tab = 'settings'">Settings</VBtn>
            <VBtn v-if="canAddTask" density="compact" prepend-icon="tabler-plus" @click="addTask">Add task</VBtn>
          </div>
        </div>

        <VTabs v-model="tab" density="compact" class="px-2 project-tabs">
          <VTab v-for="item in tabs" :key="item.value" :value="item.value">
            {{ item.title }}
            <span v-if="item.count !== undefined && item.count !== null" class="tab-count">{{ item.count }}</span>
          </VTab>
        </VTabs>
      </VCard>

      <VAlert v-if="isArchived" type="info" variant="tonal" density="compact" class="mb-3" icon="tabler-archive">
        Archived {{ timeAgo(project.archived_at) }}<template v-if="project.archivedBy"> by {{ project.archivedBy.name }}</template>.
        Archived projects are read-only; their tasks are kept as they are.
      </VAlert>

      <ProjectOverview v-if="tab === 'overview'" :project="project" :can-edit="canEdit" @go="tab = $event" />
      <TaskList v-else-if="taskLayout" :key="`${project.id}-${route.query.milestone ?? ''}`" :project-id="project.id" :layout-lock="taskLayout" />
      <ProjectBudget v-else-if="tab === 'budget'" :project="project" @changed="projectStore.refreshProject()" />
      <MeetingList v-else-if="tab === 'meetings'" :key="`meetings-${project.id}`" :project-id="project.id" />
      <ProjectMilestones v-else-if="tab === 'milestones'" :project="project" :can-edit="canEdit" @open-tasks="openMilestoneTasks" />
      <ProjectMembers v-else-if="tab === 'members'" :project="project" :can-edit="canEdit" />
      <ProjectActivity v-else-if="tab === 'activity'" :project="project" />
      <ProjectSettings v-else-if="tab === 'settings'" :project="project" :can-edit="canEdit" />
    </template>
  </div>
</template>

<style scoped>
.code-badge {
  display: flex;
  flex: 0 0 auto;
  align-items: center;
  justify-content: center;
  border-radius: 10px;
  block-size: 42px;
  font-family: var(--font-mono);
  font-size: 13px;
  font-weight: 600;
  inline-size: 42px;
}

.project-title {
  font-size: 1.25rem;
  font-weight: 700;
  letter-spacing: -0.015em;
  line-height: 1.3;
}

.header-progress {
  flex: 0 0 13rem;
}

.progress-value {
  font-family: var(--font-mono);
  font-size: 18px;
  font-weight: 600;
}

.project-tabs {
  border-block-start: 1px solid rgba(var(--v-border-color), 0.07);
}

.tab-count {
  border-radius: 10px;
  background: rgba(var(--v-theme-on-surface), 0.06);
  font-family: var(--font-mono);
  font-size: 10.5px;
  margin-inline-start: 6px;
  padding-block: 0;
  padding-inline: 6px;
}
</style>

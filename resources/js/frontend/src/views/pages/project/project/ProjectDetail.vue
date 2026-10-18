<script setup>
import { usePermissionStore } from "@/store/Permission.js";
import { projectStatus, useProjectStore } from "@/store/features/project/Project.js";
import EmployeePicker from "@/views/pages/task/task/EmployeePicker.vue";
import InlineEditText from "@/views/pages/task/task/InlineEditText.vue";
import TaskList from "@/views/pages/task/task/TaskList.vue";
import ProjectForm from "@/views/pages/project/project/ProjectForm.vue";
import ProjectProgress from "@/views/pages/project/project/ProjectProgress.vue";
import {
  avatarColor,
  dueHint,
  formatDate,
  formatDateTime,
  initials,
  timeAgo,
} from "@/views/pages/task/task/taskDisplay.js";

const props = defineProps({
  projectId: { type: [String, Number], required: true },
});

const permission = usePermissionStore();
const projectPermission = computed(() => permission.getPermission.project);

const projectStore = useProjectStore();
const project = computed(() => projectStore.project);

// Breadcrumb: "… / {name}  CODE".
const { setPageCrumb } = usePageCrumb();
watch(project, (value) => setPageCrumb(value?.name, value?.code), { immediate: true });
const activities = computed(() => projectStore.activities);
const notFound = ref(false);

const isArchived = computed(() => !!project.value?.archived_at);
const canEdit = computed(() => projectPermission.value?.edit && project.value?.abilities?.manage && !isArchived.value);
const status = computed(() => projectStatus(project.value?.status?.value));
const endHint = computed(() =>
  project.value
    ? dueHint({ due_date: project.value.planned_end_date, status: { category: ["completed", "cancelled"].includes(project.value.status?.value) ? "done" : "open" } })
    : null,
);
const people = computed(() => [project.value?.manager, ...(project.value?.members ?? [])].filter(Boolean));

const FIGURES = [
  { key: "open", label: "Open", icon: "tabler-circle-dashed", color: "secondary" },
  { key: "in_progress", label: "In progress", icon: "tabler-progress", color: "info" },
  { key: "done", label: "Done", icon: "tabler-circle-check", color: "success" },
  { key: "overdue", label: "Overdue", icon: "tabler-alarm", color: "error" },
  { key: "blocked", label: "Blocked", icon: "tabler-lock", color: "warning" },
  { key: "cancelled", label: "Cancelled", icon: "tabler-circle-x", color: "secondary" },
];

const EVENTS = {
  created: { label: "created the project", icon: "tabler-plus", color: "primary" },
  updated: { label: "updated the project", icon: "tabler-edit", color: "info" },
  status_changed: { label: "changed the status", icon: "tabler-arrows-exchange", color: "primary" },
  completed: { label: "completed the project", icon: "tabler-circle-check", color: "success" },
  cancelled: { label: "cancelled the project", icon: "tabler-circle-x", color: "error" },
  reopened: { label: "reopened the project", icon: "tabler-rotate", color: "warning" },
  archived: { label: "archived the project", icon: "tabler-archive", color: "secondary" },
  restored: { label: "restored the project", icon: "tabler-restore", color: "success" },
  member_added: { label: "added members", icon: "tabler-user-plus", color: "info" },
  member_removed: { label: "removed members", icon: "tabler-user-minus", color: "warning" },
};
const eventOf = (activity) => EVENTS[activity.event] ?? { label: activity.event, icon: "tabler-point", color: "secondary" };

const FIELD_LABELS = {
  name: "Name",
  description: "Description",
  manager_id: "Manager",
  planned_start_date: "Planned start",
  planned_end_date: "Planned end",
  status: "Status",
  employees: "People",
};
const describeValue = (field, value) => {
  if (value === null || value === undefined || value === "") return "none";
  if (Array.isArray(value)) return value.map((item) => item?.name ?? item).join(", ");
  if (typeof value === "object") return value.name ?? "—";
  if (field.endsWith("date")) return formatDate(value);
  const text = String(value);

  return text.length > 80 ? `${text.slice(0, 80)}…` : text;
};
const describeChanges = (changes) =>
  Object.entries(changes ?? {})
    .filter(([field]) => FIELD_LABELS[field])
    .map(([field, change]) =>
      field === "employees"
        ? describeValue(field, change.to ?? change.from)
        : `${FIELD_LABELS[field]}: ${describeValue(field, change.from)} → ${describeValue(field, change.to)}`,
    );

const save = (changes) => projectStore.patch(project.value, changes).catch(() => {});
const saveName = (value, resolve, reject) => {
  if (!value) {
    errorAlert("A project needs a name.");
    reject();

    return;
  }
  projectStore.patch(project.value, { name: value }).then(resolve, reject);
};
const saveDescription = (value, resolve, reject) =>
  projectStore.patch(project.value, { description: value || null }).then(resolve, reject);

const load = async () => {
  notFound.value = false;
  try {
    await projectStore.fetchProject(props.projectId);
    await projectStore.fetchActivities(props.projectId);
  } catch (error) {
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
      <VCard class="mb-4">
        <VCardText>
          <div class="d-flex flex-wrap align-center gap-1 text-body-2 text-medium-emphasis mb-2">
            <RouterLink :to="{ name: 'project-project' }" class="text-medium-emphasis">Projects</RouterLink>
            <VIcon icon="tabler-chevron-right" size="14" />
            <span class="text-high-emphasis">{{ project.code }}</span>
          </div>

          <div class="d-flex flex-wrap align-start gap-4">
            <div class="flex-grow-1" style="min-inline-size: 0">
              <InlineEditText
                :model-value="project.name"
                :editable="!!canEdit"
                display-class="text-h4 text-wrap mb-3"
                placeholder="Project name"
                @save="saveName"
              />
              <div class="d-flex flex-wrap align-center gap-2">
                <VMenu v-if="canEdit && project.allowed_statuses?.length">
                  <template #activator="{ props: menuProps }">
                    <VChip v-bind="menuProps" :color="status.color" variant="tonal" :prepend-icon="status.icon" append-icon="tabler-chevron-down">
                      {{ project.status?.label }}
                    </VChip>
                  </template>
                  <VList density="compact">
                    <VListSubheader>Move to</VListSubheader>
                    <VListItem
                      v-for="option in project.allowed_statuses"
                      :key="option.value"
                      @click="projectStore.changeStatus(project, option)"
                    >
                      <template #prepend>
                        <VIcon :icon="projectStatus(option.value).icon" :color="projectStatus(option.value).color" size="18" class="me-2" />
                      </template>
                      <VListItemTitle>{{ option.label }}</VListItemTitle>
                    </VListItem>
                  </VList>
                </VMenu>
                <VChip v-else :color="status.color" variant="tonal" :prepend-icon="status.icon">
                  {{ project.status?.label }}
                </VChip>
                <VChip v-if="endHint" :color="endHint.color" variant="outlined" prepend-icon="tabler-flag-3">
                  {{ endHint.text.replace("Due", "Ends").replace("overdue", "past the planned end") }}
                </VChip>
                <span class="text-body-2 text-medium-emphasis ms-1">
                  Created by {{ project.createdBy?.name ?? "system" }} {{ timeAgo(project.created_at) }}
                  · updated {{ timeAgo(project.updated_at) }}
                </span>
              </div>
            </div>

            <div class="d-flex align-center gap-2">
              <VBtn v-if="canEdit" variant="outlined" prepend-icon="tabler-pencil" @click="projectStore.edit(project)">
                Edit
              </VBtn>
              <VMenu location="bottom end">
                <template #activator="{ props: menuProps }">
                  <IconBtn v-bind="menuProps" aria-label="More actions">
                    <VIcon icon="tabler-dots-vertical" />
                  </IconBtn>
                </template>
                <VList density="compact">
                  <VListItem prepend-icon="tabler-link" title="Copy link" @click="copyLink" />
                  <VListItem
                    v-if="projectPermission?.delete && project.abilities?.manage && !isArchived"
                    prepend-icon="tabler-archive"
                    title="Archive…"
                    base-color="error"
                    @click="projectStore.archive(project)"
                  />
                </VList>
              </VMenu>
            </div>
          </div>
        </VCardText>
      </VCard>

      <VAlert v-if="isArchived" type="info" variant="tonal" class="mb-4" icon="tabler-archive">
        <div class="d-flex flex-wrap align-center gap-2">
          <span>
            Archived {{ timeAgo(project.archived_at) }}
            <template v-if="project.archivedBy">by {{ project.archivedBy.name }}</template>.
            Archived projects are read-only; their tasks are kept as they are.
          </span>
          <VSpacer />
          <VBtn
            v-if="projectPermission?.delete && project.abilities?.manage"
            size="small"
            color="success"
            prepend-icon="tabler-restore"
            @click="projectStore.restore(project)"
          >
            Restore
          </VBtn>
        </div>
      </VAlert>

      <VRow class="mb-1">
        <VCol cols="12" md="8">
          <VCard class="mb-4">
            <VCardItem>
              <VCardTitle>Progress</VCardTitle>
              <VCardSubtitle class="text-wrap">Done tasks out of all tasks except cancelled ones. Archived tasks are not counted.</VCardSubtitle>
            </VCardItem>
            <VCardText>
              <ProjectProgress :stats="project.task_stats" class="mb-5" />
              <div class="figures">
                <div v-for="figure in FIGURES" :key="figure.key" class="figure">
                  <VAvatar :color="figure.color" variant="tonal" rounded size="34">
                    <VIcon :icon="figure.icon" size="20" />
                  </VAvatar>
                  <div>
                    <div class="text-h6 lh-1">{{ project.task_stats?.[figure.key] ?? 0 }}</div>
                    <div class="text-caption text-medium-emphasis">{{ figure.label }}</div>
                  </div>
                </div>
              </div>
            </VCardText>
          </VCard>

          <VCard>
            <VCardItem>
              <VCardTitle>About</VCardTitle>
            </VCardItem>
            <VCardText>
              <InlineEditText
                :model-value="project.description"
                :editable="!!canEdit"
                multiline
                placeholder="Describe the goal, scope and anything the team should know…"
                empty-text="No description yet."
                display-class="text-body-1 description"
                @save="saveDescription"
              />
            </VCardText>
          </VCard>
        </VCol>

        <VCol cols="12" md="4">
          <VCard class="mb-4">
            <VCardItem>
              <VCardTitle>Details</VCardTitle>
            </VCardItem>
            <VCardText class="details">
              <div class="details__label">Manager</div>
              <div>
                <EmployeePicker
                  v-if="canEdit"
                  :model-value="project.manager_id"
                  :known="people"
                  :clearable="false"
                  density="compact"
                  @update:model-value="$event && $event !== project.manager_id && save({ manager_id: $event })"
                />
                <div v-else-if="project.manager" class="d-flex align-center gap-2">
                  <VAvatar :color="avatarColor(project.manager.id)" variant="tonal" size="28">
                    <span class="text-caption">{{ initials(project.manager.name) }}</span>
                  </VAvatar>
                  {{ project.manager.name }}
                </div>
              </div>

              <div class="details__label">Members</div>
              <div>
                <EmployeePicker
                  v-if="canEdit"
                  :model-value="(project.members ?? []).map((member) => member.id)"
                  multiple
                  :known="people"
                  :exclude-ids="[project.manager_id]"
                  placeholder="Add people"
                  density="compact"
                  @update:model-value="save({ member_ids: $event })"
                />
                <span v-else-if="!project.members?.length" class="text-disabled">None</span>
                <VChip v-for="member in canEdit ? [] : project.members" :key="member.id" size="small" class="me-1 mb-1">
                  {{ member.name }}
                </VChip>
              </div>

              <div class="details__label">Planned</div>
              <div>
                <template v-if="canEdit">
                  <AppDateTimePicker
                    :model-value="project.planned_start_date"
                    density="compact"
                    placeholder="Start"
                    clearable
                    class="mb-2"
                    :config="{ dateFormat: 'Y-m-d' }"
                    @update:model-value="($event || null) !== project.planned_start_date && save({ planned_start_date: $event || null })"
                  />
                  <AppDateTimePicker
                    :model-value="project.planned_end_date"
                    density="compact"
                    placeholder="End"
                    clearable
                    :config="{ dateFormat: 'Y-m-d', minDate: project.planned_start_date || null }"
                    @update:model-value="($event || null) !== project.planned_end_date && save({ planned_end_date: $event || null })"
                  />
                </template>
                <span v-else>
                  {{ project.planned_start_date ? formatDate(project.planned_start_date) : "—" }}
                  → {{ project.planned_end_date ? formatDate(project.planned_end_date) : "—" }}
                </span>
              </div>

              <div class="details__label">Actual</div>
              <div class="text-body-2">
                <template v-if="project.actual_start_date">
                  Started {{ formatDate(project.actual_start_date) }}
                  <template v-if="project.actual_end_date"><br>Closed {{ formatDate(project.actual_end_date) }}</template>
                </template>
                <span v-else class="text-disabled">Not started</span>
              </div>

              <div class="details__label">Organization</div>
              <div class="text-body-2">
                <div class="d-flex align-start gap-1">
                  <VIcon icon="tabler-building" size="16" class="mt-1 text-medium-emphasis" />
                  <span>
                    {{ project.company?.name }}
                    <template v-if="project.department || project.branch">
                      <br>{{ [project.department?.name, project.branch?.name].filter(Boolean).join(" · ") }}
                    </template>
                  </span>
                </div>
                <div class="text-caption text-disabled mt-1">Taken from the manager when the project was created.</div>
              </div>
            </VCardText>
          </VCard>

          <VCard>
            <VCardItem>
              <VCardTitle>Activity</VCardTitle>
            </VCardItem>
            <VCardText>
              <VTimeline
                v-if="activities.data?.length"
                side="end"
                align="start"
                density="compact"
                truncate-line="both"
                line-inset="8"
              >
                <VTimelineItem
                  v-for="activity in activities.data"
                  :key="activity.id"
                  :dot-color="eventOf(activity).color"
                  size="small"
                  fill-dot
                >
                  <template #icon>
                    <VIcon :icon="eventOf(activity).icon" size="14" color="white" />
                  </template>
                  <div class="d-flex justify-space-between flex-wrap gap-x-4">
                    <span>
                      <span class="font-weight-medium text-high-emphasis">{{ activity.user?.name ?? "System" }}</span>
                      {{ eventOf(activity).label }}
                    </span>
                    <span class="text-caption text-disabled">
                      {{ timeAgo(activity.created_at) }}
                      <VTooltip activator="parent">{{ formatDateTime(activity.created_at) }}</VTooltip>
                    </span>
                  </div>
                  <div v-for="line in describeChanges(activity.changes)" :key="line" class="text-body-2 text-medium-emphasis">
                    {{ line }}
                  </div>
                  <VSheet v-if="activity.reason" rounded class="bg-var-theme-background text-body-2 pa-2 mt-1">
                    <VIcon icon="tabler-quote" size="14" class="me-1" />{{ activity.reason }}
                  </VSheet>
                </VTimelineItem>
              </VTimeline>
              <p v-else class="text-disabled mb-0">No activity yet.</p>
            </VCardText>
          </VCard>
        </VCol>
      </VRow>

      <TaskList :key="project.id" :project-id="project.id" />
      <ProjectForm />
    </template>
  </div>
</template>

<style scoped>
.figures {
  display: grid;
  gap: 16px;
  grid-template-columns: repeat(auto-fill, minmax(8.5rem, 1fr));
}

.figure {
  display: flex;
  align-items: center;
  gap: 10px;
}

.lh-1 {
  line-height: 1.1;
}

.details {
  display: grid;
  align-items: start;
  gap: 14px 12px;
  grid-template-columns: 6.5rem minmax(0, 1fr);
}

.details__label {
  color: rgba(var(--v-theme-on-surface), var(--v-medium-emphasis-opacity));
  font-size: 0.875rem;
  padding-block-start: 6px;
}

:deep(.description) {
  white-space: pre-line;
}
</style>

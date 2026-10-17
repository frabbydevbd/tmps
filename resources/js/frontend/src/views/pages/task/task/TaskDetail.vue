<script setup>
import { usePermissionStore } from "@/store/Permission.js";
import { priorityColor, useTaskStore } from "@/store/features/task/Task.js";
import TaskChecklistCard from "@/views/pages/task/task/TaskChecklistCard.vue";
import TaskDependenciesCard from "@/views/pages/task/task/TaskDependenciesCard.vue";
import TaskDuplicateDialog from "@/views/pages/task/task/TaskDuplicateDialog.vue";
import TaskRepeatCard from "@/views/pages/task/task/TaskRepeatCard.vue";
import TaskForm from "@/views/pages/task/task/TaskForm.vue";
import {
  avatarColor,
  dueHint,
  formatDate,
  formatDateTime,
  formatEstimate,
  initials,
  timeAgo,
} from "@/views/pages/task/task/taskDisplay.js";
import { onMounted, watch } from "vue";

const props = defineProps({
  taskId: { type: [String, Number], required: true },
});

const permission = usePermissionStore();
const taskPermission = computed(() => permission.getPermission.task);

const taskStore = useTaskStore();
const task = computed(() => taskStore.task);
const activities = computed(() => taskStore.activities);
const notFound = ref(false);
const isDuplicateOpen = ref(false);
const canSaveTemplate = computed(() => permission.getPermission.taskTemplate?.create);

const isArchived = computed(() => !!task.value?.archived_at);
const canManage = computed(() => task.value?.abilities?.manage && !isArchived.value);
const canTransition = computed(
  () =>
    taskPermission.value?.edit &&
    task.value?.abilities?.transition &&
    !isArchived.value &&
    task.value?.allowed_statuses?.length,
);
const progress = computed(() =>
  task.value?.progress?.total ? task.value.progress : null,
);
const canEditChecklist = computed(
  () => taskPermission.value?.edit && task.value?.abilities?.transition && !isArchived.value,
);
const canEditDependencies = computed(() => taskPermission.value?.edit && canManage.value);
const openBlockers = computed(() =>
  (task.value?.blocked_by ?? []).filter((blocker) => blocker.is_open),
);
const due = computed(() => dueHint(task.value));
const acceptanceItems = computed(() =>
  (task.value?.acceptance_criteria ?? "")
    .split("\n")
    .map((line) => line.trim())
    .filter(Boolean),
);

const EVENTS = {
  created: { label: "created the task", icon: "tabler-plus", color: "primary" },
  updated: { label: "updated the task", icon: "tabler-edit", color: "info" },
  status_changed: { label: "changed the status", icon: "tabler-arrows-exchange", color: "primary" },
  completed: { label: "completed the task", icon: "tabler-circle-check", color: "success" },
  cancelled: { label: "cancelled the task", icon: "tabler-circle-x", color: "error" },
  reopened: { label: "reopened the task", icon: "tabler-rotate", color: "warning" },
  archived: { label: "archived the task", icon: "tabler-archive", color: "secondary" },
  restored: { label: "restored the task", icon: "tabler-restore", color: "success" },
  member_added: { label: "added supporting members", icon: "tabler-user-plus", color: "info" },
  member_removed: { label: "removed supporting members", icon: "tabler-user-minus", color: "secondary" },
  follower_added: { label: "started following", icon: "tabler-bell", color: "info" },
  follower_removed: { label: "stopped following", icon: "tabler-bell-off", color: "secondary" },
  checklist_item_added: { label: "added a checklist item", icon: "tabler-list-check", color: "info" },
  checklist_item_completed: { label: "ticked off a checklist item", icon: "tabler-checkbox", color: "success" },
  checklist_item_reopened: { label: "unticked a checklist item", icon: "tabler-square", color: "warning" },
  checklist_item_renamed: { label: "renamed a checklist item", icon: "tabler-pencil", color: "info" },
  checklist_item_removed: { label: "removed a checklist item", icon: "tabler-list-details", color: "secondary" },
  tags_changed: { label: "changed the tags", icon: "tabler-tags", color: "info" },
  dependency_added: { label: "added a blocker", icon: "tabler-lock", color: "warning" },
  dependency_removed: { label: "removed a blocker", icon: "tabler-lock-open", color: "success" },
  duplicated: { label: "duplicated the task", icon: "tabler-copy", color: "info" },
  recurrence_set: { label: "made the task repeat", icon: "tabler-repeat", color: "primary" },
  recurrence_updated: { label: "changed the repeat settings", icon: "tabler-repeat", color: "info" },
  recurrence_stopped: { label: "stopped the repeat", icon: "tabler-repeat-off", color: "secondary" },
};
const eventOf = (activity) =>
  EVENTS[activity.event] ?? { label: activity.event, icon: "tabler-point", color: "secondary" };

const FIELD_LABELS = {
  title: "Title",
  description: "Description",
  acceptance_criteria: "Acceptance criteria",
  priority: "Priority",
  start_date: "Start date",
  due_date: "Due date",
  estimate_minutes: "Estimate",
  branch_id: "Branch",
  department_id: "Department",
  team_id: "Team",
  parent_id: "Parent task",
  assignee_id: "Assignee",
  task_status_id: "Status",
  employees: "People",
  checklist_item: "Item",
  tags: "Tags",
  depends_on: "Task",
  rule: "Repeat",
  copy: "Copy",
};
const SINGLE_VALUE_FIELDS = ["employees", "checklist_item", "depends_on", "rule", "copy"];
const PRIORITY_LABELS = { 1: "Low", 2: "Medium", 3: "High", 4: "Urgent" };

const describeValue = (field, value) => {
  if (value === null || value === undefined || value === "") return "none";
  if (Array.isArray(value)) {
    return value.length ? value.map((item) => item?.name ?? item).join(", ") : "none";
  }
  if (typeof value === "object") return value.name ?? "—";
  if (field === "priority") return PRIORITY_LABELS[value] ?? value;
  if (field === "estimate_minutes") return formatEstimate(value);
  if (field.endsWith("date")) return formatDate(value);
  const text = String(value);

  return text.length > 80 ? `${text.slice(0, 80)}…` : text;
};

const describeChanges = (changes) =>
  Object.entries(changes ?? {})
    .filter(([field]) => FIELD_LABELS[field])
    .map(([field, change]) => {
      if (SINGLE_VALUE_FIELDS.includes(field) && !(change.from && change.to)) {
        return describeValue(field, change.to ?? change.from);
      }

      return `${FIELD_LABELS[field]}: ${describeValue(field, change.from)} → ${describeValue(field, change.to)}`;
    });

const load = async () => {
  notFound.value = false;
  try {
    await taskStore.fetchTask(props.taskId);
    await taskStore.fetchActivities(props.taskId);
  } catch (error) {
    notFound.value = true;
  }
};

const addSubtask = () => {
  taskStore.create({
    company_id: task.value.company_id,
    branch_id: task.value.branch_id,
    department_id: task.value.department_id,
    team_id: task.value.team_id,
    parent_id: task.value.id,
  });
  taskStore.parentOptions = [
    { id: task.value.id, code: task.value.code, title: task.value.title },
  ];
};

const copyLink = async () => {
  await navigator.clipboard?.writeText(window.location.href);
  succesAlert("Link copied to clipboard.");
};

const loadMoreActivities = () => {
  taskStore.fetchActivities(props.taskId, (activities.value.meta?.current_page ?? 1) + 1);
};

onMounted(load);
watch(() => props.taskId, load);
</script>

<template>
  <div>
    <VCard v-if="taskStore.isTaskLoading && !task">
      <VSkeletonLoader type="heading, subtitle, paragraph, table-row@3" />
    </VCard>

    <VCard v-else-if="notFound" class="text-center pa-10">
      <VAvatar color="warning" variant="tonal" size="64" class="mb-4">
        <VIcon icon="tabler-lock-question" size="32" />
      </VAvatar>
      <h5 class="text-h5 mb-1">Task unavailable</h5>
      <p class="text-medium-emphasis mb-4">
        This task does not exist, or you do not have access to it.
      </p>
      <VBtn :to="{ name: 'task-task' }" prepend-icon="tabler-arrow-left">
        Back to tasks
      </VBtn>
    </VCard>

    <template v-else-if="task">
      <VCard class="mb-4">
        <VCardText>
          <div class="d-flex flex-wrap align-center gap-1 text-body-2 text-medium-emphasis mb-2">
            <RouterLink :to="{ name: 'task-task' }" class="text-medium-emphasis">Tasks</RouterLink>
            <template v-if="task.parent">
              <VIcon icon="tabler-chevron-right" size="14" />
              <RouterLink
                :to="{ name: 'task-task-id', params: { id: task.parent.id } }"
                class="text-medium-emphasis"
              >
                {{ task.parent.code }} · {{ task.parent.title }}
              </RouterLink>
            </template>
            <VIcon icon="tabler-chevron-right" size="14" />
            <span class="text-high-emphasis">{{ task.code }}</span>
          </div>

          <div class="d-flex flex-wrap align-start gap-4">
            <div class="flex-grow-1" style="min-inline-size: 0">
              <h4 class="text-h4 mb-3 text-wrap">{{ task.title }}</h4>
              <div class="d-flex flex-wrap align-center gap-2">
                <VMenu v-if="canTransition">
                  <template #activator="{ props: menuProps }">
                    <VChip v-bind="menuProps" :color="task.status?.color" variant="tonal" append-icon="tabler-chevron-down">
                      <VIcon icon="tabler-circle-filled" size="8" start />
                      {{ task.status?.name }}
                    </VChip>
                  </template>
                  <VList density="compact">
                    <VListSubheader>Move to</VListSubheader>
                    <VListItem
                      v-for="status in task.allowed_statuses"
                      :key="status.id"
                      @click="taskStore.transition(task, status)"
                    >
                      <template #prepend>
                        <VIcon icon="tabler-circle-filled" :color="status.color" size="10" class="me-2" />
                      </template>
                      <VListItemTitle>{{ status.name }}</VListItemTitle>
                    </VListItem>
                  </VList>
                </VMenu>
                <VChip v-else :color="task.status?.color" variant="tonal">
                  <VIcon icon="tabler-circle-filled" size="8" start />
                  {{ task.status?.name }}
                </VChip>
                <VChip :color="priorityColor(task.priority?.value)" variant="tonal">
                  <VIcon :icon="task.priority?.value >= 4 ? 'tabler-flag-filled' : 'tabler-flag'" size="16" start />
                  {{ task.priority?.label }}
                </VChip>
                <VChip v-if="due" :color="due.color" variant="outlined">
                  <VIcon icon="tabler-calendar-time" size="16" start />
                  {{ due.text }}
                </VChip>
                <span class="text-body-2 text-medium-emphasis ms-1">
                  Created by {{ task.createdBy?.name ?? "system" }} {{ timeAgo(task.created_at) }}
                  · updated {{ timeAgo(task.updated_at) }}
                  <template v-if="task.origin_type === 'template'"> · from a template</template>
                  <template v-if="task.occurrence_date"> · occurrence of {{ formatDate(task.occurrence_date) }}</template>
                  <template v-if="task.origin_type === 'duplicate'">
                    · copy of
                    <RouterLink :to="{ name: 'task-task-id', params: { id: task.origin_id } }">
                      another task
                    </RouterLink>
                  </template>
                </span>
              </div>
            </div>

            <div class="d-flex align-center gap-2">
              <VBtn
                v-if="taskPermission?.edit && canManage"
                prepend-icon="tabler-edit"
                @click="taskStore.edit(task.id)"
              >
                Edit
              </VBtn>
              <VBtn
                :variant="task.abilities?.following ? 'tonal' : 'outlined'"
                :prepend-icon="task.abilities?.following ? 'tabler-bell-ringing' : 'tabler-bell'"
                @click="taskStore.toggleFollow(task)"
              >
                {{ task.abilities?.following ? "Following" : "Follow" }}
              </VBtn>
              <VMenu location="bottom end">
                <template #activator="{ props: menuProps }">
                  <IconBtn v-bind="menuProps">
                    <VIcon icon="tabler-dots-vertical" />
                  </IconBtn>
                </template>
                <VList density="compact">
                  <VListItem prepend-icon="tabler-link" title="Copy link" @click="copyLink" />
                  <VListItem
                    v-if="taskPermission?.create && !isArchived"
                    prepend-icon="tabler-subtask"
                    title="Add subtask"
                    @click="addSubtask"
                  />
                  <VListItem
                    v-if="taskPermission?.create"
                    prepend-icon="tabler-copy"
                    title="Duplicate…"
                    @click="isDuplicateOpen = true"
                  />
                  <VListItem
                    v-if="canSaveTemplate"
                    prepend-icon="tabler-template"
                    title="Save as template"
                    @click="taskStore.saveAsTemplate(task)"
                  />
                  <VListItem
                    v-if="taskPermission?.delete && canManage"
                    prepend-icon="tabler-archive"
                    title="Archive"
                    base-color="error"
                    @click="taskStore.archive(task)"
                  />
                </VList>
              </VMenu>
            </div>
          </div>

          <div v-if="task.tags?.length" class="d-flex flex-wrap gap-1 mt-3">
            <VChip
              v-for="tag in task.tags"
              :key="tag.id"
              size="small"
              :color="tag.color"
              variant="tonal"
              prepend-icon="tabler-tag"
              :to="{ name: 'task-task', query: { tag: tag.name } }"
            >
              {{ tag.name }}
            </VChip>
          </div>

          <div v-if="progress" class="mt-4">
            <div class="d-flex justify-space-between text-body-2 mb-1">
              <span>
                Progress
                <VIcon icon="tabler-info-circle" size="16" class="text-disabled" />
                <VTooltip activator="parent" location="top" max-width="320">
                  Done subtasks and ticked checklist items, out of all subtasks (except
                  cancelled or archived) and checklist items.
                </VTooltip>
              </span>
              <span class="text-medium-emphasis">
                {{ progress.completed }} of {{ progress.total }} · {{ progress.percent }}%
              </span>
            </div>
            <VProgressLinear
              :model-value="progress.percent"
              :color="progress.percent === 100 ? 'success' : 'primary'"
              height="8"
              rounded
            />
          </div>
        </VCardText>
      </VCard>

      <VAlert
        v-if="task.is_blocked && !isArchived"
        type="warning"
        variant="tonal"
        class="mb-4"
        icon="tabler-lock"
      >
        <div class="font-weight-medium mb-1">
          Blocked by {{ task.open_blockers_count }} unfinished task{{ task.open_blockers_count === 1 ? "" : "s" }}
        </div>
        <div v-for="blocker in openBlockers" :key="blocker.id" class="text-body-2">
          <RouterLink :to="{ name: 'task-task-id', params: { id: blocker.id } }">
            {{ blocker.code }} · {{ blocker.title }}
          </RouterLink>
          — {{ blocker.status?.name }}
        </div>
        <div v-if="task.hidden_blockers_count" class="text-body-2">
          and {{ task.hidden_blockers_count }} you do not have access to.
        </div>
        <div class="text-body-2 mt-1">It can be worked on, but not marked done until these close.</div>
      </VAlert>

      <VAlert v-if="isArchived" type="info" variant="tonal" class="mb-4" icon="tabler-archive">
        <div class="d-flex flex-wrap align-center gap-2">
          <span>
            Archived {{ timeAgo(task.archived_at) }}
            <template v-if="task.archivedBy">by {{ task.archivedBy.name }}</template>.
            Archived tasks are read-only.
          </span>
          <VSpacer />
          <VBtn
            v-if="taskPermission?.delete && task.abilities?.manage"
            size="small"
            color="success"
            prepend-icon="tabler-restore"
            @click="taskStore.restore(task)"
          >
            Restore
          </VBtn>
        </div>
      </VAlert>

      <VRow>
        <VCol cols="12" md="8">
          <VCard class="mb-4">
            <VCardItem>
              <VCardTitle>Description</VCardTitle>
            </VCardItem>
            <VCardText>
              <p v-if="task.description" class="mb-0 text-body-1" style="white-space: pre-line">
                {{ task.description }}
              </p>
              <p v-else class="mb-0 text-disabled">No description added.</p>
            </VCardText>
            <VDivider />
            <VCardItem>
              <VCardTitle>Acceptance criteria</VCardTitle>
            </VCardItem>
            <VCardText>
              <VList v-if="acceptanceItems.length" density="compact" class="pa-0">
                <VListItem v-for="item in acceptanceItems" :key="item" class="px-0">
                  <template #prepend>
                    <VIcon icon="tabler-square-check" color="success" size="20" class="me-2" />
                  </template>
                  <VListItemTitle class="text-wrap">{{ item }}</VListItemTitle>
                </VListItem>
              </VList>
              <p v-else class="mb-0 text-disabled">No acceptance criteria defined.</p>
            </VCardText>
          </VCard>

          <TaskChecklistCard :task="task" :editable="!!canEditChecklist" class="mb-4" />

          <VCard class="mb-4">
            <VCardItem>
              <VCardTitle>Subtasks</VCardTitle>
              <template #append>
                <VBtn
                  v-if="taskPermission?.create && !isArchived"
                  size="small"
                  variant="tonal"
                  prepend-icon="tabler-plus"
                  @click="addSubtask"
                >
                  Add subtask
                </VBtn>
              </template>
            </VCardItem>
            <VList v-if="task.subtasks?.length" class="py-0">
              <template v-for="(subtask, index) in task.subtasks" :key="subtask.id">
                <VDivider v-if="index" />
                <VListItem :to="{ name: 'task-task-id', params: { id: subtask.id } }">
                  <template #prepend>
                    <VIcon
                      :icon="['done'].includes(subtask.status?.category) ? 'tabler-circle-check-filled' : 'tabler-circle'"
                      :color="subtask.status?.color"
                      class="me-3"
                    />
                  </template>
                  <VListItemTitle
                    :class="{ 'text-decoration-line-through text-medium-emphasis': ['done', 'cancelled'].includes(subtask.status?.category) }"
                  >
                    {{ subtask.title }}
                  </VListItemTitle>
                  <VListItemSubtitle>
                    {{ subtask.code }} · {{ subtask.status?.name }}
                    <template v-if="subtask.due_date"> · due {{ formatDate(subtask.due_date) }}</template>
                    <template v-if="subtask.archived_at"> · archived</template>
                  </VListItemSubtitle>
                  <template #append>
                    <VAvatar
                      v-if="subtask.assignee"
                      :color="avatarColor(subtask.assignee.id)"
                      variant="tonal"
                      size="30"
                    >
                      <span class="text-sm">{{ initials(subtask.assignee.name) }}</span>
                      <VTooltip activator="parent">{{ subtask.assignee.name }}</VTooltip>
                    </VAvatar>
                  </template>
                </VListItem>
              </template>
            </VList>
            <VCardText v-else class="text-disabled pt-0">
              No subtasks yet. Break larger work into smaller, assignable pieces.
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
                  <div
                    v-for="line in describeChanges(activity.changes)"
                    :key="line"
                    class="text-body-2 text-medium-emphasis"
                  >
                    {{ line }}
                  </div>
                  <VSheet v-if="activity.reason" rounded class="bg-var-theme-background text-body-2 pa-2 mt-1">
                    <VIcon icon="tabler-quote" size="14" class="me-1" />{{ activity.reason }}
                  </VSheet>
                </VTimelineItem>
              </VTimeline>
              <p v-else class="text-disabled mb-0">No activity yet.</p>
              <VBtn
                v-if="activities.meta && activities.meta.current_page < activities.meta.last_page"
                variant="text"
                prepend-icon="tabler-chevron-down"
                @click="loadMoreActivities"
              >
                Show older activity
              </VBtn>
            </VCardText>
          </VCard>
        </VCol>

        <VCol cols="12" md="4">
          <VCard class="mb-4">
            <VCardItem>
              <VCardTitle>People</VCardTitle>
            </VCardItem>
            <VCardText>
              <div class="text-caption text-medium-emphasis mb-2">PRIMARY ASSIGNEE</div>
              <div v-if="task.assignee" class="d-flex align-center gap-3 mb-5">
                <VAvatar :color="avatarColor(task.assignee.id)" variant="tonal" size="38">
                  <span class="font-weight-medium">{{ initials(task.assignee.name) }}</span>
                </VAvatar>
                <div>
                  <div class="text-body-1 text-high-emphasis">{{ task.assignee.name }}</div>
                  <div class="text-caption text-medium-emphasis">{{ task.assignee.code }}</div>
                </div>
              </div>
              <div v-else class="d-flex align-center gap-2 text-disabled mb-5">
                <VIcon icon="tabler-user-off" /> Unassigned
              </div>

              <div class="text-caption text-medium-emphasis mb-2">
                SUPPORTING MEMBERS ({{ task.members?.length ?? 0 }})
              </div>
              <div class="d-flex flex-wrap gap-2 mb-5">
                <span v-if="!task.members?.length" class="text-disabled">None</span>
                <VChip v-for="member in task.members" :key="member.id" size="small" pill>
                  <VAvatar start :color="avatarColor(member.id)" variant="tonal">
                    <span class="text-caption">{{ initials(member.name) }}</span>
                  </VAvatar>
                  {{ member.name }}
                </VChip>
              </div>

              <div class="text-caption text-medium-emphasis mb-2">
                FOLLOWERS ({{ task.followers?.length ?? 0 }})
              </div>
              <div class="d-flex flex-wrap gap-2">
                <span v-if="!task.followers?.length" class="text-disabled">None</span>
                <VChip v-for="follower in task.followers" :key="follower.id" size="small" pill variant="outlined">
                  <VAvatar start :color="avatarColor(follower.id)" variant="tonal">
                    <span class="text-caption">{{ initials(follower.name) }}</span>
                  </VAvatar>
                  {{ follower.name }}
                </VChip>
              </div>
            </VCardText>
          </VCard>

          <TaskDependenciesCard :task="task" :editable="!!canEditDependencies" class="mb-4" />
          <TaskRepeatCard :task="task" :editable="!!canEditDependencies" class="mb-4" />

          <VCard>
            <VCardItem>
              <VCardTitle>Schedule & scope</VCardTitle>
            </VCardItem>
            <VCardText>
              <div class="detail-grid">
                <VIcon icon="tabler-calendar-event" size="20" class="text-medium-emphasis" />
                <span class="text-medium-emphasis">Start</span>
                <span>{{ formatDate(task.start_date) }}</span>

                <VIcon icon="tabler-calendar-due" size="20" class="text-medium-emphasis" />
                <span class="text-medium-emphasis">Due</span>
                <span :class="due?.color === 'error' ? 'text-error' : ''">{{ formatDate(task.due_date) }}</span>

                <VIcon icon="tabler-hourglass" size="20" class="text-medium-emphasis" />
                <span class="text-medium-emphasis">Estimate</span>
                <span>{{ formatEstimate(task.estimate_minutes) }}</span>

                <template v-if="task.completed_at">
                  <VIcon icon="tabler-circle-check" size="20" class="text-success" />
                  <span class="text-medium-emphasis">Completed</span>
                  <span>{{ formatDateTime(task.completed_at) }}</span>
                </template>
              </div>
              <VDivider class="my-4" />
              <div class="detail-grid">
                <VIcon icon="tabler-building" size="20" class="text-medium-emphasis" />
                <span class="text-medium-emphasis">Company</span>
                <span>{{ task.company?.name ?? "—" }}</span>

                <VIcon icon="tabler-building-store" size="20" class="text-medium-emphasis" />
                <span class="text-medium-emphasis">Branch</span>
                <span>{{ task.branch?.name ?? "—" }}</span>

                <VIcon icon="tabler-sitemap" size="20" class="text-medium-emphasis" />
                <span class="text-medium-emphasis">Department</span>
                <span>{{ task.department?.name ?? "—" }}</span>

                <VIcon icon="tabler-users-group" size="20" class="text-medium-emphasis" />
                <span class="text-medium-emphasis">Team</span>
                <span>{{ task.team?.name ?? "—" }}</span>
              </div>
            </VCardText>
          </VCard>
        </VCol>
      </VRow>
      <TaskForm />
      <TaskDuplicateDialog v-model="isDuplicateOpen" :task="task" />
    </template>
  </div>
</template>

<style scoped>
.detail-grid {
  display: grid;
  align-items: center;
  gap: 12px 10px;
  grid-template-columns: 20px auto 1fr;
}

.detail-grid > span:nth-child(3n) {
  text-align: end;
}
</style>

<script setup>
import { usePermissionStore } from "@/store/Permission.js";
import { priorityColor, useTaskStore } from "@/store/features/task/Task.js";
import TaskForm from "@/views/pages/task/task/TaskForm.vue";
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

const canManage = computed(
  () => task.value?.abilities?.manage && !task.value?.archived_at,
);
const canTransition = computed(
  () =>
    taskPermission.value?.edit &&
    task.value?.abilities?.transition &&
    !task.value?.archived_at,
);

const EVENT_LABELS = {
  created: "created the task",
  updated: "updated the task",
  status_changed: "changed the status",
  completed: "completed the task",
  cancelled: "cancelled the task",
  reopened: "reopened the task",
  archived: "archived the task",
  restored: "restored the task",
  member_added: "added supporting members",
  member_removed: "removed supporting members",
  follower_added: "added followers",
  follower_removed: "removed followers",
};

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
};

const describeValue = (value) => {
  if (value === null || value === undefined || value === "") return "none";
  if (typeof value === "object" && value.name) return value.name;
  if (Array.isArray(value)) return `${value.length} employee(s)`;
  return String(value).length > 60 ? `${String(value).slice(0, 60)}…` : value;
};

const describeChanges = (changes) =>
  Object.entries(changes ?? {})
    .filter(([field]) => FIELD_LABELS[field])
    .map(
      ([field, change]) =>
        `${FIELD_LABELS[field]}: ${describeValue(change.from)} → ${describeValue(change.to)}`,
    );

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

const loadMoreActivities = () => {
  taskStore.fetchActivities(
    props.taskId,
    (activities.value.meta?.current_page ?? 1) + 1,
  );
};

onMounted(load);
watch(() => props.taskId, load);
</script>

<template>
  <div>
    <div v-if="taskStore.isTaskLoading && !task" class="text-center pa-6">
      <VProgressCircular :size="40" color="primary" indeterminate />
    </div>

    <VAlert v-else-if="notFound" type="warning" variant="tonal">
      This task does not exist or you do not have access to it.
      <RouterLink :to="{ name: 'task-task' }">Back to tasks</RouterLink>
    </VAlert>

    <template v-else-if="task">
      <VCard class="mb-4">
        <VCardText class="d-flex flex-wrap align-start gap-4">
          <div class="flex-grow-1">
            <div class="text-sm text-medium-emphasis mb-1">
              <RouterLink :to="{ name: 'task-task' }">Tasks</RouterLink>
              <template v-if="task.parent">
                /
                <RouterLink
                  :to="{ name: 'task-task-id', params: { id: task.parent.id } }"
                >
                  {{ task.parent.code }}
                </RouterLink>
              </template>
              / {{ task.code }}
            </div>
            <h4 class="text-h4 mb-2">{{ task.title }}</h4>
            <div class="d-flex flex-wrap gap-2">
              <VChip :color="task.status?.color" variant="tonal">
                {{ task.status?.name }}
              </VChip>
              <VChip :color="priorityColor(task.priority?.value)">
                {{ task.priority?.label }}
              </VChip>
              <VChip v-if="task.is_overdue" color="error" variant="outlined">
                Overdue
              </VChip>
              <VChip v-if="task.archived_at" variant="outlined">Archived</VChip>
            </div>
          </div>

          <div class="d-flex flex-wrap gap-2">
            <VMenu v-if="canTransition && task.allowed_statuses?.length">
              <template #activator="{ props: menuProps }">
                <VBtn v-bind="menuProps" append-icon="tabler-chevron-down">
                  Move to
                </VBtn>
              </template>
              <VList>
                <VListItem
                  v-for="status in task.allowed_statuses"
                  :key="status.id"
                  @click="taskStore.transition(task, status)"
                >
                  <template #prepend>
                    <VAvatar :color="status.color" size="10" class="me-2" />
                  </template>
                  <VListItemTitle>{{ status.name }}</VListItemTitle>
                </VListItem>
              </VList>
            </VMenu>
            <VBtn
              v-if="taskPermission?.edit && canManage"
              variant="outlined"
              prepend-icon="tabler-edit"
              @click="taskStore.edit(task.id)"
            >
              Edit
            </VBtn>
            <VBtn
              variant="tonal"
              :prepend-icon="task.abilities?.following ? 'tabler-bell-off' : 'tabler-bell'"
              @click="taskStore.toggleFollow(task)"
            >
              {{ task.abilities?.following ? "Unfollow" : "Follow" }}
            </VBtn>
            <VBtn
              v-if="taskPermission?.delete && canManage"
              color="error"
              variant="tonal"
              prepend-icon="tabler-archive"
              @click="taskStore.archive(task)"
            >
              Archive
            </VBtn>
            <VBtn
              v-if="taskPermission?.delete && task.abilities?.manage && task.archived_at"
              color="success"
              variant="tonal"
              prepend-icon="tabler-restore"
              @click="taskStore.restore(task)"
            >
              Restore
            </VBtn>
          </div>
        </VCardText>
      </VCard>

      <VRow>
        <VCol cols="12" md="8">
          <VCard title="Details" class="mb-4">
            <VCardText>
              <h6 class="text-h6 mb-1">Description</h6>
              <p class="mb-4" style="white-space: pre-line">
                {{ task.description || "No description." }}
              </p>
              <h6 class="text-h6 mb-1">Acceptance criteria</h6>
              <p class="mb-0" style="white-space: pre-line">
                {{ task.acceptance_criteria || "None defined." }}
              </p>
            </VCardText>
          </VCard>

          <VCard class="mb-4">
            <VCardText class="d-flex align-center">
              <h5 class="text-h5">
                Subtasks
                <span class="text-medium-emphasis text-body-1">
                  ({{ task.subtasks_count - task.open_subtasks_count }}/{{
                    task.subtasks_count
                  }}
                  closed)
                </span>
              </h5>
              <VSpacer />
              <VBtn
                v-if="taskPermission?.create && !task.archived_at"
                size="small"
                prepend-icon="tabler-plus"
                @click="addSubtask"
              >
                Add subtask
              </VBtn>
            </VCardText>
            <VTable v-if="task.subtasks?.length" density="compact">
              <tbody>
                <tr v-for="subtask in task.subtasks" :key="subtask.id">
                  <td>
                    <RouterLink
                      :to="{ name: 'task-task-id', params: { id: subtask.id } }"
                    >
                      {{ subtask.code }} — {{ subtask.title }}
                    </RouterLink>
                    <VChip v-if="subtask.archived_at" size="x-small" class="ms-1">
                      Archived
                    </VChip>
                  </td>
                  <td>
                    <VChip size="small" :color="subtask.status?.color" variant="tonal">
                      {{ subtask.status?.name }}
                    </VChip>
                  </td>
                  <td>{{ subtask.assignee?.name ?? "Unassigned" }}</td>
                  <td>{{ subtask.due_date ?? "—" }}</td>
                </tr>
              </tbody>
            </VTable>
            <VCardText v-else class="text-disabled pt-0">
              No subtasks you can see.
            </VCardText>
          </VCard>

          <VCard title="Activity">
            <VCardText>
              <VTimeline
                v-if="activities.data?.length"
                side="end"
                align="start"
                density="compact"
                truncate-line="both"
              >
                <VTimelineItem
                  v-for="activity in activities.data"
                  :key="activity.id"
                  dot-color="primary"
                  size="x-small"
                >
                  <div class="d-flex justify-space-between flex-wrap gap-2">
                    <span>
                      <b>{{ activity.user?.name ?? "System" }}</b>
                      {{ EVENT_LABELS[activity.event] ?? activity.event }}
                    </span>
                    <span class="text-sm text-disabled">
                      {{ new Date(activity.created_at).toLocaleString() }}
                    </span>
                  </div>
                  <div
                    v-for="line in describeChanges(activity.changes)"
                    :key="line"
                    class="text-sm text-medium-emphasis"
                  >
                    {{ line }}
                  </div>
                  <div v-if="activity.reason" class="text-sm">
                    Reason: {{ activity.reason }}
                  </div>
                </VTimelineItem>
              </VTimeline>
              <VBtn
                v-if="
                  activities.meta &&
                  activities.meta.current_page < activities.meta.last_page
                "
                variant="text"
                @click="loadMoreActivities"
              >
                Load more
              </VBtn>
            </VCardText>
          </VCard>
        </VCol>

        <VCol cols="12" md="4">
          <VCard title="People" class="mb-4">
            <VCardText>
              <div class="text-sm text-medium-emphasis">Primary assignee</div>
              <p class="mb-3">{{ task.assignee?.name ?? "Unassigned" }}</p>
              <div class="text-sm text-medium-emphasis">Supporting members</div>
              <p class="mb-3">
                <span v-if="!task.members?.length" class="text-disabled">None</span>
                <VChip
                  v-for="member in task.members"
                  :key="member.id"
                  size="small"
                  class="me-1 mb-1"
                >
                  {{ member.name }}
                </VChip>
              </p>
              <div class="text-sm text-medium-emphasis">Followers</div>
              <p class="mb-0">
                <span v-if="!task.followers?.length" class="text-disabled">None</span>
                <VChip
                  v-for="follower in task.followers"
                  :key="follower.id"
                  size="small"
                  variant="outlined"
                  class="me-1 mb-1"
                >
                  {{ follower.name }}
                </VChip>
              </p>
            </VCardText>
          </VCard>

          <VCard title="Schedule & scope">
            <VCardText>
              <VList density="compact" class="pa-0">
                <VListItem title="Start date" :subtitle="task.start_date ?? '—'" />
                <VListItem title="Due date" :subtitle="task.due_date ?? '—'" />
                <VListItem
                  title="Estimate"
                  :subtitle="task.estimate_minutes ? `${task.estimate_minutes} min` : '—'"
                />
                <VListItem
                  v-if="task.completed_at"
                  title="Completed"
                  :subtitle="new Date(task.completed_at).toLocaleString()"
                />
                <VListItem title="Company" :subtitle="task.company?.name ?? '—'" />
                <VListItem v-if="task.branch" title="Branch" :subtitle="task.branch.name" />
                <VListItem
                  v-if="task.department"
                  title="Department"
                  :subtitle="task.department.name"
                />
                <VListItem v-if="task.team" title="Team" :subtitle="task.team.name" />
                <VListItem
                  title="Created by"
                  :subtitle="task.createdBy?.name ?? '—'"
                />
              </VList>
            </VCardText>
          </VCard>
        </VCol>
      </VRow>
      <TaskForm />
    </template>
  </div>
</template>

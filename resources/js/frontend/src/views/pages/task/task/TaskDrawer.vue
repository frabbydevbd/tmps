<script setup>
import { usePermissionStore } from "@/store/Permission.js";
import { useTaskStore } from "@/store/features/task/Task.js";
import EmployeePicker from "@/views/pages/task/task/EmployeePicker.vue";
import InlineEditText from "@/views/pages/task/task/InlineEditText.vue";
import TaskAttachmentsCard from "@/views/pages/task/task/TaskAttachmentsCard.vue";
import TaskChecklistCard from "@/views/pages/task/task/TaskChecklistCard.vue";
import TaskComments from "@/views/pages/task/task/TaskComments.vue";
import TaskDetailsPanel from "@/views/pages/task/task/TaskDetailsPanel.vue";
import TaskTimerButton from "@/views/pages/time-tracking/TaskTimerButton.vue";
import { describeChanges, eventOf } from "@/views/pages/task/task/taskActivity.js";
import { avatarColor, formatDateTime, initials, timeAgo } from "@/views/pages/task/task/taskDisplay.js";
import { useDisplay } from "vuetify";

// Quick look at a task from the list, board or timeline without leaving the page.
const taskStore = useTaskStore();
const permission = usePermissionStore();
const taskPermission = computed(() => permission.getPermission.task);
const route = useRoute();
const router = useRouter();
const { smAndDown, width: viewportWidth } = useDisplay();

const task = computed(() => (taskStore.task?.id === taskStore.drawerTaskId ? taskStore.task : null));
const isOpen = computed({
  get: () => !!taskStore.drawerTaskId,
  set: (value) => {
    if (!value) taskStore.closeDrawer();
  },
});
const notFound = ref(false);

const isArchived = computed(() => !!task.value?.archived_at);
const canManage = computed(() => task.value?.abilities?.manage && !isArchived.value);
const canEditFields = computed(() => taskPermission.value?.edit && canManage.value);
const canTransition = computed(
  () => taskPermission.value?.edit && task.value?.abilities?.transition && !isArchived.value,
);
const isInReview = computed(() => task.value?.status?.category === "review");

// Current status first, then the ones the workflow allows next.
const statusOptions = computed(() => {
  if (!task.value) return [];

  return [task.value.status, ...(canTransition.value ? task.value.allowed_statuses ?? [] : [])].filter(Boolean);
});

const recentActivities = computed(() => (taskStore.activities.data ?? []).slice(0, 6));
const conversationTab = ref("comments");

const load = async (id) => {
  notFound.value = false;
  if (!id) return;
  try {
    await taskStore.fetchTask(id);
    await taskStore.fetchActivities(id);
  } catch {
    notFound.value = true;
  }
};

const saveField = (field) => (value, resolve, reject) =>
  taskStore.patchTask(task.value, { [field]: value }).then(resolve, reject);
const saveTitle = saveField("title");
const saveDescription = saveField("description");

const newSubtask = reactive({ title: "", assignee_id: null, busy: false });
const addSubtask = async () => {
  const title = newSubtask.title.trim();
  if (!title || newSubtask.busy) return;
  newSubtask.busy = true;
  try {
    await taskStore.quickCreate({ title, assignee_id: newSubtask.assignee_id }, task.value);
    newSubtask.title = "";
  } catch (error) {
    errorAlert(Object.values(error.data?.errors ?? {})[0]?.[0] ?? error.data?.message ?? "Could not add the subtask.");
  } finally {
    newSubtask.busy = false;
  }
};

const isClosed = (item) => ["done", "cancelled"].includes(item.status?.category);

const copyLink = async () => {
  const href = router.resolve({ name: "task-task-id", params: { id: task.value.id } }).href;
  await navigator.clipboard?.writeText(new URL(href, window.location.origin).toString());
  succesAlert("Link copied to clipboard.");
};

// Keep the open task in the address bar so the drawer can be shared or reloaded.
watch(
  () => taskStore.drawerTaskId,
  (id) => {
    load(id);
    if (String(route.query.task ?? "") !== String(id ?? "")) {
      router.replace({ query: { ...route.query, task: id ?? undefined } });
    }
  },
);

onMounted(() => {
  if (route.query.task) taskStore.openDrawer(Number(route.query.task));
});

onBeforeUnmount(() => taskStore.closeDrawer());
</script>

<template>
  <VNavigationDrawer
    v-model="isOpen"
    temporary
    disable-route-watcher
    location="end"
    :width="smAndDown ? viewportWidth : 620"
    class="task-drawer"
  >
    <div class="d-flex flex-column h-100">
      <div class="d-flex align-center gap-2 px-5 py-3 border-b">
        <div class="d-flex align-center gap-1 text-body-2 text-medium-emphasis min-w-0">
          <template v-if="task?.project">
            <span class="text-truncate">{{ task.project.code }}</span>
            <VIcon icon="tabler-chevron-right" size="14" />
          </template>
          <template v-if="task?.parent">
            <a href="#" class="text-medium-emphasis" @click.prevent="taskStore.openDrawer(task.parent.id)">{{ task.parent.code }}</a>
            <VIcon icon="tabler-chevron-right" size="14" />
          </template>
          <span class="text-primary font-weight-medium text-no-wrap">{{ task?.code }}</span>
        </div>
        <VSpacer />
        <template v-if="task">
          <TaskTimerButton :task="task" size="small" />
          <IconBtn v-if="smAndDown" size="small" :color="task.abilities?.following ? 'primary' : undefined" :aria-label="task.abilities?.following ? 'Unfollow' : 'Follow'" @click="taskStore.toggleFollow(task)">
            <VIcon :icon="task.abilities?.following ? 'tabler-bell-ringing' : 'tabler-bell'" size="20" />
          </IconBtn>
          <VBtn
            v-else
            size="small"
            :variant="task.abilities?.following ? 'tonal' : 'outlined'"
            :prepend-icon="task.abilities?.following ? 'tabler-bell-ringing' : 'tabler-bell'"
            @click="taskStore.toggleFollow(task)"
          >
            {{ task.abilities?.following ? "Following" : "Follow" }}
          </VBtn>
          <IconBtn size="small" aria-label="Copy link" @click="copyLink">
            <VIcon icon="tabler-link" size="20" />
            <VTooltip activator="parent">Copy link</VTooltip>
          </IconBtn>
          <IconBtn size="small" :to="{ name: 'task-task-id', params: { id: task.id } }" aria-label="Open full page">
            <VIcon icon="tabler-arrows-maximize" size="20" />
            <VTooltip activator="parent">Open full page</VTooltip>
          </IconBtn>
        </template>
        <IconBtn size="small" aria-label="Close" @click="taskStore.closeDrawer()">
          <VIcon icon="tabler-x" size="20" />
        </IconBtn>
      </div>

      <div class="flex-grow-1 overflow-y-auto">
        <div v-if="notFound" class="text-center pa-10">
          <VAvatar color="warning" variant="tonal" size="56" class="mb-3">
            <VIcon icon="tabler-lock-question" size="28" />
          </VAvatar>
          <h6 class="text-h6 mb-1">Task unavailable</h6>
          <p class="text-medium-emphasis mb-0">It does not exist, or you do not have access to it.</p>
        </div>

        <VSkeletonLoader v-else-if="!task" type="heading, chip@3, list-item-two-line@4, paragraph" class="pa-2" />

        <div v-else class="pa-5">
          <InlineEditText
            :model-value="task.title"
            :editable="!!canEditFields"
            display-class="text-h5 text-wrap mb-3"
            placeholder="Task title"
            @save="saveTitle"
          />

          <div class="d-flex flex-wrap gap-2 mb-4">
            <VChip
              v-for="status in statusOptions"
              :key="status.id"
              size="small"
              :color="status.color"
              :variant="status.id === task.task_status_id ? 'elevated' : 'outlined'"
              :disabled="status.id !== task.task_status_id && !canTransition"
              @click="status.id !== task.task_status_id && taskStore.transition(task, status).catch(() => {})"
            >
              <VIcon icon="tabler-circle-filled" size="8" start />
              {{ status.name }}
            </VChip>
            <VChip v-if="isArchived" size="small" variant="outlined" prepend-icon="tabler-archive">Archived</VChip>
          </div>

          <VAlert v-if="task.is_blocked && !isArchived" type="warning" variant="tonal" density="compact" icon="tabler-lock" class="mb-4">
            Blocked by {{ task.open_blockers_count }} unfinished task{{ task.open_blockers_count === 1 ? "" : "s" }}.
            It cannot be marked done until they close.
          </VAlert>

          <VAlert v-if="task.reviewer && isInReview && !isArchived" type="info" variant="tonal" density="compact" icon="tabler-checkup-list" class="mb-4">
            <div class="d-flex flex-wrap align-center gap-2">
              <span>{{ task.abilities?.review ? "Waiting for your review" : `Waiting for review by ${task.reviewer.name}` }}</span>
              <VSpacer />
              <template v-if="task.abilities?.review">
                <VBtn size="x-small" color="warning" variant="outlined" @click="taskStore.review(task, 'changes_requested')">Request changes</VBtn>
                <VBtn size="x-small" color="success" @click="taskStore.review(task, 'approved')">Approve</VBtn>
              </template>
            </div>
          </VAlert>

          <TaskDetailsPanel :task="task" :editable="!!canEditFields" compact class="mb-5" />

          <div class="section-label">Description</div>
          <InlineEditText
            :model-value="task.description"
            :editable="!!canEditFields"
            multiline
            placeholder="Add a description…"
            empty-text="No description added."
            display-class="text-body-1"
            class="mb-5"
            @save="saveDescription"
          />

          <div class="d-flex align-center mb-2">
            <div class="section-label mb-0">
              Subtasks
              <span v-if="task.subtasks?.length" class="text-disabled ms-1">
                {{ task.subtasks.filter(isClosed).length }}/{{ task.subtasks.length }}
              </span>
            </div>
          </div>
          <VCard variant="outlined" class="mb-5">
            <VList v-if="task.subtasks?.length" density="compact" class="py-0">
              <template v-for="(subtask, index) in task.subtasks" :key="subtask.id">
                <VDivider v-if="index" />
                <VListItem @click="taskStore.openDrawer(subtask.id)">
                  <template #prepend>
                    <VIcon
                      :icon="subtask.status?.category === 'done' ? 'tabler-circle-check-filled' : 'tabler-circle'"
                      :color="subtask.status?.color"
                      size="20"
                      class="me-2"
                    />
                  </template>
                  <VListItemTitle :class="{ 'text-decoration-line-through text-medium-emphasis': isClosed(subtask) }">
                    {{ subtask.title }}
                  </VListItemTitle>
                  <template #append>
                    <span class="text-caption text-medium-emphasis me-2">{{ subtask.code }}</span>
                    <VAvatar v-if="subtask.assignee" :color="avatarColor(subtask.assignee.id)" variant="tonal" size="24">
                      <span class="text-caption">{{ initials(subtask.assignee.name) }}</span>
                      <VTooltip activator="parent">{{ subtask.assignee.name }}</VTooltip>
                    </VAvatar>
                  </template>
                </VListItem>
              </template>
            </VList>
            <div v-else class="text-body-2 text-disabled px-4 py-3">No subtasks yet.</div>
            <template v-if="canManage">
              <VDivider />
              <div class="d-flex flex-wrap align-center gap-2 px-3 py-2">
                <VIcon icon="tabler-plus" size="18" class="text-medium-emphasis" />
                <input
                  v-model="newSubtask.title"
                  class="subtask-input flex-grow-1"
                  placeholder="Add a subtask and press Enter"
                  :disabled="newSubtask.busy"
                  @keydown.enter.prevent="addSubtask"
                >
                <div style="inline-size: 11rem">
                  <EmployeePicker v-model="newSubtask.assignee_id" density="compact" placeholder="Assignee" />
                </div>
              </div>
            </template>
          </VCard>

          <TaskChecklistCard :task="task" :editable="!!(taskPermission?.edit && task.abilities?.transition && !isArchived)" class="mb-5" />

          <div class="section-label">
            Files<span v-if="task.attachments_count" class="ms-1 font-mono">{{ task.attachments_count }}</span>
          </div>
          <TaskAttachmentsCard :task="task" compact class="mb-5" />

          <div class="d-flex align-center mb-3 gap-1">
            <VTabs v-model="conversationTab" density="compact" class="conversation-tabs">
              <VTab value="comments" class="px-3">
                Comments
                <span v-if="task.comments_count" class="tab-count">{{ task.comments_count }}</span>
              </VTab>
              <VTab value="history" class="px-3">History</VTab>
            </VTabs>
            <VSpacer />
            <RouterLink v-if="conversationTab === 'history'" :to="{ name: 'task-task-id', params: { id: task.id } }" class="text-body-2">View all</RouterLink>
          </div>
          <TaskComments v-if="conversationTab === 'comments'" :task="task" compact />
          <div v-else-if="recentActivities.length" class="d-flex flex-column gap-3">
            <div v-for="activity in recentActivities" :key="activity.id" class="d-flex gap-3">
              <VAvatar :color="eventOf(activity).color" variant="tonal" size="28">
                <VIcon :icon="eventOf(activity).icon" size="16" />
              </VAvatar>
              <div class="min-w-0 flex-grow-1">
                <div class="text-body-2">
                  <span class="font-weight-medium text-high-emphasis">{{ activity.user?.name ?? "System" }}</span>
                  {{ eventOf(activity).label }}
                  <span class="text-disabled">
                    · {{ timeAgo(activity.created_at) }}
                    <VTooltip activator="parent">{{ formatDateTime(activity.created_at) }}</VTooltip>
                  </span>
                </div>
                <div v-for="line in describeChanges(activity.changes)" :key="line" class="text-caption text-medium-emphasis text-truncate">
                  {{ line }}
                </div>
                <div v-if="activity.reason" class="text-caption text-medium-emphasis">“{{ activity.reason }}”</div>
              </div>
            </div>
          </div>
          <p v-else class="text-disabled mb-0">No activity yet.</p>
        </div>
      </div>
    </div>
  </VNavigationDrawer>
</template>

<style scoped>
.task-drawer {
  z-index: 1010 !important;
}

.section-label {
  color: rgba(var(--v-theme-on-surface), var(--v-medium-emphasis-opacity));
  font-size: 0.75rem;
  font-weight: 600;
  letter-spacing: 0.06em;
  margin-block-end: 0.5rem;
  text-transform: uppercase;
}

.tab-count {
  border-radius: 10px;
  background: rgba(var(--v-theme-on-surface), 0.06);
  font-family: var(--font-mono);
  font-size: 10.5px;
  margin-inline-start: 6px;
  padding-inline: 6px;
}

.subtask-input {
  min-inline-size: 10rem;
  border: none;
  color: rgb(var(--v-theme-on-surface));
  outline: none;
  padding-block: 4px;
}
</style>

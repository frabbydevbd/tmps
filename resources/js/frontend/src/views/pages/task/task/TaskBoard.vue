<script setup>
import { usePermissionStore } from "@/store/Permission.js";
import { priorityColor, useTaskStore } from "@/store/features/task/Task.js";
import { avatarColor, dueHint, initials } from "@/views/pages/task/task/taskDisplay.js";

// Kanban board: one column per status; drag a card to change its status.
const taskStore = useTaskStore();
const permission = usePermissionStore();
const taskPermission = computed(() => permission.getPermission.task);

const columns = computed(() => taskStore.board.columns ?? []);
const dragged = ref(null);
const overColumnId = ref(null);
const addingTo = ref(null);
const newTitle = ref("");
const isAdding = ref(false);

const canDrag = (task) => taskPermission.value?.edit && task.abilities?.transition && !task.archived_at;
const accepts = (column) => !dragged.value || dragged.value.task_status_id === column.status.id || taskStore.canMoveTo(dragged.value, column.status);
const isClosedColumn = (column) => ["done", "cancelled"].includes(column.status.category);

// Cancelled work is rarely looked at, so its column starts folded.
const expandedIds = ref([]);
const isFolded = (column) => column.status.category === "cancelled" && !expandedIds.value.includes(column.status.id);
const unfold = (column) => {
  expandedIds.value = [...expandedIds.value, column.status.id];
};

// Short due label that fits the card footer: "3d overdue", "Today", "Oct 20".
const dueLabel = (task) => {
  if (!task.due_date) return null;
  const hint = dueHint(task);
  const days = Number(hint?.text.match(/\d+/)?.[0]);
  if (hint?.color === "error") return { text: `${days}d overdue`, color: "error" };
  if (hint?.text === "Due today") return { text: "Today", color: "warning" };
  if (hint?.text === "Due tomorrow") return { text: "Tomorrow", color: "warning" };

  return {
    text: new Date(`${task.due_date}T00:00:00`).toLocaleDateString(undefined, { day: "numeric", month: "short" }),
    color: hint?.color ?? "medium-emphasis",
  };
};
const checklistText = (task) => {
  const progress = task.progress;

  return progress?.total ? `${progress.completed}/${progress.total}` : null;
};

const onDragStart = (event, task) => {
  dragged.value = task;
  event.dataTransfer.effectAllowed = "move";
  event.dataTransfer.setData("text/plain", String(task.id));
};

const onDragEnd = () => {
  dragged.value = null;
  overColumnId.value = null;
};

const onDragOver = (event, column) => {
  if (!dragged.value || !accepts(column)) return;
  event.preventDefault();
  overColumnId.value = column.status.id;
};

const onDrop = (column) => {
  const task = dragged.value;
  onDragEnd();
  if (task && task.task_status_id !== column.status.id) taskStore.moveCard(task, column.status);
};

const startAdding = (column) => {
  addingTo.value = column.status.id;
  newTitle.value = "";
};

const submitAdd = async (column) => {
  const title = newTitle.value.trim();
  if (!title || isAdding.value) return;
  isAdding.value = true;
  try {
    await taskStore.addToColumn(column, title);
    newTitle.value = "";
  } catch (error) {
    errorAlert(Object.values(error.data?.errors ?? {})[0]?.[0] ?? error.data?.message ?? "Could not create the task.");
  } finally {
    isAdding.value = false;
  }
};
</script>

<template>
  <div class="board-scroller" :class="{ 'is-refreshing': taskStore.isLoading && columns.length }">
    <div v-if="taskStore.isLoading && !columns.length" class="d-flex gap-4 pa-4">
      <VSkeletonLoader v-for="n in 4" :key="n" type="heading, card@2" class="board-column" />
    </div>

    <div v-else class="board d-flex gap-2 pa-3">
      <section
        v-for="column in columns"
        :key="column.status.id"
        class="board-column d-flex flex-column"
        :class="{
          'is-over': overColumnId === column.status.id,
          'is-blocked': dragged && !accepts(column),
          'is-folded': isFolded(column),
        }"
        @dragover="onDragOver($event, column)"
        @dragleave="overColumnId === column.status.id && (overColumnId = null)"
        @drop.prevent="onDrop(column)"
      >
        <button v-if="isFolded(column)" type="button" class="folded-header" :title="`Show ${column.status.name}`" @click="unfold(column)">
          <VIcon icon="tabler-circle-filled" :color="column.status.color" size="10" />
          <span class="folded-label">{{ column.status.name }}</span>
          <span class="text-body-2 text-disabled">{{ column.total }}</span>
        </button>
        <header v-else class="d-flex align-center gap-2 px-3 pt-3 pb-2">
          <VIcon icon="tabler-circle-filled" :color="column.status.color" size="10" />
          <span class="font-weight-medium text-high-emphasis text-truncate">{{ column.status.name }}</span>
          <span class="text-body-2 text-disabled">{{ column.total }}</span>
          <VSpacer />
          <VTooltip v-if="dragged && !accepts(column)" location="top">
            <template #activator="{ props: tipProps }">
              <VIcon v-bind="tipProps" icon="tabler-ban" size="16" class="text-disabled" />
            </template>
            {{ dragged.reviewer_id && column.status.category === "done" ? "Reviewed tasks are completed by the reviewer's approval" : "The workflow does not allow this move" }}
          </VTooltip>
        </header>

        <div v-if="!isFolded(column)" class="board-cards d-flex flex-column gap-2 px-2 pb-2">
          <VCard
            v-for="task in column.tasks"
            :key="task.id"
            class="board-card"
            :class="{ 'is-dragging': dragged?.id === task.id, 'cursor-grab': canDrag(task) }"
            :draggable="canDrag(task)"
            @dragstart="onDragStart($event, task)"
            @dragend="onDragEnd"
            @click="taskStore.openDrawer(task.id)"
          >
            <VCardText class="pa-3">
              <div class="d-flex align-start gap-2 mb-2">
                <div class="card-title text-body-1 text-high-emphasis flex-grow-1" :title="task.title">{{ task.title }}</div>
                <VIcon
                  :icon="task.priority?.value >= 4 ? 'tabler-flag-filled' : 'tabler-flag'"
                  :color="priorityColor(task.priority?.value)"
                  size="16"
                  class="flex-shrink-0 mt-1"
                >
                  <VTooltip activator="parent">{{ task.priority?.label }} priority</VTooltip>
                </VIcon>
              </div>

              <div class="d-flex flex-wrap align-center gap-1 mb-2 text-caption text-medium-emphasis">
                <span v-if="dueLabel(task)" class="d-flex align-center me-1" :class="`text-${dueLabel(task).color}`">
                  <VIcon icon="tabler-calendar" size="14" class="me-1" />{{ dueLabel(task).text }}
                </span>
                <VChip v-if="task.project && !taskStore.contextProjectId" size="x-small" variant="tonal" color="primary" label>
                  {{ task.project.code }}
                </VChip>
                <VChip v-for="tag in task.tags.slice(0, 2)" :key="tag.id" size="x-small" :color="tag.color" variant="tonal" label>
                  {{ tag.name }}
                </VChip>
                <span v-if="task.subtasks_count" class="d-flex align-center">
                  <VIcon icon="tabler-subtask" size="14" class="me-1" />{{ task.subtasks_count - (task.open_subtasks_count ?? 0) }}/{{ task.subtasks_count }}
                  <VTooltip activator="parent">Subtasks closed</VTooltip>
                </span>
                <span v-else-if="checklistText(task)" class="d-flex align-center">
                  <VIcon icon="tabler-checkbox" size="14" class="me-1" />{{ checklistText(task) }}
                  <VTooltip activator="parent">Checklist items done</VTooltip>
                </span>
              </div>

              <div class="d-flex align-center gap-2 text-caption text-medium-emphasis text-no-wrap">
                <span class="text-truncate">{{ task.code }}</span>
                <VIcon v-if="task.is_blocked" icon="tabler-lock" color="warning" size="14">
                  <VTooltip activator="parent">Blocked by {{ task.open_blockers_count }} unfinished task(s)</VTooltip>
                </VIcon>
                <VSpacer />
                <VAvatar v-if="task.assignee" :color="avatarColor(task.assignee.id)" variant="tonal" size="24" class="flex-shrink-0">
                  <span class="text-caption">{{ initials(task.assignee.name) }}</span>
                  <VTooltip activator="parent">{{ task.assignee.name }}</VTooltip>
                </VAvatar>
                <VAvatar v-else size="24" variant="outlined" class="text-disabled flex-shrink-0">
                  <VIcon icon="tabler-user" size="14" />
                  <VTooltip activator="parent">Unassigned</VTooltip>
                </VAvatar>
              </div>
            </VCardText>
          </VCard>

          <div v-if="!column.tasks.length && !dragged" class="text-center text-body-2 text-disabled py-4">
            No tasks
          </div>

          <VBtn
            v-if="column.tasks.length < column.total"
            variant="text"
            size="small"
            :loading="taskStore.loadingColumnIds.includes(column.status.id)"
            @click="taskStore.loadMoreColumn(column)"
          >
            Show {{ Math.min(20, column.total - column.tasks.length) }} more
          </VBtn>

          <template v-if="taskPermission?.create && !isClosedColumn(column)">
            <div v-if="addingTo === column.status.id" class="add-card pa-2">
              <textarea
                v-model="newTitle"
                class="add-card__input"
                rows="2"
                placeholder="What needs doing? Press Enter to add"
                :disabled="isAdding"
                autofocus
                @keydown.enter.exact.prevent="submitAdd(column)"
                @keydown.esc="addingTo = null"
              />
              <div class="d-flex gap-2">
                <VBtn size="small" :loading="isAdding" :disabled="!newTitle.trim()" @click="submitAdd(column)">Add</VBtn>
                <VBtn size="small" variant="text" @click="addingTo = null">Cancel</VBtn>
              </div>
            </div>
            <VBtn v-else variant="text" size="small" color="secondary" prepend-icon="tabler-plus" class="justify-start" @click="startAdding(column)">
              Add task
            </VBtn>
          </template>
        </div>
      </section>
    </div>
  </div>
</template>

<style scoped>
.board-scroller {
  overflow-x: auto;
}

.board {
  align-items: flex-start;
  min-block-size: 24rem;
}

.board-column {
  flex: 1 1 0;
  min-inline-size: 13rem;
  max-inline-size: 22rem;
  border-radius: 10px;
  background: rgba(var(--v-theme-on-surface), 0.04);
  max-block-size: calc(100vh - 16rem);
  min-block-size: 10rem;
  transition: background 0.15s ease, opacity 0.15s ease, box-shadow 0.15s ease;
}

.board-column.is-over {
  background: rgba(var(--v-theme-primary), 0.08);
  box-shadow: inset 0 0 0 2px rgba(var(--v-theme-primary), 0.5);
}

.board-column.is-folded {
  flex: 0 0 3rem;
  min-inline-size: 3rem;
}

.folded-header {
  display: flex;
  flex-direction: column;
  align-items: center;
  padding-block: 0.75rem;
  gap: 0.5rem;
}

.folded-label {
  color: rgba(var(--v-theme-on-surface), var(--v-high-emphasis-opacity));
  font-weight: 500;
  writing-mode: vertical-rl;
}

.board-column.is-blocked {
  opacity: 0.45;
}

.board-cards {
  overflow-y: auto;
}

.board-card {
  flex-shrink: 0;
  transition: box-shadow 0.15s ease, transform 0.15s ease;
  cursor: pointer;
}

.board-card:hover {
  box-shadow: 0 4px 14px rgba(0, 0, 0, 0.1) !important;
}

.board-card.is-dragging {
  opacity: 0.4;
}

.cursor-grab {
  cursor: grab;
}

.card-title {
  display: -webkit-box;
  overflow: hidden;
  -webkit-box-orient: vertical;
  -webkit-line-clamp: 2;
  line-height: 1.35;
}

.add-card {
  border-radius: 8px;
  background: rgb(var(--v-theme-surface));
  box-shadow: 0 1px 4px rgba(0, 0, 0, 0.08);
}

.add-card__input {
  inline-size: 100%;
  border: none;
  color: rgb(var(--v-theme-on-surface));
  outline: none;
  resize: none;
}

.is-refreshing {
  opacity: 0.7;
  transition: opacity 0.2s ease;
}
</style>

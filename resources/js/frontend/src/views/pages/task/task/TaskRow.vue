<script setup>
import { usePermissionStore } from "@/store/Permission.js";
import { TASK_PRIORITIES, priorityColor, useTaskStore } from "@/store/features/task/Task.js";
import { useTaskStatusStore } from "@/store/features/task/TaskStatus.js";
import EmployeePicker from "@/views/pages/task/task/EmployeePicker.vue";
import { avatarColor, dueHint, formatDate, initials } from "@/views/pages/task/task/taskDisplay.js";

const props = defineProps({
  task: { type: Object, required: true },
  level: { type: Number, default: 0 },
  selectable: { type: Boolean, default: false },
  tree: { type: Boolean, default: false },
});

// Named so the row can render its own subtasks recursively.
defineOptions({ name: "TaskRow" });

const taskStore = useTaskStore();
const statusStore = useTaskStatusStore();
const permission = usePermissionStore();
const taskPermission = computed(() => permission.getPermission.task);

const isArchived = computed(() => !!props.task.archived_at);
const canManage = computed(() => taskPermission.value?.edit && props.task.abilities?.manage && !isArchived.value);
const canTransition = computed(() => taskPermission.value?.edit && props.task.abilities?.transition && !isArchived.value);
const isExpanded = computed(() => taskStore.expandedIds.includes(props.task.id));
const children = computed(() => taskStore.children[props.task.id] ?? []);
const due = computed(() => dueHint(props.task));
const progress = computed(() => (props.task.progress?.total ? props.task.progress : null));
const selected = computed(() => taskStore.selectedIds.includes(props.task.id));
const hasMeta = computed(() =>
  (!props.tree && props.task.parent) || (props.tree && props.task.subtasks_count) || props.task.recurrence_id || isArchived.value,
);
const shortDue = computed(() =>
  props.task.due_date
    ? new Date(`${props.task.due_date}T00:00:00`).toLocaleDateString(undefined, { day: "numeric", month: "short" })
    : null,
);

const assigneeMenu = ref(false);
const dueMenu = ref(false);

const toggleSelected = (checked) => {
  taskStore.selectedIds = checked
    ? [...taskStore.selectedIds, props.task.id]
    : taskStore.selectedIds.filter((id) => id !== props.task.id);
};

const setAssignee = async (employeeId) => {
  assigneeMenu.value = false;
  if (employeeId !== props.task.assignee_id) await taskStore.patchRow(props.task, { assignee_id: employeeId });
};

const setDue = async (date) => {
  dueMenu.value = false;
  if ((date || null) !== props.task.due_date) await taskStore.patchRow(props.task, { due_date: date || null });
};
</script>

<template>
  <tr :class="[`row-level-${Math.min(props.level, 3)}`, { 'row-selected': selected }]">
    <td v-if="props.selectable || props.tree" class="control-cell">
      <div class="d-flex align-center">
        <VCheckboxBtn
          v-if="props.selectable"
          :model-value="selected"
          density="compact"
          :aria-label="`Select ${props.task.code}`"
          @update:model-value="toggleSelected"
        />
        <IconBtn
          v-if="props.tree && props.task.subtasks_count"
          size="small"
          :aria-label="isExpanded ? 'Hide subtasks' : 'Show subtasks'"
          @click="taskStore.toggleChildren(props.task)"
        >
          <VIcon :icon="isExpanded ? 'tabler-chevron-down' : 'tabler-chevron-right'" size="18" />
        </IconBtn>
      </div>
    </td>

    <td class="key-cell">
      <span class="code-key">{{ props.task.code }}</span>
    </td>

    <td class="py-2 task-title-cell">
      <div class="d-flex align-center gap-1" :style="{ paddingInlineStart: `${props.level * 20}px` }">
        <VIcon v-if="props.level" icon="tabler-corner-down-right" size="16" class="text-medium-emphasis flex-shrink-0" />
        <div class="min-w-0 title-block">
          <RouterLink v-slot="{ href }" :to="{ name: 'task-task-id', params: { id: props.task.id } }" custom>
            <a
              :href="href"
              class="text-body-1 font-weight-medium text-high-emphasis task-link d-block text-truncate"
              :title="props.task.title"
              @click.exact.prevent="taskStore.openDrawer(props.task.id)"
            >
              {{ props.task.title }}
            </a>
          </RouterLink>
          <div v-if="hasMeta" class="d-flex align-center gap-1 text-caption text-medium-emphasis">
            <template v-if="!props.tree && props.task.parent">
              <VIcon icon="tabler-corner-down-right" size="14" />
              <RouterLink :to="{ name: 'task-task-id', params: { id: props.task.parent.id } }" class="text-medium-emphasis">
                {{ props.task.parent.code }}
              </RouterLink>
            </template>
            <span v-if="props.tree && props.task.subtasks_count" class="d-flex align-center">
              <VIcon icon="tabler-subtask" size="14" class="me-1" />{{ props.task.subtasks_count }} subtask{{ props.task.subtasks_count === 1 ? "" : "s" }}
            </span>
            <VIcon v-if="props.task.recurrence_id" icon="tabler-repeat" size="14" color="primary">
              <VTooltip activator="parent">Part of a repeating series</VTooltip>
            </VIcon>
            <VChip v-if="isArchived" size="x-small" variant="outlined">Archived</VChip>
          </div>
        </div>
      </div>
    </td>

    <td>
      <VMenu :disabled="!canTransition">
        <template #activator="{ props: menuProps }">
          <div class="d-flex align-center gap-1">
            <VChip v-bind="menuProps" size="small" :color="props.task.status?.color" variant="tonal" :class="{ 'cursor-pointer': canTransition }">
              <VIcon icon="tabler-circle-filled" size="8" start />
              {{ props.task.status?.name }}
              <VIcon v-if="canTransition" icon="tabler-chevron-down" size="12" end />
            </VChip>
            <VIcon v-if="props.task.is_blocked" icon="tabler-lock" color="warning" size="18">
              <VTooltip activator="parent">Blocked by {{ props.task.open_blockers_count }} unfinished task(s)</VTooltip>
            </VIcon>
          </div>
        </template>
        <VList density="compact">
          <VListItem
            v-for="status in statusStore.getActiveTaskStatuses.filter((s) => s.id !== props.task.task_status_id)"
            :key="status.id"
            @click="taskStore.transition(props.task, status).catch(() => {})"
          >
            <template #prepend>
              <VIcon icon="tabler-circle-filled" :color="status.color" size="10" class="me-2" />
            </template>
            <VListItemTitle>{{ status.name }}</VListItemTitle>
          </VListItem>
        </VList>
      </VMenu>
    </td>

    <td>
      <VMenu :disabled="!canManage">
        <template #activator="{ props: menuProps }">
          <span v-bind="menuProps" class="d-flex align-center gap-1" :class="{ 'editable-cell': canManage }" :title="`${props.task.priority?.label} priority`">
            <VIcon :icon="props.task.priority?.value >= 4 ? 'tabler-flag-filled' : 'tabler-flag'" :color="priorityColor(props.task.priority?.value)" size="18" />
            <span class="priority-label">{{ props.task.priority?.label }}</span>
          </span>
        </template>
        <VList density="compact">
          <VListItem v-for="priority in TASK_PRIORITIES" :key="priority.value" @click="taskStore.patchRow(props.task, { priority: priority.value })">
            <template #prepend>
              <VIcon icon="tabler-flag" :color="priority.color" size="18" class="me-2" />
            </template>
            <VListItemTitle>{{ priority.title }}</VListItemTitle>
          </VListItem>
        </VList>
      </VMenu>
    </td>

    <td>
      <VMenu v-model="assigneeMenu" :disabled="!canManage" :close-on-content-click="false" min-width="300">
        <template #activator="{ props: menuProps }">
          <div v-bind="menuProps" class="d-flex align-center gap-2" :class="{ 'editable-cell': canManage }">
            <template v-if="props.task.assignee">
              <VAvatar :color="avatarColor(props.task.assignee.id)" variant="tonal" size="24">
                <span class="avatar-initials">{{ initials(props.task.assignee.name) }}</span>
              </VAvatar>
              <span class="assignee-name text-truncate" :title="props.task.assignee.name">{{ props.task.assignee.name }}</span>
            </template>
            <span v-else class="text-disabled d-flex align-center gap-1">
              <VIcon icon="tabler-user-off" size="18" /> Unassigned
            </span>
          </div>
        </template>
        <VCard class="pa-3">
          <EmployeePicker
            :model-value="props.task.assignee_id"
            :known="[props.task.assignee].filter(Boolean)"
            placeholder="Search people"
            density="compact"
            autofocus
            start-open
            @update:model-value="setAssignee"
          />
        </VCard>
      </VMenu>
    </td>

    <td>
      <VMenu v-model="dueMenu" :disabled="!canManage" :close-on-content-click="false">
        <template #activator="{ props: menuProps }">
          <div v-bind="menuProps" :class="{ 'editable-cell': canManage }">
            <span v-if="shortDue" class="due-pill" :class="due ? `due-pill--${due.color}` : null">{{ shortDue }}</span>
            <span v-else class="text-disabled">—</span>
            <VTooltip v-if="props.task.due_date" activator="parent" location="top">
              {{ formatDate(props.task.due_date) }}<template v-if="due"> · {{ due.text }}</template>
            </VTooltip>
          </div>
        </template>
        <VCard class="pa-3" min-width="280">
          <AppDateTimePicker
            :model-value="props.task.due_date"
            placeholder="No due date"
            clearable
            :config="{ dateFormat: 'Y-m-d', inline: true, minDate: props.task.start_date }"
            @update:model-value="setDue"
          />
        </VCard>
      </VMenu>
    </td>

    <td class="col-progress" style="min-inline-size: 7rem">
      <template v-if="progress">
        <div class="d-flex justify-space-between text-caption mb-1">
          <span>{{ progress.percent }}%</span>
          <span class="text-disabled">{{ progress.completed }}/{{ progress.total }}</span>
        </div>
        <VProgressLinear :model-value="progress.percent" :color="progress.percent === 100 ? 'success' : 'primary'" rounded height="6" />
      </template>
      <span v-else class="text-disabled">—</span>
    </td>

    <td class="text-end pe-2">
      <VMenu location="bottom end">
        <template #activator="{ props: menuProps }">
          <IconBtn v-bind="menuProps" size="small" :aria-label="`Actions for ${props.task.code}`">
            <VIcon icon="tabler-dots" size="18" />
          </IconBtn>
        </template>
        <VList density="compact" min-width="180">
          <VListItem prepend-icon="tabler-layout-sidebar-right" title="Quick view" @click="taskStore.openDrawer(props.task.id)" />
          <VListItem prepend-icon="tabler-arrows-maximize" title="Open full page" :to="{ name: 'task-task-id', params: { id: props.task.id } }" />
          <template v-if="taskPermission?.delete && props.task.abilities?.manage">
            <VDivider class="my-1" />
            <VListItem v-if="!isArchived" prepend-icon="tabler-archive" title="Archive" base-color="error" @click="taskStore.archive(props.task)" />
            <VListItem v-else prepend-icon="tabler-restore" title="Restore" base-color="success" @click="taskStore.restore(props.task)" />
          </template>
        </VList>
      </VMenu>
    </td>
  </tr>

  <template v-if="props.tree && isExpanded">
    <TaskRow
      v-for="child in children"
      :key="child.id"
      :task="child"
      :level="props.level + 1"
      :selectable="props.selectable"
      tree
    />
    <tr v-if="!taskStore.children[props.task.id]">
      <td :colspan="9" class="text-caption text-disabled" :style="{ paddingInlineStart: `${(props.level + 1) * 20 + 80}px` }">
        Loading subtasks…
      </td>
    </tr>
  </template>
</template>

<style scoped>
.control-cell {
  inline-size: 4.5rem;
  padding-inline: 8px 0 !important;
  white-space: nowrap;
}

.key-cell {
  inline-size: 1%;
  white-space: nowrap;
}

.task-title-cell {
  inline-size: 100%;
}

.avatar-initials {
  font-size: 10px;
  font-weight: 600;
}

.due-pill {
  display: inline-block;
  border-radius: 6px;
  background: rgba(var(--v-theme-on-surface), 0.05);
  color: rgba(var(--v-theme-on-surface), 0.75);
  font-family: var(--font-mono);
  font-size: 11.5px;
  font-weight: 500;
  padding-block: 2px;
  padding-inline: 8px;
}

.due-pill--error {
  background: rgba(var(--v-theme-error), 0.1);
  color: rgb(var(--v-theme-error));
}

.due-pill--warning {
  background: rgba(var(--v-theme-warning), 0.12);
  color: rgb(var(--v-theme-warning-darken-1));
}

.due-pill--info {
  background: rgba(var(--v-theme-info), 0.08);
  color: rgb(var(--v-theme-info));
}

/* Long titles are cut with an ellipsis so the row stays two lines and the
   table never pushes the action column off screen. */
.title-block {
  max-inline-size: clamp(14rem, 26vw, 34rem);
}

.assignee-name {
  max-inline-size: 8rem;
}

.task-link {
  text-decoration: none;
}

.task-link:hover {
  color: rgb(var(--v-theme-primary)) !important;
}

/* Each subtask level is a little more tinted, with an accent on the left. */
.row-level-1 {
  background: rgba(var(--v-theme-primary), 0.04);
}

.row-level-2 {
  background: rgba(var(--v-theme-primary), 0.08);
}

.row-level-3 {
  background: rgba(var(--v-theme-primary), 0.12);
}

.row-level-1 > td:first-child,
.row-level-2 > td:first-child,
.row-level-3 > td:first-child {
  box-shadow: inset 3px 0 0 rgba(var(--v-theme-primary), 0.5);
}

.row-selected {
  background: rgba(var(--v-theme-primary), 0.1);
}

/* Laptop widths: progress is hidden and priority shows as a flag only. */
@media (max-width: 1399px) {
  .col-progress,
  .priority-label {
    display: none;
  }
}

.editable-cell {
  border-radius: 6px;
  cursor: pointer;
  margin-inline: -6px;
  padding-block: 2px;
  padding-inline: 6px;
}

.editable-cell:hover {
  background: rgba(var(--v-theme-on-surface), 0.05);
}
</style>

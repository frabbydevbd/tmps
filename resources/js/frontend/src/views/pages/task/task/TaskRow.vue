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

const unitLabel = (unit) => [unit.department?.name, unit.team?.name].filter(Boolean).join(" · ") || unit.company?.name;
// Several people from the same team give the same label; show it once.
const units = computed(() => {
  const seen = new Set();

  return (props.task.org_units ?? []).filter((unit) => {
    const key = `${unit.company?.id}|${unitLabel(unit)}`;
    if (seen.has(key)) return false;
    seen.add(key);

    return true;
  });
});
const companies = computed(() => [...new Set(units.value.map((unit) => unit.company?.name))]);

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
  <tr :class="{ 'row-selected': selected, 'row-child': props.level > 0 }">
    <td v-if="props.selectable">
      <VCheckboxBtn :model-value="selected" :aria-label="`Select ${props.task.code}`" @update:model-value="toggleSelected" />
    </td>

    <td class="py-3 task-title-cell">
      <div class="d-flex align-start" :style="{ paddingInlineStart: `${props.level * 24}px` }">
        <IconBtn
          v-if="props.tree && props.task.subtasks_count"
          size="small"
          class="me-1 mt-n1"
          :aria-label="isExpanded ? 'Hide subtasks' : 'Show subtasks'"
          @click="taskStore.toggleChildren(props.task)"
        >
          <VIcon :icon="isExpanded ? 'tabler-chevron-down' : 'tabler-chevron-right'" size="18" />
        </IconBtn>
        <span v-else-if="props.tree" class="tree-spacer" />
        <div class="min-w-0">
          <RouterLink
            :to="{ name: 'task-task-id', params: { id: props.task.id } }"
            class="text-body-1 font-weight-medium text-high-emphasis task-link"
          >
            <VIcon v-if="props.level" icon="tabler-subtask" size="16" class="me-1 text-medium-emphasis" />
            {{ props.task.title }}
          </RouterLink>
          <div class="d-flex flex-wrap align-center gap-1 text-body-2 text-medium-emphasis">
            <span>{{ props.task.code }}</span>
            <template v-if="!props.tree && props.task.parent">
              <VIcon icon="tabler-corner-down-right" size="14" />
              <RouterLink :to="{ name: 'task-task-id', params: { id: props.task.parent.id } }" class="text-medium-emphasis">
                {{ props.task.parent.code }}
              </RouterLink>
            </template>
            <VIcon v-if="props.task.recurrence_id" icon="tabler-repeat" size="14" color="primary">
              <VTooltip activator="parent">Part of a repeating series</VTooltip>
            </VIcon>
            <VChip v-if="isArchived" size="x-small" variant="outlined">Archived</VChip>
          </div>
          <div v-if="units.length || props.task.tags?.length" class="d-flex flex-wrap gap-1 mt-1">
            <VChip
              v-for="unit in units.slice(0, 2)"
              :key="unit.id"
              size="x-small"
              variant="outlined"
              prepend-icon="tabler-building"
            >
              {{ unitLabel(unit) }}
              <VTooltip activator="parent">
                {{ [unit.company?.name, unit.branch?.name, unit.department?.name, unit.team?.name].filter(Boolean).join(" › ") }}
              </VTooltip>
            </VChip>
            <span v-if="units.length > 2" class="text-caption text-disabled">+{{ units.length - 2 }}</span>
            <VChip v-if="companies.length > 1" size="x-small" color="info" variant="tonal">{{ companies.length }} companies</VChip>
            <VChip
              v-for="tag in props.task.tags?.slice(0, 2)"
              :key="tag.id"
              size="x-small"
              :color="tag.color"
              variant="tonal"
              @click="taskStore.search.tag = tag.name"
            >
              {{ tag.name }}
            </VChip>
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
          <span v-bind="menuProps" class="d-flex align-center gap-1" :class="{ 'editable-cell': canManage }">
            <VIcon :icon="props.task.priority?.value >= 4 ? 'tabler-flag-filled' : 'tabler-flag'" :color="priorityColor(props.task.priority?.value)" size="18" />
            {{ props.task.priority?.label }}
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
              <VAvatar :color="avatarColor(props.task.assignee.id)" variant="tonal" size="30">
                <span class="text-sm font-weight-medium">{{ initials(props.task.assignee.name) }}</span>
              </VAvatar>
              <span>{{ props.task.assignee.name }}</span>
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
            <div>{{ formatDate(props.task.due_date) }}</div>
            <div v-if="due" class="text-caption" :class="`text-${due.color}`">{{ due.text }}</div>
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

    <td style="min-inline-size: 7rem">
      <template v-if="progress">
        <div class="d-flex justify-space-between text-caption mb-1">
          <span>{{ progress.percent }}%</span>
          <span class="text-disabled">{{ progress.completed }}/{{ progress.total }}</span>
        </div>
        <VProgressLinear :model-value="progress.percent" :color="progress.percent === 100 ? 'success' : 'primary'" rounded height="6" />
      </template>
      <span v-else class="text-disabled">—</span>
    </td>

    <td class="text-end">
      <IconBtn :to="{ name: 'task-task-id', params: { id: props.task.id } }">
        <VIcon icon="tabler-eye" />
        <VTooltip activator="parent">Open</VTooltip>
      </IconBtn>
      <IconBtn v-if="taskPermission?.delete && props.task.abilities?.manage && !isArchived" color="error" @click="taskStore.archive(props.task)">
        <VIcon icon="tabler-archive" />
        <VTooltip activator="parent">Archive</VTooltip>
      </IconBtn>
      <IconBtn v-if="taskPermission?.delete && props.task.abilities?.manage && isArchived" color="success" @click="taskStore.restore(props.task)">
        <VIcon icon="tabler-restore" />
        <VTooltip activator="parent">Restore</VTooltip>
      </IconBtn>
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
      <td :colspan="props.selectable ? 8 : 7" class="text-caption text-disabled" :style="{ paddingInlineStart: `${(props.level + 1) * 24 + 56}px` }">
        Loading subtasks…
      </td>
    </tr>
  </template>
</template>

<style scoped>
.task-title-cell {
  max-inline-size: 30rem;
  white-space: normal;
}

.task-link {
  text-decoration: none;
}

.task-link:hover {
  color: rgb(var(--v-theme-primary)) !important;
}

.tree-spacer {
  display: inline-block;
  flex: 0 0 auto;
  inline-size: 34px;
}

.row-selected {
  background: rgba(var(--v-theme-primary), 0.05);
}

.row-child {
  background: rgba(var(--v-theme-on-surface), 0.015);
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

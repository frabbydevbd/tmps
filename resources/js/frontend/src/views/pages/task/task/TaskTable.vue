<script setup>
import { usePermissionStore } from "@/store/Permission.js";
import { priorityColor, useTaskStore } from "@/store/features/task/Task.js";
import TaskBulkBar from "@/views/pages/task/task/TaskBulkBar.vue";
import { avatarColor, dueHint, formatDate, formatEstimate, initials } from "@/views/pages/task/task/taskDisplay.js";
import { TABLE_COLUMNS } from "@/views/pages/task/task/taskTableColumns.js";

// Flat, sortable task table with the columns the user picked.
const taskStore = useTaskStore();
const permission = usePermissionStore();
const canSelect = computed(() => !!permission.getPermission.task?.edit);
const search = taskStore.search;
const rows = computed(() => taskStore.getTasks?.data ?? []);
const columns = computed(() => TABLE_COLUMNS.filter((column) => taskStore.tableColumns.includes(column.key)));

const sortIcon = (sortKey) => {
  if (search.sort_by !== sortKey) return "tabler-arrows-sort";

  return search.sort_direction === "asc" ? "tabler-sort-ascending" : "tabler-sort-descending";
};
// Ascending first, then descending, then back to the default order.
const sortBy = (sortKey) => {
  if (search.sort_by !== sortKey) {
    search.sort_by = sortKey;
    search.sort_direction = "asc";
  } else if (search.sort_direction === "asc") {
    search.sort_direction = "desc";
  } else {
    search.sort_by = null;
    search.sort_direction = null;
  }
};
const ariaSort = (sortKey) => (search.sort_by === sortKey ? (search.sort_direction === "asc" ? "ascending" : "descending") : "none");

const pageIds = computed(() => rows.value.map((task) => task.id));
const allSelected = computed(() => pageIds.value.length > 0 && pageIds.value.every((id) => taskStore.selectedIds.includes(id)));
const toggleAll = (checked) => {
  taskStore.selectedIds = checked
    ? [...new Set([...taskStore.selectedIds, ...pageIds.value])]
    : taskStore.selectedIds.filter((id) => !pageIds.value.includes(id));
};
const toggleOne = (task, checked) => {
  taskStore.selectedIds = checked ? [...taskStore.selectedIds, task.id] : taskStore.selectedIds.filter((id) => id !== task.id);
};

// "Oct 26"; the year only when it is not this year.
const shortDate = (value) => {
  if (!value) return null;
  const date = new Date(`${String(value).slice(0, 10)}T00:00:00`);

  return date.toLocaleDateString(undefined, { day: "numeric", month: "short", ...(date.getFullYear() !== new Date().getFullYear() ? { year: "numeric" } : {}) });
};
const department = (task) => task.org_units?.find((unit) => unit.department)?.department?.name ?? null;
const isOverEstimate = (task) => task.estimate_minutes && task.logged_minutes > task.estimate_minutes;
</script>

<template>
  <div>
    <TaskBulkBar v-if="canSelect" />
    <div class="table-scroll">
      <VTable density="compact" class="task-grid text-no-wrap">
        <thead>
          <tr>
            <th v-if="canSelect" class="task-grid__check">
              <VCheckboxBtn
                density="compact"
                :model-value="allSelected"
                :indeterminate="!allSelected && taskStore.selectedIds.length > 0"
                aria-label="Select all tasks on this page"
                @update:model-value="toggleAll"
              />
            </th>
            <th :aria-sort="ariaSort('code')">
              <button type="button" class="sort-btn" @click="sortBy('code')">Key <VIcon :icon="sortIcon('code')" size="14" /></button>
            </th>
            <th :aria-sort="ariaSort('title')" class="task-grid__summary">
              <button type="button" class="sort-btn" @click="sortBy('title')">Summary <VIcon :icon="sortIcon('title')" size="14" /></button>
            </th>
            <th v-for="column in columns" :key="column.key" :class="column.align === 'end' && 'text-end'" :aria-sort="column.sort ? ariaSort(column.sort) : undefined">
              <button v-if="column.sort" type="button" class="sort-btn" @click="sortBy(column.sort)">
                {{ column.title }} <VIcon :icon="sortIcon(column.sort)" size="14" />
              </button>
              <template v-else>{{ column.title }}</template>
            </th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="task in rows" :key="task.id" :class="{ 'row-selected': taskStore.selectedIds.includes(task.id) }">
            <td v-if="canSelect" class="task-grid__check">
              <VCheckboxBtn
                density="compact"
                :model-value="taskStore.selectedIds.includes(task.id)"
                :aria-label="`Select ${task.code}`"
                @update:model-value="toggleOne(task, $event)"
              />
            </td>
            <td><span class="code-key">{{ task.code }}</span></td>
            <td class="task-grid__summary">
              <RouterLink v-slot="{ href }" :to="{ name: 'task-task-id', params: { id: task.id } }" custom>
                <a :href="href" class="task-grid__title" :title="task.title" @click.exact.prevent="taskStore.openDrawer(task.id)">
                  {{ task.title }}
                </a>
              </RouterLink>
              <VIcon v-if="task.is_blocked" icon="tabler-lock" color="warning" size="14" class="ms-1">
                <VTooltip activator="parent">Blocked by {{ task.open_blockers_count }} unfinished task(s)</VTooltip>
              </VIcon>
            </td>
            <td v-for="column in columns" :key="column.key" :class="column.align === 'end' && 'text-end'">
              <template v-if="column.key === 'status'">
                <VChip size="x-small" :color="task.status?.color" variant="tonal">
                  <VIcon icon="tabler-circle-filled" size="7" start />{{ task.status?.name }}
                </VChip>
              </template>
              <span v-else-if="column.key === 'priority'" class="d-inline-flex align-center gap-1">
                <VIcon :icon="task.priority?.value >= 4 ? 'tabler-flag-filled' : 'tabler-flag'" :color="priorityColor(task.priority?.value)" size="15" />
                <span class="priority-label">{{ task.priority?.label }}</span>
                <VTooltip activator="parent">{{ task.priority?.label }} priority</VTooltip>
              </span>
              <template v-else-if="column.key === 'assignee' || column.key === 'reviewer'">
                <span v-if="task[column.key]" class="d-inline-flex align-center gap-2 person">
                  <VAvatar :color="avatarColor(task[column.key].id)" variant="tonal" size="20">
                    <span class="person__initials">{{ initials(task[column.key].name) }}</span>
                  </VAvatar>
                  <span class="text-truncate">{{ task[column.key].name }}</span>
                </span>
                <span v-else class="text-disabled">—</span>
              </template>
              <span v-else-if="column.key === 'project'" class="font-mono text-caption">
                {{ task.project?.code ?? "—" }}
                <VTooltip v-if="task.project" activator="parent">{{ task.project.name }}</VTooltip>
              </span>
              <span v-else-if="column.key === 'milestone'" class="cell-text">{{ task.milestone?.name ?? "—" }}</span>
              <span v-else-if="column.key === 'tags'" class="d-inline-flex gap-1">
                <VChip v-for="tag in (task.tags ?? []).slice(0, 2)" :key="tag.id" size="x-small" variant="outlined" :color="tag.color">{{ tag.name }}</VChip>
                <span v-if="(task.tags ?? []).length > 2" class="text-caption text-medium-emphasis">+{{ task.tags.length - 2 }}</span>
                <span v-if="!task.tags?.length" class="text-disabled">—</span>
              </span>
              <span v-else-if="column.key === 'department'" class="cell-text">{{ department(task) ?? "—" }}</span>
              <span v-else-if="column.key === 'start_date'">{{ shortDate(task.start_date) ?? "—" }}</span>
              <span v-else-if="column.key === 'due_date'" :class="dueHint(task) && `text-${dueHint(task).color}`">
                {{ shortDate(task.due_date) ?? "—" }}
                <VTooltip v-if="task.due_date" activator="parent">{{ formatDate(task.due_date) }}<template v-if="dueHint(task)"> · {{ dueHint(task).text }}</template></VTooltip>
              </span>
              <span v-else-if="column.key === 'estimate'" class="font-mono">{{ task.estimate_minutes ? formatEstimate(task.estimate_minutes) : "—" }}</span>
              <span v-else-if="column.key === 'logged'" class="font-mono" :class="isOverEstimate(task) && 'text-warning'">
                {{ task.logged_minutes ? formatEstimate(task.logged_minutes) : "—" }}
                <VTooltip v-if="isOverEstimate(task)" activator="parent">Over the {{ formatEstimate(task.estimate_minutes) }} estimate</VTooltip>
              </span>
              <span v-else-if="column.key === 'story_points'" class="font-mono">{{ task.story_points ?? "—" }}</span>
              <span v-else-if="column.key === 'progress'" class="d-inline-flex align-center gap-2 progress-cell">
                <template v-if="task.progress?.total">
                  <VProgressLinear :model-value="task.progress.percent" :color="task.progress.percent === 100 ? 'success' : 'primary'" rounded height="5" />
                  <span class="text-caption">{{ task.progress.percent }}%</span>
                </template>
                <span v-else class="text-disabled">—</span>
              </span>
              <span v-else>{{ shortDate(task[column.key]) ?? "—" }}</span>
            </td>
          </tr>
        </tbody>
      </VTable>
    </div>
  </div>
</template>

<style scoped>
/* Many columns scroll inside the card; the page itself never scrolls sideways. */
.table-scroll {
  overflow-x: auto;
}

.task-grid :deep(th) {
  font-size: 11px !important;
  letter-spacing: 0.06em;
  text-transform: uppercase;
}

.task-grid :deep(td) {
  font-size: 13px;
}

.task-grid :deep(th),
.task-grid :deep(td) {
  padding-inline: 8px !important;
}

.task-grid__check {
  inline-size: 2rem;
  padding-inline: 6px 0 !important;
}

.task-grid__summary {
  min-inline-size: 10rem;
  inline-size: 100%;
}

.task-grid__title {
  display: inline-block;
  overflow: hidden;
  max-inline-size: clamp(10rem, 18vw, 30rem);
  color: rgb(var(--v-theme-on-surface));
  font-weight: 500;
  text-decoration: none;
  text-overflow: ellipsis;
  vertical-align: bottom;
}

.task-grid__title:hover {
  color: rgb(var(--v-theme-primary));
}

.sort-btn {
  display: inline-flex;
  align-items: center;
  color: inherit;
  font: inherit;
  gap: 4px;
  letter-spacing: inherit;
  text-transform: inherit;
}

.person {
  max-inline-size: 10rem;
}

.person__initials {
  font-size: 9px;
  font-weight: 600;
}

.cell-text {
  display: inline-block;
  overflow: hidden;
  max-inline-size: 10rem;
  text-overflow: ellipsis;
  vertical-align: bottom;
}

.progress-cell {
  min-inline-size: 5rem;
}

/* Laptop widths: priority shows as a flag only, as in the list. */
@media (max-width: 1399px) {
  .priority-label {
    display: none;
  }
}

.row-selected {
  background: rgba(var(--v-theme-primary), 0.08);
}
</style>

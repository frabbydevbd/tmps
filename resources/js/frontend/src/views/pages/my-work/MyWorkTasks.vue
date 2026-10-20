<script setup>
import { usePermissionStore } from "@/store/Permission.js";
import { GROUPINGS, INVOLVEMENTS, useMyWorkStore } from "@/store/features/my-work/MyWork.js";
import { priorityColor, TASK_PRIORITIES, useTaskStore } from "@/store/features/task/Task.js";
import { dueHint, formatDate, formatEstimate } from "@/views/pages/task/task/taskDisplay.js";
import { useDisplay } from "vuetify";

const store = useMyWorkStore();
const taskStore = useTaskStore();
const permission = usePermissionStore();
const timePermission = computed(() => permission.getPermission.timeEntry);
const { smAndDown } = useDisplay();

const search = computed(() => store.search);
const groups = computed(() => store.tasks?.groups ?? []);
const counts = computed(() => store.overview?.counts ?? {});
const collapsed = ref([]);

const groupingTitle = computed(() => GROUPINGS.find((item) => item.value === search.value.group_by)?.title);

const setInvolvement = (value) => {
  search.value.involvement = value;
  collapsed.value = [];
  store.fetchTasks();
};

const setGrouping = (value) => {
  search.value.group_by = value;
  collapsed.value = [];
  store.fetchTasks();
};

const searchTasks = debounce(() => store.fetchTasks(), 400);

const toggle = (key) => {
  collapsed.value = collapsed.value.includes(key)
    ? collapsed.value.filter((item) => item !== key)
    : [...collapsed.value, key];
};

/** Theme colour names or hex values, as stored on statuses. */
const colorValue = (color) =>
  !color ? "rgba(var(--v-theme-on-surface), 0.35)" : color.startsWith("#") ? color : `rgb(var(--v-theme-${color}))`;

const priorityTitle = (value) => TASK_PRIORITIES.find((item) => item.value === value)?.title;

const spent = (minutes) => (minutes ? formatEstimate(minutes) : "0h");

const effort = (task) => {
  if (!task.estimate_minutes && !task.logged_minutes) return null;

  return `${spent(task.logged_minutes)} / ${formatEstimate(task.estimate_minutes)}`;
};

const isOverEstimate = (task) => task.estimate_minutes && task.logged_minutes > task.estimate_minutes;

const emptyText = computed(() => {
  if (search.value.search_data) return ["No matching tasks", "Try a different word or code."];
  const title = INVOLVEMENTS.find((item) => item.value === search.value.involvement)?.title.toLowerCase();

  return [`Nothing open in ${title}`, "Open tasks you are involved in show up here."];
});
</script>

<template>
  <div>
    <div class="d-flex flex-wrap align-center gap-2 mb-3">
      <div class="segmented" role="group" aria-label="Involvement">
        <button
          v-for="item in INVOLVEMENTS"
          :key="item.value"
          type="button"
          :class="{ 'is-active': search.involvement === item.value }"
          @click="setInvolvement(item.value)"
        >
          {{ item.title }}
          <span v-if="counts[item.value] !== undefined" class="segmented__count">{{ counts[item.value] }}</span>
        </button>
      </div>

      <div class="d-flex align-center gap-2 ms-auto" :class="{ 'w-100': smAndDown }">
        <AppTextField
          v-model="search.search_data"
          placeholder="Search my tasks"
          prepend-inner-icon="tabler-search"
          density="compact"
          clearable
          class="flex-grow-1"
          style="min-inline-size: 180px;"
          @update:model-value="searchTasks"
        />
        <VMenu location="bottom end">
          <template #activator="{ props: menuProps }">
            <button v-bind="menuProps" type="button" class="facet-btn" aria-label="Group by">
              <VIcon icon="tabler-layout-rows" size="16" />
              <span v-if="!smAndDown" class="facet-btn__label">Group</span>
              <span class="facet-btn__value">{{ groupingTitle }}</span>
            </button>
          </template>
          <VList density="compact">
            <VListItem
              v-for="item in GROUPINGS"
              :key="item.value"
              :active="search.group_by === item.value"
              @click="setGrouping(item.value)"
            >
              <VListItemTitle>{{ item.title }}</VListItemTitle>
            </VListItem>
          </VList>
        </VMenu>
      </div>
    </div>

    <div v-if="store.isTasksLoading && !store.tasks" class="d-flex flex-column gap-3">
      <VSkeletonLoader v-for="n in 3" :key="n" type="list-item-two-line@3" class="rounded-lg" />
    </div>

    <VCard v-else-if="!groups.length" class="empty-state text-center pa-10">
      <VAvatar color="primary" variant="tonal" size="56" class="mb-3">
        <VIcon icon="tabler-checks" size="28" />
      </VAvatar>
      <h5 class="text-h5 mb-1">{{ emptyText[0] }}</h5>
      <p class="text-medium-emphasis mb-0">{{ emptyText[1] }}</p>
    </VCard>

    <div v-else class="d-flex flex-column gap-3" :class="{ 'is-refreshing': store.isTasksLoading }">
      <VCard v-for="group in groups" :key="group.key" class="task-group">
        <button type="button" class="task-group__header" :aria-expanded="!collapsed.includes(group.key)" @click="toggle(group.key)">
          <VIcon :icon="collapsed.includes(group.key) ? 'tabler-chevron-right' : 'tabler-chevron-down'" size="16" class="text-medium-emphasis" />
          <span class="task-group__dot" :style="{ background: colorValue(group.color) }" />
          <h2 class="task-group__title">{{ group.label }}</h2>
          <span class="task-group__count">{{ group.count }}</span>
          <span class="task-group__effort">
            <template v-if="group.estimate_minutes || group.logged_minutes">
              {{ spent(group.logged_minutes) }} logged ·
              {{ formatEstimate(group.estimate_minutes) }} estimated
            </template>
          </span>
        </button>

        <div v-if="!collapsed.includes(group.key)">
          <div
            v-for="task in group.tasks"
            :key="task.id"
            class="task-line"
            role="button"
            tabindex="0"
            @click="taskStore.openDrawer(task.id)"
            @keydown.enter="taskStore.openDrawer(task.id)"
          >
            <span class="task-line__status" :style="{ background: colorValue(task.status?.color) }" :title="task.status?.name" />
            <span class="code-key task-line__code">{{ task.code }}</span>
            <span class="task-line__title">
              <span class="task-line__name">{{ task.title }}</span>
              <span v-if="task.parent" class="task-line__parent">in {{ task.parent.code }} · {{ task.parent.title }}</span>
            </span>
            <VChip v-if="task.project && search.group_by !== 'project' && !smAndDown" size="x-small" variant="tonal" class="task-line__project">
              {{ task.project.name }}
            </VChip>
            <VChip v-if="search.group_by !== 'status' && !smAndDown" size="x-small" :color="task.status?.color" variant="tonal">
              {{ task.status?.name }}
            </VChip>
            <VIcon
              v-if="search.group_by !== 'priority'"
              :icon="task.priority >= 4 ? 'tabler-flag-filled' : 'tabler-flag'"
              :color="priorityColor(task.priority)"
              size="16"
              :title="`${priorityTitle(task.priority)} priority`"
            />
            <span v-if="effort(task) && !smAndDown" class="task-line__effort" :class="{ 'text-warning': isOverEstimate(task) }">
              {{ effort(task) }}
            </span>
            <VChip
              v-if="task.due_date"
              size="x-small"
              variant="tonal"
              :color="dueHint(task)?.color ?? 'secondary'"
              class="task-line__due"
              :title="dueHint(task)?.text"
            >
              {{ formatDate(task.due_date) }}
            </VChip>
            <IconBtn
              v-if="timePermission?.create"
              size="small"
              aria-label="Log time"
              @click.stop="store.openEntry({ task })"
            >
              <VIcon icon="tabler-clock-plus" size="18" />
              <VTooltip activator="parent">Log time</VTooltip>
            </IconBtn>
          </div>
        </div>
      </VCard>

      <p v-if="store.tasks?.truncated" class="text-caption text-medium-emphasis text-center mb-0">
        Showing the first {{ store.tasks.total }} tasks. Use search to find others.
      </p>
    </div>
  </div>
</template>

<style scoped>
.segmented__count {
  color: var(--wm-muted);
  font-family: var(--font-mono);
  font-size: 10.5px;
  margin-inline-start: 4px;
}

.is-refreshing {
  opacity: 0.6;
  transition: opacity 0.2s;
}

.task-group {
  overflow: hidden;
}

.task-group__header {
  display: flex;
  align-items: center;
  border-block-end: 1px solid var(--wm-line);
  background: rgba(var(--v-theme-on-surface), 0.02);
  gap: 9px;
  inline-size: 100%;
  padding-block: 10px;
  padding-inline: 12px 15px;
  text-align: start;
}

.task-group__dot {
  flex: 0 0 auto;
  border-radius: 50%;
  block-size: 7px;
  inline-size: 7px;
}

.task-group__title {
  margin: 0;
  font-size: 12.5px;
  font-weight: 600;
}

.task-group__count {
  color: var(--wm-muted);
  font-family: var(--font-mono);
  font-size: 11px;
}

.task-group__effort {
  color: var(--wm-muted);
  font-size: 11.5px;
  margin-inline-start: auto;
}

.task-line {
  display: flex;
  align-items: center;
  border-block-end: 1px solid rgba(var(--v-theme-on-surface), 0.05);
  cursor: pointer;
  gap: 11px;
  min-block-size: 44px;
  padding-block: 6px;
  padding-inline: 15px 8px;
}

.task-line:last-child {
  border-block-end: none;
}

.task-line:hover,
.task-line:focus-visible {
  background: rgba(var(--v-theme-on-surface), 0.03);
  outline: none;
}

.task-line__status {
  flex: 0 0 auto;
  border-radius: 50%;
  block-size: 8px;
  inline-size: 8px;
}

.task-line__code {
  flex: 0 0 auto;
  inline-size: 84px;
}

.task-line__title {
  display: flex;
  flex: 1;
  flex-direction: column;
  min-inline-size: 0;
}

.task-line__name,
.task-line__parent {
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.task-line__name {
  font-size: 13px;
  font-weight: 500;
}

.task-line__parent {
  color: var(--wm-muted);
  font-size: 11.5px;
}

.task-line__project {
  max-inline-size: 140px;
}

.task-line__effort {
  color: var(--wm-muted);
  font-family: var(--font-mono);
  font-size: 11px;
  inline-size: 86px;
  text-align: end;
  white-space: nowrap;
}

.task-line__due {
  flex: 0 0 auto;
  font-family: var(--font-mono);
}

@media (max-width: 600px) {
  .task-line__code {
    inline-size: auto;
  }
}
</style>

<script setup>
import { useCommonStore } from "@/store/Common.js";
import { usePermissionStore } from "@/store/Permission.js";
import {
  TASK_PRIORITIES,
  priorityColor,
  useTaskStore,
} from "@/store/features/task/Task.js";
import { useTaskStatusStore } from "@/store/features/task/TaskStatus.js";
import TaskBulkBar from "@/views/pages/task/task/TaskBulkBar.vue";
import TaskForm from "@/views/pages/task/task/TaskForm.vue";
import TemplatePickerDialog from "@/views/pages/task/task/TemplatePickerDialog.vue";
import TaskSummaryCards from "@/views/pages/task/task/TaskSummaryCards.vue";
import {
  avatarColor,
  dueHint,
  formatDate,
  initials,
} from "@/views/pages/task/task/taskDisplay.js";
import { onMounted } from "vue";
import { useDisplay } from "vuetify";

const { smAndDown } = useDisplay();
const route = useRoute();

const permission = usePermissionStore();
const taskPermission = computed(() => permission.getPermission.task);

const taskStore = useTaskStore();
const tasks = computed(() => taskStore.getTasks);
const search = taskStore.search;

const taskStatusStore = useTaskStatusStore();
const statuses = computed(() => taskStatusStore.getActiveTaskStatuses);

const commonStore = useCommonStore();
const companies = computed(() => commonStore.getActiveCompanies);

const involvementTabs = [
  { value: "all", title: "All tasks", icon: "tabler-list" },
  { value: "assigned", title: "Assigned to me", icon: "tabler-user-check" },
  { value: "created", title: "Created by me", icon: "tabler-pencil" },
  { value: "supporting", title: "Supporting", icon: "tabler-users" },
  { value: "following", title: "Following", icon: "tabler-bell" },
];

// Vuetify tabs and chip groups cannot select a null value, so map it to a key.
const nullableModel = (field, emptyKey) =>
  computed({
    get: () => search[field] ?? emptyKey,
    set: (value) => {
      search[field] = value === emptyKey || value == null ? null : value;
    },
  });
const involvementTab = nullableModel("involvement", "all");
const archivedFilter = nullableModel("archived", "active");

const sortOptions = [
  { value: null, title: "Newest first" },
  { value: "due_date:asc", title: "Due date (soonest)" },
  { value: "priority:desc", title: "Priority (highest)" },
  { value: "updated_at:desc", title: "Recently updated" },
];
const sort = ref(
  search.sort_by ? `${search.sort_by}:${search.sort_direction}` : null,
);

const localDate = (offsetDays = 0) => {
  const date = new Date();
  date.setDate(date.getDate() + offsetDays);

  return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, "0")}-${String(date.getDate()).padStart(2, "0")}`;
};

const OPEN_CATEGORIES = ["todo", "in_progress", "review"];
const QUICK_FILTER_KEYS = ["category", "overdue", "due_from", "due_to", "completed_from"];
const quickFilters = () => ({
  open: { category: OPEN_CATEGORIES },
  in_progress: { category: ["in_progress", "review"] },
  overdue: { overdue: 1 },
  due_this_week: {
    category: OPEN_CATEGORIES,
    due_from: localDate(),
    due_to: localDate(6),
  },
  completed_this_week: { category: ["done"], completed_from: localDate(-7) },
});
const activeQuickFilter = ref(null);

const selectQuickFilter = (key) => {
  QUICK_FILTER_KEYS.forEach((field) => {
    search[field] = null;
  });
  activeQuickFilter.value = key;
  if (key) Object.assign(search, quickFilters()[key]);
};

const hasFilters = computed(
  () =>
    !!(
      search.search_data ||
      search.tag ||
      search.blocked ||
      search.company_id ||
      search.task_status_id ||
      search.priority ||
      search.archived ||
      activeQuickFilter.value
    ),
);

const EMPTY_MESSAGES = {
  assigned: ["Nothing assigned to you", "Tasks where you are the primary assignee appear here."],
  created: ["You have not created any tasks", "Tasks you create appear here."],
  supporting: ["You are not supporting any tasks", "Tasks where you are a supporting member appear here."],
  following: ["You are not following any tasks", "Follow a task to keep an eye on it here."],
};
const emptyState = computed(() => {
  if (hasFilters.value) {
    return ["No tasks match these filters", "Try removing a filter or searching for something else."];
  }

  return EMPTY_MESSAGES[search.involvement] ?? ["No tasks yet", "Create the first task to start tracking work."];
});

const clearFilters = () => {
  selectQuickFilter(null);
  Object.assign(search, {
    search_data: "",
    tag: null,
    blocked: null,
    company_id: null,
    task_status_id: null,
    priority: null,
    archived: null,
  });
};

const getTasks = (page) => {
  search.page = page == null ? search.page : page;
  taskStore.get();
};

const searchData = debounce(() => {
  search.page = 1;
  getTasks();
}, 500);

watch(sort, (value) => {
  const [sortBy, direction] = value ? value.split(":") : [null, null];
  search.sort_by = sortBy;
  search.sort_direction = direction;
});

watch(
  () => [
    search.search_data,
    search.company_id,
    search.involvement,
    search.task_status_id,
    search.priority,
    search.tag,
    search.blocked,
    search.category,
    search.overdue,
    search.due_from,
    search.due_to,
    search.completed_from,
    search.archived,
    search.sort_by,
    search.sort_direction,
    search.paginate,
  ],
  () => searchData(),
);

const priorityIcon = (value) =>
  value >= 4 ? "tabler-flag-filled" : "tabler-flag";

const isTemplatePickerOpen = ref(false);

const pageIds = computed(() => (tasks.value?.data ?? []).map((task) => task.id));
const allOnPageSelected = computed(
  () => pageIds.value.length > 0 && pageIds.value.every((id) => taskStore.selectedIds.includes(id)),
);
const toggleAllOnPage = (checked) => {
  taskStore.selectedIds = checked
    ? [...new Set([...taskStore.selectedIds, ...pageIds.value])]
    : taskStore.selectedIds.filter((id) => !pageIds.value.includes(id));
};
const toggleTask = (id, checked) => {
  taskStore.selectedIds = checked
    ? [...taskStore.selectedIds, id]
    : taskStore.selectedIds.filter((selectedId) => selectedId !== id);
};

// Keep only selections that are still on screen after reloads and filter changes.
watch(pageIds, (ids) => {
  taskStore.selectedIds = taskStore.selectedIds.filter((id) => ids.includes(id));
});

const progressOf = (task) => (task.progress?.total ? task.progress : null);

watch(
  () => search.company_id,
  (companyId) => taskStore.fetchTagOptions(companyId),
);

onMounted(() => {
  if (route.query.tag) {
    search.tag = String(route.query.tag);
  }
  taskStore.fetchTagOptions(search.company_id);
  getTasks();
  taskStatusStore.fetchActive();
  commonStore.fetchActiveCompanies();
});
</script>

<template>
  <div>
    <div class="d-flex flex-wrap align-center gap-4 mb-4">
      <div>
        <h4 class="text-h4">Tasks</h4>
        <div class="text-body-1 text-medium-emphasis">
          Plan, assign and track work across your teams.
        </div>
      </div>
      <VSpacer />
      <VBtnGroup v-if="taskPermission?.create" color="primary" variant="elevated" density="comfortable" divided>
        <VBtn prepend-icon="tabler-plus" @click="taskStore.create({ company_id: search.company_id })">
          New task
        </VBtn>
        <VMenu location="bottom end">
          <template #activator="{ props: menuProps }">
            <VBtn v-bind="menuProps" icon="tabler-chevron-down" aria-label="More ways to create" />
          </template>
          <VList density="compact">
            <VListItem
              prepend-icon="tabler-file-plus"
              title="Blank task"
              @click="taskStore.create({ company_id: search.company_id })"
            />
            <VListItem
              prepend-icon="tabler-template"
              title="From template…"
              @click="isTemplatePickerOpen = true"
            />
          </VList>
        </VMenu>
      </VBtnGroup>
    </div>

    <TaskSummaryCards
      :summary="taskStore.summary"
      :active="activeQuickFilter"
      @select="selectQuickFilter"
    />

    <VCard>
      <VTabs v-model="involvementTab" class="px-4">
        <VTab v-for="tab in involvementTabs" :key="tab.title" :value="tab.value">
          <VIcon :icon="tab.icon" size="18" start />
          {{ tab.title }}
        </VTab>
      </VTabs>
      <VDivider />

      <VCardText>
        <VRow dense>
          <VCol cols="12" md="4">
            <AppTextField
              v-model="search.search_data"
              clearable
              prepend-inner-icon="tabler-search"
              placeholder="Search by title or code"
            />
          </VCol>
          <VCol cols="6" md="2">
            <AppSelect
              v-model="search.task_status_id"
              placeholder="Any status"
              clearable
              :items="statuses"
              item-title="name"
              item-value="id"
            >
              <template #item="{ props: itemProps, item }">
                <VListItem v-bind="itemProps">
                  <template #prepend>
                    <VAvatar :color="item.raw.color" size="10" class="me-2" />
                  </template>
                </VListItem>
              </template>
            </AppSelect>
          </VCol>
          <VCol cols="6" md="2">
            <AppSelect
              v-model="search.priority"
              placeholder="Any priority"
              clearable
              :items="TASK_PRIORITIES"
            />
          </VCol>
          <VCol cols="6" md="2">
            <AppAutocomplete
              v-model="search.company_id"
              placeholder="Any company"
              clearable
              :items="companies"
              item-title="name"
              item-value="id"
            />
          </VCol>
          <VCol cols="6" md="2">
            <AppAutocomplete
              v-model="search.tag"
              placeholder="Tag"
              clearable
              :items="taskStore.tagOptions"
              item-title="name"
              item-value="name"
            />
          </VCol>
        </VRow>
        <div class="d-flex flex-wrap align-center gap-2 mt-3">
          <VChipGroup v-model="archivedFilter" mandatory column selected-class="text-primary">
            <VChip value="active" size="small" filter variant="outlined">
              Active
            </VChip>
            <VChip value="with" size="small" filter variant="outlined">
              Include archived
            </VChip>
            <VChip value="only" size="small" filter variant="outlined">
              Archived only
            </VChip>
          </VChipGroup>
          <VChip
            :color="search.blocked ? 'warning' : undefined"
            :variant="search.blocked ? 'tonal' : 'outlined'"
            size="small"
            prepend-icon="tabler-lock"
            @click="search.blocked = search.blocked ? null : 1"
          >
            Blocked only
          </VChip>
          <VSpacer />
          <div style="inline-size: 12.5rem">
            <AppSelect
              v-model="sort"
              :items="sortOptions"
              density="compact"
              prepend-inner-icon="tabler-arrows-sort"
            />
          </div>
          <div class="d-flex align-center gap-2 text-body-2 text-medium-emphasis">
            Rows
            <AppSelect
              v-model="search.paginate"
              :items="[10, 25, 50, 100]"
              density="compact"
              style="inline-size: 5.5rem"
            />
          </div>
          <VBtn
            v-if="hasFilters"
            variant="text"
            size="small"
            prepend-icon="tabler-filter-off"
            @click="clearFilters"
          >
            Clear filters
          </VBtn>
        </div>
      </VCardText>
      <VDivider />

      <VSkeletonLoader
        v-if="taskStore.isLoading && !tasks?.data"
        type="table-row@6"
      />

      <div v-else-if="!tasks?.data?.length" class="empty-state text-center pa-10">
        <VAvatar color="primary" variant="tonal" size="64" class="mb-4">
          <VIcon :icon="hasFilters ? 'tabler-filter-search' : 'tabler-clipboard-list'" size="32" />
        </VAvatar>
        <h5 class="text-h5 mb-1">{{ emptyState[0] }}</h5>
        <p class="text-medium-emphasis mb-4">{{ emptyState[1] }}</p>
        <VBtn v-if="hasFilters" variant="tonal" @click="clearFilters">
          Clear filters
        </VBtn>
        <VBtn
          v-else-if="taskPermission?.create && !search.involvement"
          prepend-icon="tabler-plus"
          @click="taskStore.create()"
        >
          New task
        </VBtn>
      </div>

      <div v-else :class="{ 'is-refreshing': taskStore.isLoading }">
        <!-- Mobile: stacked cards -->
        <VList v-if="smAndDown" lines="three" class="py-0">
          <template v-for="(task, index) in tasks.data" :key="task.id">
            <VDivider v-if="index" />
            <VListItem :to="{ name: 'task-task-id', params: { id: task.id } }" class="py-3">
              <div class="d-flex align-center gap-2 mb-1">
                <span class="text-caption text-medium-emphasis">{{ task.code }}</span>
                <VChip size="x-small" :color="task.status?.color" variant="tonal">
                  {{ task.status?.name }}
                </VChip>
                <VIcon v-if="task.is_blocked" icon="tabler-lock" color="warning" size="16" />
                <VIcon
                  :icon="priorityIcon(task.priority?.value)"
                  :color="priorityColor(task.priority?.value)"
                  size="16"
                />
              </div>
              <div class="text-body-1 font-weight-medium text-high-emphasis mb-1">
                {{ task.title }}
              </div>
              <div class="d-flex flex-wrap align-center gap-3 text-body-2">
                <span v-if="task.assignee" class="d-flex align-center gap-1">
                  <VAvatar :color="avatarColor(task.assignee.id)" variant="tonal" size="22">
                    <span class="text-caption">{{ initials(task.assignee.name) }}</span>
                  </VAvatar>
                  {{ task.assignee.name }}
                </span>
                <span v-if="task.due_date" :class="`text-${dueHint(task)?.color ?? 'medium-emphasis'}`">
                  <VIcon icon="tabler-calendar" size="14" />
                  {{ dueHint(task)?.text ?? formatDate(task.due_date) }}
                </span>
                <span v-if="progressOf(task)" class="text-medium-emphasis">
                  <VIcon icon="tabler-chart-donut" size="14" />
                  {{ progressOf(task).percent }}%
                </span>
                <VChip
                  v-for="tag in task.tags?.slice(0, 2)"
                  :key="tag.id"
                  size="x-small"
                  :color="tag.color"
                  variant="tonal"
                >
                  {{ tag.name }}
                </VChip>
              </div>
            </VListItem>
          </template>
        </VList>

        <!-- Desktop: table -->
        <TaskBulkBar v-if="!smAndDown && taskPermission?.edit" />
        <VTable v-if="!smAndDown" class="task-table text-no-wrap">
          <thead>
            <tr>
              <th v-if="taskPermission?.edit" style="inline-size: 3rem">
                <VCheckboxBtn
                  :model-value="allOnPageSelected"
                  :indeterminate="!allOnPageSelected && taskStore.selectedIds.length > 0"
                  aria-label="Select all tasks on this page"
                  @update:model-value="toggleAllOnPage"
                />
              </th>
              <th>Task</th>
              <th>Status</th>
              <th>Priority</th>
              <th>Assignee</th>
              <th>Due</th>
              <th>Progress</th>
              <th class="text-end">Actions</th>
            </tr>
          </thead>
          <tbody>
            <tr
              v-for="task in tasks.data"
              :key="task.id"
              :class="{ 'row-selected': taskStore.selectedIds.includes(task.id) }"
            >
              <td v-if="taskPermission?.edit">
                <VCheckboxBtn
                  :model-value="taskStore.selectedIds.includes(task.id)"
                  :aria-label="`Select ${task.code}`"
                  @update:model-value="toggleTask(task.id, $event)"
                />
              </td>
              <td class="py-3 task-title-cell">
                <RouterLink
                  :to="{ name: 'task-task-id', params: { id: task.id } }"
                  class="text-body-1 font-weight-medium text-high-emphasis task-link"
                >
                  {{ task.title }}
                </RouterLink>
                <div class="d-flex flex-wrap align-center gap-1 text-body-2 text-medium-emphasis">
                  <span>{{ task.code }}</span>
                  <template v-if="task.parent">
                    <VIcon icon="tabler-corner-down-right" size="14" />
                    <RouterLink
                      :to="{ name: 'task-task-id', params: { id: task.parent.id } }"
                      class="text-medium-emphasis"
                    >
                      {{ task.parent.code }}
                    </RouterLink>
                  </template>
                  <span v-if="task.company">· {{ task.company.name }}</span>
                  <VIcon v-if="task.recurrence_id" icon="tabler-repeat" size="14" class="ms-1" color="primary">
                    <VTooltip activator="parent">Part of a repeating series</VTooltip>
                  </VIcon>
                  <VChip v-if="task.archived_at" size="x-small" variant="outlined" class="ms-1">
                    Archived
                  </VChip>
                </div>
                <div v-if="task.tags?.length" class="d-flex flex-wrap gap-1 mt-1">
                  <VChip
                    v-for="tag in task.tags.slice(0, 3)"
                    :key="tag.id"
                    size="x-small"
                    :color="tag.color"
                    variant="tonal"
                    @click="search.tag = tag.name"
                  >
                    {{ tag.name }}
                  </VChip>
                  <span v-if="task.tags.length > 3" class="text-caption text-disabled">
                    +{{ task.tags.length - 3 }}
                  </span>
                </div>
              </td>
              <td>
                <div class="d-flex align-center gap-1">
                  <VChip size="small" :color="task.status?.color" variant="tonal">
                    <VIcon icon="tabler-circle-filled" size="8" start />
                    {{ task.status?.name }}
                  </VChip>
                  <VIcon v-if="task.is_blocked" icon="tabler-lock" color="warning" size="18">
                    <VTooltip activator="parent">
                      Blocked by {{ task.open_blockers_count }} unfinished task(s)
                    </VTooltip>
                  </VIcon>
                </div>
              </td>
              <td>
                <span class="d-flex align-center gap-1">
                  <VIcon
                    :icon="priorityIcon(task.priority?.value)"
                    :color="priorityColor(task.priority?.value)"
                    size="18"
                  />
                  {{ task.priority?.label }}
                </span>
              </td>
              <td>
                <div v-if="task.assignee" class="d-flex align-center gap-2">
                  <VAvatar :color="avatarColor(task.assignee.id)" variant="tonal" size="30">
                    <span class="text-sm font-weight-medium">{{ initials(task.assignee.name) }}</span>
                  </VAvatar>
                  <span>{{ task.assignee.name }}</span>
                </div>
                <span v-else class="text-disabled d-flex align-center gap-1">
                  <VIcon icon="tabler-user-off" size="18" />
                  Unassigned
                </span>
              </td>
              <td>
                <div>{{ formatDate(task.due_date) }}</div>
                <div
                  v-if="dueHint(task)"
                  class="text-caption"
                  :class="`text-${dueHint(task).color}`"
                >
                  {{ dueHint(task).text }}
                </div>
              </td>
              <td style="min-inline-size: 7rem">
                <template v-if="progressOf(task)">
                  <div class="d-flex justify-space-between text-caption mb-1">
                    <span>{{ progressOf(task).percent }}%</span>
                    <span class="text-disabled">
                      {{ progressOf(task).completed }}/{{ progressOf(task).total }}
                    </span>
                  </div>
                  <VProgressLinear
                    :model-value="progressOf(task).percent"
                    :color="progressOf(task).percent === 100 ? 'success' : 'primary'"
                    rounded
                    height="6"
                  />
                </template>
                <span v-else class="text-disabled">—</span>
              </td>
              <td class="text-end">
                <IconBtn :to="{ name: 'task-task-id', params: { id: task.id } }">
                  <VIcon icon="tabler-eye" />
                  <VTooltip activator="parent">Open</VTooltip>
                </IconBtn>
                <IconBtn
                  v-if="taskPermission?.edit && !task.archived_at"
                  @click="taskStore.edit(task.id)"
                >
                  <VIcon icon="tabler-edit" />
                  <VTooltip activator="parent">Edit</VTooltip>
                </IconBtn>
                <IconBtn
                  v-if="taskPermission?.delete && !task.archived_at"
                  color="error"
                  @click="taskStore.archive(task)"
                >
                  <VIcon icon="tabler-archive" />
                  <VTooltip activator="parent">Archive</VTooltip>
                </IconBtn>
                <IconBtn
                  v-if="taskPermission?.delete && task.archived_at"
                  color="success"
                  @click="taskStore.restore(task)"
                >
                  <VIcon icon="tabler-restore" />
                  <VTooltip activator="parent">Restore</VTooltip>
                </IconBtn>
              </td>
            </tr>
          </tbody>
        </VTable>
      </div>

      <table-pagination
        v-if="tasks?.meta && tasks?.data?.length"
        :last-page="tasks.meta.last_page"
        :page="tasks.meta.current_page"
        :items-per-page="tasks.meta.per_page"
        :total-items="tasks.meta.total"
        @update:page="getTasks"
      />
    </VCard>
    <TaskForm />
    <TemplatePickerDialog v-model="isTemplatePickerOpen" :company-id="search.company_id" />
  </div>
</template>

<style scoped>
.task-title-cell {
  max-inline-size: 28rem;
  white-space: normal;
}

.task-link {
  text-decoration: none;
}

.task-link:hover {
  color: rgb(var(--v-theme-primary)) !important;
}

.task-table tbody tr:hover {
  background: rgba(var(--v-theme-on-surface), 0.03);
}

.row-selected {
  background: rgba(var(--v-theme-primary), 0.05);
}

.is-refreshing {
  opacity: 0.6;
  transition: opacity 0.2s ease;
}
</style>

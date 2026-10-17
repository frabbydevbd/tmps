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
import EmployeePicker from "@/views/pages/task/task/EmployeePicker.vue";
import TaskQuickCreate from "@/views/pages/task/task/TaskQuickCreate.vue";
import TaskRow from "@/views/pages/task/task/TaskRow.vue";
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
const inCompany = (items) => (search.company_id ? items.filter((item) => item.company_id == search.company_id) : items);
const branches = computed(() => inCompany(commonStore.getActiveBranches));
const departments = computed(() => inCompany(commonStore.getActiveDepartments));
const teams = computed(() =>
  inCompany(commonStore.getActiveTeams).filter((team) => !search.department_id || team.department_id == search.department_id),
);
const showOrgFilters = ref(!!(search.branch_id || search.department_id || search.team_id));

const quickAdd = reactive({ title: "", assignee_id: null, busy: false });
const submitQuickAdd = async () => {
  const title = quickAdd.title.trim();
  if (!title || quickAdd.busy) return;
  quickAdd.busy = true;
  try {
    await taskStore.quickAdd(title, quickAdd.assignee_id);
    quickAdd.title = "";
  } catch (error) {
    errorAlert(Object.values(error.data?.errors ?? {})[0]?.[0] ?? error.data?.message ?? "Could not create the task.");
  } finally {
    quickAdd.busy = false;
  }
};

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
      search.unassigned ||
      search.branch_id ||
      search.department_id ||
      search.team_id ||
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
    unassigned: null,
    branch_id: null,
    department_id: null,
    team_id: null,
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
    search.unassigned,
    search.branch_id,
    search.department_id,
    search.team_id,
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
  commonStore.fetchActiveBranches();
  commonStore.fetchActiveDepartments();
  commonStore.fetchActiveTeams();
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
        <VBtn prepend-icon="tabler-plus" @click="taskStore.openQuickCreate()">
          New task
        </VBtn>
        <VMenu location="bottom end">
          <template #activator="{ props: menuProps }">
            <VBtn v-bind="menuProps" icon="tabler-chevron-down" aria-label="More ways to create" />
          </template>
          <VList density="compact">
            <VListItem
              prepend-icon="tabler-bolt"
              title="Quick create"
              subtitle="Title, assignee, priority, due date"
              @click="taskStore.openQuickCreate()"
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
            :color="search.unassigned ? 'primary' : undefined"
            :variant="search.unassigned ? 'tonal' : 'outlined'"
            size="small"
            prepend-icon="tabler-user-question"
            @click="search.unassigned = search.unassigned ? null : 1"
          >
            Unassigned
          </VChip>
          <VChip
            :color="search.blocked ? 'warning' : undefined"
            :variant="search.blocked ? 'tonal' : 'outlined'"
            size="small"
            prepend-icon="tabler-lock"
            @click="search.blocked = search.blocked ? null : 1"
          >
            Blocked only
          </VChip>
          <VBtn
            variant="text"
            size="small"
            :prepend-icon="showOrgFilters ? 'tabler-chevron-up' : 'tabler-sitemap'"
            @click="showOrgFilters = !showOrgFilters"
          >
            Branch, department, team
          </VBtn>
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
        <VExpandTransition>
          <VRow v-if="showOrgFilters" dense class="mt-2">
            <VCol cols="12" md="4">
              <AppAutocomplete v-model="search.branch_id" placeholder="Any branch" clearable :items="branches" item-title="name" item-value="id" prepend-inner-icon="tabler-building-store" />
            </VCol>
            <VCol cols="12" md="4">
              <AppAutocomplete v-model="search.department_id" placeholder="Any department" clearable :items="departments" item-title="name" item-value="id" prepend-inner-icon="tabler-sitemap" />
            </VCol>
            <VCol cols="12" md="4">
              <AppAutocomplete v-model="search.team_id" placeholder="Any team" clearable :items="teams" item-title="name" item-value="id" prepend-inner-icon="tabler-users-group" />
            </VCol>
          </VRow>
        </VExpandTransition>
      </VCardText>
      <VDivider />

      <div v-if="taskPermission?.create" class="quick-add d-flex flex-wrap align-center gap-2 px-4 py-3">
        <VIcon icon="tabler-plus" class="text-medium-emphasis" />
        <input
          v-model="quickAdd.title"
          class="quick-add__input flex-grow-1"
          placeholder="Add a task… type a title and press Enter"
          :disabled="quickAdd.busy"
          @keydown.enter.prevent="submitQuickAdd"
        >
        <div style="inline-size: 14rem">
          <EmployeePicker v-model="quickAdd.assignee_id" density="compact" placeholder="Assignee (optional)" />
        </div>
        <VBtn size="small" :loading="quickAdd.busy" :disabled="!quickAdd.title.trim()" @click="submitQuickAdd">Add</VBtn>
      </div>
      <VDivider v-if="taskPermission?.create" />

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
          @click="taskStore.openQuickCreate()"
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
                <VIcon v-if="task.parent_id" icon="tabler-subtask" size="14" class="text-medium-emphasis" />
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
                <span v-if="task.subtasks_count" class="text-medium-emphasis">
                  <VIcon icon="tabler-subtask" size="14" />
                  {{ task.subtasks_count }}
                </span>
                <span v-if="task.org_units?.length" class="text-medium-emphasis">
                  <VIcon icon="tabler-building" size="14" />
                  {{ [task.org_units[0].department?.name, task.org_units[0].team?.name].filter(Boolean).join(" · ") || task.org_units[0].company?.name }}
                  <template v-if="task.org_units.length > 1"> +{{ task.org_units.length - 1 }}</template>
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
            <TaskRow
              v-for="task in tasks.data"
              :key="task.id"
              :task="task"
              :selectable="!!taskPermission?.edit"
              :tree="taskStore.isTreeView"
            />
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
    <TaskQuickCreate />
    <TemplatePickerDialog v-model="isTemplatePickerOpen" />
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

.quick-add__input {
  min-inline-size: 12rem;
  border: none;
  color: rgb(var(--v-theme-on-surface));
  font-size: 0.9375rem;
  outline: none;
  padding-block: 6px;
}

.quick-add:focus-within {
  background: rgba(var(--v-theme-primary), 0.04);
}

.row-selected {
  background: rgba(var(--v-theme-primary), 0.05);
}

.is-refreshing {
  opacity: 0.6;
  transition: opacity 0.2s ease;
}
</style>

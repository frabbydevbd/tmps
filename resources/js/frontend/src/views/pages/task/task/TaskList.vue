<script setup>
import { useCommonStore } from "@/store/Common.js";
import { usePermissionStore } from "@/store/Permission.js";
import {
  TASK_GROUPINGS,
  TASK_LAYOUTS,
  TASK_PRIORITIES,
  priorityColor,
  useTaskStore,
} from "@/store/features/task/Task.js";
import { useTaskStatusStore } from "@/store/features/task/TaskStatus.js";
import TaskBoard from "@/views/pages/task/task/TaskBoard.vue";
import TaskBulkBar from "@/views/pages/task/task/TaskBulkBar.vue";
import TaskCalendar from "@/views/pages/task/task/TaskCalendar.vue";
import TaskColumnsMenu from "@/views/pages/task/task/TaskColumnsMenu.vue";
import TaskDrawer from "@/views/pages/task/task/TaskDrawer.vue";
import TaskForm from "@/views/pages/task/task/TaskForm.vue";
import EmployeePicker from "@/views/pages/task/task/EmployeePicker.vue";
import TaskQuickCreate from "@/views/pages/task/task/TaskQuickCreate.vue";
import TaskRow from "@/views/pages/task/task/TaskRow.vue";
import TaskInterpretationBar from "@/views/pages/task/task/TaskInterpretationBar.vue";
import TaskSavedViewsMenu from "@/views/pages/task/task/TaskSavedViewsMenu.vue";
import TaskSmartSearch from "@/views/pages/task/task/TaskSmartSearch.vue";
import TaskTable from "@/views/pages/task/task/TaskTable.vue";
import TaskTimeline from "@/views/pages/task/task/TaskTimeline.vue";
import TemplatePickerDialog from "@/views/pages/task/task/TemplatePickerDialog.vue";
import {
  avatarColor,
  dueHint,
  formatDate,
  initials,
} from "@/views/pages/task/task/taskDisplay.js";
import { onBeforeUnmount, onMounted } from "vue";
import { useDisplay } from "vuetify";

const props = defineProps({
  // Shows only this project's tasks; new top-level tasks join the project.
  projectId: { type: Number, default: null },
  // Shows one layout without the switcher (a project's Board, Tasks or Timeline tab).
  layoutLock: { type: String, default: null },
});

const { smAndDown, width: viewportWidth } = useDisplay();
// Laptop widths: icon-only buttons keep the filters on one line.
const isNarrow = computed(() => viewportWidth.value < 1400);
const showMilestoneFacet = computed(() => hasMilestoneFilter.value && !isNarrow.value && !smAndDown.value);
const route = useRoute();
const router = useRouter();

const permission = usePermissionStore();
const taskPermission = computed(() => permission.getPermission.task);

const taskStore = useTaskStore();
const tasks = computed(() => taskStore.getTasks);
const search = taskStore.search;
// Set before the filter watcher exists so the first load is not repeated.
if (props.projectId) {
  search.project_id = props.projectId;
  search.milestone_id = route.query.milestone ? Number(route.query.milestone) : null;
  taskStore.contextProjectId = props.projectId;
  taskStore.fetchMilestoneOptions(props.projectId);
}
const milestoneFacetItems = computed(() => taskStore.milestoneOptions.map((milestone) => ({ value: milestone.id, title: milestone.name })));
// Inline on wide screens; below 1400px it moves into "More" so the bar stays on one line.
const hasMilestoneFilter = computed(() => !!props.projectId && milestoneFacetItems.value.length > 0);
// A locked layout is not saved, so the Tasks page keeps the user's own choice.
const unlockedLayout = taskStore.layout;
if (props.layoutLock) taskStore.layout = props.layoutLock;
// Restored before unmount so a tab's next list, set up right after, is not overwritten.
onBeforeUnmount(() => {
  if (props.layoutLock) taskStore.layout = unlockedLayout;
});
watch(
  () => props.layoutLock,
  (value) => {
    if (value) taskStore.layout = value;
  },
);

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
const isFilterMenuOpen = ref(false);
// Filters tucked into the "Filters" menu, counted on its button.
const moreFilterCount = computed(() =>
  [
    search.company_id, search.branch_id, search.department_id, search.team_id, search.unassigned, search.blocked, search.archived,
    props.projectId ? null : search.project_id,
    hasMilestoneFilter.value && !showMilestoneFacet.value ? search.milestone_id : null,
    search.tag,
    ...(smAndDown.value ? [search.involvement, search.task_status_id, search.priority] : []),
  ].filter((value) => value !== null && value !== undefined && value !== "").length,
);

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
  { value: "reviewing", title: "To review", icon: "tabler-checkup-list" },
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
const involvementFilter = computed({
  get: () => search.involvement ?? null,
  set: (value) => {
    search.involvement = value || null;
  },
});
const involvementItems = involvementTabs.filter((tab) => tab.value !== "all");
const statusFacetItems = computed(() => statuses.value.map((status) => ({ value: status.id, title: status.name, color: status.color })));

// "24 tasks · grouped by status" under the page title.
const headerSummary = computed(() => {
  let count = null;
  if (isPaged.value) count = tasks.value?.meta?.total;
  else if (taskStore.layout === "board") count = (taskStore.board.columns ?? []).reduce((sum, column) => sum + column.total, 0);
  else if (taskStore.layout === "timeline") count = taskStore.timeline.tasks?.length;
  const parts = [];
  if (count !== null && count !== undefined) parts.push(`${count} task${count === 1 ? "" : "s"}${taskStore.layout === "timeline" ? " scheduled in this period" : ""}`);
  if (search.involvement) parts.push(involvementItems.find((tab) => tab.value === search.involvement)?.title.toLowerCase());
  if (taskStore.layout === "list" && search.group_by) parts.push(`grouped by ${groupingTitle.value.toLowerCase()}`);
  if (taskStore.activeView) parts.push(`view “${taskStore.activeView.name}”`);

  return parts.join(" · ") || "Plan, assign and track work across your teams.";
});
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
      search.assignee_id ||
      search.overdue ||
      search.due_from ||
      search.category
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

  if (props.projectId && !search.involvement) {
    return ["No tasks in this project yet", "Add the first task above, or move an existing task here from its details."];
  }

  return EMPTY_MESSAGES[search.involvement] ?? ["No tasks yet", "Create the first task to start tracking work."];
});

const clearFilters = () => {
  taskStore.clearInterpretation();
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
    project_id: props.projectId ?? null,
  });
};

const getTasks = (page) => {
  search.page = page == null ? search.page : page;
  taskStore.get();
};

const searchData = debounce(() => {
  search.page = 1;
  taskStore.load();
}, 500);

const layout = computed({
  get: () => taskStore.layout,
  set: (value) => taskStore.setLayout(value),
});
const isList = computed(() => taskStore.layout === "list");
// List and table page through the same list API.
const isPaged = computed(() => ["list", "table"].includes(taskStore.layout));

watch(
  () => taskStore.layout,
  (value) => {
    // The table is never grouped; clearing the grouping reloads the list itself.
    if (value === "table" && search.group_by) search.group_by = null;
    else taskStore.load();
    if (!props.layoutLock && route.query.view !== value) router.replace({ query: { ...route.query, view: value === "list" ? undefined : value } });
  },
);

// Grouped list: a header row starts each group; counts cover every page.
const groupingTitle = computed(() => TASK_GROUPINGS.find((grouping) => grouping.value === search.group_by)?.title);
const groupKeyOf = (task) => {
  const value = {
    status: task.task_status_id,
    priority: task.priority?.value,
    assignee: task.assignee_id,
    project: task.project_id,
  }[search.group_by];

  return value === null || value === undefined ? "none" : String(value);
};
const groupHeaderOf = (task) => {
  switch (search.group_by) {
    case "status":
      return { label: task.status?.name, icon: "tabler-circle-filled", color: task.status?.color, size: 10 };
    case "priority":
      return { label: `${task.priority?.label} priority`, icon: task.priority?.value >= 4 ? "tabler-flag-filled" : "tabler-flag", color: priorityColor(task.priority?.value), size: 16 };
    case "assignee":
      return { label: task.assignee?.name ?? "Unassigned", icon: task.assignee ? "tabler-user" : "tabler-user-off", size: 16 };
    case "project":
      return { label: task.project ? `${task.project.code} · ${task.project.name}` : "No project", icon: task.project ? "tabler-briefcase" : "tabler-inbox", size: 16 };
    default:
      return null;
  }
};
const startsGroup = (index) => {
  if (!search.group_by) return false;
  const rows = tasks.value?.data ?? [];

  return index === 0 || groupKeyOf(rows[index]) !== groupKeyOf(rows[index - 1]);
};
const collapsedGroups = ref([]);
const toggleGroup = (key) => {
  collapsedGroups.value = collapsedGroups.value.includes(key)
    ? collapsedGroups.value.filter((item) => item !== key)
    : [...collapsedGroups.value, key];
};
watch(() => search.group_by, () => (collapsedGroups.value = []));

// Table headers sort too; keep the menu's choice in step with them.
watch(
  () => [search.sort_by, search.sort_direction],
  ([sortBy, direction]) => {
    sort.value = sortBy ? `${sortBy}:${direction}` : null;
  },
);
watch(sort, (value) => {
  const [sortBy, direction] = value ? value.split(":") : [null, null];
  search.sort_by = sortBy;
  search.sort_direction = direction;
});

watch(
  () => [
    search.search_data,
    search.company_id,
    search.assignee_id,
    search.involvement,
    search.task_status_id,
    search.priority,
    search.tag,
    search.blocked,
    search.unassigned,
    search.branch_id,
    search.department_id,
    search.team_id,
    search.project_id,
    search.milestone_id,
    search.category,
    search.overdue,
    search.due_from,
    search.due_to,
    search.completed_from,
    search.archived,
    search.sort_by,
    search.sort_direction,
    search.paginate,
    search.group_by,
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
  if (!props.layoutLock && TASK_LAYOUTS.some((item) => item.value === route.query.view)) {
    taskStore.setLayout(route.query.view);
  }
  // "New → Task" in the top bar lands here with ?new=1.
  if (route.query.new && taskPermission.value?.create) {
    taskStore.openQuickCreate();
    router.replace({ query: { ...route.query, new: undefined } });
  }
  taskStore.fetchTagOptions(search.company_id);
  commonStore.fetchActiveBranches();
  commonStore.fetchActiveDepartments();
  commonStore.fetchActiveTeams();
  taskStore.load();
  taskStatusStore.fetchActive();
  commonStore.fetchActiveCompanies();
  if (!props.projectId) taskStore.fetchProjectOptions();
});

onBeforeUnmount(() => {
  if (!props.projectId) return;
  search.project_id = null;
  search.milestone_id = null;
  taskStore.contextProjectId = null;
});
</script>

<template>
  <div>
    <PageHeader v-if="!props.projectId" title="Tasks" :subtitle="headerSummary">
      <div class="segmented" role="group" aria-label="Layout">
        <button
          v-for="item in TASK_LAYOUTS"
          :key="item.value"
          type="button"
          :class="{ 'is-active': layout === item.value }"
          :aria-pressed="layout === item.value"
          :aria-label="item.title"
          @click="layout = item.value"
        >
          <VIcon v-if="smAndDown" :icon="item.icon" size="18" />
          <template v-else>{{ item.title }}</template>
        </button>
      </div>
      <VBtnGroup v-if="taskPermission?.create" color="primary" variant="elevated" density="compact" divided class="new-task-btn">
        <VBtn prepend-icon="tabler-plus" @click="taskStore.openQuickCreate()">New task</VBtn>
        <VMenu location="bottom end">
          <template #activator="{ props: menuProps }">
            <VBtn v-bind="menuProps" icon="tabler-chevron-down" aria-label="More ways to create" />
          </template>
          <VList density="compact">
            <VListItem prepend-icon="tabler-bolt" title="Quick create" subtitle="Title, assignee, priority, due date" @click="taskStore.openQuickCreate()" />
            <VListItem prepend-icon="tabler-template" title="From template…" @click="isTemplatePickerOpen = true" />
          </VList>
        </VMenu>
      </VBtnGroup>
    </PageHeader>

    <div v-else class="d-flex flex-wrap align-center gap-2 mb-3">
      <h3 class="section-title">Tasks</h3>
      <span class="text-body-2 text-medium-emphasis">{{ headerSummary }}</span>
      <VSpacer />
      <div v-if="!props.layoutLock" class="segmented" role="group" aria-label="Layout">
        <button
          v-for="item in TASK_LAYOUTS"
          :key="item.value"
          type="button"
          :class="{ 'is-active': layout === item.value }"
          :aria-pressed="layout === item.value"
          @click="layout = item.value"
        >
          {{ item.title }}
        </button>
      </div>
      <VBtn v-if="taskPermission?.create" density="compact" prepend-icon="tabler-plus" @click="taskStore.openQuickCreate()">New task</VBtn>
    </div>

    <VCard class="mb-3">
      <VCardText class="filter-bar">
        <div class="d-flex align-center gap-2" :class="smAndDown ? 'flex-nowrap' : 'flex-wrap'">
          <TaskSavedViewsMenu v-if="!smAndDown" :compact="isNarrow" />
          <TaskSmartSearch :placeholder="smAndDown ? 'Search' : 'Search, or try “my overdue tasks”'" />
          <template v-if="!smAndDown">
          <FacetMenu v-model="involvementFilter" label="Show" all-label="All tasks" :items="involvementItems" />
          <FacetMenu v-model="search.task_status_id" label="Status" all-label="Any" :items="statusFacetItems" />
          <FacetMenu v-model="search.priority" label="Priority" all-label="Any" :items="TASK_PRIORITIES" />
          <FacetMenu v-if="showMilestoneFacet" v-model="search.milestone_id" label="Milestone" all-label="Any" :items="milestoneFacetItems" />
          </template>

          <VMenu v-model="isFilterMenuOpen" :close-on-content-click="false" location="bottom end">
            <template #activator="{ props: menuProps }">
              <button v-bind="menuProps" type="button" class="facet-btn" :class="{ 'is-active': moreFilterCount }" aria-label="More filters">
                <VIcon icon="tabler-adjustments-horizontal" size="14" />
                <span v-if="!smAndDown" class="facet-btn__value">More</span>
                <span v-if="moreFilterCount" class="facet-count">{{ moreFilterCount }}</span>
              </button>
            </template>
            <VCard width="340" class="pa-4">
              <div class="d-flex flex-column gap-2 mb-4">
                <template v-if="smAndDown">
                  <AppSelect v-model="involvementFilter" density="compact" placeholder="All tasks" clearable :items="involvementItems" item-title="title" item-value="value" />
                  <AppSelect v-model="search.task_status_id" density="compact" placeholder="Any status" clearable :items="statuses" item-title="name" item-value="id" />
                  <AppSelect v-model="search.priority" density="compact" placeholder="Any priority" clearable :items="TASK_PRIORITIES" />
                </template>
                <AppAutocomplete v-model="search.tag" density="compact" placeholder="Any tag" clearable :items="taskStore.tagOptions" item-title="name" item-value="name" />
              </div>
              <div class="text-caption text-medium-emphasis mb-1">SHOW</div>
              <VBtnToggle v-model="archivedFilter" mandatory density="compact" variant="outlined" color="primary" divided class="mb-4 w-100">
                <VBtn value="active" class="flex-grow-1">Active</VBtn>
                <VBtn value="with" class="flex-grow-1">+ Archived</VBtn>
                <VBtn value="only" class="flex-grow-1">Archived</VBtn>
              </VBtnToggle>
              <VSwitch
                :model-value="!!search.unassigned"
                label="Unassigned only"
                density="compact"
                hide-details
                @update:model-value="search.unassigned = $event ? 1 : null"
              />
              <VSwitch
                :model-value="!!search.blocked"
                label="Blocked only"
                density="compact"
                hide-details
                class="mb-3"
                @update:model-value="search.blocked = $event ? 1 : null"
              />
              <template v-if="hasMilestoneFilter && !showMilestoneFacet">
                <div class="text-caption text-medium-emphasis mb-1">MILESTONE</div>
                <AppSelect
                  v-model="search.milestone_id"
                  density="compact"
                  placeholder="Any milestone"
                  clearable
                  :items="milestoneFacetItems"
                  item-title="title"
                  item-value="value"
                  prepend-inner-icon="tabler-flag"
                  class="mb-4"
                />
              </template>
              <template v-if="!props.projectId">
                <div class="text-caption text-medium-emphasis mb-1">PROJECT</div>
                <AppAutocomplete
                  v-model="search.project_id"
                  density="compact"
                  placeholder="Any project"
                  clearable
                  :items="taskStore.projectOptions"
                  :item-title="(project) => `${project.code} · ${project.name}`"
                  item-value="id"
                  prepend-inner-icon="tabler-briefcase"
                  class="mb-4"
                />
              </template>
              <div class="text-caption text-medium-emphasis mb-1">ORGANIZATION</div>
              <div class="d-flex flex-column gap-2">
                <AppAutocomplete v-model="search.company_id" density="compact" placeholder="Any company" clearable :items="companies" item-title="name" item-value="id" prepend-inner-icon="tabler-building" />
                <AppAutocomplete v-model="search.branch_id" density="compact" placeholder="Any branch" clearable :items="branches" item-title="name" item-value="id" prepend-inner-icon="tabler-building-store" />
                <AppAutocomplete v-model="search.department_id" density="compact" placeholder="Any department" clearable :items="departments" item-title="name" item-value="id" prepend-inner-icon="tabler-sitemap" />
                <AppAutocomplete v-model="search.team_id" density="compact" placeholder="Any team" clearable :items="teams" item-title="name" item-value="id" prepend-inner-icon="tabler-users-group" />
              </div>
            </VCard>
          </VMenu>

          <VMenu v-if="isList" location="bottom end">
            <template #activator="{ props: menuProps }">
              <button v-bind="menuProps" type="button" class="facet-btn" :class="{ 'is-active': search.group_by }" aria-label="Group by">
                <VIcon icon="tabler-layout-rows" size="14" />
                <template v-if="!smAndDown">
                  <span class="facet-btn__label">Group</span>
                  <span class="facet-btn__value">{{ search.group_by ? groupingTitle : "None" }}</span>
                </template>
              </button>
            </template>
            <VList density="compact" min-width="200">
              <VListSubheader>Group by</VListSubheader>
              <VListItem
                v-for="grouping in TASK_GROUPINGS"
                :key="grouping.title"
                :active="search.group_by === grouping.value"
                color="primary"
                @click="search.group_by = grouping.value"
              >
                <VListItemTitle>{{ grouping.title }}</VListItemTitle>
              </VListItem>
            </VList>
          </VMenu>

          <TaskColumnsMenu v-if="taskStore.layout === 'table'" :compact="isNarrow" />

          <VMenu v-if="isPaged" location="bottom end">
            <template #activator="{ props: menuProps }">
              <button v-bind="menuProps" type="button" class="facet-btn" aria-label="Sort and page size">
                <VIcon icon="tabler-arrows-sort" size="14" />
                <VTooltip activator="parent">{{ sortOptions.find((option) => option.value === sort)?.title ?? "Sorted by a column" }} · {{ search.paginate }} per page</VTooltip>
              </button>
            </template>
            <VList density="compact" min-width="220">
              <VListSubheader>Sort by</VListSubheader>
              <VListItem
                v-for="option in sortOptions"
                :key="option.title"
                :active="sort === option.value"
                @click="sort = option.value"
              >
                <VListItemTitle>{{ option.title }}</VListItemTitle>
              </VListItem>
              <VDivider class="my-1" />
              <VListSubheader>Rows per page</VListSubheader>
              <div class="d-flex gap-1 px-4 pb-2">
                <VChip
                  v-for="size in [10, 25, 50, 100]"
                  :key="size"
                  size="small"
                  :color="search.paginate === size ? 'primary' : undefined"
                  :variant="search.paginate === size ? 'tonal' : 'outlined'"
                  @click="search.paginate = size"
                >
                  {{ size }}
                </VChip>
              </div>
            </VList>
          </VMenu>

          <VBtn v-if="hasFilters" variant="text" size="small" color="error" @click="clearFilters">Reset</VBtn>
        </div>
        <TaskInterpretationBar />
      </VCardText>
    </VCard>

    <VCard>

      <div v-if="taskPermission?.create && isPaged" class="quick-add d-flex flex-wrap align-center gap-2 px-4 py-3">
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
      <VDivider v-if="taskPermission?.create && isPaged" />

      <TaskBoard v-if="taskStore.layout === 'board'" />

      <TaskTimeline v-else-if="taskStore.layout === 'timeline'" />

      <TaskCalendar v-else-if="taskStore.layout === 'calendar'" />

      <VSkeletonLoader
        v-else-if="taskStore.isLoading && !tasks?.data"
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
            <VListSubheader v-if="startsGroup(index)" class="group-subheader">
              {{ groupHeaderOf(task)?.label }} · {{ tasks.groups?.[groupKeyOf(task)] ?? "" }}
            </VListSubheader>
            <VDivider v-else-if="index" />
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
              </div>
            </VListItem>
          </template>
        </VList>

        <!-- Desktop: the configurable table layout -->
        <TaskTable v-if="!smAndDown && taskStore.layout === 'table'" />

        <!-- Desktop: list -->
        <TaskBulkBar v-if="!smAndDown && isList && taskPermission?.edit" />
        <VTable v-if="!smAndDown && isList" class="task-table text-no-wrap">
          <thead>
            <tr>
              <th v-if="taskPermission?.edit || taskStore.isTreeView" style="inline-size: 4.5rem" class="ps-2">
                <VCheckboxBtn
                  v-if="taskPermission?.edit"
                  density="compact"
                  :model-value="allOnPageSelected"
                  :indeterminate="!allOnPageSelected && taskStore.selectedIds.length > 0"
                  aria-label="Select all tasks on this page"
                  @update:model-value="toggleAllOnPage"
                />
              </th>
              <th>Key</th>
              <th>Summary</th>
              <th>Status</th>
              <th>Priority</th>
              <th>Assignee</th>
              <th>Due</th>
              <th class="col-progress">Progress</th>
              <th class="text-end" aria-label="Actions" />
            </tr>
          </thead>
          <tbody>
            <template v-for="(task, index) in tasks.data" :key="task.id">
              <tr v-if="startsGroup(index)" class="group-row" @click="toggleGroup(groupKeyOf(task))">
                <td colspan="9">
                  <div class="d-flex align-center gap-2">
                    <VIcon :icon="collapsedGroups.includes(groupKeyOf(task)) ? 'tabler-chevron-right' : 'tabler-chevron-down'" size="16" class="text-medium-emphasis" />
                    <VIcon :icon="groupHeaderOf(task).icon" :color="groupHeaderOf(task).color" :size="groupHeaderOf(task).size" />
                    <span class="font-weight-medium text-high-emphasis">{{ groupHeaderOf(task).label }}</span>
                    <VChip size="x-small" variant="tonal">{{ tasks.groups?.[groupKeyOf(task)] ?? "" }}</VChip>
                  </div>
                </td>
              </tr>
              <TaskRow
                v-if="!collapsedGroups.includes(groupKeyOf(task))"
                :task="task"
                :selectable="!!taskPermission?.edit"
                :tree="taskStore.isTreeView"
              />
            </template>
          </tbody>
        </VTable>
      </div>

      <table-pagination
        v-if="isPaged && tasks?.meta && tasks?.data?.length"
        :last-page="tasks.meta.last_page"
        :page="tasks.meta.current_page"
        :items-per-page="tasks.meta.per_page"
        :total-items="tasks.meta.total"
        @update:page="getTasks"
      />
    </VCard>
    <TaskForm />
    <TaskQuickCreate />
    <TaskDrawer />
    <TemplatePickerDialog v-model="isTemplatePickerOpen" />
  </div>
</template>

<style scoped>
.task-table :deep(th),
.task-table :deep(td) {
  padding-inline: 10px !important;
}

/* One line per task with tight vertical spacing. */
.task-table :deep(tbody > tr > td) {
  block-size: 40px !important;
  padding-block: 4px !important;
}

/* Laptop widths drop the progress column so the actions stay on screen. */
@media (max-width: 1399px) {
  .col-progress {
    display: none;
  }
}

.task-table tbody tr:hover {
  background: rgba(var(--v-theme-on-surface), 0.03);
}

.filter-search {
  flex: 1 1 8rem;
  min-inline-size: 0;
}

.filter-bar :deep(.filter-search .v-input) {
  min-inline-size: 0;
}

.filter-field {
  flex: 0 1 9.5rem;
  min-inline-size: 8rem;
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

.section-title {
  font-size: 16px;
  font-weight: 700;
  margin-inline-end: 4px;
}

.group-row {
  cursor: pointer;
  background: rgba(var(--v-theme-on-surface), 0.03);
}

.group-row td {
  block-size: 40px !important;
}

.group-subheader {
  background: rgba(var(--v-theme-on-surface), 0.04);
}

.is-refreshing {
  opacity: 0.6;
  transition: opacity 0.2s ease;
}
</style>

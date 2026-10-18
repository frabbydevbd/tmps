<script setup>
import { usePermissionStore } from "@/store/Permission.js";
import { PROJECT_STATUSES, projectStatus, useProjectStore } from "@/store/features/project/Project.js";
import { useCommonStore } from "@/store/Common.js";
import EmployeePicker from "@/views/pages/task/task/EmployeePicker.vue";
import ProjectForm from "@/views/pages/project/project/ProjectForm.vue";
import ProjectProgress from "@/views/pages/project/project/ProjectProgress.vue";
import { avatarColor, dueHint, formatDate, initials } from "@/views/pages/task/task/taskDisplay.js";
import { useDisplay } from "vuetify";

const { smAndDown } = useDisplay();
const router = useRouter();
const route = useRoute();

const permission = usePermissionStore();
const projectPermission = computed(() => permission.getPermission.project);

const projectStore = useProjectStore();
const projects = computed(() => projectStore.getProjects);
const search = projectStore.search;

const commonStore = useCommonStore();
const departments = computed(() => commonStore.getActiveDepartments);

const involvementTabs = [
  { value: "all", title: "All projects", icon: "tabler-briefcase" },
  { value: "managing", title: "Managed by me", icon: "tabler-user-star" },
  { value: "member", title: "I'm a member", icon: "tabler-users" },
];

// Vuetify tabs and toggles cannot select a null value, so map it to a key.
const nullableModel = (field, emptyKey) =>
  computed({
    get: () => search[field] ?? emptyKey,
    set: (value) => {
      search[field] = value === emptyKey || value == null ? null : value;
    },
  });
const involvementItems = involvementTabs.filter((tab) => tab.value !== "all");
const archivedFilter = nullableModel("archived", "active");

const sortOptions = [
  { value: null, title: "Newest first" },
  { value: "planned_end_date:asc", title: "Ending soonest" },
  { value: "name:asc", title: "Name (A–Z)" },
  { value: "updated_at:desc", title: "Recently updated" },
];
const sort = ref(search.sort_by ? `${search.sort_by}:${search.sort_direction}` : null);
watch(sort, (value) => {
  const [sortBy, direction] = value ? value.split(":") : [null, null];
  search.sort_by = sortBy;
  search.sort_direction = direction;
});

const isFilterMenuOpen = ref(false);
const moreFilterCount = computed(() =>
  [search.archived, search.manager_id, ...(smAndDown.value ? [search.status, search.department_id, search.involvement] : [])]
    .filter((value) => value !== null && value !== undefined && value !== "").length,
);

const hasFilters = computed(() =>
  !!(search.search_data || search.status || search.manager_id || search.department_id || search.archived || search.involvement),
);

const clearFilters = () => {
  Object.assign(search, { search_data: "", status: null, manager_id: null, department_id: null, archived: null, involvement: null });
};

// Table or card grid, remembered per browser.
const LAYOUT_KEY = "project.layout";
const readLayout = () => {
  try {
    return localStorage.getItem(LAYOUT_KEY) === "grid" ? "grid" : "table";
  } catch {
    return "table";
  }
};
const layout = ref(readLayout());
watch(layout, (value) => {
  try {
    localStorage.setItem(LAYOUT_KEY, value);
  } catch {
    // Storage can be blocked; the choice still applies for this visit.
  }
});

const statusFacetItems = PROJECT_STATUSES.map((status) => ({ value: status.value, title: status.title }));
const departmentItems = computed(() => departments.value.map((department) => ({ value: department.id, title: department.name })));
const sortTitle = computed(() => sortOptions.find((option) => option.value === sort.value)?.title);

const summary = computed(() => {
  const total = projects.value?.meta?.total;
  if (total === undefined) return "Group related tasks, follow progress and spot work that is slipping.";
  const active = (projects.value?.data ?? []).filter((project) => project.status?.value === "active").length;

  return [`${total} project${total === 1 ? "" : "s"}`, active ? `${active} active on this page` : null, `sorted by ${sortTitle.value?.toLowerCase()}`]
    .filter(Boolean)
    .join(" · ");
});

// Tinted code badge colour per project, stable across visits.
const BADGE_COLORS = ["#5B4BE0", "#C2703A", "#2E7D8B", "#8B4A9C", "#2F7D52", "#3E6FB0", "#B0453E", "#6B6F2E"];
const badgeStyle = (project) => {
  const color = BADGE_COLORS[project.id % BADGE_COLORS.length];

  return { background: `${color}1A`, color };
};
const statusPillClass = (project) => `status-pill status-pill--${project.status?.value ?? "planning"}`;

const emptyState = computed(() => {
  if (hasFilters.value) return ["No projects match these filters", "Try removing a filter or searching for something else."];
  if (search.involvement === "managing") return ["You do not manage any projects", "Projects where you are the manager appear here."];
  if (search.involvement === "member") return ["You are not on any projects yet", "Projects you are added to appear here."];

  return ["No projects yet", "Create a project to group related tasks and follow their progress."];
});

const getProjects = (page) => {
  search.page = page == null ? search.page : page;
  projectStore.get();
};

const searchLater = debounce(() => {
  search.page = 1;
  getProjects();
}, 400);

watch(
  () => [search.search_data, search.status, search.manager_id, search.department_id, search.involvement, search.archived, search.sort_by, search.sort_direction, search.paginate],
  () => searchLater(),
);

const endHint = (project) =>
  dueHint({ due_date: project.planned_end_date, status: { category: ["completed", "cancelled"].includes(project.status?.value) ? "done" : "open" } });

const openProject = (project) => router.push({ name: "project-project-id", params: { id: project.id } });

const afterCreate = (project) => openProject(project);

onMounted(() => {
  commonStore.fetchActiveDepartments();
  getProjects();
  // "New → Project" in the top bar lands here with ?new=1.
  if (route.query.new && projectPermission.value?.create) {
    projectStore.create();
    router.replace({ query: { ...route.query, new: undefined } });
  }
});

const shortDate = (value) => new Date(`${value}T00:00:00`).toLocaleDateString(undefined, { day: "numeric", month: "short", year: "numeric" });
</script>

<template>
  <div>
    <PageHeader title="Projects" :subtitle="summary">
      <div v-if="!smAndDown" class="segmented" role="group" aria-label="Layout">
        <button type="button" :class="{ 'is-active': layout === 'table' }" @click="layout = 'table'">Table</button>
        <button type="button" :class="{ 'is-active': layout === 'grid' }" @click="layout = 'grid'">Grid</button>
      </div>
      <VBtn v-if="projectPermission?.create" density="compact" prepend-icon="tabler-plus" class="page-cta" @click="projectStore.create()">
        New project
      </VBtn>
    </PageHeader>

    <VCard class="mb-3">
      <VCardText class="filter-bar">
        <div class="d-flex align-center gap-2" :class="smAndDown ? 'flex-nowrap' : 'flex-wrap'">
          <AppTextField
            v-model="search.search_data"
            class="filter-search"
            density="compact"
            clearable
            prepend-inner-icon="tabler-search"
            :placeholder="smAndDown ? 'Search' : 'Search projects, codes…'"
          />
          <template v-if="!smAndDown">
            <FacetMenu v-model="search.involvement" label="Show" all-label="All projects" :items="involvementItems" />
            <FacetMenu v-model="search.status" label="Status" all-label="All statuses" :items="statusFacetItems" />
            <FacetMenu v-model="search.department_id" label="Department" all-label="All depts" :items="departmentItems" />
          </template>

          <VMenu v-model="isFilterMenuOpen" :close-on-content-click="false" location="bottom end">
            <template #activator="{ props: menuProps }">
              <button v-bind="menuProps" type="button" class="facet-btn" :class="{ 'is-active': moreFilterCount }" aria-label="More filters">
                <VIcon icon="tabler-adjustments-horizontal" size="14" />
                <span v-if="!smAndDown" class="facet-btn__value">More</span>
                <span v-if="moreFilterCount" class="facet-count">{{ moreFilterCount }}</span>
              </button>
            </template>
            <VCard width="320" class="pa-4">
              <div v-if="smAndDown" class="d-flex flex-column gap-2 mb-4">
                <AppSelect v-model="search.involvement" density="compact" placeholder="All projects" clearable :items="involvementItems" item-title="title" item-value="value" />
                <AppSelect v-model="search.status" density="compact" placeholder="Any status" clearable :items="PROJECT_STATUSES" />
                <AppAutocomplete v-model="search.department_id" density="compact" placeholder="Any department" clearable :items="departments" item-title="name" item-value="id" />
              </div>
              <div class="text-caption text-medium-emphasis mb-1">SHOW</div>
              <VBtnToggle v-model="archivedFilter" mandatory density="compact" variant="outlined" color="primary" divided class="mb-4 w-100">
                <VBtn value="active" class="flex-grow-1">Active</VBtn>
                <VBtn value="with" class="flex-grow-1">+ Archived</VBtn>
                <VBtn value="only" class="flex-grow-1">Archived</VBtn>
              </VBtnToggle>
              <div class="text-caption text-medium-emphasis mb-1">MANAGER</div>
              <EmployeePicker v-model="search.manager_id" density="compact" placeholder="Any manager" />
            </VCard>
          </VMenu>

          <VSpacer v-if="!smAndDown" />
          <VBtn v-if="hasFilters && !smAndDown" variant="text" size="small" color="error" @click="clearFilters">Reset</VBtn>

          <VMenu location="bottom end">
            <template #activator="{ props: menuProps }">
              <button v-bind="menuProps" type="button" class="facet-btn" aria-label="Sort and page size">
                <VIcon icon="tabler-arrows-sort" size="14" />
                <template v-if="!smAndDown">
                  <span class="facet-btn__label">Sort</span>
                  <span class="facet-btn__value">{{ sortTitle }}</span>
                </template>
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
                  v-for="size in [10, 25, 50]"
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
        </div>
      </VCardText>
    </VCard>

    <VCard v-if="projectStore.isLoading && !projects?.data">
      <VSkeletonLoader type="table-row@5" />
    </VCard>

    <VCard v-else-if="!projects?.data?.length" class="text-center pa-10">
      <VAvatar color="primary" variant="tonal" size="56" class="mb-3 mx-auto">
        <VIcon :icon="hasFilters ? 'tabler-filter-search' : 'tabler-folder'" size="28" />
      </VAvatar>
      <h6 class="text-h6 mb-1">{{ emptyState[0] }}</h6>
      <p class="text-medium-emphasis mb-4">{{ emptyState[1] }}</p>
      <VBtn v-if="hasFilters" variant="outlined" color="secondary" @click="clearFilters">Reset filters</VBtn>
      <VBtn v-else-if="projectPermission?.create && !search.involvement" prepend-icon="tabler-plus" @click="projectStore.create()">
        New project
      </VBtn>
    </VCard>

    <!-- Grid of project cards (also used on phones) -->
    <div v-else-if="layout === 'grid' || smAndDown" class="project-grid" :class="{ 'is-refreshing': projectStore.isLoading }">
      <VCard
        v-for="project in projects.data"
        :key="project.id"
        class="project-card"
        :to="{ name: 'project-project-id', params: { id: project.id } }"
      >
        <VCardText class="pa-4">
          <div class="d-flex align-start gap-3 mb-3">
            <span class="code-badge" :style="badgeStyle(project)">{{ project.code?.slice(-3) }}</span>
            <div class="min-w-0 flex-grow-1">
              <div class="font-weight-semibold text-high-emphasis text-truncate" :title="project.name">{{ project.name }}</div>
              <div class="text-caption text-medium-emphasis">
                <span class="font-mono">{{ project.code }}</span>
                <template v-if="project.department"> · {{ project.department.name }}</template>
              </div>
            </div>
            <span :class="statusPillClass(project)">{{ project.status?.label }}</span>
          </div>
          <ProjectProgress :stats="project.task_stats" compact class="mb-3" />
          <div class="d-flex align-center gap-2 text-body-2">
            <template v-if="project.manager">
              <VAvatar :color="avatarColor(project.manager.id)" variant="tonal" size="24">
                <span class="avatar-initials">{{ initials(project.manager.name) }}</span>
              </VAvatar>
              <span class="text-truncate">{{ project.manager.name }}</span>
            </template>
            <VSpacer />
            <span v-if="project.planned_end_date" class="due-pill" :class="endHint(project) ? `due-pill--${endHint(project).color}` : null">
              {{ shortDate(project.planned_end_date) }}
            </span>
          </div>
        </VCardText>
      </VCard>
    </div>

    <!-- Table -->
    <VCard v-else :class="{ 'is-refreshing': projectStore.isLoading }">
      <VTable class="project-table text-no-wrap">
        <thead>
          <tr>
            <th>Project</th>
            <th>Status</th>
            <th>Manager</th>
            <th class="col-department">Department</th>
            <th style="min-inline-size: 11rem">Progress</th>
            <th class="text-end">Due date</th>
            <th aria-label="Actions" />
          </tr>
        </thead>
        <tbody>
          <tr v-for="project in projects.data" :key="project.id" class="project-row" @click="openProject(project)">
            <td class="py-2 title-cell">
              <div class="d-flex align-center gap-3">
                <span class="code-badge" :style="badgeStyle(project)">{{ project.code?.slice(-3) }}</span>
                <div class="min-w-0">
                  <div class="font-weight-semibold text-high-emphasis text-truncate" :title="project.name">{{ project.name }}</div>
                  <div class="text-caption text-medium-emphasis">
                    <span class="font-mono">{{ project.code }}</span>
                    · {{ project.task_stats?.open ?? 0 }} open task{{ project.task_stats?.open === 1 ? "" : "s" }}
                    <template v-if="project.members_count"> · {{ project.members_count + 1 }} people</template>
                    <VChip v-if="project.archived_at" size="x-small" variant="outlined" class="ms-1">Archived</VChip>
                  </div>
                </div>
              </div>
            </td>
            <td><span :class="statusPillClass(project)">{{ project.status?.label }}</span></td>
            <td>
              <div v-if="project.manager" class="d-flex align-center gap-2">
                <VAvatar :color="avatarColor(project.manager.id)" variant="tonal" size="24">
                  <span class="avatar-initials">{{ initials(project.manager.name) }}</span>
                </VAvatar>
                <span class="text-truncate" style="max-inline-size: 10rem">{{ project.manager.name }}</span>
              </div>
            </td>
            <td class="col-department text-medium-emphasis">{{ project.department?.name ?? "—" }}</td>
            <td><ProjectProgress :stats="project.task_stats" compact /></td>
            <td class="text-end">
              <span v-if="project.planned_end_date" class="due-pill" :class="endHint(project) ? `due-pill--${endHint(project).color}` : null">
                {{ shortDate(project.planned_end_date) }}
                <VTooltip activator="parent" location="top">{{ formatDate(project.planned_end_date) }}<template v-if="endHint(project)"> · {{ endHint(project).text }}</template></VTooltip>
              </span>
              <span v-else class="text-disabled">Not set</span>
            </td>
            <td class="text-end pe-2" @click.stop>
              <VMenu location="bottom end">
                <template #activator="{ props: menuProps }">
                  <IconBtn v-bind="menuProps" size="small" :aria-label="`Actions for ${project.code}`">
                    <VIcon icon="tabler-dots" size="18" />
                  </IconBtn>
                </template>
                <VList density="compact" min-width="160">
                  <VListItem prepend-icon="tabler-arrow-right" title="Open" :to="{ name: 'project-project-id', params: { id: project.id } }" />
                  <VListItem
                    v-if="projectPermission?.edit && project.abilities?.manage && !project.archived_at"
                    prepend-icon="tabler-pencil"
                    title="Edit"
                    @click="projectStore.fetchProject(project.id).then(() => projectStore.edit(projectStore.project))"
                  />
                </VList>
              </VMenu>
            </td>
          </tr>
        </tbody>
      </VTable>
    </VCard>

    <TablePagination
      v-if="projects?.meta && projects?.data?.length && projects.meta.last_page > 1"
      class="mt-2"
      :last-page="projects.meta.last_page"
      :page="projects.meta.current_page"
      :items-per-page="projects.meta.per_page"
      :total-items="projects.meta.total"
      @update:page="getProjects"
    />
    <ProjectForm @saved="(project, { created }) => created && afterCreate(project)" />
  </div>
</template>

<style scoped>
.project-table :deep(th),
.project-table :deep(td) {
  padding-inline: 12px !important;
}

.project-row {
  cursor: pointer;
}

.title-cell {
  max-inline-size: 24rem;
}

.code-badge {
  display: flex;
  flex: 0 0 auto;
  align-items: center;
  justify-content: center;
  border-radius: 9px;
  block-size: 34px;
  font-family: var(--font-mono);
  font-size: 11.5px;
  font-weight: 600;
  inline-size: 34px;
}

.avatar-initials {
  font-size: 10px;
  font-weight: 600;
}

.status-pill {
  display: inline-flex;
  align-items: center;
  border-radius: 20px;
  font-size: 11px;
  font-weight: 600;
  gap: 5px;
  padding-block: 2px;
  padding-inline: 8px;
  white-space: nowrap;
}

.status-pill::before {
  border-radius: 50%;
  background: currentcolor;
  block-size: 6px;
  content: "";
  inline-size: 6px;
}

.status-pill--planning {
  background: #ebedfb;
  color: #2f4fcf;
}

.status-pill--active {
  background: #e9f4ed;
  color: #1f6340;
}

.status-pill--on_hold {
  background: #fbf2e4;
  color: #8a5a12;
}

.status-pill--completed {
  background: #f0efeb;
  color: #5a5b63;
}

.status-pill--cancelled {
  background: #fbeae8;
  color: #a6362f;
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

.due-pill--warning,
.due-pill--info {
  background: #fbf2e4;
  color: #8a5a12;
}

.project-grid {
  display: grid;
  gap: 12px;
  grid-template-columns: repeat(auto-fill, minmax(min(100%, 19rem), 1fr));
}

.project-card {
  transition: border-color 0.15s ease;
}

.project-card:hover {
  border-color: rgba(var(--v-theme-primary), 0.5) !important;
}

.filter-search {
  flex: 1 1 14rem;
  max-inline-size: 22rem;
  min-inline-size: 0;
}

.filter-bar :deep(.filter-search .v-input) {
  min-inline-size: 0;
}

@media (max-width: 1279px) {
  .col-department {
    display: none;
  }
}

.is-refreshing {
  opacity: 0.6;
  transition: opacity 0.2s ease;
}
</style>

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
const involvementTab = nullableModel("involvement", "all");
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
  [search.department_id, search.archived, search.manager_id, ...(smAndDown.value ? [search.status] : [])]
    .filter((value) => value !== null && value !== undefined && value !== "").length,
);

const hasFilters = computed(() =>
  !!(search.search_data || search.status || search.manager_id || search.department_id || search.archived),
);

const clearFilters = () => {
  Object.assign(search, { search_data: "", status: null, manager_id: null, department_id: null, archived: null });
};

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
});
</script>

<template>
  <div>
    <VCard>
      <VCardText class="d-flex flex-wrap align-center gap-4">
        <div>
          <h5 class="text-h5">Projects</h5>
          <div class="text-body-2 text-medium-emphasis">
            Group related tasks, follow progress and spot work that is slipping.
          </div>
        </div>
        <VSpacer />
        <VBtn v-if="projectPermission?.create" prepend-icon="tabler-plus" @click="projectStore.create()">
          New project
        </VBtn>
      </VCardText>
      <VDivider />

      <VTabs v-model="involvementTab" class="px-4">
        <VTab v-for="tab in involvementTabs" :key="tab.value" :value="tab.value">
          <VIcon :icon="tab.icon" size="18" start />
          {{ tab.title }}
        </VTab>
      </VTabs>
      <VDivider />

      <VCardText class="filter-bar">
        <div class="d-flex align-center gap-2 flex-nowrap">
          <AppTextField
            v-model="search.search_data"
            class="filter-search"
            density="compact"
            clearable
            prepend-inner-icon="tabler-search"
            :placeholder="smAndDown ? 'Search' : 'Search by name or code'"
          />
          <AppSelect
            v-if="!smAndDown"
            v-model="search.status"
            class="filter-field"
            density="compact"
            placeholder="Status"
            clearable
            :items="PROJECT_STATUSES"
          >
            <template #item="{ props: itemProps, item }">
              <VListItem v-bind="itemProps">
                <template #prepend>
                  <VIcon :icon="item.raw.icon" :color="item.raw.color" size="18" class="me-2" />
                </template>
              </VListItem>
            </template>
          </AppSelect>

          <VMenu v-model="isFilterMenuOpen" :close-on-content-click="false" location="bottom end">
            <template #activator="{ props: menuProps }">
              <VBtn
                v-bind="menuProps"
                :variant="moreFilterCount ? 'tonal' : 'outlined'"
                color="primary"
                :icon="smAndDown"
                :prepend-icon="smAndDown ? undefined : 'tabler-adjustments-horizontal'"
              >
                <VIcon v-if="smAndDown" icon="tabler-adjustments-horizontal" />
                <template v-else>
                  Filters
                  <VBadge v-if="moreFilterCount" :content="moreFilterCount" color="primary" inline class="ms-1" />
                </template>
              </VBtn>
            </template>
            <VCard width="320" class="pa-4">
              <AppSelect
                v-if="smAndDown"
                v-model="search.status"
                density="compact"
                placeholder="Any status"
                clearable
                :items="PROJECT_STATUSES"
                class="mb-4"
              />
              <div class="text-caption text-medium-emphasis mb-1">SHOW</div>
              <VBtnToggle v-model="archivedFilter" mandatory density="compact" variant="outlined" color="primary" divided class="mb-4 w-100">
                <VBtn value="active" class="flex-grow-1">Active</VBtn>
                <VBtn value="with" class="flex-grow-1">+ Archived</VBtn>
                <VBtn value="only" class="flex-grow-1">Archived</VBtn>
              </VBtnToggle>
              <div class="text-caption text-medium-emphasis mb-1">MANAGER</div>
              <EmployeePicker v-model="search.manager_id" density="compact" placeholder="Any manager" class="mb-4" />
              <div class="text-caption text-medium-emphasis mb-1">DEPARTMENT</div>
              <AppAutocomplete
                v-model="search.department_id"
                density="compact"
                placeholder="Any department"
                clearable
                :items="departments"
                item-title="name"
                item-value="id"
                prepend-inner-icon="tabler-sitemap"
              />
            </VCard>
          </VMenu>

          <VMenu location="bottom end">
            <template #activator="{ props: menuProps }">
              <VBtn v-bind="menuProps" variant="outlined" color="secondary" icon size="small" aria-label="Sort and page size">
                <VIcon icon="tabler-arrows-sort" />
                <VTooltip activator="parent">{{ sortOptions.find((option) => option.value === sort)?.title }} · {{ search.paginate }} per page</VTooltip>
              </VBtn>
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

          <VBtn v-if="hasFilters && !smAndDown" variant="text" size="small" @click="clearFilters">Clear</VBtn>
        </div>
      </VCardText>
      <VDivider />

      <VSkeletonLoader v-if="projectStore.isLoading && !projects?.data" type="table-row@5" />

      <div v-else-if="!projects?.data?.length" class="text-center pa-10">
        <VAvatar color="primary" variant="tonal" size="64" class="mb-4">
          <VIcon :icon="hasFilters ? 'tabler-filter-search' : 'tabler-briefcase'" size="32" />
        </VAvatar>
        <h5 class="text-h5 mb-1">{{ emptyState[0] }}</h5>
        <p class="text-medium-emphasis mb-4">{{ emptyState[1] }}</p>
        <VBtn v-if="hasFilters" variant="tonal" @click="clearFilters">Clear filters</VBtn>
        <VBtn
          v-else-if="projectPermission?.create && !search.involvement"
          prepend-icon="tabler-plus"
          @click="projectStore.create()"
        >
          New project
        </VBtn>
      </div>

      <div v-else :class="{ 'is-refreshing': projectStore.isLoading }">
        <!-- Mobile: stacked cards -->
        <VList v-if="smAndDown" lines="three" class="py-0">
          <template v-for="(project, index) in projects.data" :key="project.id">
            <VDivider v-if="index" />
            <VListItem :to="{ name: 'project-project-id', params: { id: project.id } }" class="py-3">
              <div class="d-flex align-center gap-2 mb-1">
                <span class="text-caption text-medium-emphasis">{{ project.code }}</span>
                <VChip size="x-small" :color="projectStatus(project.status?.value).color" variant="tonal">
                  {{ project.status?.label }}
                </VChip>
                <VChip v-if="project.archived_at" size="x-small" variant="outlined">Archived</VChip>
              </div>
              <div class="text-body-1 font-weight-medium text-high-emphasis mb-2">{{ project.name }}</div>
              <ProjectProgress :stats="project.task_stats" compact class="mb-2" />
              <div class="d-flex flex-wrap align-center gap-3 text-body-2">
                <span v-if="project.manager" class="d-flex align-center gap-1">
                  <VAvatar :color="avatarColor(project.manager.id)" variant="tonal" size="22">
                    <span class="text-caption">{{ initials(project.manager.name) }}</span>
                  </VAvatar>
                  {{ project.manager.name }}
                </span>
                <span v-if="project.planned_end_date" :class="`text-${endHint(project)?.color ?? 'medium-emphasis'}`">
                  <VIcon icon="tabler-flag-3" size="14" />
                  {{ endHint(project)?.text ?? `Ends ${formatDate(project.planned_end_date)}` }}
                </span>
              </div>
            </VListItem>
          </template>
        </VList>

        <!-- Desktop: table -->
        <VTable v-else class="project-table text-no-wrap">
          <thead>
            <tr>
              <th>Project</th>
              <th>Status</th>
              <th>Manager</th>
              <th style="min-inline-size: 13rem">Progress</th>
              <th>Planned end</th>
              <th class="text-end">Actions</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="project in projects.data" :key="project.id" class="project-row" @click="openProject(project)">
              <td class="py-2 title-cell">
                <div class="text-body-1 font-weight-medium text-high-emphasis text-truncate" :title="project.name">
                  {{ project.name }}
                </div>
                <div class="d-flex align-center gap-2 text-body-2 text-medium-emphasis">
                  <span>{{ project.code }}</span>
                  <span v-if="project.members_count" class="d-flex align-center">
                    · <VIcon icon="tabler-users" size="14" class="mx-1" />{{ project.members_count + 1 }}
                  </span>
                  <VChip v-if="project.archived_at" size="x-small" variant="outlined">Archived</VChip>
                </div>
              </td>
              <td>
                <VChip
                  size="small"
                  :color="projectStatus(project.status?.value).color"
                  variant="tonal"
                  :prepend-icon="projectStatus(project.status?.value).icon"
                >
                  {{ project.status?.label }}
                </VChip>
              </td>
              <td>
                <div v-if="project.manager" class="d-flex align-center gap-2">
                  <VAvatar :color="avatarColor(project.manager.id)" variant="tonal" size="30">
                    <span class="text-caption">{{ initials(project.manager.name) }}</span>
                  </VAvatar>
                  <span class="text-truncate" style="max-inline-size: 10rem">{{ project.manager.name }}</span>
                </div>
              </td>
              <td>
                <ProjectProgress :stats="project.task_stats" compact />
              </td>
              <td>
                <div v-if="project.planned_end_date">{{ formatDate(project.planned_end_date) }}</div>
                <div v-if="endHint(project)" :class="`text-body-2 text-${endHint(project).color}`">{{ endHint(project).text }}</div>
                <span v-if="!project.planned_end_date" class="text-disabled">Not set</span>
              </td>
              <td class="text-end" @click.stop>
                <IconBtn :to="{ name: 'project-project-id', params: { id: project.id } }" aria-label="Open project">
                  <VIcon icon="tabler-eye" />
                  <VTooltip activator="parent">Open</VTooltip>
                </IconBtn>
                <IconBtn
                  v-if="projectPermission?.edit && project.abilities?.manage && !project.archived_at"
                  aria-label="Edit project"
                  @click="projectStore.fetchProject(project.id).then(() => projectStore.edit(projectStore.project))"
                >
                  <VIcon icon="tabler-pencil" />
                  <VTooltip activator="parent">Edit</VTooltip>
                </IconBtn>
              </td>
            </tr>
          </tbody>
        </VTable>
      </div>

      <TablePagination
        v-if="projects?.meta && projects?.data?.length"
        :last-page="projects.meta.last_page"
        :page="projects.meta.current_page"
        :items-per-page="projects.meta.per_page"
        :total-items="projects.meta.total"
        @update:page="getProjects"
      />
    </VCard>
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

.project-row:hover {
  background: rgba(var(--v-theme-on-surface), 0.03);
}

.title-cell {
  max-inline-size: 22rem;
}

.filter-search {
  flex: 1 1 14rem;
  min-inline-size: 0;
}

.filter-bar :deep(.filter-search .v-input) {
  min-inline-size: 0;
}

.filter-field {
  flex: 0 1 11rem;
  min-inline-size: 8rem;
}

.is-refreshing {
  opacity: 0.6;
  transition: opacity 0.2s ease;
}
</style>

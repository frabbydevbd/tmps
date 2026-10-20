<script setup>
import { usePermissionStore } from "@/store/Permission.js";
import { useCommonStore } from "@/store/Common.js";
import { PROJECT_STATUSES } from "@/store/features/project/Project.js";
import ProjectHealthPill from "@/views/pages/project/project/ProjectHealthPill.vue";
import ProjectStatusPill from "@/views/pages/project/project/ProjectStatusPill.vue";
import { badgeStyle, badgeText, shortDate } from "@/views/pages/project/project/projectDisplay.js";
import EmployeePicker from "@/views/pages/task/task/EmployeePicker.vue";
import { avatarColor, initials } from "@/views/pages/task/task/taskDisplay.js";
import { useDisplay } from "vuetify";

/**
 * Every project the user can see, side by side, with health worked out by
 * the server for the whole filtered set.
 */
const { smAndDown } = useDisplay();
const router = useRouter();
const permission = usePermissionStore();
const canSeeMoney = computed(() => permission.getPermission.projectBudget?.access);
const commonStore = useCommonStore();

const search = reactive({
  search_data: "",
  status: null,
  health: null,
  department_id: null,
  company_id: null,
  manager_id: null,
  end_from: null,
  end_to: null,
  archived: null,
  sort_by: "health",
  sort_direction: "asc",
  page: 1,
  paginate: 25,
});
const portfolio = ref({ data: [], meta: null, summary: null, truncated: false });
const isLoading = ref(false);

const HEALTH_ITEMS = [
  { value: "off_track", title: "Off track", color: "error" },
  { value: "at_risk", title: "At risk", color: "warning" },
  { value: "on_track", title: "On track", color: "success" },
  { value: "none", title: "No health (closed)", color: "secondary" },
];
const SORTS = [
  { value: "health:asc", title: "Worst health first" },
  { value: "planned_end_date:asc", title: "Ending soonest" },
  { value: "progress:asc", title: "Least progress first" },
  { value: "name:asc", title: "Name (A–Z)" },
];
const sort = computed({
  get: () => `${search.sort_by}:${search.sort_direction}`,
  set: (value) => {
    [search.sort_by, search.sort_direction] = value.split(":");
  },
});
const statusItems = PROJECT_STATUSES.map((status) => ({ value: status.value, title: status.title }));
const departmentItems = computed(() => commonStore.getActiveDepartments.map((item) => ({ value: item.id, title: item.name })));

const query = () => {
  const params = {};
  for (const [key, value] of Object.entries(search)) {
    if (value === null || value === "") continue;
    if (key === "status" || key === "health") params[`${key}[]`] = value;
    else params[key] = value;
  }

  return params;
};

const load = async () => {
  isLoading.value = true;
  try {
    portfolio.value = await $api("/project/portfolio", { query: query() });
  } catch (error) {
    errorAlert(Object.values(error.data?.errors ?? {})[0]?.[0] ?? error.data?.message ?? "Could not load the portfolio.");
  } finally {
    isLoading.value = false;
  }
};
const reload = debounce(() => {
  search.page = 1;
  load();
}, 500);
watch(
  () => [search.search_data, search.status, search.health, search.department_id, search.company_id, search.manager_id, search.end_from, search.end_to, search.archived, search.sort_by, search.sort_direction],
  reload,
);

const isFilterMenuOpen = ref(false);
const moreFilterCount = computed(() => [search.manager_id, search.end_from, search.end_to, search.archived, search.company_id].filter((value) => value !== null && value !== "").length);
const hasFilters = computed(() => !!(search.search_data || search.status || search.health || search.department_id || moreFilterCount.value));
const clearFilters = () => Object.assign(search, { search_data: "", status: null, health: null, department_id: null, company_id: null, manager_id: null, end_from: null, end_to: null, archived: null });

// Summary ------------------------------------------------------------------
const summary = computed(() => portfolio.value.summary);
const healthBar = computed(() => {
  const rows = summary.value?.by_health ?? [];
  const total = rows.reduce((sum, row) => sum + row.count, 0);

  return rows.map((row) => ({ ...row, share: total ? (row.count * 100) / total : 0, color: HEALTH_ITEMS.find((item) => item.value === row.value)?.color }));
});
const activeCount = computed(() => (summary.value?.by_status ?? []).filter((row) => ["planning", "active", "on_hold"].includes(row.value)).reduce((sum, row) => sum + row.count, 0));
const money = (value, currency) => `${currency} ${Number(value ?? 0).toLocaleString(undefined, { maximumFractionDigits: 0 })}`;

const progressColor = (project) => (project.health?.level === "off_track" ? "error" : project.health?.level === "at_risk" ? "warning" : "success");
const open = (project) => router.push({ name: "project-project-id", params: { id: project.id } });

onMounted(() => {
  commonStore.fetchActiveDepartments();
  load();
});
</script>

<template>
  <div>
    <PageHeader title="Portfolio" :subtitle="summary ? `${summary.projects} projects you can see · ${activeCount} not closed` : 'Every project you can see, side by side.'" />

    <div v-if="summary" class="summary-grid mb-3">
      <VCard class="pa-4 summary-health">
        <div class="stat-label">Health of open projects</div>
        <div class="health-bar my-2">
          <div v-for="row in healthBar.filter((item) => item.count)" :key="row.value" :class="`bg-${row.color}`" :style="{ inlineSize: `${row.share}%` }" />
        </div>
        <div class="d-flex flex-wrap gap-x-4 gap-y-1">
          <button
            v-for="row in healthBar"
            :key="row.value"
            type="button"
            class="health-legend"
            :class="{ 'is-active': search.health === row.value }"
            @click="search.health = search.health === row.value ? null : row.value"
          >
            <VIcon icon="tabler-circle-filled" :color="row.color" size="10" />
            {{ row.label }} <span class="font-mono">{{ row.count }}</span>
          </button>
        </div>
      </VCard>
      <VCard class="pa-4">
        <div class="stat-label">Overdue tasks</div>
        <div class="stat-value my-1" :class="summary.tasks.overdue ? 'text-error' : 'text-high-emphasis'">{{ summary.tasks.overdue }}</div>
        <div class="text-caption text-medium-emphasis">{{ summary.tasks.open }} open · {{ summary.tasks.blocked }} blocked</div>
      </VCard>
      <VCard class="pa-4">
        <div class="stat-label">Late milestones</div>
        <div class="stat-value my-1" :class="summary.milestones.overdue ? 'text-error' : 'text-high-emphasis'">{{ summary.milestones.overdue }}</div>
        <div class="text-caption text-medium-emphasis">of {{ summary.milestones.total }} milestones</div>
      </VCard>
      <VCard v-if="summary.budget" class="pa-4">
        <div class="stat-label">Budget used</div>
        <template v-if="summary.budget.length">
          <div v-for="row in summary.budget" :key="row.currency" class="mt-1">
            <div class="text-body-2 font-mono">{{ money(row.spent, row.currency) }} <span class="text-medium-emphasis">/ {{ money(row.amount, row.currency) }}</span></div>
            <VProgressLinear :model-value="row.amount ? (row.spent * 100) / row.amount : 0" :color="row.spent > row.amount ? 'error' : 'primary'" height="5" rounded />
          </div>
          <div class="text-caption text-medium-emphasis mt-1">
            {{ summary.budget.reduce((sum, row) => sum + row.over_budget, 0) }} over budget
          </div>
        </template>
        <div v-else class="text-body-2 text-medium-emphasis mt-2">No budgets set.</div>
      </VCard>
    </div>

    <VCard class="mb-3">
      <VCardText class="filter-bar">
        <div class="d-flex align-center gap-2" :class="smAndDown ? 'flex-nowrap' : 'flex-wrap'">
          <AppTextField v-model="search.search_data" class="filter-search" density="compact" clearable prepend-inner-icon="tabler-search" placeholder="Search projects" />
          <template v-if="!smAndDown">
            <FacetMenu v-model="search.status" label="Status" all-label="Any" :items="statusItems" />
            <FacetMenu v-model="search.health" label="Health" all-label="Any" :items="HEALTH_ITEMS" />
            <FacetMenu v-model="search.department_id" label="Department" all-label="Any" :items="departmentItems" />
          </template>
          <VMenu v-model="isFilterMenuOpen" :close-on-content-click="false" location="bottom end">
            <template #activator="{ props: menuProps }">
              <button v-bind="menuProps" type="button" class="facet-btn" :class="{ 'is-active': moreFilterCount }" aria-label="More filters">
                <VIcon icon="tabler-adjustments-horizontal" size="14" />
                <span class="facet-btn__value">More</span>
                <span v-if="moreFilterCount" class="facet-count">{{ moreFilterCount }}</span>
              </button>
            </template>
            <VCard width="340" class="pa-4 d-flex flex-column gap-3">
              <template v-if="smAndDown">
                <AppSelect v-model="search.status" density="compact" placeholder="Any status" clearable :items="statusItems" />
                <AppSelect v-model="search.health" density="compact" placeholder="Any health" clearable :items="HEALTH_ITEMS" />
                <AppSelect v-model="search.department_id" density="compact" placeholder="Any department" clearable :items="departmentItems" />
              </template>
              <div>
                <div class="text-caption text-medium-emphasis mb-1">MANAGER</div>
                <EmployeePicker v-model="search.manager_id" placeholder="Anyone" density="compact" />
              </div>
              <div>
                <div class="text-caption text-medium-emphasis mb-1">PLANNED END BETWEEN</div>
                <div class="d-flex gap-2">
                  <AppDateTimePicker v-model="search.end_from" density="compact" placeholder="From" clearable :config="{ dateFormat: 'Y-m-d' }" />
                  <AppDateTimePicker v-model="search.end_to" density="compact" placeholder="To" clearable :config="{ dateFormat: 'Y-m-d' }" />
                </div>
              </div>
              <VSwitch
                :model-value="search.archived === 'with'"
                label="Include archived projects"
                density="compact"
                hide-details
                @update:model-value="search.archived = $event ? 'with' : null"
              />
            </VCard>
          </VMenu>
          <VMenu location="bottom end">
            <template #activator="{ props: menuProps }">
              <button v-bind="menuProps" type="button" class="facet-btn" aria-label="Sort">
                <VIcon icon="tabler-arrows-sort" size="14" />
                <span v-if="!smAndDown" class="facet-btn__value">{{ SORTS.find((item) => item.value === sort)?.title }}</span>
              </button>
            </template>
            <VList density="compact">
              <VListItem v-for="item in SORTS" :key="item.value" :active="sort === item.value" @click="sort = item.value">{{ item.title }}</VListItem>
            </VList>
          </VMenu>
          <VBtn v-if="hasFilters" variant="text" size="small" @click="clearFilters">Clear</VBtn>
        </div>
      </VCardText>
    </VCard>

    <VAlert v-if="portfolio.truncated" type="warning" variant="tonal" density="compact" class="mb-3">
      Only the first projects are included. Narrow the filters to see the rest.
    </VAlert>

    <VCard>
      <VProgressLinear v-if="isLoading" indeterminate color="primary" height="2" />
      <VTable v-if="portfolio.data.length" class="portfolio-table">
        <thead>
          <tr>
            <th>Project</th>
            <th>Manager</th>
            <th>Status</th>
            <th>Health</th>
            <th style="min-inline-size: 9rem">Progress</th>
            <th>Next milestone</th>
            <th>Ends</th>
            <th v-if="canSeeMoney" class="text-end">Budget used</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="project in portfolio.data" :key="project.id" class="clickable" @click="open(project)">
            <td>
              <div class="d-flex align-center gap-3">
                <span class="code-badge" :style="badgeStyle(project)">{{ badgeText(project) }}</span>
                <div class="min-w-0">
                  <div class="font-weight-medium text-high-emphasis text-truncate project-name">{{ project.name }}</div>
                  <div class="text-caption text-medium-emphasis text-truncate">
                    <span class="font-mono">{{ project.code }}</span><template v-if="project.department"> · {{ project.department.name }}</template>
                  </div>
                </div>
              </div>
            </td>
            <td>
              <div v-if="project.manager" class="d-flex align-center gap-2 text-no-wrap">
                <VAvatar :color="avatarColor(project.manager.id)" variant="tonal" size="24">
                  <span class="avatar-initials">{{ initials(project.manager.name) }}</span>
                </VAvatar>
                <span class="text-body-2">{{ project.manager.name }}</span>
              </div>
            </td>
            <td><ProjectStatusPill :status="project.status" /></td>
            <td>
              <ProjectHealthPill v-if="project.health" :project="project" />
              <span v-else class="text-disabled">—</span>
            </td>
            <td>
              <div class="d-flex align-center gap-2">
                <VProgressLinear :model-value="project.task_stats?.percent ?? 0" :color="progressColor(project)" height="6" rounded />
                <span class="font-mono text-caption">{{ project.task_stats?.percent ?? "—" }}{{ project.task_stats?.percent === null ? "" : "%" }}</span>
              </div>
              <div class="text-caption text-medium-emphasis text-no-wrap">
                {{ project.task_stats?.open ?? 0 }} open<span v-if="project.task_stats?.overdue" class="text-error"> · {{ project.task_stats.overdue }} overdue</span>
              </div>
            </td>
            <td>
              <template v-if="project.next_milestone">
                <div class="text-body-2 text-truncate" style="max-inline-size: 11rem">{{ project.next_milestone.name }}</div>
                <div class="text-caption font-mono" :class="project.next_milestone.is_overdue ? 'text-error' : 'text-medium-emphasis'">{{ shortDate(project.next_milestone.due_date) }}</div>
              </template>
              <span v-else class="text-disabled">—</span>
            </td>
            <td class="text-no-wrap font-mono text-body-2">{{ shortDate(project.planned_end_date) ?? "—" }}</td>
            <td v-if="canSeeMoney" class="text-end text-no-wrap">
              <template v-if="project.budget?.amount">
                <span class="font-mono" :class="project.budget.percent_used >= 100 ? 'text-error' : ''">{{ project.budget.percent_used }}%</span>
                <div class="text-caption text-medium-emphasis">{{ money(project.budget.spent, project.budget.currency) }}</div>
              </template>
              <span v-else class="text-disabled">—</span>
            </td>
          </tr>
        </tbody>
      </VTable>
      <div v-else-if="!isLoading" class="text-center pa-10">
        <VIcon icon="tabler-chart-dots-3" size="32" class="text-disabled mb-2" />
        <div class="text-body-2 text-medium-emphasis">{{ hasFilters ? "No projects match these filters." : "No projects to show yet." }}</div>
        <VBtn v-if="hasFilters" variant="tonal" size="small" class="mt-3" @click="clearFilters">Clear filters</VBtn>
      </div>
      <TablePagination
        v-if="portfolio.meta && portfolio.data.length"
        :last-page="portfolio.meta.last_page"
        :page="portfolio.meta.current_page"
        :items-per-page="portfolio.meta.per_page"
        :total-items="portfolio.meta.total"
        @update:page="(page) => { search.page = page; load(); }"
      />
    </VCard>
  </div>
</template>

<style scoped>
.summary-grid {
  display: grid;
  gap: 12px;
  grid-template-columns: minmax(0, 2fr) repeat(auto-fit, minmax(160px, 1fr));
}

@media (max-width: 899px) {
  .summary-grid {
    grid-template-columns: minmax(0, 1fr);
  }
}

.stat-label {
  color: rgba(var(--v-theme-on-surface), 0.55);
  font-size: 11px;
  font-weight: 600;
  letter-spacing: 0.05em;
  text-transform: uppercase;
}

.stat-value {
  font-family: var(--font-mono);
  font-size: 22px;
  font-weight: 600;
  line-height: 1.2;
}

.health-bar {
  display: flex;
  overflow: hidden;
  border-radius: 4px;
  background: rgba(var(--v-theme-on-surface), 0.06);
  block-size: 10px;
  gap: 2px;
}

.health-legend {
  display: inline-flex;
  align-items: center;
  border: 0;
  border-radius: 6px;
  background: none;
  font-size: 0.8125rem;
  gap: 6px;
  padding-block: 2px;
  padding-inline: 4px;
}

.health-legend.is-active {
  background: rgba(var(--v-theme-primary), 0.1);
}

.filter-search {
  flex: 1 1 8rem;
  min-inline-size: 0;
}

.code-badge {
  display: flex;
  flex: 0 0 auto;
  align-items: center;
  justify-content: center;
  border-radius: 8px;
  block-size: 32px;
  font-family: var(--font-mono);
  font-size: 11px;
  font-weight: 600;
  inline-size: 32px;
}

.project-name {
  max-inline-size: 16rem;
}

.avatar-initials {
  font-size: 10px;
  font-weight: 600;
}

.clickable {
  cursor: pointer;
}

.clickable:hover {
  background: rgba(var(--v-theme-on-surface), 0.03);
}
</style>

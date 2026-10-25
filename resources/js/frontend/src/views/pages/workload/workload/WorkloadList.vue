<script setup>
import { usePermissionStore } from "@/store/Permission.js";
import { useCommonStore } from "@/store/Common.js";
import {
  WORKLOAD_STATUSES,
  daysBetween,
  describeWorkingDays,
  formatHours,
  useWorkloadStore,
  workloadStatus,
} from "@/store/features/workload/Workload.js";
import CapacityDialog from "@/views/pages/workload/workload/CapacityDialog.vue";
import WorkloadSuggestions from "@/views/pages/workload/workload/WorkloadSuggestions.vue";
import { avatarColor, initials } from "@/views/pages/task/task/taskDisplay.js";
import { useDisplay } from "vuetify";

const { smAndDown } = useDisplay();

const permission = usePermissionStore();
const workloadPermission = computed(() => permission.getPermission.workload);

const workloadStore = useWorkloadStore();
const workload = computed(() => workloadStore.getWorkload);
const rows = computed(() => workload.value?.data ?? []);
const totals = computed(() => workload.value?.totals ?? {});
const search = workloadStore.search;

const commonStore = useCommonStore();
const departmentItems = computed(() => commonStore.getActiveDepartments.map((item) => ({ value: item.id, title: item.name })));
const teamItems = computed(() => commonStore.getActiveTeams.map((item) => ({ value: item.id, title: item.name })));
const statusItems = WORKLOAD_STATUSES.map(({ value, title, color }) => ({ value, title, color }));

const sortOptions = [
  { value: "load", title: "Most loaded" },
  { value: "available", title: "Most free time" },
  { value: "name", title: "Name (A–Z)" },
];
const sortTitle = computed(() => sortOptions.find((option) => option.value === search.sort_by)?.title);

const windowLengths = [
  { days: 7, title: "Week" },
  { days: 14, title: "2 weeks" },
  { days: 28, title: "4 weeks" },
];
const windowLength = computed(() =>
  workload.value?.window ? daysBetween(workload.value.window.from, workload.value.window.to) : 7,
);

const shortDate = (value, withYear = false) =>
  new Date(`${value}T00:00:00`).toLocaleDateString(undefined, { day: "numeric", month: "short", ...(withYear && { year: "numeric" }) });
const weekday = (value) => new Date(`${value}T00:00:00`).toLocaleDateString(undefined, { weekday: "short" });
const today = new Date();
const todayString = `${today.getFullYear()}-${String(today.getMonth() + 1).padStart(2, "0")}-${String(today.getDate()).padStart(2, "0")}`;

const windowLabel = computed(() => {
  const range = workload.value?.window;
  if (!range) return "";

  return `${shortDate(range.from)} – ${shortDate(range.to, true)}`;
});
const isCurrentWindow = computed(() => {
  const range = workload.value?.window;

  return !!range && range.from <= todayString && range.to >= todayString;
});

const summary = computed(() => {
  if (!workload.value?.window) return "Who has room for more work, and who is over capacity.";
  const people = totals.value.people ?? 0;

  return [`${people} ${people === 1 ? "person" : "people"}`, windowLabel.value, "estimates against working schedules"].join(" · ");
});

const committedPercent = computed(() =>
  totals.value.capacity_minutes ? Math.round((totals.value.assigned_minutes * 100) / totals.value.capacity_minutes) : null,
);

const stats = computed(() => [
  {
    label: "Team capacity",
    value: formatHours(totals.value.capacity_minutes ?? 0),
    foot: `${totals.value.people ?? 0} people · working days only`,
    tone: null,
  },
  {
    label: "Committed",
    value: formatHours(totals.value.assigned_minutes ?? 0),
    foot: committedPercent.value === null ? "No capacity in this period" : `${committedPercent.value}% of capacity`,
    tone: committedPercent.value > 100 ? "error" : null,
  },
  {
    label: "Over capacity",
    value: String(totals.value.over_count ?? 0),
    foot: `${totals.value.busy_count ?? 0} nearly full · ${formatHours(totals.value.available_minutes ?? 0)} free in total`,
    tone: totals.value.over_count ? "error" : null,
  },
  {
    label: "Unassigned work",
    value: String(totals.value.unassigned_count ?? 0),
    foot: `${formatHours(totals.value.unassigned_minutes ?? 0)} estimated, not yet owned`,
    tone: null,
  },
]);

const hasFilters = computed(() => !!(search.search_data || search.department_id || search.team_id || search.status));
const clearFilters = () => Object.assign(search, { search_data: "", department_id: null, team_id: null, status: null });

const getWorkload = (page) => {
  search.page = page == null ? search.page : page;
  workloadStore.get();
};
const searchLater = debounce(() => {
  search.page = 1;
  getWorkload();
}, 400);

watch(
  () => [search.search_data, search.department_id, search.team_id, search.status, search.sort_by, search.paginate],
  () => searchLater(),
);

// Project colours, stable per project.
const PROJECT_COLORS = ["#5B4BE0", "#C2703A", "#2E7D8B", "#8B4A9C", "#2F7D52", "#3E6FB0", "#B0453E", "#6B6F2E"];
const projectColor = (project) => {
  if (project.kind === "none") return "#B9B8B2";
  if (project.kind === "restricted") return "#8A8B93";

  return PROJECT_COLORS[project.id % PROJECT_COLORS.length];
};
const projectName = (project) => {
  if (project.kind === "none") return "No project";
  if (project.kind === "restricted") return "Other projects";

  return project.name;
};

// Bars are drawn against the larger of capacity and assigned work, with a
// marker where capacity ends when the person is over it.
const barScale = (row) => Math.max(row.capacity_minutes, row.assigned_minutes, 1);
const segmentStyle = (row, project) => ({
  inlineSize: `${(project.minutes * 100) / barScale(row)}%`,
  background: projectColor(project),
});
const capacityMarkerStyle = (row) => ({ insetInlineStart: `${(row.capacity_minutes * 100) / barScale(row)}%` });

const loadPillClass = (row) => `load-pill load-pill--${row.status}`;
const loadLabel = (row) => {
  if (row.status === "off") return "Off";
  if (row.load_percent === null) return "Over";

  return `${row.load_percent}%`;
};
const availableLabel = (row) =>
  row.available_minutes >= 0 ? `${formatHours(row.available_minutes)} free` : `${formatHours(-row.available_minutes)} over`;

const scheduleLabel = (schedule) =>
  `${formatHours(schedule.daily_minutes)} × ${schedule.working_days.length} day${schedule.working_days.length === 1 ? "" : "s"}`;

const dayTone = (day) => {
  if (!day.working) return day.assigned_minutes ? "over" : "off";
  if (day.assigned_minutes > day.capacity_minutes) return "over";
  if (day.capacity_minutes && day.assigned_minutes * 100 >= day.capacity_minutes * (workload.value?.window?.busy_percent ?? 85)) return "busy";

  return day.assigned_minutes ? "available" : "empty";
};
const dayFill = (day) => ({
  blockSize: `${Math.min(100, day.capacity_minutes ? (day.assigned_minutes * 100) / day.capacity_minutes : day.assigned_minutes ? 100 : 0)}%`,
});

const expanded = ref([]);
const toggle = (row) => {
  const id = row.employee.id;
  expanded.value = expanded.value.includes(id) ? expanded.value.filter((value) => value !== id) : [...expanded.value, id];
};

const notesFor = (row) =>
  [
    row.overdue_count ? { text: `${row.overdue_count} overdue`, tone: "error" } : null,
    row.unestimated_count ? { text: `${row.unestimated_count} without estimate`, tone: "warning" } : null,
    row.undated.count ? { text: `${row.undated.count} undated · ${formatHours(row.undated.minutes)}`, tone: null } : null,
  ].filter(Boolean);

onMounted(() => {
  commonStore.fetchActiveDepartments();
  commonStore.fetchActiveTeams();
  getWorkload();
});
</script>

<template>
  <div>
    <PageHeader title="Team workload" :subtitle="summary">
      <div class="d-flex align-center gap-1">
        <IconBtn size="small" aria-label="Previous period" @click="workloadStore.shiftWindow(-1)">
          <VIcon icon="tabler-chevron-left" size="18" />
        </IconBtn>
        <VBtn variant="outlined" color="secondary" density="compact" :disabled="isCurrentWindow" @click="workloadStore.resetWindow()">
          This week
        </VBtn>
        <IconBtn size="small" aria-label="Next period" @click="workloadStore.shiftWindow(1)">
          <VIcon icon="tabler-chevron-right" size="18" />
        </IconBtn>
      </div>
      <div v-if="!smAndDown" class="segmented" role="group" aria-label="Period length">
        <button
          v-for="option in windowLengths"
          :key="option.days"
          type="button"
          :class="{ 'is-active': windowLength === option.days }"
          @click="workloadStore.setWindowLength(option.days)"
        >
          {{ option.title }}
        </button>
      </div>
    </PageHeader>

    <div class="stat-grid mb-3">
      <VCard v-for="stat in stats" :key="stat.label" class="stat-card">
        <VCardText class="pa-4">
          <div class="stat-card__label">{{ stat.label }}</div>
          <div class="stat-card__value" :class="stat.tone && `text-${stat.tone}`">{{ stat.value }}</div>
          <div class="stat-card__foot">{{ stat.foot }}</div>
        </VCardText>
      </VCard>
    </div>

    <VCard class="mb-3">
      <VCardText class="filter-bar">
        <div class="d-flex align-center gap-2 flex-wrap">
          <AppTextField
            v-model="search.search_data"
            class="filter-search"
            density="compact"
            clearable
            prepend-inner-icon="tabler-search"
            :placeholder="smAndDown ? 'Search' : 'Search people, codes…'"
          />
          <FacetMenu v-model="search.status" label="Load" all-label="Everyone" :items="statusItems" />
          <template v-if="!smAndDown">
            <FacetMenu v-model="search.department_id" label="Department" all-label="All depts" :items="departmentItems" />
            <FacetMenu v-model="search.team_id" label="Team" all-label="All teams" :items="teamItems" />
          </template>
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
                :key="option.value"
                :active="search.sort_by === option.value"
                @click="search.sort_by = option.value"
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

    <WorkloadSuggestions
      :from="workload?.window?.from"
      :to="workload?.window?.to"
      :department-id="search.department_id"
      :team-id="search.team_id"
    />

    <VCard v-if="workloadStore.isLoading && !workload?.data">
      <VSkeletonLoader type="table-row@5" />
    </VCard>

    <VCard v-else-if="!rows.length" class="text-center pa-10">
      <VAvatar color="primary" variant="tonal" size="56" class="mb-3 mx-auto">
        <VIcon :icon="hasFilters ? 'tabler-filter-search' : 'tabler-users'" size="28" />
      </VAvatar>
      <h6 class="text-h6 mb-1">{{ hasFilters ? "Nobody matches these filters" : "No people to show" }}</h6>
      <p class="text-medium-emphasis mb-4">
        {{ hasFilters ? "Try removing a filter or searching for someone else." : "People you supervise, or everyone in your scope with all-task access, appear here." }}
      </p>
      <VBtn v-if="hasFilters" variant="outlined" color="secondary" @click="clearFilters">Reset filters</VBtn>
    </VCard>

    <VCard v-else :class="{ 'is-refreshing': workloadStore.isLoading }">
      <div class="workload-head">
        <span class="col-person">Person</span>
        <span class="col-alloc">Allocation by project</span>
        <span class="col-schedule">Schedule</span>
        <span class="col-hours text-end">Assigned / cap</span>
        <span class="col-free text-end">Free</span>
        <span class="col-load text-end">Load</span>
        <span class="col-actions" />
      </div>

      <div v-for="row in rows" :key="row.employee.id" class="workload-item">
        <div class="workload-row" role="button" tabindex="0" :aria-expanded="expanded.includes(row.employee.id)" @click="toggle(row)" @keydown.enter="toggle(row)">
          <div class="col-person d-flex align-center gap-3 min-w-0">
            <VAvatar :color="avatarColor(row.employee.id)" variant="tonal" size="30">
              <VImg v-if="row.employee.image" :src="row.employee.image" />
              <span v-else class="avatar-initials">{{ initials(row.employee.name) }}</span>
            </VAvatar>
            <div class="min-w-0">
              <div class="font-weight-semibold text-high-emphasis text-truncate">{{ row.employee.name }}</div>
              <div class="text-caption text-medium-emphasis text-truncate">
                {{ [row.employee.designation?.name, row.employee.team?.name ?? row.employee.department?.name].filter(Boolean).join(" · ") || row.employee.code }}
              </div>
            </div>
          </div>

          <div class="col-alloc min-w-0">
            <div class="alloc-bar">
              <div
                v-for="project in row.projects"
                :key="project.kind + (project.id ?? '')"
                class="alloc-bar__segment"
                :style="segmentStyle(row, project)"
              >
                <VTooltip activator="parent" location="top">{{ projectName(project) }} · {{ formatHours(project.minutes) }}</VTooltip>
              </div>
              <span v-if="row.assigned_minutes > row.capacity_minutes && row.capacity_minutes" class="alloc-bar__marker" :style="capacityMarkerStyle(row)" />
            </div>
            <div class="d-flex flex-wrap gap-1 mt-1">
              <span v-for="note in notesFor(row)" :key="note.text" class="note-chip" :class="note.tone && `note-chip--${note.tone}`">{{ note.text }}</span>
              <span v-if="!row.task_count && !row.undated.count" class="text-caption text-disabled">No open work in this period</span>
            </div>
          </div>

          <div class="col-schedule">
            <div class="text-body-2">{{ scheduleLabel(row.schedule) }}</div>
            <div class="text-caption text-medium-emphasis">
              {{ row.schedule.is_default ? "Default schedule" : `Since ${shortDate(row.schedule.effective_from, true)}` }}
            </div>
          </div>

          <div class="col-hours text-end font-mono text-body-2">
            {{ formatHours(row.assigned_minutes) }} / {{ formatHours(row.capacity_minutes) }}
          </div>
          <div class="col-free text-end text-body-2" :class="row.available_minutes < 0 ? 'text-error' : 'text-medium-emphasis'">
            {{ availableLabel(row) }}
          </div>
          <div class="col-load text-end">
            <span :class="loadPillClass(row)">{{ loadLabel(row) }}</span>
          </div>
          <div class="col-actions text-end" @click.stop>
            <IconBtn size="small" :aria-label="`Capacity of ${row.employee.name}`" @click="workloadStore.openCapacity(row.employee)">
              <VIcon icon="tabler-calendar-time" size="18" />
              <VTooltip activator="parent" location="top">{{ workloadPermission?.edit ? "Set capacity" : "Capacity history" }}</VTooltip>
            </IconBtn>
          </div>
        </div>

        <VExpandTransition>
          <div v-if="expanded.includes(row.employee.id)" class="workload-detail">
            <div class="day-strip">
              <div v-for="day in row.days" :key="day.date" class="day-cell" :class="[`day-cell--${dayTone(day)}`, { 'is-today': day.date === todayString }]">
                <span class="day-cell__name">{{ weekday(day.date) }} {{ new Date(`${day.date}T00:00:00`).getDate() }}</span>
                <span class="day-cell__meter"><span class="day-cell__fill" :style="dayFill(day)" /></span>
                <span class="day-cell__hours">{{ day.working || day.assigned_minutes ? `${formatHours(day.assigned_minutes)} / ${formatHours(day.capacity_minutes)}` : "Off" }}</span>
              </div>
            </div>
            <div class="d-flex flex-wrap gap-4 mt-3 text-body-2">
              <div v-for="project in row.projects" :key="project.kind + (project.id ?? '')" class="d-flex align-center gap-2">
                <span class="legend-dot" :style="{ background: projectColor(project) }" />
                <span>{{ projectName(project) }}</span>
                <span class="font-mono text-medium-emphasis">{{ formatHours(project.minutes) }}</span>
              </div>
              <span v-if="!row.projects.length" class="text-medium-emphasis">No estimated work in this period.</span>
              <VSpacer />
              <span class="text-caption text-medium-emphasis">
                {{ row.task_count }} task{{ row.task_count === 1 ? "" : "s" }} in this period · works {{ describeWorkingDays(row.schedule.working_days) }}
              </span>
            </div>
          </div>
        </VExpandTransition>
      </div>
    </VCard>

    <TablePagination
      v-if="workload?.meta && rows.length && workload.meta.last_page > 1"
      class="mt-2"
      :last-page="workload.meta.last_page"
      :page="workload.meta.current_page"
      :items-per-page="workload.meta.per_page"
      :total-items="workload.meta.total"
      @update:page="getWorkload"
    />

    <p class="text-caption text-medium-emphasis mt-3">
      Each open task's estimate is spread evenly over the assignee's working days between its start and due date. Overdue work counts on today;
      tasks without dates are listed as undated and are not placed in the period.
    </p>

    <CapacityDialog />
  </div>
</template>

<style scoped>
.stat-grid {
  display: grid;
  gap: 12px;
  grid-template-columns: repeat(auto-fit, minmax(min(100%, 12.5rem), 1fr));
}

.stat-card__label {
  color: rgba(var(--v-theme-on-surface), 0.55);
  font-size: 11.5px;
  font-weight: 600;
  letter-spacing: 0.05em;
  text-transform: uppercase;
}

.stat-card__value {
  font-size: 25px;
  font-weight: 700;
  letter-spacing: -0.02em;
  line-height: 1.2;
  margin-block: 6px 4px;
}

.stat-card__foot {
  color: rgba(var(--v-theme-on-surface), 0.6);
  font-size: 11.5px;
}

.workload-head,
.workload-row {
  display: grid;
  align-items: center;
  column-gap: 12px;
  grid-template-columns: minmax(12rem, 15rem) minmax(10rem, 1fr) 8.5rem 7.5rem 5.5rem 4rem 2.25rem;
  padding-inline: 16px;
}

.workload-head {
  background: rgba(var(--v-theme-on-surface), 0.025);
  border-block-end: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  color: rgba(var(--v-theme-on-surface), 0.55);
  font-size: 10.5px;
  font-weight: 600;
  letter-spacing: 0.07em;
  padding-block: 9px;
  text-transform: uppercase;
}

.workload-item + .workload-item {
  border-block-start: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
}

.workload-row {
  cursor: pointer;
  padding-block: 11px;
}

.workload-row:hover {
  background: rgba(var(--v-theme-on-surface), 0.02);
}

.avatar-initials {
  font-size: 11px;
  font-weight: 600;
}

.alloc-bar {
  position: relative;
  display: flex;
  overflow: visible;
  border-radius: 5px;
  background: rgba(var(--v-theme-on-surface), 0.06);
  block-size: 14px;
}

.alloc-bar__segment {
  block-size: 100%;
  border-inline-end: 1px solid rgb(var(--v-theme-surface));
}

.alloc-bar__segment:first-child {
  border-end-start-radius: 5px;
  border-start-start-radius: 5px;
}

.alloc-bar__marker {
  position: absolute;
  border-radius: 1px;
  background: rgb(var(--v-theme-error));
  block-size: 20px;
  inline-size: 2px;
  inset-block-start: -3px;
}

.note-chip {
  border-radius: 20px;
  background: rgba(var(--v-theme-on-surface), 0.05);
  color: rgba(var(--v-theme-on-surface), 0.7);
  font-size: 11px;
  font-weight: 500;
  padding-block: 1px;
  padding-inline: 7px;
}

.note-chip--error {
  background: rgba(var(--v-theme-error), 0.1);
  color: rgb(var(--v-theme-error));
}

.note-chip--warning {
  background: #fbf2e4;
  color: #8a5a12;
}

.load-pill {
  display: inline-block;
  border-radius: 20px;
  font-family: var(--font-mono);
  font-size: 11.5px;
  font-weight: 600;
  padding-block: 2px;
  padding-inline: 8px;
}

.load-pill--available {
  background: #e9f4ed;
  color: #1f6340;
}

.load-pill--busy {
  background: #fbf2e4;
  color: #8a5a12;
}

.load-pill--over {
  background: #fbeae8;
  color: #a6362f;
}

.load-pill--off {
  background: rgba(var(--v-theme-on-surface), 0.06);
  color: rgba(var(--v-theme-on-surface), 0.6);
}

.workload-detail {
  background: rgba(var(--v-theme-on-surface), 0.02);
  border-block-start: 1px dashed rgba(var(--v-border-color), var(--v-border-opacity));
  padding-block: 14px;
  padding-inline: 16px;
}

.day-strip {
  display: grid;
  gap: 6px;
  grid-template-columns: repeat(auto-fill, minmax(5.25rem, 1fr));
}

.day-cell {
  display: flex;
  flex-direction: column;
  align-items: center;
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  border-radius: 8px;
  background: rgb(var(--v-theme-surface));
  gap: 5px;
  padding-block: 7px;
  padding-inline: 4px;
}

.day-cell.is-today {
  border-color: rgb(var(--v-theme-primary));
}

.day-cell__name {
  font-size: 11px;
  font-weight: 600;
}

.day-cell__meter {
  position: relative;
  overflow: hidden;
  border-radius: 3px;
  background: rgba(var(--v-theme-on-surface), 0.06);
  block-size: 28px;
  inline-size: 10px;
}

.day-cell__fill {
  position: absolute;
  background: #2f7d52;
  inline-size: 100%;
  inset-block-end: 0;
}

.day-cell--busy .day-cell__fill {
  background: #c2703a;
}

.day-cell--over .day-cell__fill {
  background: rgb(var(--v-theme-error));
}

.day-cell--off {
  opacity: 0.55;
}

.day-cell__hours {
  color: rgba(var(--v-theme-on-surface), 0.65);
  font-family: var(--font-mono);
  font-size: 10px;
}

.legend-dot {
  border-radius: 3px;
  block-size: 9px;
  inline-size: 9px;
}

.filter-search {
  flex: 1 1 14rem;
  max-inline-size: 22rem;
  min-inline-size: 0;
}

.is-refreshing {
  opacity: 0.6;
  transition: opacity 0.2s ease;
}

@media (max-width: 1279px) {
  .workload-head,
  .workload-row {
    grid-template-columns: minmax(11rem, 14rem) minmax(8rem, 1fr) 7rem 5rem 4rem 2.25rem;
  }

  .col-schedule {
    display: none;
  }
}

@media (max-width: 959px) {
  .workload-head {
    display: none;
  }

  .workload-row {
    grid-template-areas:
      "person person load actions"
      "alloc alloc alloc alloc"
      "hours hours free free";
    grid-template-columns: 1fr auto auto auto;
    row-gap: 8px;
  }

  .col-person { grid-area: person; }
  .col-alloc { grid-area: alloc; }
  .col-hours { grid-area: hours; text-align: start !important; }
  .col-free { grid-area: free; }
  .col-load { grid-area: load; }
  .col-actions { grid-area: actions; }
}
</style>

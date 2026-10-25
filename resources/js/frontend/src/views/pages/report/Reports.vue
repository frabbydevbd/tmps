<script setup>
import ReportEstimates from "@/views/pages/report/ReportEstimates.vue";
import ReportMeetings from "@/views/pages/report/ReportMeetings.vue";
import ReportMilestones from "@/views/pages/report/ReportMilestones.vue";
import ReportRecurring from "@/views/pages/report/ReportRecurring.vue";
import ReportSchedules from "@/views/pages/report/ReportSchedules.vue";
import ReportTasks from "@/views/pages/report/ReportTasks.vue";
import ReportTime from "@/views/pages/report/ReportTime.vue";
import { PERIODS, periodRange, rangeLabel } from "@/views/pages/report/reportPeriods.js";
import { toDateString } from "@/store/features/workload/Workload.js";

/**
 * Operational reports over a period. Every number comes from the server,
 * already limited to what the viewer may see; the export and scheduled
 * emails carry the same rows.
 */
const route = useRoute();
const router = useRouter();
const REPORTS = [
  { value: "time", title: "Time", icon: "tabler-clock" },
  { value: "tasks", title: "Tasks", icon: "tabler-list-check" },
  { value: "estimates", title: "Estimate vs actual", icon: "tabler-scale" },
  { value: "recurring", title: "Recurring", icon: "tabler-repeat" },
  { value: "meetings", title: "Meetings", icon: "tabler-users-group" },
  { value: "milestones", title: "Milestones", icon: "tabler-flag" },
];
const TITLES = Object.fromEntries(REPORTS.map((item) => [item.value, item.title]));
// These count what is still to come, so current periods run to their end.
const LOOKS_AHEAD = ["recurring", "meetings", "milestones"];
const GROUPS = [
  { value: "employee", title: "Person" },
  { value: "project", title: "Project" },
  { value: "task", title: "Task" },
  { value: "day", title: "Day" },
];
const BILLABLE = [
  { value: "1", title: "Billable only" },
  { value: "0", title: "Non-billable only" },
];

const report = computed({
  get: () => (REPORTS.some((item) => item.value === route.query.report) ? route.query.report : "time"),
  set: (value) => router.replace({ query: { ...route.query, report: value === "time" ? undefined : value } }),
});
const today = toDateString(new Date());
const filters = reactive({ period: "this_month", from: null, to: null, project_id: null, group_by: "employee", is_billable: null, department_id: null, series_id: null });
const range = computed(() =>
  filters.period === "custom" && filters.from && filters.to
    ? { from: filters.from, to: filters.to }
    : periodRange(filters.period, today, { toPeriodEnd: LOOKS_AHEAD.includes(report.value) }),
);

const projects = ref([]);
const departments = ref([]);
onMounted(async () => {
  const [projectList, departmentList] = await Promise.allSettled([$api("/project/active/projects"), $api("/organization/active/departments")]);
  projects.value = projectList.value?.data ?? [];
  departments.value = departmentList.value?.data ?? [];
});
// A series history belongs to the meeting report only.
watch(report, () => {
  filters.series_id = null;
});

const query = computed(() => ({
  ...range.value,
  project_id: filters.project_id ?? undefined,
  ...(report.value === "time" ? { group_by: filters.group_by, is_billable: filters.is_billable ?? undefined } : {}),
  ...(report.value === "meetings" ? { department_id: filters.department_id ?? undefined, series_id: filters.series_id ?? undefined } : {}),
}));

const data = ref(null);
const isLoading = ref(false);
const isOpenDefinitions = ref(false);
let requestId = 0;
const load = async () => {
  const id = ++requestId;
  isLoading.value = true;
  try {
    const response = await $api(`/reports/${report.value}`, { query: query.value });
    if (id === requestId) data.value = { report: report.value, ...response.data };
  } finally {
    if (id === requestId) isLoading.value = false;
  }
};
watch([report, query], load, { immediate: true, deep: true });

const isExporting = ref(false);
const exportCsv = async () => {
  isExporting.value = true;
  try {
    const blob = await $api(`/reports/${report.value}/export`, { query: query.value, responseType: "blob" });
    const link = document.createElement("a");
    link.href = URL.createObjectURL(blob);
    link.download = `report-${report.value}-${range.value.from}-to-${range.value.to}.csv`;
    link.click();
    URL.revokeObjectURL(link.href);
  } catch {
    errorAlert("The export could not be downloaded.");
  } finally {
    isExporting.value = false;
  }
};

// Filters a schedule keeps; its dates come from the schedule's own period.
const scheduleFilters = computed(() => ({
  project_id: filters.project_id ?? null,
  ...(report.value === "time" ? { group_by: filters.group_by, is_billable: filters.is_billable ?? null } : {}),
}));
const isSchedulesOpen = ref(false);
const scheduleCount = ref(0);

const startCustom = (value) => {
  if (value === "custom" && !filters.from) Object.assign(filters, periodRange(filters.period === "custom" ? "this_month" : filters.period, today));
  filters.period = value ?? "this_month";
};
</script>

<template>
  <div>
    <PageHeader title="Reports" :subtitle="`${rangeLabel(range)} · only work you are allowed to see`">
      <VBtn variant="text" prepend-icon="tabler-calendar-time" @click="isSchedulesOpen = true">
        Schedules
        <VChip v-if="scheduleCount" size="x-small" class="ms-2">{{ scheduleCount }}</VChip>
      </VBtn>
      <VBtn variant="outlined" prepend-icon="tabler-download" :loading="isExporting" @click="exportCsv">Export CSV</VBtn>
    </PageHeader>

    <div class="report-tabs mb-3">
      <div class="segmented" role="tablist" aria-label="Reports">
        <button
          v-for="item in REPORTS"
          :key="item.value"
          type="button"
          role="tab"
          :aria-selected="report === item.value"
          :class="{ 'is-active': report === item.value }"
          @click="report = item.value"
        >
          <VIcon :icon="item.icon" size="15" class="me-1" />{{ item.title }}
        </button>
      </div>
    </div>

    <VCard class="mb-3">
      <VCardText class="filter-bar">
        <div class="d-flex flex-wrap align-center gap-2">
          <FacetMenu :model-value="filters.period" label="Period" :items="PERIODS" :clearable="false" @update:model-value="startCustom" />
          <template v-if="filters.period === 'custom'">
            <AppDateTimePicker v-model="filters.from" density="compact" placeholder="From" :config="{ dateFormat: 'Y-m-d', maxDate: filters.to ?? today }" class="report-date" />
            <AppDateTimePicker v-model="filters.to" density="compact" placeholder="To" :config="{ dateFormat: 'Y-m-d', minDate: filters.from, maxDate: today }" class="report-date" />
          </template>
          <FacetMenu v-model="filters.project_id" label="Project" all-label="All projects" :items="projects" item-title="name" item-value="id" />
          <template v-if="report === 'time'">
            <FacetMenu v-model="filters.group_by" label="Group by" :items="GROUPS" :clearable="false" />
            <FacetMenu v-model="filters.is_billable" label="Billing" all-label="All time" :items="BILLABLE" />
          </template>
          <FacetMenu v-if="report === 'meetings'" v-model="filters.department_id" label="Owners in" all-label="Any department" :items="departments" item-title="name" item-value="id" />
          <VSpacer />
          <VProgressCircular v-if="isLoading" indeterminate size="18" width="2" color="primary" />
        </div>
      </VCardText>
    </VCard>

    <VSkeletonLoader v-if="!data" type="card, table" />
    <template v-else-if="data.report === report">
      <ReportTime v-if="report === 'time'" :data="data" />
      <ReportTasks v-else-if="report === 'tasks'" :data="data" />
      <ReportEstimates v-else-if="report === 'estimates'" :data="data" />
      <ReportRecurring v-else-if="report === 'recurring'" :data="data" />
      <ReportMeetings v-else-if="report === 'meetings'" :data="data" @series="filters.series_id = $event" />
      <ReportMilestones v-else :data="data" />

      <VCard class="mt-3" variant="outlined">
        <button type="button" class="definitions-toggle" :aria-expanded="isOpenDefinitions" @click="isOpenDefinitions = !isOpenDefinitions">
          <VIcon icon="tabler-info-circle" size="16" />
          How these numbers are calculated
          <VIcon :icon="isOpenDefinitions ? 'tabler-chevron-up' : 'tabler-chevron-down'" size="16" class="ms-auto" />
        </button>
        <VExpandTransition>
          <ul v-if="isOpenDefinitions" class="definitions">
            <li v-for="line in data.definitions" :key="line">{{ line }}</li>
          </ul>
        </VExpandTransition>
      </VCard>
    </template>

    <ReportSchedules
      v-model="isSchedulesOpen"
      :report="report"
      :report-title="TITLES[report]"
      :filters="scheduleFilters"
      :titles="TITLES"
      @count="scheduleCount = $event"
    />
  </div>
</template>

<style scoped>
/* Six reports: the switcher scrolls sideways on phones instead of wrapping. */
.report-tabs {
  overflow-x: auto;
}

.report-tabs .segmented {
  inline-size: max-content;
}

.report-date {
  max-inline-size: 140px;
}

.definitions-toggle {
  display: flex;
  align-items: center;
  color: var(--wm-muted);
  font-size: 13px;
  gap: 8px;
  inline-size: 100%;
  padding-block: 12px;
  padding-inline: 16px;
  text-align: start;
}

.definitions {
  color: var(--wm-muted);
  font-size: 12.5px;
  line-height: 1.6;
  padding-block: 0 14px;
  padding-inline: 36px 16px;
}
</style>

<script setup>
import { formatDate } from "@/views/pages/task/task/taskDisplay.js";
import ReportStats from "@/views/pages/report/ReportStats.vue";

const props = defineProps({
  data: { type: Object, required: true },
});

const STATES = {
  overdue: { color: "error", icon: "tabler-alert-triangle" },
  late: { color: "warning", icon: "tabler-clock-exclamation" },
  upcoming: { color: "info", icon: "tabler-flag" },
  on_time: { color: "success", icon: "tabler-circle-check" },
};

const totals = computed(() => props.data.totals);
const lateScale = computed(() => Math.max(1, ...props.data.rows.map((row) => row.days_late)));
const stats = computed(() => [
  { title: "Milestones", value: totals.value.milestones, hint: `${totals.value.completed} completed · ${totals.value.upcoming} on track` },
  { title: "On time", value: totals.value.on_time_percent === null ? "—" : `${totals.value.on_time_percent}%`, hint: `${totals.value.late} completed late` },
  { title: "Overdue", value: totals.value.overdue, hint: "open past the target", tone: totals.value.overdue ? "error" : null },
  { title: "Days late", value: totals.value.average_days_late ?? "—", hint: totals.value.max_days_late ? `average · worst ${totals.value.max_days_late}` : "average" },
  { title: "Moved targets", value: totals.value.slipped, hint: totals.value.average_slip_days ? `${totals.value.average_slip_days} days on average` : "no slip" },
]);
const days = (value) => `${value} day${value === 1 ? "" : "s"}`;
</script>

<template>
  <div>
    <ReportStats :stats="stats" />
    <VCard>
      <VCardItem>
        <VCardTitle class="text-body-1 font-weight-semibold">Milestones</VCardTitle>
        <VCardSubtitle>Overdue and late first</VCardSubtitle>
      </VCardItem>
      <VDivider />
      <VTable v-if="props.data.rows.length" class="report-table">
        <thead>
          <tr>
            <th>Milestone</th>
            <th>Target</th>
            <th>Status</th>
            <th class="report-table__bar-col">Days late</th>
            <th class="text-end text-no-wrap">Open tasks</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="row in props.data.rows" :key="row.key">
            <td class="report-table__label py-2">
              <RouterLink :to="{ name: 'project-project-id', params: { id: row.project_id }, query: { tab: 'milestones' } }" class="d-block text-truncate text-high-emphasis">{{ row.label }}</RouterLink>
              <div class="text-caption text-medium-emphasis text-truncate">{{ row.project }}</div>
            </td>
            <td class="text-no-wrap">
              {{ formatDate(row.due_date) }}
              <VChip v-if="row.slip_days" size="x-small" color="warning" variant="tonal" class="ms-1">+{{ row.slip_days }}d</VChip>
              <VTooltip v-if="row.slip_days" activator="parent">
                First target {{ formatDate(row.original_due_date) }} · moved {{ row.reschedule_count }} time{{ row.reschedule_count === 1 ? "" : "s" }}
              </VTooltip>
            </td>
            <td>
              <VChip size="small" variant="tonal" :color="STATES[row.state].color" :prepend-icon="STATES[row.state].icon">{{ row.state_label }}</VChip>
              <div v-if="row.completed_on" class="text-caption text-medium-emphasis">{{ formatDate(row.completed_on) }}</div>
            </td>
            <td class="report-table__bar-col">
              <div v-if="row.days_late" class="d-flex align-center gap-2">
                <div class="report-bar flex-grow-1">
                  <span class="report-bar__part" :class="`bg-${STATES[row.state].color}`" :style="{ inlineSize: `${(row.days_late / lateScale) * 100}%` }" />
                </div>
                <span class="text-caption font-mono">{{ days(row.days_late) }}</span>
              </div>
              <span v-else class="text-disabled">—</span>
            </td>
            <td class="text-end">{{ row.open_tasks }} / {{ row.tasks }}</td>
          </tr>
        </tbody>
      </VTable>
      <div v-else class="text-center pa-10 text-medium-emphasis">
        <VIcon icon="tabler-flag-off" size="32" class="mb-2 text-disabled" />
        <div>No milestones due, completed or overdue in this period.</div>
      </div>
    </VCard>
  </div>
</template>

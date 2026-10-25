<script setup>
import { formatDate } from "@/views/pages/task/task/taskDisplay.js";
import ReportStats from "@/views/pages/report/ReportStats.vue";

const props = defineProps({
  data: { type: Object, required: true },
});

// One color per outcome, kept for every series and in the legend.
const OUTCOMES = [
  { key: "on_time", title: "On time", color: "success" },
  { key: "late", title: "Late", color: "warning" },
  { key: "missed", title: "Missed", color: "error" },
  { key: "skipped", title: "Skipped", color: "secondary" },
  { key: "upcoming", title: "Upcoming", color: "info" },
];

const totals = computed(() => props.data.totals);
const percent = (value) => (value === null || value === undefined ? "—" : `${value}%`);
const stats = computed(() => [
  { title: "Series", value: totals.value.series, hint: `${totals.value.total} occurrences` },
  { title: "Completion", value: percent(totals.value.completion_percent), hint: `${totals.value.on_time + totals.value.late} done` },
  { title: "On time", value: percent(totals.value.on_time_percent), hint: `${totals.value.late} done late` },
  { title: "Missed", value: totals.value.missed, hint: "open after the due date", tone: totals.value.missed ? "error" : null },
  { title: "Skipped", value: totals.value.skipped, hint: "cancelled" },
]);
</script>

<template>
  <div>
    <ReportStats :stats="stats" />
    <VCard>
      <VCardItem>
        <VCardTitle class="text-body-1 font-weight-semibold">By series</VCardTitle>
        <VCardSubtitle>Most missed first</VCardSubtitle>
        <template #append>
          <div class="report-legend">
            <span v-for="outcome in OUTCOMES" :key="outcome.key"><i class="report-legend__swatch" :class="`bg-${outcome.color}`" /> {{ outcome.title }}</span>
          </div>
        </template>
      </VCardItem>
      <VDivider />
      <VTable v-if="props.data.rows.length" class="report-table">
        <thead>
          <tr>
            <th>Series</th>
            <th class="report-table__bar-col">Occurrences</th>
            <th class="text-end">Completion</th>
            <th class="text-end">On time</th>
            <th class="text-end">Missed</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="row in props.data.rows" :key="row.key">
            <td class="report-table__label py-2">
              <div class="text-truncate">
                <span class="code-key me-1">{{ row.code }}</span>{{ row.label }}
              </div>
              <div class="text-caption text-medium-emphasis">
                <VIcon icon="tabler-repeat" size="12" /> {{ row.schedule }}
                <template v-if="row.assignee"> · {{ row.assignee }}</template>
                <VChip v-if="!row.is_active" size="x-small" variant="outlined" class="ms-1">Stopped</VChip>
              </div>
            </td>
            <td class="report-table__bar-col">
              <div class="d-flex align-center gap-2">
                <div class="report-bar flex-grow-1" role="img" :aria-label="OUTCOMES.map((outcome) => `${row[outcome.key]} ${outcome.title.toLowerCase()}`).join(', ')">
                  <template v-for="outcome in OUTCOMES" :key="outcome.key">
                    <span v-if="row[outcome.key]" class="report-bar__part" :class="`bg-${outcome.color}`" :style="{ flexGrow: row[outcome.key] }" />
                  </template>
                  <VTooltip activator="parent" location="top">
                    <span v-for="outcome in OUTCOMES" :key="outcome.key" class="d-block">{{ outcome.title }}: {{ row[outcome.key] }}</span>
                  </VTooltip>
                </div>
                <span class="text-caption text-medium-emphasis font-mono">{{ row.total }}</span>
              </div>
            </td>
            <td class="text-end font-weight-medium">{{ percent(row.completion_percent) }}</td>
            <td class="text-end">{{ percent(row.on_time_percent) }}</td>
            <td class="text-end">
              <VChip v-if="row.missed" size="small" color="error" variant="tonal" prepend-icon="tabler-alert-triangle">{{ row.missed }}</VChip>
              <span v-else class="text-disabled">0</span>
              <div v-if="row.last_missed" class="text-caption text-medium-emphasis">last {{ formatDate(row.last_missed) }}</div>
            </td>
          </tr>
        </tbody>
      </VTable>
      <div v-else class="text-center pa-10 text-medium-emphasis">
        <VIcon icon="tabler-repeat-off" size="32" class="mb-2 text-disabled" />
        <div>No repeating tasks fall in this period.</div>
      </div>
    </VCard>
  </div>
</template>

<script setup>
import { formatHours } from "@/store/features/workload/Workload.js";
import ReportStats from "@/views/pages/report/ReportStats.vue";

const props = defineProps({
  data: { type: Object, required: true },
});

const totals = computed(() => props.data.totals);
const groupBy = computed(() => props.data.filters.group_by);
const GROUP_TITLES = { employee: "Person", project: "Project", task: "Task", day: "Day" };
const scale = computed(() => Math.max(1, ...props.data.rows.map((row) => row.minutes)));
const percent = (part) => `${(part / scale.value) * 100}%`;

const stats = computed(() => [
  { title: "Logged", value: formatHours(totals.value.minutes), hint: `${totals.value.entries} entries` },
  { title: "Billable", value: formatHours(totals.value.billable_minutes), hint: totals.value.billable_percent === null ? "no time logged" : `${totals.value.billable_percent}% of logged` },
  { title: "Non-billable", value: formatHours(totals.value.non_billable_minutes), hint: "internal work" },
  { title: "People", value: totals.value.people, hint: "with time in the period" },
]);

const dayLabel = (value) => new Date(`${value}T00:00:00`).toLocaleDateString(undefined, { weekday: "short", day: "numeric", month: "short" });
const label = (row) => (groupBy.value === "day" ? dayLabel(row.key) : row.label);
</script>

<template>
  <div>
    <ReportStats :stats="stats" />
    <VCard>
      <VCardItem>
        <VCardTitle class="text-body-1 font-weight-semibold">Time by {{ GROUP_TITLES[groupBy].toLowerCase() }}</VCardTitle>
        <template #append>
          <div class="report-legend">
            <span><i class="report-legend__swatch is-billable" /> Billable</span>
            <span><i class="report-legend__swatch is-internal" /> Non-billable</span>
          </div>
        </template>
      </VCardItem>
      <VDivider />
      <VTable v-if="props.data.rows.length" class="report-table">
        <thead>
          <tr>
            <th>{{ GROUP_TITLES[groupBy] }}</th>
            <th class="report-table__bar-col" />
            <th class="text-end">Hours</th>
            <th class="text-end">Billable</th>
            <th class="text-end d-none d-md-table-cell">Entries</th>
            <th v-if="groupBy !== 'employee'" class="text-end d-none d-md-table-cell">People</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="row in props.data.rows" :key="row.key">
            <td class="report-table__label">{{ label(row) }}</td>
            <td class="report-table__bar-col">
              <div class="report-bar" role="img" :aria-label="`${formatHours(row.billable_minutes)} billable, ${formatHours(row.minutes - row.billable_minutes)} non-billable`">
                <span v-if="row.billable_minutes" class="report-bar__part is-billable" :style="{ inlineSize: percent(row.billable_minutes) }" />
                <span v-if="row.minutes - row.billable_minutes" class="report-bar__part is-internal" :style="{ inlineSize: percent(row.minutes - row.billable_minutes) }" />
                <VTooltip activator="parent" location="top">
                  {{ label(row) }}: {{ formatHours(row.minutes) }} · {{ formatHours(row.billable_minutes) }} billable
                </VTooltip>
              </div>
            </td>
            <td class="text-end font-mono font-weight-medium">{{ formatHours(row.minutes) }}</td>
            <td class="text-end font-mono text-medium-emphasis">{{ formatHours(row.billable_minutes) }}</td>
            <td class="text-end text-medium-emphasis d-none d-md-table-cell">{{ row.entries }}</td>
            <td v-if="groupBy !== 'employee'" class="text-end text-medium-emphasis d-none d-md-table-cell">{{ row.people }}</td>
          </tr>
        </tbody>
      </VTable>
      <div v-else class="text-center pa-10 text-medium-emphasis">
        <VIcon icon="tabler-clock" size="32" class="mb-2 text-disabled" />
        <div>No time logged in this period.</div>
      </div>
    </VCard>
  </div>
</template>

<style>
.report-legend {
  display: flex;
  color: var(--wm-muted);
  font-size: 12px;
  gap: 14px;
}

.report-legend span {
  display: inline-flex;
  align-items: center;
  gap: 6px;
}

.report-legend__swatch {
  display: inline-block;
  border-radius: 2px;
  block-size: 10px;
  inline-size: 10px;
}

.report-table__label {
  overflow: hidden;
  max-inline-size: 280px;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.report-table__bar-col {
  inline-size: 34%;
}

.report-bar {
  display: flex;
  block-size: 10px;
  gap: 2px;
}

.report-bar__part {
  border-radius: 2px;
  min-inline-size: 3px;
}

.report-bar__part.is-billable,
.report-legend__swatch.is-billable {
  background: rgb(var(--v-theme-primary));
}

.report-bar__part.is-internal,
.report-legend__swatch.is-internal {
  background: rgba(var(--v-theme-primary), 0.35);
}
</style>

<script setup>
import ReportStats from "@/views/pages/report/ReportStats.vue";

const props = defineProps({
  data: { type: Object, required: true },
});

const totals = computed(() => props.data.totals);
const statuses = computed(() => props.data.by_status.filter((status) => status.count));
const statusTotal = computed(() => Math.max(1, statuses.value.reduce((sum, status) => sum + status.count, 0)));
const projectScale = computed(() => Math.max(1, ...props.data.rows.map((row) => row.total)));

const stats = computed(() => [
  { title: "Open", value: totals.value.open, hint: `of ${totals.value.tasks} tasks, today` },
  { title: "Overdue", value: totals.value.overdue, hint: "open and past due", tone: totals.value.overdue ? "error" : null },
  { title: "Blocked", value: totals.value.blocked, hint: "waiting on another task", tone: totals.value.blocked ? "warning" : null },
  { title: "Created", value: totals.value.created, hint: "in the period" },
  { title: "Completed", value: totals.value.completed, hint: "in the period" },
  { title: "On time", value: totals.value.on_time_percent === null ? "—" : `${totals.value.on_time_percent}%`, hint: "of completed with a due date" },
]);
</script>

<template>
  <div>
    <ReportStats :stats="stats" />

    <VCard class="mb-3">
      <VCardItem>
        <VCardTitle class="text-body-1 font-weight-semibold">Tasks by status</VCardTitle>
        <VCardSubtitle>As of today</VCardSubtitle>
      </VCardItem>
      <VCardText>
        <div v-if="statuses.length" class="status-bar" role="img" :aria-label="statuses.map((status) => `${status.status}: ${status.count}`).join(', ')">
          <span
            v-for="status in statuses"
            :key="status.status"
            class="status-bar__part"
            :style="{ flexGrow: status.count, background: status.color ?? 'rgb(var(--v-theme-secondary))' }"
          >
            <VTooltip activator="parent" location="top">{{ status.status }}: {{ status.count }} ({{ Math.round((status.count / statusTotal) * 100) }}%)</VTooltip>
          </span>
        </div>
        <div class="status-legend mt-3">
          <span v-for="status in statuses" :key="status.status">
            <i :style="{ background: status.color ?? 'rgb(var(--v-theme-secondary))' }" />
            {{ status.status }} <strong>{{ status.count }}</strong>
          </span>
          <span v-if="!statuses.length" class="text-medium-emphasis">No tasks.</span>
        </div>
      </VCardText>
    </VCard>

    <VCard>
      <VCardItem>
        <VCardTitle class="text-body-1 font-weight-semibold">By project</VCardTitle>
        <template #append>
          <div class="report-legend">
            <span><i class="report-legend__swatch is-billable" /> Open</span>
            <span><i class="report-legend__swatch is-internal" /> Closed</span>
          </div>
        </template>
      </VCardItem>
      <VDivider />
      <VTable v-if="props.data.rows.length" class="report-table">
        <thead>
          <tr>
            <th>Project</th>
            <th class="report-table__bar-col" />
            <th class="text-end">Tasks</th>
            <th class="text-end">Open</th>
            <th class="text-end">Overdue</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="row in props.data.rows" :key="row.key">
            <td class="report-table__label">{{ row.label }}</td>
            <td class="report-table__bar-col">
              <div class="report-bar">
                <span v-if="row.open" class="report-bar__part is-billable" :style="{ inlineSize: `${(row.open / projectScale) * 100}%` }" />
                <span v-if="row.total - row.open" class="report-bar__part is-internal" :style="{ inlineSize: `${((row.total - row.open) / projectScale) * 100}%` }" />
                <VTooltip activator="parent" location="top">{{ row.open }} open · {{ row.total - row.open }} closed</VTooltip>
              </div>
            </td>
            <td class="text-end">{{ row.total }}</td>
            <td class="text-end font-weight-medium">{{ row.open }}</td>
            <td class="text-end">
              <VChip v-if="row.overdue" size="small" color="error" variant="tonal" prepend-icon="tabler-alert-triangle">{{ row.overdue }}</VChip>
              <span v-else class="text-disabled">0</span>
            </td>
          </tr>
        </tbody>
      </VTable>
      <div v-else class="text-center pa-10 text-medium-emphasis">No tasks you can see.</div>
    </VCard>
  </div>
</template>

<style scoped>
.status-bar {
  display: flex;
  overflow: hidden;
  border-radius: 4px;
  block-size: 14px;
  gap: 2px;
}

.status-bar__part {
  min-inline-size: 4px;
}

.status-legend {
  display: flex;
  flex-wrap: wrap;
  color: var(--wm-muted);
  font-size: 12.5px;
  gap: 8px 18px;
}

.status-legend span {
  display: inline-flex;
  align-items: center;
  gap: 6px;
}

.status-legend strong {
  color: rgb(var(--v-theme-on-surface));
}

.status-legend i {
  display: inline-block;
  border-radius: 2px;
  block-size: 10px;
  inline-size: 10px;
}
</style>

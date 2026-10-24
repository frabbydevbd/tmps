<script setup>
import { formatHours } from "@/store/features/workload/Workload.js";
import ReportStats from "@/views/pages/report/ReportStats.vue";
import { useTaskStore } from "@/store/features/task/Task.js";
import TaskDrawer from "@/views/pages/task/task/TaskDrawer.vue";

const props = defineProps({
  data: { type: Object, required: true },
});
const taskStore = useTaskStore();

const totals = computed(() => props.data.totals);
const varianceText = (value) => (value === null ? "—" : `${value > 0 ? "+" : ""}${value}%`);
// Bars run from the middle: left is under the estimate, right is over. 100% fills a side.
const sideWidth = (value) => `${Math.min(100, Math.abs(value ?? 0)) / 2}%`;

const stats = computed(() => [
  { title: "Tasks", value: totals.value.tasks, hint: `${totals.value.estimated_tasks} with an estimate` },
  { title: "Estimated", value: formatHours(totals.value.estimate_minutes), hint: "on estimated tasks" },
  { title: "Logged", value: formatHours(totals.value.logged_minutes), hint: "on estimated tasks" },
  {
    title: "Variance",
    value: varianceText(totals.value.variance_percent),
    hint: `${totals.value.over_estimate} task${totals.value.over_estimate === 1 ? "" : "s"} over estimate`,
    tone: totals.value.variance_percent > 0 ? "warning" : null,
  },
]);
</script>

<template>
  <div>
    <ReportStats :stats="stats" />
    <VCard>
      <VCardItem>
        <VCardTitle class="text-body-1 font-weight-semibold">Estimate vs logged</VCardTitle>
        <VCardSubtitle>Most over estimate first; select a task to open it</VCardSubtitle>
        <template #append>
          <div class="report-legend">
            <span><i class="report-legend__swatch is-under" /> Under</span>
            <span><i class="report-legend__swatch is-over" /> Over</span>
          </div>
        </template>
      </VCardItem>
      <VDivider />
      <VTable v-if="props.data.rows.length" class="report-table">
        <thead>
          <tr>
            <th>Task</th>
            <th class="d-none d-lg-table-cell">Status</th>
            <th class="text-end">Estimate</th>
            <th class="text-end">Logged</th>
            <th class="variance-col">Variance</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="row in props.data.rows" :key="row.key" class="cursor-pointer" @click="taskStore.openDrawer(row.key)">
            <td class="report-table__label">
              <div class="text-truncate">{{ row.label }}</div>
              <div v-if="row.project" class="text-caption text-medium-emphasis text-truncate">{{ row.project }}</div>
            </td>
            <td class="text-body-2 text-medium-emphasis d-none d-lg-table-cell">{{ row.status }}</td>
            <td class="text-end font-mono">{{ row.estimate_minutes === null ? "—" : formatHours(row.estimate_minutes) }}</td>
            <td class="text-end font-mono font-weight-medium">{{ formatHours(row.logged_minutes) }}</td>
            <td class="variance-col">
              <div v-if="row.variance_percent !== null" class="variance">
                <div class="variance__track">
                  <span v-if="row.variance_percent < 0" class="variance__bar is-under" :style="{ inlineSize: sideWidth(row.variance_percent), insetInlineEnd: '50%' }" />
                  <span v-if="row.variance_percent > 0" class="variance__bar is-over" :style="{ inlineSize: sideWidth(row.variance_percent), insetInlineStart: '50%' }" />
                  <i class="variance__mid" />
                </div>
                <span class="variance__value" :class="row.variance_percent > 0 && 'text-warning'">
                  <VIcon v-if="row.variance_percent > 0" icon="tabler-arrow-up-right" size="13" />{{ varianceText(row.variance_percent) }}
                </span>
                <VTooltip activator="parent" location="top">
                  {{ row.variance_minutes > 0 ? `${formatHours(row.variance_minutes)} over` : `${formatHours(-row.variance_minutes)} left` }} the estimate
                </VTooltip>
              </div>
              <span v-else class="text-caption text-disabled">No estimate</span>
            </td>
          </tr>
        </tbody>
      </VTable>
      <div v-else class="text-center pa-10 text-medium-emphasis">No tasks with time or completion in this period.</div>
    </VCard>
    <TaskDrawer />
  </div>
</template>

<style scoped>
.variance-col {
  inline-size: 30%;
  min-inline-size: 200px;
}

.variance {
  display: flex;
  align-items: center;
  gap: 10px;
}

.variance__track {
  position: relative;
  flex: 1;
  block-size: 10px;
}

.variance__bar {
  position: absolute;
  border-radius: 2px;
  block-size: 100%;
  min-inline-size: 3px;
}

.variance__bar.is-under,
.report-legend__swatch.is-under {
  background: rgba(var(--v-theme-on-surface), 0.3);
}

.variance__bar.is-over,
.report-legend__swatch.is-over {
  background: rgb(var(--v-theme-warning));
}

.variance__mid {
  position: absolute;
  background: rgba(var(--v-theme-on-surface), 0.5);
  block-size: 16px;
  inline-size: 1px;
  inset-block-start: -3px;
  inset-inline-start: 50%;
}

.variance__value {
  display: inline-flex;
  align-items: center;
  font-family: var(--font-mono);
  font-size: 12px;
  inline-size: 56px;
  justify-content: flex-end;
}
</style>

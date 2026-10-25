<script setup>
import { formatDate, formatDateTime } from "@/views/pages/task/task/taskDisplay.js";
import ReportStats from "@/views/pages/report/ReportStats.vue";

const props = defineProps({
  data: { type: Object, required: true },
});
// A series row opens its history; null goes back to all meetings.
const emit = defineEmits(["series"]);

const totals = computed(() => props.data.totals);
const isHistory = computed(() => !!props.data.filters?.series_id);
const percent = (value) => (value === null || value === undefined ? "—" : `${value}%`);

// Two separate views, never one combined score.
const quality = computed(() => [
  { title: "Held", value: totals.value.held, hint: `${totals.value.cancelled} cancelled · ${totals.value.upcoming} upcoming` },
  { title: "Attendance", value: percent(totals.value.attendance_percent), hint: `${totals.value.no_shows} no-show${totals.value.no_shows === 1 ? "" : "s"}` },
  { title: "Agenda covered", value: percent(totals.value.agenda_covered_percent), hint: "items with notes" },
  { title: "Decisions", value: totals.value.decisions, hint: totals.value.decisions_per_meeting === null ? "per meeting —" : `${totals.value.decisions_per_meeting} per meeting` },
  { title: "Minutes approved", value: percent(totals.value.minutes_approved_percent), hint: `${totals.value.over_time} planned over time`, tone: totals.value.over_time ? "warning" : null },
  { title: "Feedback", value: totals.value.feedback_average === null ? "—" : `${totals.value.feedback_average} / 5`, hint: `${percent(totals.value.feedback_response_percent)} answered` },
]);
const followThrough = computed(() => [
  { title: "Action items", value: totals.value.actions, hint: `${totals.value.actions_done} done · ${totals.value.actions_carried} carried forward` },
  { title: "Done on time", value: percent(totals.value.actions_on_time_percent), hint: `${totals.value.actions_on_time} on time` },
  { title: "Overdue", value: totals.value.actions_overdue, hint: `${totals.value.actions_escalated} escalated`, tone: totals.value.actions_overdue ? "error" : null },
  { title: "Deferred", value: totals.value.actions_deferred, hint: `${totals.value.actions_repeatedly_deferred} repeatedly`, tone: totals.value.actions_repeatedly_deferred ? "warning" : null },
  { title: "Decisions implemented", value: percent(totals.value.decisions_implemented_percent), hint: "of decisions not reversed" },
]);

// Small multiples: one measure per chart, each on its own scale.
const TREND_CHARTS = [
  { key: "held", title: "Meetings held", format: (value) => value, max: null },
  { key: "attendance_percent", title: "Attendance", format: (value) => `${value}%`, max: 100 },
  { key: "feedback_average", title: "Feedback (1–5)", format: (value) => value, max: 5 },
  { key: "actions_on_time_percent", title: "Actions done on time", format: (value) => `${value}%`, max: 100 },
];
const buckets = computed(() => props.data.trend?.buckets ?? []);
const chartMax = (chart) => chart.max ?? Math.max(1, ...buckets.value.map((bucket) => bucket[chart.key] ?? 0));
const latest = (chart) => [...buckets.value].reverse().find((bucket) => bucket[chart.key] !== null && bucket[chart.key] !== undefined);
const bucketLabel = (bucket) => (props.data.trend.unit === "week" ? `Week of ${bucket.label}` : bucket.label);

const ESCALATION_TEXT = { 1: "Owner reminded", 2: "Managers told" };
</script>

<template>
  <div>
    <VAlert v-if="isHistory" variant="tonal" color="primary" density="compact" class="mb-3">
      <div class="d-flex align-center gap-2">
        <VIcon icon="tabler-repeat" size="18" />
        <span>History of <b>{{ props.data.series_title }}</b>: each meeting of the series in this period.</span>
        <VSpacer />
        <VBtn size="small" variant="text" prepend-icon="tabler-arrow-left" @click="emit('series', null)">All meetings</VBtn>
      </div>
    </VAlert>

    <div class="section-label"><VIcon icon="tabler-users-group" size="16" /> Meeting quality</div>
    <ReportStats :stats="quality" />
    <div class="section-label"><VIcon icon="tabler-checkbox" size="16" /> Follow-through</div>
    <ReportStats :stats="followThrough" />

    <div v-if="buckets.length > 1" class="mb-3">
      <div class="section-label"><VIcon icon="tabler-trending-up" size="16" /> Trend by {{ props.data.trend.unit }}</div>
      <div class="trend-grid">
        <VCard v-for="chart in TREND_CHARTS" :key="chart.key" class="trend-card">
          <div class="d-flex align-baseline justify-space-between mb-2">
            <span class="trend-card__title">{{ chart.title }}</span>
            <span v-if="latest(chart)" class="trend-card__value">{{ chart.format(latest(chart)[chart.key]) }}</span>
          </div>
          <div class="trend-bars" role="img" :aria-label="`${chart.title} by ${props.data.trend.unit}`">
            <div v-for="bucket in buckets" :key="bucket.from" class="trend-bars__slot">
              <span
                v-if="bucket[chart.key] !== null && bucket[chart.key] !== undefined"
                class="trend-bars__bar"
                :style="{ blockSize: `${Math.max(4, (bucket[chart.key] / chartMax(chart)) * 100)}%` }"
              />
              <span v-else class="trend-bars__empty" />
              <VTooltip activator="parent" location="top">
                {{ bucketLabel(bucket) }}: {{ bucket[chart.key] === null || bucket[chart.key] === undefined ? "no data" : chart.format(bucket[chart.key]) }}
              </VTooltip>
            </div>
          </div>
          <div class="trend-axis">
            <span>{{ buckets[0].label }}</span>
            <span>{{ buckets[buckets.length - 1].label }}</span>
          </div>
        </VCard>
      </div>
    </div>

    <VCard v-if="props.data.follow_up?.length" class="mb-3">
      <VCardItem>
        <VCardTitle class="text-body-1 font-weight-semibold">Needs follow-up</VCardTitle>
        <VCardSubtitle>Overdue or deferred action items, most overdue first</VCardSubtitle>
      </VCardItem>
      <VDivider />
      <VTable class="report-table" density="compact">
        <thead>
          <tr>
            <th>Action item</th>
            <th>Owner</th>
            <th>Due</th>
            <th>Deferred</th>
            <th>Escalation</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="item in props.data.follow_up" :key="item.id">
            <td class="report-table__label py-2">
              <div class="text-truncate text-high-emphasis">{{ item.title }}</div>
              <RouterLink v-if="item.meeting" :to="{ name: 'meeting-meeting-id', params: { id: item.meeting.id } }" class="text-caption d-block text-truncate">
                {{ item.meeting.code }} · {{ item.meeting.title }}
              </RouterLink>
            </td>
            <td class="text-body-2">{{ item.owner ?? "—" }}</td>
            <td class="text-no-wrap">
              {{ item.due_date ? formatDate(item.due_date) : "—" }}
              <div v-if="item.days_overdue" class="text-caption text-error">{{ item.days_overdue }} day{{ item.days_overdue === 1 ? "" : "s" }} overdue</div>
            </td>
            <td>
              <template v-if="item.deferral_count">
                <VChip size="x-small" color="warning" variant="tonal">{{ item.deferral_count }}×</VChip>
                <div v-if="item.last_reason" class="text-caption text-medium-emphasis reason">“{{ item.last_reason }}”</div>
              </template>
              <span v-else class="text-disabled">—</span>
            </td>
            <td>
              <VChip v-if="item.escalation_level" size="x-small" color="error" variant="tonal" prepend-icon="tabler-alarm">{{ ESCALATION_TEXT[item.escalation_level] ?? "Escalated" }}</VChip>
              <span v-else class="text-disabled">—</span>
            </td>
          </tr>
        </tbody>
      </VTable>
    </VCard>

    <VCard>
      <VCardItem>
        <VCardTitle class="text-body-1 font-weight-semibold">{{ isHistory ? "Each meeting" : "By meeting" }}</VCardTitle>
        <VCardSubtitle>{{ isHistory ? "Oldest first" : "Recurring meetings are grouped by series; select one to see its history" }}</VCardSubtitle>
      </VCardItem>
      <VDivider />
      <VTable v-if="props.data.rows.length" class="report-table">
        <thead>
          <tr class="group-head">
            <th />
            <th colspan="4" class="text-center">Meeting quality</th>
            <th colspan="3" class="text-center">Follow-through</th>
          </tr>
          <tr>
            <th>Meeting</th>
            <th class="text-end">{{ isHistory ? "Status" : "Held" }}</th>
            <th class="text-end">Attendance</th>
            <th class="text-end">Agenda</th>
            <th class="text-end">Feedback</th>
            <th class="text-end">Actions</th>
            <th class="text-end">On time</th>
            <th class="text-end">Overdue</th>
          </tr>
        </thead>
        <tbody>
          <tr
            v-for="row in props.data.rows"
            :key="row.key"
            :class="{ 'is-clickable': row.is_series }"
            :tabindex="row.is_series ? 0 : undefined"
            @click="row.is_series && emit('series', row.series_id)"
            @keydown.enter="row.is_series && emit('series', row.series_id)"
          >
            <td class="report-table__label py-2">
              <div class="text-truncate">{{ isHistory ? formatDateTime(row.starts_at) : row.label }}</div>
              <div class="text-caption text-medium-emphasis">
                <template v-if="isHistory">{{ row.label !== props.data.series_title ? row.label : "" }}</template>
                <template v-else>
                  <VIcon :icon="row.is_series ? 'tabler-repeat' : 'tabler-calendar-event'" size="12" />
                  {{ row.is_series ? `Series · ${row.scheduled} scheduled` : "One-off" }}<template v-if="row.cancelled"> · {{ row.cancelled }} cancelled</template><template v-if="!row.held && !row.cancelled"> · not held yet</template>
                  <span v-if="row.is_series" class="text-primary"> · history <VIcon icon="tabler-chevron-right" size="12" /></span>
                </template>
              </div>
            </td>
            <td class="text-end">
              <template v-if="isHistory">
                <VChip v-if="row.cancelled" size="x-small" variant="outlined">Cancelled</VChip>
                <span v-else-if="row.held" class="text-success"><VIcon icon="tabler-check" size="16" /></span>
                <span v-else class="text-medium-emphasis text-caption">Upcoming</span>
              </template>
              <template v-else>{{ row.held }}</template>
            </td>
            <td class="text-end">{{ percent(row.attendance_percent) }}</td>
            <td class="text-end">{{ percent(row.agenda_covered_percent) }}</td>
            <td class="text-end">{{ row.feedback_average ?? "—" }}</td>
            <td class="text-end border-s">{{ row.actions }}</td>
            <td class="text-end">{{ percent(row.actions_on_time_percent) }}</td>
            <td class="text-end">
              <VChip v-if="row.actions_overdue" size="small" color="error" variant="tonal">{{ row.actions_overdue }}</VChip>
              <span v-else class="text-disabled">0</span>
            </td>
          </tr>
        </tbody>
      </VTable>
      <div v-else class="text-center pa-10 text-medium-emphasis">
        <VIcon icon="tabler-calendar-off" size="32" class="mb-2 text-disabled" />
        <div>No meetings you can see in this period.</div>
      </div>
    </VCard>
  </div>
</template>

<style scoped>
.section-label {
  display: flex;
  align-items: center;
  color: var(--wm-muted);
  font-size: 11px;
  font-weight: 600;
  gap: 6px;
  letter-spacing: 0.07em;
  margin-block-end: 8px;
  text-transform: uppercase;
}

.group-head th {
  block-size: 30px !important;
  border-block-end: none !important;
  color: var(--wm-muted) !important;
  font-size: 10.5px !important;
}

.is-clickable {
  cursor: pointer;
}

.is-clickable:hover,
.is-clickable:focus-visible {
  background: rgba(var(--v-theme-primary), 0.04);
  outline: none;
}

.reason {
  overflow: hidden;
  max-inline-size: 14rem;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.trend-grid {
  display: grid;
  gap: 12px;
  grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
}

.trend-card {
  padding-block: 12px;
  padding-inline: 14px;
}

.trend-card__title {
  color: var(--wm-muted);
  font-size: 11px;
  font-weight: 600;
  letter-spacing: 0.07em;
  text-transform: uppercase;
}

.trend-card__value {
  font-size: 18px;
  font-weight: 700;
}

.trend-bars {
  display: flex;
  align-items: flex-end;
  block-size: 64px;
  gap: 2px;
}

.trend-bars__slot {
  display: flex;
  flex: 1;
  align-items: flex-end;
  block-size: 100%;
  min-inline-size: 0;
}

.trend-bars__bar {
  border-radius: 3px 3px 0 0;
  background: rgb(var(--v-theme-primary));
  inline-size: 100%;
}

.trend-bars__empty {
  border-block-end: 2px dotted rgba(var(--v-theme-on-surface), 0.2);
  inline-size: 100%;
}

.trend-axis {
  display: flex;
  justify-content: space-between;
  color: var(--wm-muted);
  font-size: 10.5px;
  margin-block-start: 4px;
}
</style>

<script setup>
import ReportStats from "@/views/pages/report/ReportStats.vue";

const props = defineProps({
  data: { type: Object, required: true },
});

const totals = computed(() => props.data.totals);
const percent = (value) => (value === null || value === undefined ? "—" : `${value}%`);

// Two separate views, never one combined score.
const quality = computed(() => [
  { title: "Held", value: totals.value.held, hint: `${totals.value.cancelled} cancelled · ${totals.value.upcoming} upcoming` },
  { title: "Attendance", value: percent(totals.value.attendance_percent), hint: `${totals.value.no_shows} no-show${totals.value.no_shows === 1 ? "" : "s"}` },
  { title: "Agenda covered", value: percent(totals.value.agenda_covered_percent), hint: "items with notes" },
  { title: "Decisions", value: totals.value.decisions, hint: totals.value.decisions_per_meeting === null ? "per meeting —" : `${totals.value.decisions_per_meeting} per meeting` },
  { title: "Minutes approved", value: percent(totals.value.minutes_approved_percent), hint: `${totals.value.over_time} planned over time`, tone: totals.value.over_time ? "warning" : null },
]);
const followThrough = computed(() => [
  { title: "Action items", value: totals.value.actions, hint: `${totals.value.actions_done} done` },
  { title: "Done on time", value: percent(totals.value.actions_on_time_percent), hint: `${totals.value.actions_on_time} on time` },
  { title: "Overdue", value: totals.value.actions_overdue, hint: "not done, past due", tone: totals.value.actions_overdue ? "error" : null },
  { title: "Carried forward", value: totals.value.actions_carried, hint: "continued in a later meeting" },
  { title: "Decisions implemented", value: percent(totals.value.decisions_implemented_percent), hint: "of decisions not reversed" },
]);
</script>

<template>
  <div>
    <div class="section-label"><VIcon icon="tabler-users-group" size="16" /> Meeting quality</div>
    <ReportStats :stats="quality" />
    <div class="section-label"><VIcon icon="tabler-checkbox" size="16" /> Follow-through</div>
    <ReportStats :stats="followThrough" />

    <VCard>
      <VCardItem>
        <VCardTitle class="text-body-1 font-weight-semibold">By meeting</VCardTitle>
        <VCardSubtitle>Recurring meetings are grouped by series</VCardSubtitle>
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
            <th class="text-end">Held</th>
            <th class="text-end">Attendance</th>
            <th class="text-end">Agenda</th>
            <th class="text-end">Minutes</th>
            <th class="text-end">Actions</th>
            <th class="text-end">On time</th>
            <th class="text-end">Overdue</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="row in props.data.rows" :key="row.key">
            <td class="report-table__label py-2">
              <div class="text-truncate">{{ row.label }}</div>
              <div class="text-caption text-medium-emphasis">
                <VIcon :icon="row.is_series ? 'tabler-repeat' : 'tabler-calendar-event'" size="12" />
                {{ row.is_series ? `Series · ${row.scheduled} scheduled` : "One-off" }}<template v-if="row.cancelled"> · {{ row.cancelled }} cancelled</template><template v-if="!row.held && !row.cancelled"> · not held yet</template>
              </div>
            </td>
            <td class="text-end">{{ row.held }}</td>
            <td class="text-end">{{ percent(row.attendance_percent) }}</td>
            <td class="text-end">{{ percent(row.agenda_covered_percent) }}</td>
            <td class="text-end">{{ percent(row.minutes_approved_percent) }}</td>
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
</style>

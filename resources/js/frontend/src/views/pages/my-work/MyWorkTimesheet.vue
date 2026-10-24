<script setup>
import { usePermissionStore } from "@/store/Permission.js";
import { useMyWorkStore } from "@/store/features/my-work/MyWork.js";
import { useTaskStore } from "@/store/features/task/Task.js";
import { formatHours, toDateString } from "@/store/features/workload/Workload.js";
import { formatEstimate } from "@/views/pages/task/task/taskDisplay.js";
import MyWorkWeekChart from "@/views/pages/my-work/MyWorkWeekChart.vue";

const store = useMyWorkStore();
const taskStore = useTaskStore();
const permission = usePermissionStore();
const timePermission = computed(() => permission.getPermission.timeEntry);

const sheet = computed(() => store.timesheet);
const totals = computed(() => sheet.value?.totals ?? {});
const today = toDateString(new Date());
const selectedDate = ref(null);

const isCurrentWeek = computed(() => {
  const { from, to } = sheet.value?.window ?? {};

  return from && today >= from && today <= to;
});

const rangeLabel = computed(() => {
  const { from, to } = sheet.value?.window ?? {};
  if (!from) return "";
  const format = (value) => new Date(`${value}T00:00:00`).toLocaleDateString(undefined, { day: "numeric", month: "short" });

  return `${format(from)} – ${format(to)}`;
});

const visibleDays = computed(() =>
  (sheet.value?.days ?? []).filter((day) => (selectedDate.value ? day.date === selectedDate.value : day.entries.length)),
);

const dayTitle = (date) =>
  new Date(`${date}T00:00:00`).toLocaleDateString(undefined, { weekday: "long", day: "numeric", month: "short" });

const selectDay = (date) => {
  selectedDate.value = selectedDate.value === date ? null : date;
};

const shift = (direction) => {
  selectedDate.value = null;
  store.shiftWeek(direction);
};

const canLogOn = (date) => timePermission.value?.create && date <= today && !store.lockReason(date);
const canEditEntry = (entry) => timePermission.value?.edit && !store.lockReason(entry.work_date);

const week = computed(() => store.week);
const WEEK_STATES = {
  draft: { color: "secondary", icon: "tabler-pencil" },
  submitted: { color: "info", icon: "tabler-send" },
  approved: { color: "success", icon: "tabler-circle-check" },
  rejected: { color: "warning", icon: "tabler-arrow-back-up" },
};
const weekState = computed(() => WEEK_STATES[week.value?.status?.value] ?? WEEK_STATES.draft);
const shortDay = (value) => (value ? new Date(String(value).slice(0, 10) + "T00:00:00").toLocaleDateString(undefined, { day: "numeric", month: "short" }) : "");
const lockedInWeek = computed(() => week.value?.locked_until && week.value.locked_until >= week.value.week_start);
const weekText = computed(() => {
  const value = week.value;
  if (!value) return "";
  if (value.status.value === "submitted") return `Submitted · waiting for approval (${formatHours(value.submitted_minutes)})`;
  if (value.status.value === "approved") return `Approved${value.decidedBy ? ` by ${value.decidedBy.name}` : ""} on ${shortDay(value.decided_at)} · entries are locked`;
  if (value.status.value === "rejected") return `Sent back${value.decidedBy ? ` by ${value.decidedBy.name}` : ""}: fix the entries and submit again`;

  return value.logged_minutes ? "Not submitted yet" : "Nothing to submit yet";
});

const isSubmitOpen = ref(false);
const submitNote = ref("");
const openSubmit = () => {
  submitNote.value = "";
  isSubmitOpen.value = true;
};
const submitWeek = async () => {
  await store.submitWeek(submitNote.value.trim());
  isSubmitOpen.value = false;
};

const stats = computed(() => [
  { title: "Logged", value: formatHours(totals.value.logged_minutes), hint: `of ${formatHours(totals.value.capacity_minutes)} capacity` },
  { title: "Billable", value: formatHours(totals.value.billable_minutes), hint: `${formatHours(totals.value.non_billable_minutes)} internal` },
  { title: "Planned", value: formatHours(totals.value.planned_minutes), hint: "from task estimates" },
  {
    title: "Utilisation",
    value: totals.value.capacity_minutes ? `${Math.round((totals.value.logged_minutes / totals.value.capacity_minutes) * 100)}%` : "—",
    hint: `${totals.value.entry_count ?? 0} entries`,
  },
]);

const projectScale = computed(() => Math.max(1, ...(sheet.value?.projects ?? []).map((project) => project.minutes)));

const estimateState = (row) => {
  if (!row.estimate_minutes) return { text: "No estimate", color: "secondary" };
  const ratio = row.total_minutes / row.estimate_minutes;
  if (ratio > 1) return { text: `${Math.round((ratio - 1) * 100)}% over`, color: "warning" };

  return { text: `${Math.round(ratio * 100)}% used`, color: "success" };
};
</script>

<template>
  <div class="d-flex flex-column gap-3">
    <VCard>
      <VCardText class="d-flex flex-wrap align-center gap-3">
        <div class="d-flex align-center gap-1">
          <IconBtn aria-label="Previous week" @click="shift(-1)"><VIcon icon="tabler-chevron-left" /></IconBtn>
          <IconBtn aria-label="Next week" :disabled="isCurrentWeek" @click="shift(1)"><VIcon icon="tabler-chevron-right" /></IconBtn>
        </div>
        <div>
          <h2 class="text-h6 mb-0">{{ rangeLabel }}</h2>
          <span class="text-caption text-medium-emphasis">{{ isCurrentWeek ? "This week" : "Past week" }}</span>
        </div>
        <VBtn v-if="!isCurrentWeek" size="small" variant="tonal" @click="selectedDate = null; store.currentWeek()">This week</VBtn>
        <VSpacer />
        <VBtn
          v-if="timePermission?.create"
          prepend-icon="tabler-clock-plus"
          :disabled="!canLogOn(isCurrentWeek ? today : sheet?.window?.to)"
          @click="store.openEntry({ date: isCurrentWeek ? today : sheet?.window?.to })"
        >
          Log time
        </VBtn>
      </VCardText>

      <template v-if="week">
        <VDivider />
        <div class="week-status" :class="`is-${week.status.value}`">
          <VChip size="small" variant="tonal" :color="weekState.color" :prepend-icon="weekState.icon">{{ week.status.label }}</VChip>
          <span class="week-status__text">{{ weekText }}</span>
          <span v-if="week.status.value === 'rejected' && week.note" class="week-status__note">“{{ week.note }}”</span>
          <span v-if="lockedInWeek" class="week-status__lock">
            <VIcon icon="tabler-lock" size="14" /> Time up to {{ shortDay(week.locked_until) }} is locked
          </span>
          <VSpacer />
          <VBtn v-if="week.can_withdraw" size="small" variant="text" :loading="store.isWeekBusy" @click="store.withdrawWeek()">Take back</VBtn>
          <VBtn v-if="week.can_submit" size="small" prepend-icon="tabler-send" :loading="store.isWeekBusy" @click="openSubmit">
            {{ week.status.value === "rejected" ? "Submit again" : "Submit week" }}
          </VBtn>
        </div>
      </template>

      <VDivider />

      <VCardText>
        <div class="sheet-stats mb-5">
          <div v-for="stat in stats" :key="stat.title" class="sheet-stat">
            <span class="sheet-stat__title">{{ stat.title }}</span>
            <span class="sheet-stat__value">{{ stat.value }}</span>
            <span class="sheet-stat__hint">{{ stat.hint }}</span>
          </div>
        </div>

        <VSkeletonLoader v-if="store.isTimesheetLoading && !sheet" type="image" height="160" />
        <template v-else-if="sheet">
          <MyWorkWeekChart :days="sheet.days" :height="150" :selected="selectedDate" @select="selectDay" />
          <div class="sheet-legend mt-3">
            <span><i class="sheet-legend__swatch is-logged" /> Logged</span>
            <span><i class="sheet-legend__swatch is-over" /> Over capacity</span>
            <span><i class="sheet-legend__swatch is-capacity" /> Capacity</span>
            <span><i class="sheet-legend__swatch is-plan" /> Planned</span>
            <span class="ms-auto">Select a day to see only its entries.</span>
          </div>
        </template>
      </VCardText>
    </VCard>

    <VRow>
      <VCol cols="12" lg="7">
        <VCard>
          <VCardItem>
            <VCardTitle class="text-body-1 font-weight-semibold">
              {{ selectedDate ? dayTitle(selectedDate) : "Entries" }}
            </VCardTitle>
            <template #append>
              <VBtn v-if="selectedDate" size="small" variant="text" @click="selectedDate = null">All days</VBtn>
            </template>
          </VCardItem>
          <VDivider />

          <div v-if="!visibleDays.length" class="text-center pa-8 text-medium-emphasis">
            <VIcon icon="tabler-clock" size="32" class="mb-2" />
            <p class="mb-3">{{ selectedDate ? "No time logged on this day." : "No time logged this week." }}</p>
            <VBtn
              v-if="canLogOn(selectedDate ?? today) && (selectedDate || isCurrentWeek)"
              size="small"
              variant="tonal"
              prepend-icon="tabler-plus"
              @click="store.openEntry({ date: selectedDate ?? today })"
            >
              Log time
            </VBtn>
          </div>

          <div v-for="day in visibleDays" :key="day.date" class="sheet-day">
            <div class="sheet-day__header">
              <span class="font-weight-medium">{{ dayTitle(day.date) }}</span>
              <VIcon v-if="store.lockReason(day.date)" icon="tabler-lock" size="14" class="text-disabled" />
              <span class="sheet-day__total">{{ formatHours(day.logged_minutes) }} / {{ formatHours(day.capacity_minutes) }}</span>
              <IconBtn v-if="canLogOn(day.date)" size="small" aria-label="Log time on this day" @click="store.openEntry({ date: day.date })">
                <VIcon icon="tabler-plus" size="18" />
              </IconBtn>
            </div>
            <div
              v-for="entry in day.entries"
              :key="entry.id"
              class="sheet-entry"
              :class="{ 'is-editable': canEditEntry(entry) }"
              :role="canEditEntry(entry) ? 'button' : undefined"
              :tabindex="canEditEntry(entry) ? 0 : undefined"
              @click="canEditEntry(entry) && store.openEntry({ entry })"
              @keydown.enter="canEditEntry(entry) && store.openEntry({ entry })"
            >
              <span class="code-key">{{ entry.task?.code }}</span>
              <span class="sheet-entry__text">
                <span class="sheet-entry__title">{{ entry.task?.title }}</span>
                <span v-if="entry.description" class="sheet-entry__note">{{ entry.description }}</span>
              </span>
              <VChip v-if="entry.is_billable" size="x-small" color="success" variant="tonal">Billable</VChip>
              <span class="sheet-entry__minutes">{{ formatEstimate(entry.minutes) }}</span>
            </div>
          </div>
        </VCard>
      </VCol>

      <VCol cols="12" lg="5" class="d-flex flex-column gap-3">
        <VCard>
          <VCardItem>
            <VCardTitle class="text-body-1 font-weight-semibold">Estimate vs actual</VCardTitle>
            <VCardSubtitle>Tasks you logged time on this week</VCardSubtitle>
          </VCardItem>
          <VDivider />
          <div v-if="!sheet?.tasks?.length" class="pa-6 text-center text-medium-emphasis text-body-2">Nothing logged yet.</div>
          <VTable v-else density="compact" class="text-no-wrap">
            <thead>
              <tr>
                <th>Task</th>
                <th class="text-end">Week</th>
                <th class="text-end">Total</th>
                <th class="text-end">Estimate</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="row in sheet.tasks" :key="row.task?.id" class="cursor-pointer" @click="taskStore.openDrawer(row.task.id)">
                <td class="sheet-task">
                  <span class="code-key">{{ row.task?.code }}</span>
                  <span class="sheet-task__title">{{ row.task?.title }}</span>
                </td>
                <td class="text-end">{{ formatEstimate(row.week_minutes) }}</td>
                <td class="text-end">
                  {{ formatEstimate(row.total_minutes) }}
                  <VTooltip activator="parent">You: {{ formatEstimate(row.my_minutes) }} · everyone: {{ formatEstimate(row.total_minutes) }}</VTooltip>
                </td>
                <td class="text-end">
                  <VChip size="x-small" variant="tonal" :color="estimateState(row).color">
                    {{ row.estimate_minutes ? formatEstimate(row.estimate_minutes) : "—" }}
                  </VChip>
                  <VTooltip activator="parent">{{ estimateState(row).text }}</VTooltip>
                </td>
              </tr>
            </tbody>
          </VTable>
        </VCard>

        <VCard v-if="sheet?.projects?.length">
          <VCardItem>
            <VCardTitle class="text-body-1 font-weight-semibold">By project</VCardTitle>
          </VCardItem>
          <VDivider />
          <VCardText class="d-flex flex-column gap-3">
            <div v-for="project in sheet.projects" :key="project.id ?? 'none'">
              <div class="d-flex justify-space-between text-body-2 mb-1">
                <span class="text-truncate">{{ project.name }}</span>
                <span class="sheet-day__total">{{ formatHours(project.minutes) }}</span>
              </div>
              <div class="project-track">
                <div class="project-track__bar" :style="{ width: `${(project.minutes / projectScale) * 100}%` }" />
              </div>
            </div>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>

    <VDialog v-model="isSubmitOpen" max-width="460">
      <VCard title="Submit this week">
        <VCardText>
          <p class="text-body-2 mb-4">
            {{ formatHours(week?.logged_minutes) }} logged from {{ shortDay(week?.week_start) }} to {{ shortDay(week?.week_end) }}.
            Entries in this week are locked until your approver decides or you take the week back.
          </p>
          <AppTextarea v-model="submitNote" label="Note for your approver (optional)" rows="2" auto-grow counter="1000" />
        </VCardText>
        <VCardActions class="px-6 pb-5">
          <VSpacer />
          <VBtn variant="text" @click="isSubmitOpen = false">Cancel</VBtn>
          <VBtn variant="flat" prepend-icon="tabler-send" :loading="store.isWeekBusy" @click="submitWeek">Submit</VBtn>
        </VCardActions>
      </VCard>
    </VDialog>
  </div>
</template>

<style scoped>
.week-status {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  font-size: 13px;
  gap: 10px;
  padding-block: 10px;
  padding-inline: 20px;
}

.week-status.is-rejected {
  background: rgba(var(--v-theme-warning), 0.06);
}

.week-status.is-approved {
  background: rgba(var(--v-theme-success), 0.05);
}

.week-status__note {
  color: var(--wm-muted);
  font-style: italic;
}

.week-status__lock {
  display: inline-flex;
  align-items: center;
  color: var(--wm-muted);
  font-size: 12px;
  gap: 4px;
}

.sheet-stats {
  display: grid;
  gap: 12px;
  grid-template-columns: repeat(auto-fit, minmax(140px, 1fr));
}

.sheet-stat {
  display: flex;
  flex-direction: column;
  gap: 2px;
}

.sheet-stat__title {
  color: var(--wm-muted);
  font-size: 11px;
  font-weight: 600;
  letter-spacing: 0.07em;
  text-transform: uppercase;
}

.sheet-stat__value {
  font-size: 22px;
  font-weight: 700;
  letter-spacing: -0.015em;
}

.sheet-stat__hint {
  color: var(--wm-muted);
  font-size: 12px;
}

.sheet-legend {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  color: var(--wm-muted);
  font-size: 11.5px;
  gap: 14px;
}

.sheet-legend span {
  display: inline-flex;
  align-items: center;
  gap: 6px;
}

.sheet-legend__swatch {
  display: inline-block;
  border-radius: 2px;
  block-size: 10px;
  inline-size: 10px;
}

.sheet-legend__swatch.is-logged {
  background: rgb(var(--v-theme-primary));
}

.sheet-legend__swatch.is-over {
  background: rgb(var(--v-theme-warning));
}

.sheet-legend__swatch.is-capacity {
  background: rgba(var(--v-theme-on-surface), 0.1);
}

.sheet-legend__swatch.is-plan {
  border-block-start: 2px dashed rgba(var(--v-theme-on-surface), 0.45);
  block-size: 0;
  border-radius: 0;
  inline-size: 14px;
}

.sheet-day {
  border-block-end: 1px solid var(--wm-line);
}

.sheet-day:last-child {
  border-block-end: none;
}

.sheet-day__header {
  display: flex;
  align-items: center;
  background: rgba(var(--v-theme-on-surface), 0.02);
  font-size: 12.5px;
  gap: 8px;
  padding-block: 6px;
  padding-inline: 16px 8px;
}

.sheet-day__total {
  color: var(--wm-muted);
  font-family: var(--font-mono);
  font-size: 11.5px;
  margin-inline-start: auto;
}

.sheet-entry {
  display: flex;
  align-items: center;
  gap: 10px;
  padding-block: 8px;
  padding-inline: 16px;
}

.sheet-entry.is-editable {
  cursor: pointer;
}

.sheet-entry.is-editable:hover,
.sheet-entry.is-editable:focus-visible {
  background: rgba(var(--v-theme-on-surface), 0.03);
  outline: none;
}

.sheet-entry__text {
  display: flex;
  flex: 1;
  flex-direction: column;
  min-inline-size: 0;
}

.sheet-entry__title,
.sheet-entry__note {
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.sheet-entry__title {
  font-size: 13px;
}

.sheet-entry__note {
  color: var(--wm-muted);
  font-size: 11.5px;
}

.sheet-entry__minutes {
  font-family: var(--font-mono);
  font-size: 12px;
  font-weight: 600;
  inline-size: 60px;
  text-align: end;
}

.sheet-task {
  max-inline-size: 260px;
}

.sheet-task__title {
  display: inline-block;
  overflow: hidden;
  max-inline-size: 180px;
  margin-inline-start: 6px;
  text-overflow: ellipsis;
  vertical-align: bottom;
}

.project-track {
  overflow: hidden;
  border-radius: 3px;
  background: rgba(var(--v-theme-on-surface), 0.06);
  block-size: 6px;
}

.project-track__bar {
  border-radius: 3px;
  background: rgb(var(--v-theme-primary));
  block-size: 100%;
}
</style>

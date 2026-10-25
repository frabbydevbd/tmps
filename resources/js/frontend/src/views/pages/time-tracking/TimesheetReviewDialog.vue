<script setup>
import { formatHours } from "@/store/features/workload/Workload.js";
import { formatDateTime, formatEstimate } from "@/views/pages/task/task/taskDisplay.js";
import { dayLabel, HISTORY_EVENTS, timesheetState, weekRange } from "@/views/pages/time-tracking/timesheetDisplay.js";

// One submitted week with its entries, and the approver's decision.
const props = defineProps({
  sheetId: { type: Number, default: null },
});
const emit = defineEmits(["update:sheetId", "changed"]);

const sheet = ref(null);
const isLoading = ref(false);
const isBusy = ref(false);
const noteFor = ref(null);
const note = ref("");
const noteError = ref(null);

const isOpen = computed({
  get: () => !!props.sheetId,
  set: (value) => {
    if (!value) emit("update:sheetId", null);
  },
});

watch(() => props.sheetId, async (id) => {
  sheet.value = null;
  noteFor.value = null;
  if (!id) return;
  isLoading.value = true;
  try {
    sheet.value = (await $api(`/time-tracking/timesheets/${id}`)).data;
  } finally {
    isLoading.value = false;
  }
});

const days = computed(() => {
  const groups = {};
  for (const entry of sheet.value?.entries ?? []) {
    (groups[entry.work_date] ??= { date: entry.work_date, minutes: 0, entries: [] }).entries.push(entry);
    groups[entry.work_date].minutes += entry.minutes;
  }

  return Object.values(groups);
});

const decide = async (action) => {
  if (["reject", "reopen"].includes(action) && !note.value.trim()) {
    noteError.value = action === "reject" ? "Say what needs fixing." : "Say why the week is reopened.";

    return;
  }
  isBusy.value = true;
  try {
    const response = await $api(`/time-tracking/timesheets/${props.sheetId}/${action}`, {
      method: "POST",
      body: action === "approve" ? {} : { note: note.value.trim() },
    });
    sheet.value = response.data;
    noteFor.value = null;
    succesAlert(response.message);
    emit("changed");
  } catch (error) {
    errorAlert(error.data?.errors?.note?.[0] ?? error.data?.message ?? "The timesheet could not be updated.");
  } finally {
    isBusy.value = false;
  }
};

const askNote = (action) => {
  noteFor.value = action;
  note.value = "";
  noteError.value = null;
};
</script>

<template>
  <VDialog v-model="isOpen" max-width="760" scrollable>
    <VCard>
      <VCardItem class="pb-2">
        <template v-if="sheet">
          <VCardTitle>{{ sheet.employee?.name }}</VCardTitle>
          <VCardSubtitle>Week of {{ weekRange(sheet.week_start, sheet.week_end) }}</VCardSubtitle>
        </template>
        <VCardTitle v-else>Timesheet</VCardTitle>
        <template #append>
          <VChip v-if="sheet" class="me-2" variant="tonal" :color="timesheetState(sheet.status.value).color" :prepend-icon="timesheetState(sheet.status.value).icon">
            {{ timesheetState(sheet.status.value).title }}
          </VChip>
          <IconBtn aria-label="Close" @click="isOpen = false"><VIcon icon="tabler-x" /></IconBtn>
        </template>
      </VCardItem>

      <VDivider />

      <VCardText v-if="isLoading || !sheet" class="pa-6"><VSkeletonLoader type="list-item-two-line@4" /></VCardText>
      <VCardText v-else class="pa-0">
        <div class="review-stats">
          <div><span>Submitted</span><strong>{{ formatHours(sheet.submitted_minutes) }}</strong></div>
          <div><span>Billable</span><strong>{{ formatHours(sheet.billable_minutes) }}</strong></div>
          <div><span>Days with time</span><strong>{{ days.length }}</strong></div>
          <div><span>Entries</span><strong>{{ sheet.entries.length }}</strong></div>
        </div>
        <VAlert v-if="sheet.submitted_minutes !== null && sheet.submitted_minutes !== sheet.logged_minutes" type="warning" variant="tonal" density="compact" class="mx-5 mb-3">
          The entries now add up to {{ formatHours(sheet.logged_minutes) }}, not the {{ formatHours(sheet.submitted_minutes) }} submitted.
        </VAlert>

        <div v-for="day in days" :key="day.date" class="review-day">
          <div class="review-day__header">
            <span>{{ dayLabel(day.date) }}</span>
            <span class="font-mono">{{ formatHours(day.minutes) }}</span>
          </div>
          <div v-for="entry in day.entries" :key="entry.id" class="review-entry">
            <span class="code-key">{{ entry.task?.code }}</span>
            <span class="review-entry__text">
              <span class="text-truncate">{{ entry.task?.title }}</span>
              <span v-if="entry.description" class="review-entry__note text-truncate">{{ entry.description }}</span>
            </span>
            <span v-if="entry.project" class="review-entry__project d-none d-sm-inline">{{ entry.project.code }}</span>
            <VChip v-if="entry.is_billable" size="x-small" color="success" variant="tonal">Billable</VChip>
            <span class="review-entry__minutes">{{ formatEstimate(entry.minutes) }}</span>
          </div>
        </div>
        <div v-if="!days.length" class="text-center text-medium-emphasis pa-6">No entries in this week.</div>

        <div v-if="sheet.history.length" class="review-history">
          <div class="text-overline text-medium-emphasis mb-1">History</div>
          <div v-for="(item, index) in sheet.history" :key="index" class="review-history__item">
            <VIcon :icon="HISTORY_EVENTS[item.event]?.icon ?? 'tabler-point'" :color="HISTORY_EVENTS[item.event]?.color" size="16" />
            <span><strong>{{ item.user ?? "Someone" }}</strong> {{ HISTORY_EVENTS[item.event]?.label ?? item.event }}
              <template v-if="item.total_minutes !== null && item.event === 'submitted'"> ({{ formatHours(item.total_minutes) }})</template>
              <span v-if="item.note" class="text-medium-emphasis"> — “{{ item.note }}”</span>
            </span>
            <span class="ms-auto text-caption text-medium-emphasis text-no-wrap">{{ formatDateTime(item.at) }}</span>
          </div>
        </div>
      </VCardText>

      <template v-if="sheet && (sheet.abilities.approve || sheet.abilities.reopen)">
        <VDivider />
        <div v-if="noteFor" class="px-5 pt-4">
          <AppTextarea
            v-model="note"
            :label="noteFor === 'reject' ? 'What needs fixing?' : 'Why reopen this week?'"
            rows="2"
            auto-grow
            autofocus
            counter="1000"
            :error-messages="noteError"
          />
        </div>
        <VCardActions class="px-5 py-4 gap-2">
          <template v-if="noteFor">
            <VSpacer />
            <VBtn variant="text" @click="noteFor = null">Cancel</VBtn>
            <VBtn variant="flat" :color="noteFor === 'reject' ? 'warning' : 'primary'" :loading="isBusy" @click="decide(noteFor)">
              {{ noteFor === "reject" ? "Send back" : "Reopen week" }}
            </VBtn>
          </template>
          <template v-else-if="sheet.abilities.approve">
            <span class="text-caption text-medium-emphasis">Approving locks these entries.</span>
            <VSpacer />
            <VBtn color="warning" variant="outlined" prepend-icon="tabler-arrow-back-up" @click="askNote('reject')">Send back</VBtn>
            <VBtn variant="flat" color="success" prepend-icon="tabler-check" :loading="isBusy" @click="decide('approve')">Approve</VBtn>
          </template>
          <template v-else>
            <span class="text-caption text-medium-emphasis">Reopening lets {{ sheet.employee?.name }} correct the week; the approval stays in the history.</span>
            <VSpacer />
            <VBtn variant="outlined" prepend-icon="tabler-lock-open" @click="askNote('reopen')">Reopen</VBtn>
          </template>
        </VCardActions>
      </template>
    </VCard>
  </VDialog>
</template>

<style scoped>
.review-stats {
  display: grid;
  gap: 12px;
  grid-template-columns: repeat(4, 1fr);
  padding-block: 16px;
  padding-inline: 20px;
}

.review-stats div {
  display: flex;
  flex-direction: column;
}

.review-stats span {
  color: var(--wm-muted);
  font-size: 11px;
  font-weight: 600;
  letter-spacing: 0.07em;
  text-transform: uppercase;
}

.review-stats strong {
  font-size: 20px;
}

.review-day__header {
  display: flex;
  justify-content: space-between;
  border-block: 1px solid var(--wm-line);
  background: rgba(var(--v-theme-on-surface), 0.02);
  font-size: 12.5px;
  font-weight: 500;
  padding-block: 6px;
  padding-inline: 20px;
}

.review-entry {
  display: flex;
  align-items: center;
  font-size: 13px;
  gap: 10px;
  padding-block: 7px;
  padding-inline: 20px;
}

.review-entry__text {
  display: flex;
  flex: 1;
  flex-direction: column;
  min-inline-size: 0;
}

.review-entry__note {
  color: var(--wm-muted);
  font-size: 11.5px;
}

.review-entry__project {
  color: var(--wm-muted);
  font-family: var(--font-mono);
  font-size: 11.5px;
}

.review-entry__minutes {
  font-family: var(--font-mono);
  font-size: 12px;
  font-weight: 600;
  inline-size: 56px;
  text-align: end;
}

.review-history {
  border-block-start: 1px solid var(--wm-line);
  padding-block: 14px;
  padding-inline: 20px;
}

.review-history__item {
  display: flex;
  align-items: center;
  font-size: 13px;
  gap: 8px;
  padding-block: 3px;
}

@media (max-width: 600px) {
  .review-stats {
    grid-template-columns: repeat(2, 1fr);
  }
}
</style>

<script setup>
import { formatHours } from "@/store/features/workload/Workload.js";
import { avatarColor, initials, timeAgo } from "@/views/pages/task/task/taskDisplay.js";
import TimesheetReviewDialog from "@/views/pages/time-tracking/TimesheetReviewDialog.vue";
import { timesheetState, weekRange } from "@/views/pages/time-tracking/timesheetDisplay.js";

/**
 * Weeks of the people the user approves: their own supervised departments
 * and teams, or everyone in their companies with all-timesheet access.
 */
const VIEWS = [
  { value: "submitted", title: "Waiting", icon: "tabler-inbox" },
  { value: "approved", title: "Approved", icon: "tabler-circle-check" },
  { value: "rejected", title: "Sent back", icon: "tabler-arrow-back-up" },
  { value: "all", title: "All", icon: "tabler-list" },
];
const view = ref("submitted");
const page = ref(1);
const sheets = ref({ data: [], meta: null });
const isLoading = ref(false);
const reviewId = ref(null);

const load = async () => {
  isLoading.value = true;
  try {
    sheets.value = await $api("/time-tracking/timesheets/approvals", {
      query: { "status[]": view.value === "all" ? undefined : view.value, page: page.value, paginate: 25 },
    });
  } finally {
    isLoading.value = false;
  }
};
watch(view, () => {
  page.value = 1;
  load();
});
onMounted(load);

const waitingHint = computed(() => {
  if (view.value !== "submitted" || !sheets.value.meta) return null;
  const count = sheets.value.meta.total;

  return count ? `${count} week${count === 1 ? "" : "s"} waiting for your decision` : "Nothing waiting for you";
});
</script>

<template>
  <div>
    <PageHeader title="Timesheet approvals" :subtitle="waitingHint ?? 'Weeks submitted by the people you approve'">
      <div class="segmented" role="tablist" aria-label="Approval views">
        <button
          v-for="item in VIEWS"
          :key="item.value"
          type="button"
          role="tab"
          :aria-selected="view === item.value"
          :class="{ 'is-active': view === item.value }"
          @click="view = item.value"
        >
          <VIcon :icon="item.icon" size="15" class="me-1" />{{ item.title }}
        </button>
      </div>
    </PageHeader>

    <VCard>
      <VProgressLinear v-if="isLoading" indeterminate color="primary" height="2" />
      <VTable v-if="sheets.data.length" class="approvals-table">
        <thead>
          <tr>
            <th>Person</th>
            <th>Week</th>
            <th class="text-end">Hours</th>
            <th>Submitted</th>
            <th>Status</th>
            <th />
          </tr>
        </thead>
        <tbody>
          <tr v-for="sheet in sheets.data" :key="sheet.id" class="cursor-pointer" @click="reviewId = sheet.id">
            <td>
              <div class="d-flex align-center gap-3 py-2">
                <VAvatar size="32" :color="avatarColor(sheet.employee?.id)" variant="tonal">
                  <span class="text-caption font-weight-medium">{{ initials(sheet.employee?.name) }}</span>
                </VAvatar>
                <div class="min-w-0">
                  <div class="font-weight-medium text-high-emphasis">{{ sheet.employee?.name }}</div>
                  <div class="text-caption text-medium-emphasis">{{ sheet.department ?? sheet.employee?.code }}</div>
                </div>
              </div>
            </td>
            <td class="text-body-2 text-no-wrap">{{ weekRange(sheet.week_start) }}</td>
            <td class="text-end font-mono text-body-2">{{ formatHours(sheet.total_minutes) }}</td>
            <td class="text-body-2 text-medium-emphasis text-no-wrap">{{ sheet.submitted_at ? timeAgo(sheet.submitted_at) : "—" }}</td>
            <td>
              <VChip size="small" variant="tonal" :color="timesheetState(sheet.status.value).color" :prepend-icon="timesheetState(sheet.status.value).icon">
                {{ timesheetState(sheet.status.value).title }}
              </VChip>
              <div v-if="sheet.decidedBy && sheet.status.value !== 'submitted'" class="text-caption text-medium-emphasis mt-1">by {{ sheet.decidedBy.name }}</div>
            </td>
            <td class="text-end">
              <VBtn size="small" :variant="sheet.status.value === 'submitted' ? 'flat' : 'text'" @click.stop="reviewId = sheet.id">
                {{ sheet.status.value === "submitted" ? "Review" : "Open" }}
              </VBtn>
            </td>
          </tr>
        </tbody>
      </VTable>
      <div v-else-if="!isLoading" class="text-center pa-10">
        <VAvatar color="success" variant="tonal" size="52" class="mb-3">
          <VIcon :icon="view === 'submitted' ? 'tabler-mood-check' : 'tabler-clock'" size="26" />
        </VAvatar>
        <div class="text-body-1 font-weight-medium">{{ view === "submitted" ? "You are all caught up" : "No weeks here" }}</div>
        <div class="text-body-2 text-medium-emphasis">Weeks appear when people you approve submit them.</div>
      </div>
      <TablePagination
        v-if="sheets.meta && sheets.data.length"
        :last-page="sheets.meta.last_page"
        :page="sheets.meta.current_page"
        :items-per-page="sheets.meta.per_page"
        :total-items="sheets.meta.total"
        @update:page="(value) => { page = value; load(); }"
      />
    </VCard>

    <TimesheetReviewDialog v-model:sheet-id="reviewId" @changed="load" />
  </div>
</template>

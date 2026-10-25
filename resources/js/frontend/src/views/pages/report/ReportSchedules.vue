<script setup>
import { browserTimezone } from "@/views/pages/meeting/meeting/meetingDisplay.js";
import { formatDateTime } from "@/views/pages/task/task/taskDisplay.js";

/**
 * The user's scheduled report emails. A new schedule starts from the report
 * and filters on screen; each email is built with the user's own access.
 */
const props = defineProps({
  report: { type: String, required: true },
  reportTitle: { type: String, required: true },
  filters: { type: Object, default: () => ({}) },
  titles: { type: Object, required: true },
});
const isOpen = defineModel({ type: Boolean, default: false });
const emit = defineEmits(["count"]);

const PERIODS = [
  { value: "last_7_days", title: "Last 7 days" },
  { value: "last_week", title: "Last week" },
  { value: "week_to_date", title: "This week so far" },
  { value: "last_30_days", title: "Last 30 days" },
  { value: "last_month", title: "Last month" },
  { value: "month_to_date", title: "This month so far" },
];
const WEEKDAYS = ["Sunday", "Monday", "Tuesday", "Wednesday", "Thursday", "Friday", "Saturday"].map((title, value) => ({ value, title }));
const MONTH_DAYS = Array.from({ length: 28 }, (_, index) => ({ value: index + 1, title: String(index + 1) }));

const schedules = ref([]);
const isLoading = ref(false);
const form = reactive({});
const errors = ref({});
const isSaving = ref(false);
const editingId = ref(null);
const showForm = ref(false);

const load = async () => {
  isLoading.value = true;
  try {
    schedules.value = (await $api("/reports/schedules")).data;
    emit("count", schedules.value.length);
  } finally {
    isLoading.value = false;
  }
};
onMounted(load);

const startNew = () => {
  editingId.value = null;
  errors.value = {};
  Object.assign(form, {
    name: `${props.reportTitle} report`,
    report: props.report,
    period: props.report === "time" || props.report === "estimates" ? "last_week" : "last_30_days",
    frequency: "weekly",
    // Saturday: the first working day (config/workload.php).
    weekday: 6,
    month_day: 1,
    send_time: "09:00",
    timezone: browserTimezone,
    filters: { ...props.filters },
  });
  showForm.value = true;
};
const edit = (schedule) => {
  editingId.value = schedule.id;
  errors.value = {};
  Object.assign(form, { ...schedule, weekday: schedule.weekday ?? 0, month_day: schedule.month_day ?? 1, filters: { ...schedule.filters } });
  showForm.value = true;
};
watch(isOpen, (open) => {
  if (open && !schedules.value.length) startNew();
  if (!open) showForm.value = false;
});

const call = async (method, url, body, onError = null) => {
  try {
    const response = await $api(url, { method, body });
    succesAlert(response.message);
    await load();

    return response;
  } catch (error) {
    if (onError) onError(error);
    else errorAlert(error.data?.message ?? "The schedule could not be updated.");

    return null;
  }
};

const save = async () => {
  isSaving.value = true;
  errors.value = {};
  const body = {
    ...form,
    weekday: form.frequency === "weekly" ? form.weekday : null,
    month_day: form.frequency === "monthly" ? form.month_day : null,
  };
  const response = await call(editingId.value ? "PUT" : "POST", editingId.value ? `/reports/schedules/${editingId.value}` : "/reports/schedules", body, (error) => {
    if (error.status === 422) errors.value = error.data?.errors ?? {};
    else errorAlert(error.data?.message ?? "The schedule could not be saved.");
  });
  isSaving.value = false;
  if (response) showForm.value = false;
};

const cadence = (schedule) => {
  const when = schedule.frequency === "weekly" ? `${WEEKDAYS[schedule.weekday]?.title}s` : `Day ${schedule.month_day} of each month`;

  return `${when} at ${schedule.send_time} (${schedule.timezone})`;
};
const STATUS = {
  sent: { color: "success", icon: "tabler-mail-check", title: "Sent" },
  failed: { color: "error", icon: "tabler-mail-x", title: "Failed" },
  skipped: { color: "warning", icon: "tabler-player-pause", title: "Paused" },
};
const busyId = ref(null);
const run = async (schedule, action) => {
  busyId.value = schedule.id;
  if (action === "send") await call("POST", `/reports/schedules/${schedule.id}/send`);
  else if (action === "toggle") await call("PUT", `/reports/schedules/${schedule.id}`, { is_active: !schedule.is_active });
  else await call("DELETE", `/reports/schedules/${schedule.id}`);
  busyId.value = null;
};
</script>

<template>
  <VDialog v-model="isOpen" max-width="680" scrollable>
    <VCard>
      <VCardItem>
        <VCardTitle>Scheduled reports</VCardTitle>
        <VCardSubtitle>Emailed to you with the full report as a CSV. Each email shows only what you can see when it is sent.</VCardSubtitle>
        <template #append>
          <IconBtn aria-label="Close" @click="isOpen = false"><VIcon icon="tabler-x" /></IconBtn>
        </template>
      </VCardItem>
      <VDivider />

      <VCardText class="pa-0">
        <VProgressLinear v-if="isLoading" indeterminate height="2" color="primary" />

        <VForm v-if="showForm" class="schedule-form" @submit.prevent="save">
          <div class="text-body-2 font-weight-medium mb-3">{{ editingId ? "Edit schedule" : "New schedule" }}</div>
          <VRow dense>
            <VCol cols="12" sm="7">
              <AppTextField v-model="form.name" label="Name" maxlength="100" :error-messages="errors.name" />
            </VCol>
            <VCol cols="12" sm="5">
              <AppSelect v-model="form.report" label="Report" :items="Object.entries(props.titles).map(([value, title]) => ({ value, title }))" :error-messages="errors.report" />
            </VCol>
            <VCol cols="12" sm="4">
              <AppSelect v-model="form.period" label="Covering" :items="PERIODS" :error-messages="errors.period" />
            </VCol>
            <VCol cols="12" sm="3">
              <AppSelect v-model="form.frequency" label="Send" :items="[{ value: 'weekly', title: 'Weekly' }, { value: 'monthly', title: 'Monthly' }]" />
            </VCol>
            <VCol cols="6" sm="3">
              <AppSelect v-if="form.frequency === 'weekly'" v-model="form.weekday" label="On" :items="WEEKDAYS" :error-messages="errors.weekday" />
              <AppSelect v-else v-model="form.month_day" label="On day" :items="MONTH_DAYS" :error-messages="errors.month_day" />
            </VCol>
            <VCol cols="6" sm="2">
              <AppTextField v-model="form.send_time" label="At" type="time" :error-messages="errors.send_time" />
            </VCol>
          </VRow>
          <p class="text-caption text-medium-emphasis mt-2 mb-0">
            Times are in {{ form.timezone }}.<template v-if="Object.values(form.filters ?? {}).some((value) => value !== null && value !== undefined)"> The current project and grouping filters are kept.</template>
          </p>
          <div class="d-flex justify-end gap-2 mt-4">
            <VBtn variant="text" @click="schedules.length ? (showForm = false) : (isOpen = false)">Cancel</VBtn>
            <VBtn type="submit" variant="flat" prepend-icon="tabler-calendar-time" :loading="isSaving">{{ editingId ? "Save" : "Schedule" }}</VBtn>
          </div>
        </VForm>
        <VDivider v-if="showForm && schedules.length" />

        <div v-for="schedule in schedules" :key="schedule.id" class="schedule-row" :class="{ 'is-paused': !schedule.is_active }">
          <VAvatar :color="schedule.is_active ? 'primary' : 'secondary'" variant="tonal" rounded size="36">
            <VIcon :icon="schedule.is_active ? 'tabler-calendar-time' : 'tabler-player-pause'" size="20" />
          </VAvatar>
          <div class="min-w-0 flex-grow-1">
            <div class="font-weight-medium text-truncate">{{ schedule.name }}</div>
            <div class="text-caption text-medium-emphasis">
              {{ props.titles[schedule.report] }} · {{ schedule.period_label }} · {{ cadence(schedule) }}
            </div>
            <div class="text-caption d-flex flex-wrap align-center gap-2 mt-1">
              <span v-if="schedule.is_active && schedule.next_run_at" class="text-medium-emphasis">Next {{ formatDateTime(schedule.next_run_at) }}</span>
              <span v-else class="text-medium-emphasis">Paused</span>
              <span v-if="schedule.last_status" :class="`text-${STATUS[schedule.last_status].color}`">
                <VIcon :icon="STATUS[schedule.last_status].icon" size="13" /> {{ STATUS[schedule.last_status].title }} {{ formatDateTime(schedule.last_run_at) }}
                <VTooltip v-if="schedule.last_error" activator="parent">{{ schedule.last_error }}</VTooltip>
              </span>
            </div>
          </div>
          <VBtn size="small" variant="text" :loading="busyId === schedule.id" @click="run(schedule, 'send')">Send now</VBtn>
          <VMenu location="bottom end">
            <template #activator="{ props: menuProps }">
              <IconBtn v-bind="menuProps" size="small" :aria-label="`More for ${schedule.name}`"><VIcon icon="tabler-dots" size="18" /></IconBtn>
            </template>
            <VList density="compact" min-width="170">
              <VListItem prepend-icon="tabler-pencil" title="Edit" @click="edit(schedule)" />
              <VListItem :prepend-icon="schedule.is_active ? 'tabler-player-pause' : 'tabler-player-play'" :title="schedule.is_active ? 'Pause' : 'Resume'" @click="run(schedule, 'toggle')" />
              <VListItem prepend-icon="tabler-trash" title="Delete" base-color="error" @click="run(schedule, 'delete')" />
            </VList>
          </VMenu>
        </div>
        <div v-if="!schedules.length && !showForm && !isLoading" class="text-center text-medium-emphasis pa-8">No scheduled reports yet.</div>
      </VCardText>

      <template v-if="!showForm">
        <VDivider />
        <VCardActions class="px-6 py-4">
          <span class="text-caption text-medium-emphasis">New schedules start from the {{ props.reportTitle.toLowerCase() }} report and filters on screen.</span>
          <VSpacer />
          <VBtn variant="flat" prepend-icon="tabler-plus" @click="startNew">New schedule</VBtn>
        </VCardActions>
      </template>
    </VCard>
  </VDialog>
</template>

<style scoped>
.schedule-form {
  background: rgba(var(--v-theme-on-surface), 0.02);
  padding-block: 16px;
  padding-inline: 24px;
}

.schedule-row {
  display: flex;
  align-items: center;
  border-block-end: 1px solid var(--wm-line);
  gap: 12px;
  padding-block: 12px;
  padding-inline: 24px;
}

.schedule-row:last-child {
  border-block-end: none;
}

.schedule-row.is-paused {
  opacity: 0.7;
}
</style>

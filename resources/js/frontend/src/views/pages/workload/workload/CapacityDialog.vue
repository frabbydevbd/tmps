<script setup>
import { usePermissionStore } from "@/store/Permission.js";
import { WEEKDAYS, describeWorkingDays, formatHours, useWorkloadStore } from "@/store/features/workload/Workload.js";

const permission = usePermissionStore();
const canEdit = computed(() => !!permission.getPermission.workload?.edit);

const workloadStore = useWorkloadStore();
const form = computed(() => workloadStore.form);
const capacity = computed(() => workloadStore.capacity);
const employee = computed(() => workloadStore.capacityEmployee);

const isOpen = computed({
  get: () => workloadStore.isCapacityDialogVisible,
  set: (value) => {
    if (!value) workloadStore.closeCapacity();
  },
});

const weeklyHours = computed(() => formatHours(Math.round(Number(form.value.daily_hours || 0) * 60) * (form.value.working_days?.length ?? 0)));

const toggleDay = (day) => {
  const days = form.value.working_days ?? [];
  form.value.working_days = days.includes(day) ? days.filter((value) => value !== day) : [...days, day];
};

const today = new Date();
const todayString = `${today.getFullYear()}-${String(today.getMonth() + 1).padStart(2, "0")}-${String(today.getDate()).padStart(2, "0")}`;
const currentRecordId = computed(() =>
  capacity.value.records.find((record) => record.effective_from <= todayString)?.id ?? null,
);

const longDate = (value) => new Date(`${value}T00:00:00`).toLocaleDateString(undefined, { day: "numeric", month: "short", year: "numeric" });
const recordLabel = (record) => `${formatHours(record.daily_minutes)} a day · ${formatHours(record.weekly_minutes)} a week`;
</script>

<template>
  <VDialog v-model="isOpen" scrollable :width="$vuetify.display.smAndDown ? 'auto' : 640">
    <DialogCloseBtn @click="workloadStore.closeCapacity()" />
    <VCard :title="employee ? `Capacity · ${employee.name}` : 'Capacity'" subtitle="How much this person can work. Each change starts from a date, so earlier periods keep their capacity.">
      <VCardText>
        <div v-if="capacity.current" class="current-box mb-5">
          <div class="text-caption text-medium-emphasis mb-1">APPLIES TODAY</div>
          <div class="text-h6">{{ formatHours(capacity.current.weekly_minutes) }} a week</div>
          <div class="text-body-2 text-medium-emphasis">
            {{ formatHours(capacity.current.daily_minutes) }} a day · {{ describeWorkingDays(capacity.current.working_days) }}
            <template v-if="capacity.current.is_default"> · organization default</template>
          </div>
        </div>

        <VForm v-if="workloadStore.isCapacityFormVisible" class="form-box mb-5" @submit.prevent="workloadStore.saveCapacity()">
          <div class="text-subtitle-2 mb-3">{{ form.id ? "Edit capacity" : "New capacity" }}</div>
          <VRow>
            <VCol cols="12" sm="6">
              <AppDateTimePicker
                v-model="form.effective_from"
                label="Starts on"
                placeholder="Select a date"
                :config="{ dateFormat: 'Y-m-d' }"
                :error-messages="form.errors.get('effective_from')"
              />
            </VCol>
            <VCol cols="12" sm="6">
              <AppTextField
                v-model="form.daily_hours"
                label="Hours per working day"
                type="number"
                min="0"
                max="24"
                step="0.5"
                :hint="`${weeklyHours} a week`"
                persistent-hint
                :error-messages="form.errors.get('daily_minutes')"
              />
            </VCol>
            <VCol cols="12">
              <div class="text-body-2 mb-2">Working days</div>
              <div class="d-flex flex-wrap gap-2">
                <VChip
                  v-for="day in WEEKDAYS"
                  :key="day.value"
                  :color="form.working_days?.includes(day.value) ? 'primary' : undefined"
                  :variant="form.working_days?.includes(day.value) ? 'tonal' : 'outlined'"
                  :aria-pressed="form.working_days?.includes(day.value)"
                  @click="toggleDay(day.value)"
                >
                  {{ day.short }}
                </VChip>
              </div>
              <div v-if="form.errors.get('working_days')" class="text-caption text-error mt-1">{{ form.errors.get("working_days") }}</div>
            </VCol>
            <VCol cols="12">
              <AppTextField
                v-model="form.note"
                label="Note (optional)"
                placeholder="e.g. Part time while studying, on leave, new contract"
                :error-messages="form.errors.get('note')"
              />
            </VCol>
          </VRow>
          <div class="d-flex justify-end gap-2 mt-4">
            <VBtn variant="outlined" @click="workloadStore.isCapacityFormVisible = false">Cancel</VBtn>
            <VBtn type="submit" :loading="form.busy" :disabled="form.busy">Save</VBtn>
          </div>
        </VForm>

        <div class="d-flex align-center mb-2">
          <div class="text-caption text-medium-emphasis">HISTORY</div>
          <VSpacer />
          <VBtn v-if="canEdit && !workloadStore.isCapacityFormVisible" size="small" variant="tonal" prepend-icon="tabler-plus" @click="workloadStore.newCapacity()">
            New capacity
          </VBtn>
        </div>

        <VSkeletonLoader v-if="workloadStore.isCapacityLoading && !capacity.records.length" type="list-item-two-line@2" />
        <div v-else-if="!capacity.records.length" class="text-body-2 text-medium-emphasis py-4">
          No capacity recorded yet, so the organization default
          <template v-if="capacity.default">({{ formatHours(capacity.default.daily_minutes) }} a day, {{ describeWorkingDays(capacity.default.working_days) }})</template>
          applies.
        </div>
        <VList v-else density="compact" class="pa-0">
          <VListItem v-for="record in capacity.records" :key="record.id" class="px-0">
            <VListItemTitle class="d-flex align-center gap-2">
              <span class="font-weight-medium">From {{ longDate(record.effective_from) }}</span>
              <VChip v-if="record.id === currentRecordId" size="x-small" color="success" variant="tonal">Current</VChip>
              <VChip v-else-if="record.effective_from > todayString" size="x-small" color="info" variant="tonal">Upcoming</VChip>
            </VListItemTitle>
            <VListItemSubtitle>
              {{ recordLabel(record) }} · {{ describeWorkingDays(record.working_days) }}
              <template v-if="record.note"> · {{ record.note }}</template>
            </VListItemSubtitle>
            <div class="text-caption text-disabled">
              Set by {{ record.updated_by?.name ?? record.created_by?.name ?? "system" }}
            </div>
            <template v-if="canEdit" #append>
              <IconBtn size="small" :aria-label="`Edit capacity from ${record.effective_from}`" @click="workloadStore.editCapacity(record)">
                <VIcon icon="tabler-pencil" size="18" />
              </IconBtn>
              <IconBtn size="small" :aria-label="`Delete capacity from ${record.effective_from}`" @click="workloadStore.deleteCapacity(record)">
                <VIcon icon="tabler-trash" size="18" />
              </IconBtn>
            </template>
          </VListItem>
        </VList>
      </VCardText>
    </VCard>
  </VDialog>
</template>

<style scoped>
.current-box,
.form-box {
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  border-radius: 10px;
  padding: 14px 16px;
}

.form-box {
  background: rgba(var(--v-theme-on-surface), 0.02);
}
</style>

<script setup>
import { useTaskStore } from "@/store/features/task/Task.js";
import { formatDate } from "@/views/pages/task/task/taskDisplay.js";

const props = defineProps({
  modelValue: { type: Boolean, default: false },
  task: { type: Object, default: null },
});

const emit = defineEmits(["update:modelValue"]);

const taskStore = useTaskStore();

const WEEKDAYS = [
  { value: 1, title: "Mon" },
  { value: 2, title: "Tue" },
  { value: 3, title: "Wed" },
  { value: 4, title: "Thu" },
  { value: 5, title: "Fri" },
  { value: 6, title: "Sat" },
  { value: 7, title: "Sun" },
];
const UNITS = { daily: "day", weekly: "week", monthly: "month", yearly: "year" };
const timezones = typeof Intl.supportedValuesOf === "function" ? Intl.supportedValuesOf("timeZone") : ["UTC"];
const browserTimezone = Intl.DateTimeFormat().resolvedOptions().timeZone || "UTC";

const rule = reactive({});
const preview = ref(null);
const previewError = ref(null);
const isSaving = ref(false);
const isExisting = computed(() => !!props.task?.recurrence);

const isoWeekday = (date) => {
  const day = new Date(`${date}T00:00:00`).getDay();

  return day === 0 ? 7 : day;
};

const reset = () => {
  const existing = props.task?.recurrence;
  const start = existing?.start_date ?? props.task?.start_date ?? props.task?.due_date ?? new Date().toISOString().slice(0, 10);
  Object.assign(rule, {
    frequency: existing?.frequency ?? "weekly",
    interval: existing?.interval ?? 1,
    weekdays: existing?.weekdays ?? [isoWeekday(start)],
    month_day: existing?.month_day ?? Number(start.slice(8, 10)),
    timezone: existing?.timezone ?? browserTimezone,
    start_date: start,
    end_type: existing?.end_type ?? "never",
    end_date: existing?.end_date ?? null,
    max_occurrences: existing?.max_occurrences ?? 10,
    generate_when: existing?.generate_when ?? "schedule",
    lead_days: existing?.lead_days ?? 0,
  });
};

const payload = () => ({
  ...rule,
  start_date: isExisting.value ? undefined : rule.start_date,
  weekdays: rule.frequency === "weekly" ? rule.weekdays : null,
  month_day: rule.frequency === "monthly" ? rule.month_day : null,
  end_date: rule.end_type === "until" ? rule.end_date : null,
  max_occurrences: rule.end_type === "count" ? rule.max_occurrences : null,
});

const loadPreview = debounce(async () => {
  if (!props.modelValue || !props.task) return;
  try {
    preview.value = await taskStore.previewRecurrence(props.task, payload());
    previewError.value = null;
  } catch (error) {
    preview.value = null;
    previewError.value = Object.values(error.data?.errors ?? {})[0]?.[0] ?? error.data?.message ?? "Check the settings.";
  }
}, 400);

const toggleWeekday = (day) => {
  rule.weekdays = rule.weekdays.includes(day)
    ? rule.weekdays.filter((value) => value !== day)
    : [...rule.weekdays, day].sort();
};

const save = async () => {
  isSaving.value = true;
  try {
    await taskStore.saveRecurrence(props.task, payload());
    emit("update:modelValue", false);
  } catch {
    // The store already shows why the rule was rejected.
  } finally {
    isSaving.value = false;
  }
};

watch(() => props.modelValue, (open) => {
  if (open) {
    reset();
    loadPreview();
  }
});
watch(rule, () => loadPreview(), { deep: true });
</script>

<template>
  <VDialog
    :model-value="props.modelValue"
    :width="$vuetify.display.smAndDown ? 'auto' : 640"
    scrollable
    @update:model-value="emit('update:modelValue', $event)"
  >
    <DialogCloseBtn @click="emit('update:modelValue', false)" />
    <VCard
      :title="isExisting ? 'Edit repeat settings' : 'Repeat this task'"
      subtitle="Each occurrence is a new task copied from this one."
    >
      <VCardText>
        <div class="text-body-2 text-medium-emphasis mb-2">Repeats</div>
        <VBtnToggle v-model="rule.frequency" mandatory color="primary" variant="outlined" density="comfortable" class="mb-4">
          <VBtn value="daily">Daily</VBtn>
          <VBtn value="weekly">Weekly</VBtn>
          <VBtn value="monthly">Monthly</VBtn>
          <VBtn value="yearly">Yearly</VBtn>
        </VBtnToggle>

        <VRow dense>
          <VCol cols="12" sm="5">
            <AppTextField v-model.number="rule.interval" type="number" min="1" max="99" label="Every">
              <template #append-inner>
                <span class="text-medium-emphasis">{{ UNITS[rule.frequency] }}{{ rule.interval > 1 ? "s" : "" }}</span>
              </template>
            </AppTextField>
          </VCol>
          <VCol v-if="rule.frequency === 'monthly'" cols="12" sm="7">
            <AppTextField
              v-model.number="rule.month_day"
              type="number"
              min="1"
              max="31"
              label="On day of month"
              hint="Months without this day use their last day"
              persistent-hint
            />
          </VCol>
          <VCol v-if="!isExisting" cols="12" sm="7">
            <AppDateTimePicker
              v-model="rule.start_date"
              label="First occurrence (this task)"
              :config="{ dateFormat: 'Y-m-d' }"
            />
          </VCol>
        </VRow>

        <div v-if="rule.frequency === 'weekly'" class="mt-4">
          <div class="text-body-2 text-medium-emphasis mb-2">On</div>
          <div class="d-flex flex-wrap gap-2">
            <VChip
              v-for="day in WEEKDAYS"
              :key="day.value"
              :color="rule.weekdays.includes(day.value) ? 'primary' : undefined"
              :variant="rule.weekdays.includes(day.value) ? 'flat' : 'outlined'"
              @click="toggleWeekday(day.value)"
            >
              {{ day.title }}
            </VChip>
          </div>
        </div>

        <div class="text-body-2 text-medium-emphasis mt-5 mb-1">Ends</div>
        <VRadioGroup v-model="rule.end_type" hide-details>
          <div class="end-row">
            <VRadio value="never" label="Never" />
          </div>
          <div class="end-row">
            <VRadio value="until" label="On" />
            <div class="end-field">
              <AppDateTimePicker
                v-model="rule.end_date"
                :disabled="rule.end_type !== 'until'"
                density="compact"
                placeholder="End date"
                :config="{ dateFormat: 'Y-m-d', minDate: rule.start_date }"
              />
            </div>
          </div>
          <div class="end-row">
            <VRadio value="count" label="After" />
            <div class="end-field end-field--narrow">
              <AppTextField
                v-model.number="rule.max_occurrences"
                :disabled="rule.end_type !== 'count'"
                type="number"
                min="2"
                density="compact"
              />
            </div>
            <span class="text-medium-emphasis">occurrences</span>
          </div>
        </VRadioGroup>

        <div class="text-body-2 text-medium-emphasis mt-5 mb-1">Create the next occurrence</div>
        <VRadioGroup v-model="rule.generate_when" hide-details>
          <VRadio value="schedule">
            <template #label>
              <div>
                <div>On schedule</div>
                <div class="text-caption text-medium-emphasis">Appears on its date whether or not the previous one is done.</div>
              </div>
            </template>
          </VRadio>
          <VRadio value="completion" class="mt-2">
            <template #label>
              <div>
                <div>After the previous one is closed</div>
                <div class="text-caption text-medium-emphasis">Dates missed while it was open are skipped.</div>
              </div>
            </template>
          </VRadio>
        </VRadioGroup>

        <VRow dense class="mt-3">
          <VCol v-if="rule.generate_when === 'schedule'" cols="12" sm="5">
            <AppTextField
              v-model.number="rule.lead_days"
              type="number"
              min="0"
              max="30"
              label="Create days in advance"
            />
          </VCol>
          <VCol cols="12" :sm="rule.generate_when === 'schedule' ? 7 : 12">
            <AppAutocomplete v-model="rule.timezone" :items="timezones" label="Timezone" hint="Decides when “today” starts" persistent-hint />
          </VCol>
        </VRow>

        <VSheet rounded class="bg-var-theme-background pa-4 mt-5">
          <div class="d-flex align-center gap-2 mb-2">
            <VIcon icon="tabler-calendar-repeat" color="primary" />
            <span class="font-weight-medium">{{ preview?.summary ?? "Preview" }}</span>
          </div>
          <div v-if="previewError" class="text-error text-body-2">{{ previewError }}</div>
          <template v-else-if="preview">
            <div class="text-body-2 text-medium-emphasis mb-1">Next dates</div>
            <div class="d-flex flex-wrap gap-2">
              <VChip v-for="date in preview.dates" :key="date" size="small" variant="tonal">
                {{ formatDate(date) }}
              </VChip>
              <span v-if="!preview.dates.length" class="text-body-2 text-medium-emphasis">No more occurrences.</span>
            </div>
          </template>
        </VSheet>
      </VCardText>
      <VDivider />
      <VCardActions class="justify-end px-6 py-4">
        <VBtn variant="outlined" @click="emit('update:modelValue', false)">Cancel</VBtn>
        <VBtn variant="elevated" :loading="isSaving" :disabled="!!previewError" @click="save">
          {{ isExisting ? "Save" : "Start repeating" }}
        </VBtn>
      </VCardActions>
    </VCard>
  </VDialog>
</template>

<style scoped>
.end-row {
  display: flex;
  align-items: center;
  gap: 12px;
  min-block-size: 44px;
}

.end-row > :first-child {
  flex: 0 0 6rem;
}

.end-field {
  inline-size: 12rem;
}

.end-field--narrow {
  inline-size: 6rem;
}
</style>

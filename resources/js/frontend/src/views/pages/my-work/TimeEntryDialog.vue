<script setup>
import ApiCrud from "@/@core/utils/api/ApiCrud";
import { usePermissionStore } from "@/store/Permission.js";
import { parseHours, useMyWorkStore } from "@/store/features/my-work/MyWork.js";
import { addDays, toDateString } from "@/store/features/workload/Workload.js";
import { formatEstimate } from "@/views/pages/task/task/taskDisplay.js";

const store = useMyWorkStore();
const permission = usePermissionStore();
const timePermission = computed(() => permission.getPermission.timeEntry);
const api = new ApiCrud();
const form = computed(() => store.form);

const isOpen = computed({
  get: () => store.isEntryDialogVisible,
  set: (value) => {
    if (!value) store.closeEntry();
  },
});
const isEditing = computed(() => !!form.value.id);
const today = toDateString(new Date());
const minutes = computed(() => parseHours(form.value.hours));
// Days up to the company lock date cannot take new time.
const firstOpenDay = computed(() => (store.week?.locked_until ? addDays(store.week.locked_until, 1) : undefined));

const options = ref([]);
const labelOf = (task) => `${task.code} — ${task.title}`;

const fetchOptions = async (search = "") => {
  const { data } = await api.get("/task/active/tasks", { search_data: search });
  const found = data.data.map((task) => ({ ...task, label: labelOf(task) }));
  // Keep the chosen task listed even when the search no longer matches it.
  const chosen = store.entryTask && !found.some((task) => task.id === store.entryTask.id)
    ? [{ ...store.entryTask, label: labelOf(store.entryTask) }]
    : [];
  options.value = [...chosen, ...found];
};
const searchOptions = debounce((text) => fetchOptions(text ?? ""), 400);

const pickTask = (id) => {
  store.entryTask = options.value.find((task) => task.id === id) ?? null;
};

watch(isOpen, (open) => {
  if (open) fetchOptions();
});

const quickDurations = [0.5, 1, 2, 4];
</script>

<template>
  <VDialog v-model="isOpen" max-width="520">
    <VCard :title="isEditing ? 'Edit time entry' : 'Log time'">
      <VForm @submit.prevent="store.saveEntry()">
        <VCardText class="d-flex flex-column gap-4">
          <AppAutocomplete
            v-model="form.task_id"
            :items="options"
            item-title="label"
            item-value="id"
            label="Task"
            placeholder="Search by code or title"
            no-filter
            autofocus
            :error-messages="form.errors.get('task_id')"
            @update:search="searchOptions"
            @update:model-value="pickTask"
          />

          <div class="d-flex flex-wrap gap-4">
            <AppDateTimePicker
              v-model="form.work_date"
              label="Date"
              :config="{ dateFormat: 'Y-m-d', maxDate: today, minDate: isEditing ? undefined : firstOpenDay }"
              :error-messages="form.errors.get('work_date')"
              class="flex-grow-1"
              style="min-inline-size: 160px;"
            />
            <AppTextField
              v-model="form.hours"
              label="Hours"
              hint="1.5 or 1:30"
              persistent-hint
              :error-messages="form.errors.get('minutes')"
              style="max-inline-size: 140px;"
            />
          </div>

          <div class="d-flex flex-wrap align-center gap-2">
            <VChip
              v-for="hours in quickDurations"
              :key="hours"
              size="small"
              :variant="minutes === hours * 60 ? 'flat' : 'tonal'"
              :color="minutes === hours * 60 ? 'primary' : undefined"
              @click="form.hours = hours"
            >
              {{ formatEstimate(hours * 60) }}
            </VChip>
            <span v-if="minutes > 0" class="text-caption text-medium-emphasis ms-auto">= {{ formatEstimate(minutes) }}</span>
          </div>

          <AppTextarea
            v-model="form.description"
            label="What did you work on?"
            rows="2"
            auto-grow
            counter="500"
            :error-messages="form.errors.get('description')"
          />

          <VSwitch v-model="form.is_billable" label="Billable" color="primary" hide-details />
        </VCardText>

        <VCardActions class="px-6 pb-5">
          <VBtn
            v-if="isEditing && timePermission?.delete"
            color="error"
            variant="text"
            prepend-icon="tabler-trash"
            @click="store.deleteEntry({ id: form.id })"
          >
            Delete
          </VBtn>
          <VSpacer />
          <VBtn variant="tonal" color="secondary" @click="store.closeEntry()">Cancel</VBtn>
          <VBtn type="submit" :loading="form.busy" :disabled="!form.task_id || minutes <= 0">
            {{ isEditing ? "Save" : "Log time" }}
          </VBtn>
        </VCardActions>
      </VForm>
    </VCard>
  </VDialog>
</template>

<script setup>
import { addDays, toDateString } from "@/store/features/workload/Workload.js";
import { formatDate, formatDateTime } from "@/views/pages/task/task/taskDisplay.js";

/**
 * A lock date per company: time on or before it cannot be logged, changed
 * or deleted. Each change is kept, so a payroll close can be traced.
 */
const companies = ref([]);
const isLoading = ref(false);
const editing = ref(null);
const form = reactive({ locked_until: null, reason: "" });
const errors = ref({});
const isSaving = ref(false);
const yesterday = addDays(toDateString(new Date()), -1);

const load = async () => {
  isLoading.value = true;
  try {
    companies.value = (await $api("/time-tracking/locks")).data;
  } finally {
    isLoading.value = false;
  }
};
onMounted(load);

const edit = (row) => {
  editing.value = row.company.id;
  form.locked_until = row.locked_until ?? yesterday;
  form.reason = "";
  errors.value = {};
};

const save = async (companyId, lockedUntil) => {
  isSaving.value = true;
  errors.value = {};
  try {
    const response = await $api("/time-tracking/locks", {
      method: "POST",
      body: { company_id: companyId, locked_until: lockedUntil, reason: form.reason.trim() || null },
    });
    companies.value = response.data;
    editing.value = null;
    succesAlert(response.message);
  } catch (error) {
    if (error.status === 422) errors.value = error.data?.errors ?? {};
    else errorAlert(error.data?.message ?? "The lock date could not be saved.");
  } finally {
    isSaving.value = false;
  }
};
</script>

<template>
  <div>
    <PageHeader title="Time locks" subtitle="Close a period so time on or before the lock date cannot be logged, changed or deleted" />

    <VProgressLinear v-if="isLoading && !companies.length" indeterminate color="primary" height="2" />
    <div class="lock-grid">
      <VCard v-for="row in companies" :key="row.company.id">
        <VCardItem>
          <template #prepend>
            <VAvatar :color="row.locked_until ? 'primary' : 'secondary'" variant="tonal" rounded>
              <VIcon :icon="row.locked_until ? 'tabler-lock' : 'tabler-lock-open'" />
            </VAvatar>
          </template>
          <VCardTitle>{{ row.company.name }}</VCardTitle>
          <VCardSubtitle>
            <template v-if="row.locked_until">Locked up to <strong class="text-high-emphasis">{{ formatDate(row.locked_until) }}</strong></template>
            <template v-else>Open: any past day can take time</template>
          </VCardSubtitle>
          <template v-if="editing !== row.company.id" #append>
            <VBtn size="small" variant="tonal" @click="edit(row)">{{ row.locked_until ? "Change" : "Lock a period" }}</VBtn>
          </template>
        </VCardItem>

        <VCardText v-if="editing === row.company.id" class="pt-0">
          <div class="d-flex flex-wrap gap-3">
            <AppDateTimePicker
              v-model="form.locked_until"
              label="Lock time up to and including"
              :config="{ dateFormat: 'Y-m-d', maxDate: yesterday }"
              :error-messages="errors.locked_until"
              style="min-inline-size: 200px;"
              class="flex-grow-1"
            />
            <AppTextField v-model="form.reason" label="Reason (optional)" placeholder="e.g. September payroll closed" maxlength="500" class="flex-grow-1" style="min-inline-size: 200px;" />
          </div>
          <div class="d-flex flex-wrap gap-2 mt-4">
            <VBtn v-if="row.locked_until" variant="text" color="error" prepend-icon="tabler-lock-open" :disabled="isSaving" @click="save(row.company.id, null)">Unlock all</VBtn>
            <VSpacer />
            <VBtn variant="text" @click="editing = null">Cancel</VBtn>
            <VBtn prepend-icon="tabler-lock" :loading="isSaving" :disabled="!form.locked_until" @click="save(row.company.id, form.locked_until)">Save lock date</VBtn>
          </div>
        </VCardText>

        <template v-if="row.history.length">
          <VDivider />
          <div class="lock-history">
            <div v-for="(item, index) in row.history" :key="index" class="lock-history__item">
              <VIcon :icon="item.locked_until ? 'tabler-lock' : 'tabler-lock-open'" size="14" class="text-medium-emphasis" />
              <span>
                {{ item.locked_until ? `Locked up to ${formatDate(item.locked_until)}` : "Unlocked" }}
                <span class="text-medium-emphasis">by {{ item.by ?? "someone" }}</span>
                <span v-if="item.reason" class="text-medium-emphasis"> — {{ item.reason }}</span>
              </span>
              <span class="ms-auto text-caption text-medium-emphasis text-no-wrap">{{ formatDateTime(item.at) }}</span>
            </div>
          </div>
        </template>
      </VCard>
    </div>
    <VCard v-if="!isLoading && !companies.length" class="text-center pa-10 text-medium-emphasis">No companies in your access.</VCard>
  </div>
</template>

<style scoped>
.lock-grid {
  display: grid;
  gap: 16px;
  grid-template-columns: repeat(auto-fill, minmax(420px, 1fr));
}

.lock-history {
  padding-block: 10px;
  padding-inline: 20px;
}

.lock-history__item {
  display: flex;
  align-items: center;
  font-size: 12.5px;
  gap: 8px;
  padding-block: 3px;
}

@media (max-width: 600px) {
  .lock-grid {
    grid-template-columns: 1fr;
  }
}
</style>

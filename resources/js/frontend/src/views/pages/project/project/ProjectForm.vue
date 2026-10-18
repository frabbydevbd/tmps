<script setup>
import { useProjectStore } from "@/store/features/project/Project.js";
import EmployeePicker from "@/views/pages/task/task/EmployeePicker.vue";

const emit = defineEmits(["saved"]);

const projectStore = useProjectStore();
const form = computed(() => projectStore.form);
const isEditing = computed(() => !!form.value.id);

const submit = async () => {
  const creating = !isEditing.value;
  const project = await (creating ? projectStore.store() : projectStore.update());
  if (project) emit("saved", project, { created: creating });
};
</script>

<template>
  <VDialog
    v-model="projectStore.dialog"
    persistent
    scrollable
    :width="$vuetify.display.smAndDown ? 'auto' : 720"
  >
    <DialogCloseBtn @click="projectStore.closeDialog()" />
    <VCard
      :title="isEditing ? 'Edit project' : 'New project'"
      :subtitle="isEditing ? 'Changes are saved to the project history.' : 'The company and department come from the manager.'"
    >
      <VForm @submit.prevent="submit">
        <VCardText>
          <VAlert v-if="form.errors.has('error')" type="error" variant="tonal" class="mb-4">
            {{ form.errors.get("error") }}
          </VAlert>
          <VRow>
            <VCol cols="12">
              <AppTextField
                v-model="form.name"
                label="Name"
                placeholder="e.g. Customer self-service portal"
                autofocus
                :error-messages="form.errors.get('name')"
              />
            </VCol>
            <VCol cols="12">
              <AppTextarea
                v-model="form.description"
                label="Description"
                placeholder="Goal, scope and anything the team should know"
                rows="3"
                auto-grow
                :error-messages="form.errors.get('description')"
              />
            </VCol>
          </VRow>

          <div class="form-section">
            <VIcon icon="tabler-users" size="18" />
            People
          </div>
          <VRow>
            <VCol cols="12" md="6">
              <EmployeePicker
                v-model="form.manager_id"
                label="Manager"
                :placeholder="isEditing ? 'Choose a manager' : 'You (default)'"
                :known="projectStore.knownEmployees"
                :clearable="!isEditing"
                :error-messages="form.errors.get('manager_id')"
              />
            </VCol>
            <VCol cols="12" md="6">
              <EmployeePicker
                v-model="form.member_ids"
                label="Members"
                placeholder="People working on the project"
                multiple
                :known="projectStore.knownEmployees"
                :exclude-ids="form.manager_id ? [form.manager_id] : []"
                :error-messages="form.errors.get('member_ids') || form.errors.get('member_ids.0')"
              />
            </VCol>
          </VRow>

          <div class="form-section">
            <VIcon icon="tabler-calendar" size="18" />
            Plan
          </div>
          <VRow>
            <VCol cols="12" md="6">
              <AppDateTimePicker
                v-model="form.planned_start_date"
                label="Planned start"
                placeholder="Select a date"
                clearable
                :config="{ dateFormat: 'Y-m-d' }"
                :error-messages="form.errors.get('planned_start_date')"
              />
            </VCol>
            <VCol cols="12" md="6">
              <AppDateTimePicker
                v-model="form.planned_end_date"
                label="Planned end"
                placeholder="Select a date"
                clearable
                :config="{ dateFormat: 'Y-m-d', minDate: form.planned_start_date || null }"
                :error-messages="form.errors.get('planned_end_date')"
              />
            </VCol>
          </VRow>
        </VCardText>
        <VDivider />
        <VCardActions class="justify-end px-6 py-4">
          <VBtn variant="outlined" @click="projectStore.closeDialog()">Cancel</VBtn>
          <VBtn type="submit" variant="elevated" :loading="form.busy" :disabled="form.busy">
            {{ isEditing ? "Save" : "Create" }}
          </VBtn>
        </VCardActions>
      </VForm>
    </VCard>
  </VDialog>
</template>

<style scoped>
.form-section {
  display: flex;
  align-items: center;
  gap: 8px;
  border-block-start: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  color: rgba(var(--v-theme-on-surface), var(--v-medium-emphasis-opacity));
  font-size: 0.8125rem;
  font-weight: 500;
  letter-spacing: 0.05em;
  margin-block: 24px 12px;
  padding-block-start: 16px;
  text-transform: uppercase;
}
</style>

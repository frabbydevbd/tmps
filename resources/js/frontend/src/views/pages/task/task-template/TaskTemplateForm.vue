<script setup>
import { useCommonStore } from "@/store/Common.js";
import { TASK_PRIORITIES } from "@/store/features/task/Task.js";
import { useTaskTemplateStore } from "@/store/features/task/TaskTemplate.js";
import ChecklistDraftEditor from "@/views/pages/task/task/ChecklistDraftEditor.vue";
import SubtaskDraftEditor from "@/views/pages/task/task/SubtaskDraftEditor.vue";

const templateStore = useTaskTemplateStore();
const form = computed(() => templateStore.form);
const commonStore = useCommonStore();
const companies = computed(() => commonStore.getActiveCompanies);

const estimateHours = computed({
  get: () => (form.value.estimate_minutes ? +(form.value.estimate_minutes / 60).toFixed(2) : null),
  set: (hours) => {
    form.value.estimate_minutes = hours === "" || hours === null ? null : Math.max(1, Math.round(Number(hours) * 60));
  },
});

onMounted(() => commonStore.fetchActiveCompanies());
</script>

<template>
  <VDialog
    v-model="templateStore.dialog"
    persistent
    scrollable
    :width="$vuetify.display.smAndDown ? 'auto' : 900"
  >
    <DialogCloseBtn @click="templateStore.closeDialog()" />
    <VCard
      :title="form.id ? 'Edit template' : 'New template'"
      subtitle="Tasks created from a template start as an editable draft."
    >
      <VForm @submit.prevent="form.id ? templateStore.update() : templateStore.store()">
        <VCardText>
          <VAlert v-if="form.errors.has('error')" type="error" variant="tonal" class="mb-4">
            {{ form.errors.get("error") }}
          </VAlert>
          <VRow>
            <VCol cols="12" md="6">
              <AppTextField
                v-model="form.name"
                label="Template name"
                placeholder="e.g. New joiner onboarding"
                :error-messages="form.errors.get('name')"
              />
            </VCol>
            <VCol cols="12" md="6">
              <AppAutocomplete
                v-model="form.company_id"
                label="Available to"
                placeholder="All companies (shared)"
                clearable
                :items="companies"
                item-title="name"
                item-value="id"
                :hint="form.company_id
                  ? 'Only this company can use it; its tasks are filed under this company.'
                  : 'Everyone can use it; tasks follow the assignee or creator. Needs access to all companies.'"
                persistent-hint
                :error-messages="form.errors.get('company_id')"
              />
            </VCol>
            <VCol cols="12">
              <AppTextField
                v-model="form.description"
                label="When to use it"
                placeholder="Short description shown when picking a template"
                :error-messages="form.errors.get('description')"
              />
            </VCol>
          </VRow>

          <div class="form-section"><VIcon icon="tabler-checklist" size="18" /> Task defaults</div>
          <VRow>
            <VCol cols="12" md="8">
              <AppTextField
                v-model="form.task_title"
                label="Task title"
                :error-messages="form.errors.get('task_title')"
              />
            </VCol>
            <VCol cols="12" md="4">
              <AppSelect
                v-model="form.priority"
                label="Priority"
                :items="TASK_PRIORITIES"
                :error-messages="form.errors.get('priority')"
              />
            </VCol>
            <VCol cols="12">
              <AppTextarea
                v-model="form.task_description"
                label="Description"
                rows="2"
                auto-grow
                :error-messages="form.errors.get('task_description')"
              />
            </VCol>
            <VCol cols="12">
              <AppTextarea
                v-model="form.acceptance_criteria"
                label="Acceptance criteria"
                placeholder="One criterion per line"
                rows="2"
                auto-grow
                :error-messages="form.errors.get('acceptance_criteria')"
              />
            </VCol>
            <VCol cols="12" md="4">
              <AppTextField
                v-model="estimateHours"
                label="Estimate (hours)"
                type="number"
                min="0.25"
                step="0.25"
                :error-messages="form.errors.get('estimate_minutes')"
              />
            </VCol>
            <VCol cols="12" md="4">
              <AppTextField
                v-model.number="form.due_in_days"
                label="Due after (days)"
                type="number"
                min="0"
                hint="Counted from the day the task is created"
                persistent-hint
                :error-messages="form.errors.get('due_in_days')"
              />
            </VCol>
            <VCol cols="12" md="4">
              <AppCombobox
                v-model="form.tags"
                label="Tags"
                multiple
                chips
                closable-chips
                :error-messages="form.errors.get('tags')"
              />
            </VCol>
          </VRow>

          <div class="form-section"><VIcon icon="tabler-list-check" size="18" /> Checklist & subtasks</div>
          <VRow>
            <VCol cols="12" md="5">
              <div class="text-body-2 text-medium-emphasis mb-2">Checklist</div>
              <ChecklistDraftEditor v-model="form.checklist" :errors="form.errors" />
            </VCol>
            <VCol cols="12" md="7">
              <div class="text-body-2 text-medium-emphasis mb-2">Subtasks</div>
              <SubtaskDraftEditor v-model="form.subtasks" due-mode="days" :errors="form.errors" />
            </VCol>
          </VRow>

          <VSwitch
            v-model="form.is_active"
            class="mt-4"
            :label="form.is_active ? 'Active — offered when creating tasks' : 'Inactive — hidden from the picker'"
          />
        </VCardText>
        <VDivider />
        <VCardActions class="justify-end px-6 py-4">
          <VBtn variant="outlined" @click="templateStore.closeDialog()">Cancel</VBtn>
          <VBtn type="submit" variant="elevated" :disabled="form.busy">
            {{ form.id ? "Update" : "Create" }}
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

<script setup>
import { useCommonStore } from "@/store/Common.js";
import { TASK_PRIORITIES, useTaskStore } from "@/store/features/task/Task.js";
import ChecklistDraftEditor from "@/views/pages/task/task/ChecklistDraftEditor.vue";
import EmployeePicker from "@/views/pages/task/task/EmployeePicker.vue";
import SubtaskDraftEditor from "@/views/pages/task/task/SubtaskDraftEditor.vue";

/*
 * Full form for drafts created from a template: everything is prefilled and
 * editable before saving. Day-to-day tasks use the quick-create dialog.
 */
const taskStore = useTaskStore();
const form = computed(() => taskStore.form);

const commonStore = useCommonStore();
const companies = computed(() => commonStore.getActiveCompanies);
// A company template fixes the company; otherwise it comes from the assignee
// or the creator, and is asked for only when that is ambiguous.
const fixedCompany = computed(() => taskStore.draftTemplateCompany);
const needsCompany = computed(
  () => !fixedCompany.value && !form.value.assignee_id && taskStore.createContext?.needs_company,
);

const estimateHours = computed({
  get: () =>
    form.value.estimate_minutes ? +(form.value.estimate_minutes / 60).toFixed(2) : null,
  set: (hours) => {
    form.value.estimate_minutes =
      hours === "" || hours === null ? null : Math.max(1, Math.round(Number(hours) * 60));
  },
});

const storyPoints = computed({
  get: () => form.value.story_points,
  set: (points) => {
    form.value.story_points = points === "" || points === null ? null : Math.max(0, Math.round(Number(points)));
  },
});

const searchTags = debounce((text) => {
  taskStore.fetchTagOptions(form.value.company_id, text ?? "");
}, 400);

watch(
  () => taskStore.dialog,
  async (isOpen) => {
    if (!isOpen) return;
    await taskStore.fetchCreateContext();
    commonStore.fetchActiveCompanies();
    taskStore.fetchTagOptions(form.value.company_id);
  },
);
</script>

<template>
  <v-dialog
    v-model="taskStore.dialog"
    persistent
    scrollable
    :width="$vuetify.display.smAndDown ? 'auto' : 900"
  >
    <DialogCloseBtn @click="taskStore.closeDialog()" />
    <v-card
      :title="taskStore.draftTemplateName ? 'New task from template' : 'New task'"
      subtitle="Review the draft, then press Create."
    >
      <v-form
        @submit.prevent="taskStore.store()"
      >
        <v-card-text>
          <VAlert
            v-if="form.errors.has('error')"
            type="error"
            variant="tonal"
            class="mb-4"
          >
            {{ form.errors.get("error") }}
          </VAlert>
          <VAlert
            v-if="taskStore.draftTemplateName"
            type="info"
            variant="tonal"
            icon="tabler-template"
            class="mb-4"
          >
            Prefilled from the <b>{{ taskStore.draftTemplateName }}</b> template. Change anything
            before saving — nothing is created until you press Create.
          </VAlert>
          <v-row>
            <v-col cols="12">
              <AppTextField
                v-model="form.title"
                label="Title"
                placeholder="What needs to be done?"
                autofocus
                :error-messages="form.errors.get('title')"
              />
            </v-col>
            <v-col cols="12" md="8">
              <AppTextarea
                v-model="form.description"
                label="Description"
                placeholder="Context, links and details that help the assignee"
                rows="3"
                auto-grow
                :error-messages="form.errors.get('description')"
              />
            </v-col>
            <v-col cols="12" md="4">
              <AppSelect
                v-model="form.priority"
                label="Priority"
                :items="TASK_PRIORITIES"
                :error-messages="form.errors.get('priority')"
              >
                <template #selection="{ item }">
                  <VIcon icon="tabler-flag" :color="item.raw.color" size="18" class="me-2" />
                  {{ item.title }}
                </template>
                <template #item="{ props: itemProps, item }">
                  <VListItem v-bind="itemProps">
                    <template #prepend>
                      <VIcon icon="tabler-flag" :color="item.raw.color" size="18" class="me-2" />
                    </template>
                  </VListItem>
                </template>
              </AppSelect>
            </v-col>
            <v-col cols="12">
              <AppCombobox
                v-model="form.tags"
                label="Tags"
                placeholder="Pick existing tags or type a new one and press Enter"
                multiple
                chips
                closable-chips
                :items="taskStore.tagOptions.map((tag) => tag.name)"
                :error-messages="form.errors.get('tags') || form.errors.get('tags.0')"
                @update:search="searchTags"
              />
            </v-col>
            <v-col cols="12">
              <AppTextarea
                v-model="form.acceptance_criteria"
                label="Acceptance criteria"
                placeholder="One criterion per line"
                rows="2"
                auto-grow
                :error-messages="form.errors.get('acceptance_criteria')"
              />
            </v-col>
          </v-row>

          <VAlert
            v-if="fixedCompany"
            type="info"
            variant="tonal"
            density="compact"
            icon="tabler-building"
            class="mt-4"
          >
            This template belongs to <b>{{ fixedCompany.name }}</b>, so the task is filed there.
            People from other companies in your scope can still be assigned.
          </VAlert>
          <AppAutocomplete
            v-if="needsCompany"
            v-model="form.company_id"
            class="mt-4"
            label="Company"
            placeholder="Which company is this for?"
            :items="companies"
            item-title="name"
            item-value="id"
            :error-messages="form.errors.get('company_id')"
          />

          <div class="form-section">
            <VIcon icon="tabler-users" size="18" />
            People
          </div>
          <v-row>
            <v-col cols="12" md="6">
              <EmployeePicker
                v-model="form.assignee_id"
                show-workload
                label="Primary assignee"
                placeholder="Unassigned"
                :error-messages="form.errors.get('assignee_id')"
              />
            </v-col>
            <v-col cols="12" md="6">
              <EmployeePicker
                v-model="form.reviewer_id"
                label="Reviewer"
                placeholder="No review needed"
                :exclude-ids="form.assignee_id ? [form.assignee_id] : []"
                hint="Must approve the task before it can be done"
                persistent-hint
                :error-messages="form.errors.get('reviewer_id')"
              />
            </v-col>
            <v-col cols="12" md="6">
              <EmployeePicker
                v-model="form.member_ids"
                label="Supporting members"
                placeholder="Add people who help"
                multiple
                :exclude-ids="form.assignee_id ? [form.assignee_id] : []"
                :error-messages="form.errors.get('member_ids') || form.errors.get('member_ids.0')"
              />
            </v-col>
            <v-col cols="12" md="6">
              <EmployeePicker
                v-model="form.follower_ids"
                label="Followers"
                placeholder="People to keep informed"
                multiple
                :error-messages="form.errors.get('follower_ids')"
              />
            </v-col>
          </v-row>
          <p class="text-caption text-medium-emphasis mt-2 mb-0">
            Company, branch, department and team are taken from the people you assign.
          </p>

          <div class="form-section">
            <VIcon icon="tabler-calendar" size="18" />
            Schedule
          </div>
          <v-row>
            <v-col cols="12" md="4">
              <AppDateTimePicker
                v-model="form.start_date"
                label="Start date"
                placeholder="Select date"
                clearable
                :config="{ dateFormat: 'Y-m-d' }"
                :error-messages="form.errors.get('start_date')"
              />
            </v-col>
            <v-col cols="12" md="4">
              <AppDateTimePicker
                v-model="form.due_date"
                label="Due date"
                placeholder="Select date"
                clearable
                :config="{ dateFormat: 'Y-m-d', minDate: form.start_date }"
                :error-messages="form.errors.get('due_date')"
              />
            </v-col>
            <v-col cols="6" md="2">
              <AppTextField
                v-model="estimateHours"
                label="Estimate (hours)"
                type="number"
                min="0.25"
                step="0.25"
                placeholder="e.g. 4"
                :error-messages="form.errors.get('estimate_minutes')"
              />
            </v-col>
            <v-col cols="6" md="2">
              <AppTextField
                v-model="storyPoints"
                label="Story points"
                type="number"
                min="0"
                step="1"
                placeholder="e.g. 5"
                :error-messages="form.errors.get('story_points')"
              />
            </v-col>
          </v-row>

          <template v-if="!form.id">
            <div class="form-section">
              <VIcon icon="tabler-list-check" size="18" />
              Checklist & subtasks
            </div>
            <v-row>
              <v-col cols="12" md="5">
                <div class="text-body-2 text-medium-emphasis mb-2">Checklist</div>
                <ChecklistDraftEditor v-model="form.checklist" :errors="form.errors" />
              </v-col>
              <v-col cols="12" md="7">
                <div class="text-body-2 text-medium-emphasis mb-2">
                  Subtasks (created with the same company, branch, department and team)
                </div>
                <SubtaskDraftEditor v-model="form.subtasks" :errors="form.errors" />
              </v-col>
            </v-row>
          </template>
        </v-card-text>
        <VDivider />
        <v-card-actions class="justify-end px-6 py-4">
          <v-btn variant="outlined" @click="taskStore.closeDialog()">
            Cancel
          </v-btn>
          <v-btn type="submit" variant="elevated" :disabled="form.busy">
            Create
          </v-btn>
        </v-card-actions>
      </v-form>
    </v-card>
  </v-dialog>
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

<script setup>
import { useCommonStore } from "@/store/Common.js";
import { TASK_PRIORITIES, useTaskStore } from "@/store/features/task/Task.js";
import ChecklistDraftEditor from "@/views/pages/task/task/ChecklistDraftEditor.vue";
import SubtaskDraftEditor from "@/views/pages/task/task/SubtaskDraftEditor.vue";
import { avatarColor, initials } from "@/views/pages/task/task/taskDisplay.js";
import { computed, onMounted, watch } from "vue";

const taskStore = useTaskStore();
const form = computed(() => taskStore.form);

const commonStore = useCommonStore();
const companies = computed(() => commonStore.getActiveCompanies);
const byCompany = (items) =>
  form.value.company_id
    ? items.filter((item) => item.company_id == form.value.company_id)
    : [];
const branches = computed(() => byCompany(commonStore.getActiveBranches));
const departments = computed(() =>
  byCompany(commonStore.getActiveDepartments),
);
const teams = computed(() =>
  byCompany(commonStore.getActiveTeams).filter(
    (team) =>
      !form.value.department_id ||
      team.department_id == form.value.department_id,
  ),
);

const employeeOptions = computed(() => taskStore.employeeOptions);
const memberOptions = computed(() =>
  employeeOptions.value.filter(
    (employee) => employee.id !== form.value.assignee_id,
  ),
);
const parentOptions = computed(() =>
  taskStore.parentOptions.map((task) => ({
    ...task,
    label: `${task.code} — ${task.title}`,
  })),
);

const employeeProps = (employee) => ({
  title: employee.name,
  subtitle: employee.code,
});

const estimateHours = computed({
  get: () =>
    form.value.estimate_minutes ? +(form.value.estimate_minutes / 60).toFixed(2) : null,
  set: (hours) => {
    form.value.estimate_minutes =
      hours === "" || hours === null ? null : Math.max(1, Math.round(Number(hours) * 60));
  },
});

const searchEmployees = debounce((text) => {
  taskStore.fetchAssignableEmployees(form.value.company_id, text ?? "");
}, 400);

const searchTags = debounce((text) => {
  taskStore.fetchTagOptions(form.value.company_id, text ?? "");
}, 400);

const searchParents = debounce((text) => {
  taskStore.fetchParentOptions(form.value.company_id, text ?? "");
}, 400);

watch(
  () => [taskStore.dialog, form.value.company_id],
  ([isOpen, companyId], previous) => {
    if (!isOpen) return;
    if (!companyId && companies.value.length === 1) {
      form.value.company_id = companies.value[0].id;
      return;
    }
    const [wasOpen, previousCompanyId] = previous ?? [];
    if (wasOpen && previousCompanyId && previousCompanyId !== companyId) {
      Object.assign(form.value, {
        branch_id: null,
        department_id: null,
        team_id: null,
        parent_id: null,
        assignee_id: null,
        member_ids: [],
        follower_ids: [],
      });
    }
    taskStore.fetchAssignableEmployees(companyId);
    taskStore.fetchParentOptions(companyId);
    taskStore.fetchTagOptions(companyId);
  },
);

onMounted(() => {
  commonStore.fetchActiveCompanies();
  commonStore.fetchActiveBranches();
  commonStore.fetchActiveDepartments();
  commonStore.fetchActiveTeams();
});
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
      :title="form.id ? 'Edit task' : (form.parent_id ? 'New subtask' : 'New task')"
      :subtitle="form.id ? undefined : 'Only the title, company and priority are required.'"
    >
      <v-form
        @submit.prevent="form.id ? taskStore.update() : taskStore.store()"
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
            v-if="!form.id && taskStore.draftTemplateName"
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
                :disabled="!form.company_id"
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

          <div class="form-section">
            <VIcon icon="tabler-building" size="18" />
            Organization
          </div>
          <v-row>
            <v-col cols="12" md="6">
              <AppAutocomplete
                v-model="form.company_id"
                label="Company"
                placeholder="Select company"
                :items="companies"
                item-title="name"
                item-value="id"
                :disabled="!!form.id"
                :hint="form.id ? 'The company of an existing task cannot change.' : ''"
                persistent-hint
                :error-messages="form.errors.get('company_id')"
              />
            </v-col>
            <v-col cols="12" md="6">
              <AppAutocomplete
                v-model="form.parent_id"
                label="Parent task"
                placeholder="None (top-level task)"
                clearable
                :items="parentOptions"
                item-title="label"
                item-value="id"
                :disabled="!form.company_id"
                no-data-text="No open tasks in this company"
                :error-messages="form.errors.get('parent_id')"
                @update:search="searchParents"
              />
            </v-col>
            <v-col cols="12" md="4">
              <AppAutocomplete
                v-model="form.branch_id"
                label="Branch"
                placeholder="Any"
                clearable
                :items="branches"
                item-title="name"
                item-value="id"
                :disabled="!form.company_id"
                :error-messages="form.errors.get('branch_id')"
              />
            </v-col>
            <v-col cols="12" md="4">
              <AppAutocomplete
                v-model="form.department_id"
                label="Department"
                placeholder="Any"
                clearable
                :items="departments"
                item-title="name"
                item-value="id"
                :disabled="!form.company_id"
                :error-messages="form.errors.get('department_id')"
              />
            </v-col>
            <v-col cols="12" md="4">
              <AppAutocomplete
                v-model="form.team_id"
                label="Team"
                placeholder="Any"
                clearable
                :items="teams"
                item-title="name"
                item-value="id"
                :disabled="!form.company_id"
                :error-messages="form.errors.get('team_id')"
              />
            </v-col>
          </v-row>

          <div class="form-section">
            <VIcon icon="tabler-users" size="18" />
            People
          </div>
          <v-row>
            <v-col cols="12" md="6">
              <AppAutocomplete
                v-model="form.assignee_id"
                label="Primary assignee"
                placeholder="Unassigned"
                clearable
                :items="employeeOptions"
                :item-props="employeeProps"
                item-value="id"
                :disabled="!form.company_id"
                no-data-text="No active employees you can assign"
                :error-messages="form.errors.get('assignee_id')"
                @update:search="searchEmployees"
              >
                <template #prepend-inner>
                  <VAvatar
                    v-if="form.assignee_id"
                    :color="avatarColor(form.assignee_id)"
                    variant="tonal"
                    size="24"
                  >
                    <span class="text-caption">
                      {{ initials(employeeOptions.find((e) => e.id === form.assignee_id)?.name) }}
                    </span>
                  </VAvatar>
                  <VIcon v-else icon="tabler-user" size="20" />
                </template>
              </AppAutocomplete>
            </v-col>
            <v-col cols="12" md="6">
              <AppAutocomplete
                v-model="form.member_ids"
                label="Supporting members"
                placeholder="Add people who help"
                multiple
                chips
                closable-chips
                :items="memberOptions"
                :item-props="employeeProps"
                item-value="id"
                :disabled="!form.company_id"
                :error-messages="form.errors.get('member_ids') || form.errors.get('member_ids.0')"
                @update:search="searchEmployees"
              />
            </v-col>
            <v-col cols="12">
              <AppAutocomplete
                v-model="form.follower_ids"
                label="Followers"
                placeholder="People to keep informed"
                multiple
                chips
                closable-chips
                :items="employeeOptions"
                :item-props="employeeProps"
                item-value="id"
                :disabled="!form.company_id"
                :error-messages="form.errors.get('follower_ids')"
                @update:search="searchEmployees"
              />
            </v-col>
          </v-row>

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
            <v-col cols="12" md="4">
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
            {{ form.id ? "Update" : "Create" }}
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

<script setup>
import { useCommonStore } from "@/store/Common.js";
import { TASK_PRIORITIES, useTaskStore } from "@/store/features/task/Task.js";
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

const searchEmployees = debounce((text) => {
  taskStore.fetchAssignableEmployees(form.value.company_id, text ?? "");
}, 400);

const searchParents = debounce((text) => {
  taskStore.fetchParentOptions(form.value.company_id, text ?? "");
}, 400);

watch(
  () => [taskStore.dialog, form.value.company_id],
  ([isOpen, companyId], previous) => {
    if (!isOpen) return;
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
    <v-card :title="form.id ? 'Update Task' : 'Create Task'">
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
          <v-row>
            <v-col cols="12">
              <AppTextField
                v-model="form.title"
                label="Title"
                placeholder="What needs to be done?"
                :error-messages="form.errors.get('title')"
              />
            </v-col>
            <v-col cols="12" md="6">
              <AppAutocomplete
                v-model="form.company_id"
                label="Company"
                placeholder="Select company"
                :items="companies"
                item-title="name"
                item-value="id"
                :disabled="!!form.id"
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
                :error-messages="form.errors.get('parent_id')"
                @update:search="searchParents"
              />
            </v-col>
            <v-col cols="12" md="4">
              <AppAutocomplete
                v-model="form.branch_id"
                label="Branch"
                clearable
                :items="branches"
                item-title="name"
                item-value="id"
                :error-messages="form.errors.get('branch_id')"
              />
            </v-col>
            <v-col cols="12" md="4">
              <AppAutocomplete
                v-model="form.department_id"
                label="Department"
                clearable
                :items="departments"
                item-title="name"
                item-value="id"
                :error-messages="form.errors.get('department_id')"
              />
            </v-col>
            <v-col cols="12" md="4">
              <AppAutocomplete
                v-model="form.team_id"
                label="Team"
                clearable
                :items="teams"
                item-title="name"
                item-value="id"
                :error-messages="form.errors.get('team_id')"
              />
            </v-col>
            <v-col cols="12" md="4">
              <AppSelect
                v-model="form.priority"
                label="Priority"
                :items="TASK_PRIORITIES"
                :error-messages="form.errors.get('priority')"
              />
            </v-col>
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
              <AppAutocomplete
                v-model="form.assignee_id"
                label="Primary assignee"
                placeholder="Unassigned"
                clearable
                :items="employeeOptions"
                item-title="name"
                item-value="id"
                :disabled="!form.company_id"
                :error-messages="form.errors.get('assignee_id')"
                @update:search="searchEmployees"
              />
            </v-col>
            <v-col cols="12" md="8">
              <AppAutocomplete
                v-model="form.member_ids"
                label="Supporting members"
                multiple
                chips
                closable-chips
                :items="memberOptions"
                item-title="name"
                item-value="id"
                :disabled="!form.company_id"
                :error-messages="
                  form.errors.get('member_ids') || form.errors.get('member_ids.0')
                "
                @update:search="searchEmployees"
              />
            </v-col>
            <v-col cols="12" md="8">
              <AppAutocomplete
                v-model="form.follower_ids"
                label="Followers"
                multiple
                chips
                closable-chips
                :items="employeeOptions"
                item-title="name"
                item-value="id"
                :disabled="!form.company_id"
                :error-messages="form.errors.get('follower_ids')"
                @update:search="searchEmployees"
              />
            </v-col>
            <v-col cols="12" md="4">
              <AppTextField
                v-model.number="form.estimate_minutes"
                label="Estimate (minutes)"
                type="number"
                min="1"
                :error-messages="form.errors.get('estimate_minutes')"
              />
            </v-col>
            <v-col cols="12">
              <AppTextarea
                v-model="form.description"
                label="Description"
                rows="3"
                auto-grow
                :error-messages="form.errors.get('description')"
              />
            </v-col>
            <v-col cols="12">
              <AppTextarea
                v-model="form.acceptance_criteria"
                label="Acceptance criteria"
                rows="2"
                auto-grow
                :error-messages="form.errors.get('acceptance_criteria')"
              />
            </v-col>
          </v-row>
        </v-card-text>
        <v-card-actions class="justify-end pa-6 pt-0">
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

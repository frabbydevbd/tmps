<script setup>
import { usePermissionStore } from "@/store/Permission.js";
import { TASK_PRIORITIES, useTaskStore } from "@/store/features/task/Task.js";
import { useTaskStatusStore } from "@/store/features/task/TaskStatus.js";

const taskStore = useTaskStore();
const taskStatusStore = useTaskStatusStore();
const permission = usePermissionStore();
const taskPermission = computed(() => permission.getPermission.task);

const ACTIONS = [
  { value: "status", title: "Change status", icon: "tabler-arrows-exchange" },
  { value: "priority", title: "Change priority", icon: "tabler-flag" },
  { value: "assignee", title: "Change assignee", icon: "tabler-user-check" },
  { value: "due_date", title: "Change due date", icon: "tabler-calendar-due" },
  { value: "add_tags", title: "Add tags", icon: "tabler-tag" },
  { value: "remove_tags", title: "Remove tags", icon: "tabler-tag-off" },
  { value: "archive", title: "Archive", icon: "tabler-archive", needsDestroy: true },
  { value: "restore", title: "Restore", icon: "tabler-restore", needsDestroy: true },
];

const action = ref(null);
const isDialogOpen = ref(false);
const isSaving = ref(false);
const result = ref(null);
const values = reactive({});

const availableActions = computed(() =>
  ACTIONS.filter((item) => !item.needsDestroy || taskPermission.value?.delete),
);
const current = computed(() => ACTIONS.find((item) => item.value === action.value));
const selectedTasks = computed(() =>
  (taskStore.tasks?.data ?? []).filter((task) => taskStore.selectedIds.includes(task.id)),
);
const companyIds = computed(() => [...new Set(selectedTasks.value.map((task) => task.company_id))]);
const status = computed(() =>
  taskStatusStore.getActiveTaskStatuses.find((item) => item.id === values.task_status_id),
);
const needsReason = computed(
  () => action.value === "archive" || (action.value === "status" && status.value?.category === "cancelled"),
);
const canSubmit = computed(() => {
  switch (action.value) {
    case "status": return !!values.task_status_id;
    case "priority": return !!values.priority;
    case "add_tags":
    case "remove_tags": return values.tags?.length > 0;
    default: return true;
  }
});

const open = (value) => {
  action.value = value;
  result.value = null;
  Object.assign(values, { task_status_id: null, priority: null, assignee_id: null, due_date: null, tags: [], reason: "" });
  if (value === "assignee" && companyIds.value.length === 1) {
    taskStore.fetchAssignableEmployees(companyIds.value[0]);
  }
  if (["add_tags", "remove_tags"].includes(value)) {
    taskStore.fetchTagOptions(companyIds.value.length === 1 ? companyIds.value[0] : null);
  }
  isDialogOpen.value = true;
};

const payload = () => {
  const keys = {
    status: ["task_status_id", "reason"],
    priority: ["priority"],
    assignee: ["assignee_id"],
    due_date: ["due_date"],
    add_tags: ["tags"],
    remove_tags: ["tags"],
    archive: ["reason"],
    restore: [],
  }[action.value];

  return Object.fromEntries([["action", action.value], ...keys.map((key) => [key, values[key] || (key === "tags" ? [] : null)])]);
};

const submit = async () => {
  isSaving.value = true;
  try {
    const response = await taskStore.bulk(payload());
    result.value = response;
    if (!response.data.failed.length) {
      succesAlert(response.message);
      isDialogOpen.value = false;
      taskStore.selectedIds = [];
    } else {
      taskStore.selectedIds = response.data.failed.map((failure) => failure.id).filter((id) => taskStore.selectedIds.includes(id));
    }
  } catch {
    // The store already shows the error.
  } finally {
    isSaving.value = false;
  }
};
</script>

<template>
  <VExpandTransition>
    <div v-if="taskStore.selectedIds.length" class="bulk-bar d-flex flex-wrap align-center gap-3 px-4 py-3">
      <VIcon icon="tabler-checkbox" color="primary" />
      <span class="font-weight-medium">{{ taskStore.selectedIds.length }} selected</span>
      <VBtn variant="text" size="small" @click="taskStore.selectedIds = []">Clear</VBtn>
      <VSpacer />
      <VMenu>
        <template #activator="{ props: menuProps }">
          <VBtn v-bind="menuProps" size="small" append-icon="tabler-chevron-down">Bulk actions</VBtn>
        </template>
        <VList density="compact">
          <VListItem
            v-for="item in availableActions"
            :key="item.value"
            :prepend-icon="item.icon"
            :title="item.title"
            @click="open(item.value)"
          />
        </VList>
      </VMenu>
    </div>
  </VExpandTransition>

  <VDialog v-model="isDialogOpen" :width="$vuetify.display.smAndDown ? 'auto' : 520">
    <DialogCloseBtn @click="isDialogOpen = false" />
    <VCard :title="current?.title" :subtitle="`${taskStore.selectedIds.length} task(s) selected`">
      <VCardText>
        <template v-if="!result">
          <AppSelect
            v-if="action === 'status'"
            v-model="values.task_status_id"
            label="New status"
            :items="taskStatusStore.getActiveTaskStatuses"
            item-title="name"
            item-value="id"
          />
          <AppSelect v-if="action === 'priority'" v-model="values.priority" label="New priority" :items="TASK_PRIORITIES" />
          <template v-if="action === 'assignee'">
            <AppAutocomplete
              v-if="companyIds.length === 1"
              v-model="values.assignee_id"
              label="New primary assignee"
              placeholder="Leave empty to unassign"
              clearable
              :items="taskStore.assignableEmployees"
              item-title="name"
              item-value="id"
            />
            <VAlert v-else type="warning" variant="tonal">
              Select tasks from a single company to change their assignee.
            </VAlert>
          </template>
          <AppDateTimePicker
            v-if="action === 'due_date'"
            v-model="values.due_date"
            label="New due date"
            placeholder="Leave empty to clear"
            clearable
            :config="{ dateFormat: 'Y-m-d' }"
          />
          <AppCombobox
            v-if="action === 'add_tags' || action === 'remove_tags'"
            v-model="values.tags"
            label="Tags"
            multiple
            chips
            closable-chips
            :items="taskStore.tagOptions.map((tag) => tag.name)"
          />
          <AppTextarea
            v-if="needsReason || action === 'status'"
            v-model="values.reason"
            class="mt-4"
            rows="2"
            :label="needsReason ? 'Reason' : 'Reason (needed when reopening)'"
          />
          <p v-if="action === 'restore'" class="mb-0">Restore the selected archived tasks?</p>
        </template>

        <template v-else>
          <VAlert type="warning" variant="tonal" class="mb-3">{{ result.message }}</VAlert>
          <VList density="compact" class="py-0">
            <VListItem v-for="failure in result.data.failed" :key="failure.id" class="px-0">
              <template #prepend>
                <VIcon icon="tabler-alert-circle" color="error" class="me-2" />
              </template>
              <VListItemTitle>{{ failure.code ?? `#${failure.id}` }}</VListItemTitle>
              <VListItemSubtitle class="text-wrap">{{ failure.message }}</VListItemSubtitle>
            </VListItem>
          </VList>
          <p class="text-body-2 text-medium-emphasis mt-3 mb-0">
            The tasks that failed are still selected so you can fix and retry them.
          </p>
        </template>
      </VCardText>
      <VDivider />
      <VCardActions class="justify-end px-6 py-4">
        <template v-if="!result">
          <VBtn variant="outlined" @click="isDialogOpen = false">Cancel</VBtn>
          <VBtn
            variant="elevated"
            :color="action === 'archive' ? 'error' : 'primary'"
            :loading="isSaving"
            :disabled="!canSubmit || (action === 'assignee' && companyIds.length !== 1)"
            @click="submit"
          >
            Apply to {{ taskStore.selectedIds.length }}
          </VBtn>
        </template>
        <VBtn v-else variant="elevated" @click="isDialogOpen = false">Close</VBtn>
      </VCardActions>
    </VCard>
  </VDialog>
</template>

<style scoped>
.bulk-bar {
  background: rgba(var(--v-theme-primary), 0.08);
  border-block-end: 1px solid rgba(var(--v-theme-primary), 0.2);
}
</style>

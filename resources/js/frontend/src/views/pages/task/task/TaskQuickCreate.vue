<script setup>
import { useCommonStore } from "@/store/Common.js";
import { TASK_PRIORITIES, priorityColor, useTaskStore } from "@/store/features/task/Task.js";
import EmployeePicker from "@/views/pages/task/task/EmployeePicker.vue";

const taskStore = useTaskStore();
const commonStore = useCommonStore();
const router = useRouter();

const parent = computed(() => taskStore.quickCreateParent);
const context = computed(() => taskStore.createContext);
const companies = computed(() => commonStore.getActiveCompanies);

const blank = () => ({
  title: "",
  description: "",
  assignee_id: null,
  priority: 2,
  due_date: null,
  company_id: null,
});
const form = reactive(blank());
const errors = ref({});
const isSaving = ref(false);
const showDescription = ref(false);
const createAnother = ref(false);
const created = ref([]);
const titleField = ref(null);

const needsCompany = computed(() => !parent.value && !form.assignee_id && context.value?.needs_company);
const whereItGoes = computed(() => {
  if (parent.value) return `Subtask of ${parent.value.code}`;
  if (form.assignee_id) return "Filed under the assignee's company, branch, department and team";
  const own = context.value?.employee;
  if (own) {
    return `Filed under your unit: ${[own.department?.name, own.team?.name, own.company?.name].filter(Boolean).join(" · ")}`;
  }
  if (context.value?.default_company) {
    return `Filed under ${context.value.default_company.name}`;
  }

  return "Pick an assignee, or choose which company this is for";
});

const close = () => {
  taskStore.isQuickCreateOpen = false;
};

const submit = async () => {
  if (!form.title.trim() || isSaving.value) return;
  isSaving.value = true;
  errors.value = {};
  try {
    const task = await taskStore.quickCreate(
      {
        title: form.title.trim(),
        description: form.description || null,
        assignee_id: form.assignee_id,
        priority: form.priority,
        due_date: form.due_date || null,
        company_id: needsCompany.value ? form.company_id : undefined,
      },
      parent.value,
    );

    if (createAnother.value) {
      created.value = [task, ...created.value].slice(0, 5);
      form.title = "";
      form.description = "";
      nextTick(() => titleField.value?.focus());
    } else {
      close();
      if (!parent.value) {
        router.push({ name: "task-task-id", params: { id: task.id } });
      } else {
        succesAlert(`${task.code} created.`);
      }
    }
  } catch (error) {
    errors.value = error.data?.errors ?? { title: [error.data?.message ?? "Could not create the task."] };
  } finally {
    isSaving.value = false;
  }
};

watch(
  () => taskStore.isQuickCreateOpen,
  async (open) => {
    if (!open) return;
    Object.assign(form, blank());
    errors.value = {};
    created.value = [];
    showDescription.value = false;
    await taskStore.fetchCreateContext();
    if (context.value?.needs_company) commonStore.fetchActiveCompanies();
  },
);
</script>

<template>
  <VDialog
    v-model="taskStore.isQuickCreateOpen"
    :width="$vuetify.display.smAndDown ? 'auto' : 640"
    :fullscreen="$vuetify.display.xs"
  >
    <DialogCloseBtn @click="close" />
    <VCard>
      <VCardItem class="pb-0">
        <VCardTitle>{{ parent ? "Create subtask" : "Create task" }}</VCardTitle>
        <VCardSubtitle class="d-flex align-center gap-1">
          <VIcon icon="tabler-building" size="14" />
          {{ whereItGoes }}
        </VCardSubtitle>
      </VCardItem>

      <VForm @submit.prevent="submit">
        <VCardText>
          <AppTextField
            ref="titleField"
            v-model="form.title"
            placeholder="What needs to be done?"
            autofocus
            class="quick-title mb-3"
            :error-messages="errors.title"
            @keydown.enter.prevent="submit"
          />

          <div class="d-flex flex-wrap gap-3 align-start">
            <div class="flex-grow-1" style="min-inline-size: 14rem">
              <EmployeePicker
                v-model="form.assignee_id"
                show-workload
                placeholder="Assignee (optional)"
                density="compact"
                :error-messages="errors.assignee_id"
              />
            </div>
            <VMenu>
              <template #activator="{ props: menuProps }">
                <VBtn v-bind="menuProps" variant="tonal" :color="priorityColor(form.priority)" prepend-icon="tabler-flag">
                  {{ TASK_PRIORITIES.find((p) => p.value === form.priority)?.title }}
                </VBtn>
              </template>
              <VList density="compact">
                <VListItem v-for="priority in TASK_PRIORITIES" :key="priority.value" @click="form.priority = priority.value">
                  <template #prepend>
                    <VIcon icon="tabler-flag" :color="priority.color" size="18" class="me-2" />
                  </template>
                  <VListItemTitle>{{ priority.title }}</VListItemTitle>
                </VListItem>
              </VList>
            </VMenu>
            <div style="inline-size: 11rem">
              <AppDateTimePicker
                v-model="form.due_date"
                density="compact"
                placeholder="Due date"
                clearable
                :config="{ dateFormat: 'Y-m-d' }"
                :error-messages="errors.due_date"
              />
            </div>
          </div>

          <AppAutocomplete
            v-if="needsCompany"
            v-model="form.company_id"
            class="mt-3"
            label="Company"
            placeholder="Which company is this for?"
            :items="companies"
            item-title="name"
            item-value="id"
            :error-messages="errors.company_id"
          />

          <VBtn
            v-if="!showDescription"
            variant="text"
            size="small"
            class="mt-2 px-1"
            prepend-icon="tabler-align-left"
            @click="showDescription = true"
          >
            Add description
          </VBtn>
          <AppTextarea
            v-else
            v-model="form.description"
            class="mt-3"
            rows="3"
            auto-grow
            autofocus
            placeholder="Details, links, context…"
          />

          <div v-if="created.length" class="mt-4">
            <div class="text-caption text-medium-emphasis mb-1">Created just now</div>
            <div class="d-flex flex-wrap gap-2">
              <VChip
                v-for="task in created"
                :key="task.id"
                size="small"
                color="success"
                variant="tonal"
                prepend-icon="tabler-check"
                :to="{ name: 'task-task-id', params: { id: task.id } }"
              >
                {{ task.code }} · {{ task.title }}
              </VChip>
            </div>
          </div>
        </VCardText>

        <VDivider />
        <VCardActions class="px-6 py-4">
          <VCheckbox v-model="createAnother" label="Create another" density="compact" hide-details />
          <VSpacer />
          <span class="text-caption text-disabled me-2 d-none d-sm-inline">Enter ↵ to create</span>
          <VBtn variant="outlined" @click="close">Cancel</VBtn>
          <VBtn type="submit" variant="elevated" :loading="isSaving" :disabled="!form.title.trim() || (needsCompany && !form.company_id)">
            Create
          </VBtn>
        </VCardActions>
      </VForm>
    </VCard>
  </VDialog>
</template>

<style scoped>
.quick-title :deep(input) {
  font-size: 1.125rem;
  font-weight: 500;
}
</style>

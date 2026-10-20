<script setup>
import { useAuthStore } from "@/store/Auth.js";
import { useProjectStore } from "@/store/features/project/Project.js";
import EmployeePicker from "@/views/pages/task/task/EmployeePicker.vue";
import { formatDate } from "@/views/pages/task/task/taskDisplay.js";
import { useDisplay } from "vuetify";

const emit = defineEmits(["created"]);

const projectStore = useProjectStore();
const authStore = useAuthStore();
const form = computed(() => projectStore.form);
const { smAndDown, width: viewportWidth } = useDisplay();

const STEPS = [
  { number: 1, title: "Basics", fields: ["name", "description"] },
  { number: 2, title: "People", fields: ["manager_id", "member_ids"] },
  { number: 3, title: "Schedule", fields: ["planned_start_date", "planned_end_date"] },
];
const step = ref(1);
const nameTouched = ref(false);
const nameMissing = computed(() => !form.value.name?.trim());

const isOpen = computed({
  get: () => projectStore.dialog,
  set: (value) => {
    if (!value) projectStore.closeDialog();
  },
});

watch(isOpen, (open) => {
  if (open) {
    step.value = 1;
    nameTouched.value = false;
  }
});

const goTo = (number) => {
  if (number > 1 && nameMissing.value) {
    nameTouched.value = true;
    step.value = 1;

    return;
  }
  step.value = number;
};

// Server errors send the user back to the first step that has one.
const stepWithErrors = () =>
  STEPS.find((item) => item.fields.some((field) => form.value.errors.has(field) || form.value.errors.has(`${field}.0`)))?.number;

const submit = async () => {
  if (nameMissing.value) {
    goTo(1);

    return;
  }
  const project = await projectStore.store();
  if (project) emit("created", project);
  else step.value = stepWithErrors() ?? step.value;
};

const next = () => (step.value < STEPS.length ? goTo(step.value + 1) : submit());

const managerLabel = computed(() => (form.value.manager_id ? "the chosen manager" : authStore.user?.name ?? "you"));
const summary = computed(() => {
  const people = 1 + (form.value.member_ids?.length ?? 0);
  const parts = [`${people} ${people === 1 ? "person" : "people"}`];
  if (form.value.planned_end_date) parts.push(`ends ${formatDate(form.value.planned_end_date)}`);

  return parts.join(" · ");
});
</script>

<template>
  <VNavigationDrawer
    v-model="isOpen"
    temporary
    disable-route-watcher
    location="end"
    :width="smAndDown ? viewportWidth : 620"
    class="project-create"
  >
    <div class="d-flex flex-column h-100">
      <div class="d-flex align-center gap-3 px-5 py-4 border-b">
        <div class="flex-grow-1">
          <h5 class="text-h5">Create project</h5>
          <div class="text-body-2 text-medium-emphasis">Step {{ step }} of {{ STEPS.length }} · {{ STEPS[step - 1].title }}</div>
        </div>
        <IconBtn size="small" aria-label="Close" @click="projectStore.closeDialog()">
          <VIcon icon="tabler-x" size="20" />
        </IconBtn>
      </div>

      <div class="steps px-5 py-3 border-b">
        <button
          v-for="item in STEPS"
          :key="item.number"
          type="button"
          class="step"
          :class="{ 'is-current': step === item.number, 'is-done': step > item.number }"
          @click="goTo(item.number)"
        >
          <span class="step__number">
            <VIcon v-if="step > item.number" icon="tabler-check" size="12" />
            <template v-else>{{ item.number }}</template>
          </span>
          {{ item.title }}
        </button>
      </div>

      <VForm class="flex-grow-1 overflow-y-auto pa-5" @submit.prevent="next">
        <VAlert v-if="form.errors.has('error')" type="error" variant="tonal" class="mb-4">
          {{ form.errors.get("error") }}
        </VAlert>

        <div v-if="step === 1" class="d-flex flex-column gap-4">
          <AppTextField
            v-model="form.name"
            label="Project name *"
            placeholder="e.g. Customer self-service portal"
            autofocus
            :error-messages="(nameTouched && nameMissing ? 'Project name is required' : null) || form.errors.get('name')"
            @blur="nameTouched = true"
          />
          <AppTextarea
            v-model="form.description"
            label="Description"
            placeholder="What outcome does this project deliver?"
            rows="4"
            auto-grow
            :error-messages="form.errors.get('description')"
          />
          <AppSelect
            v-if="projectStore.templateOptions.length"
            v-model="form.template_id"
            label="Start from a template"
            placeholder="Blank project"
            clearable
            :items="projectStore.templateOptions"
            item-title="name"
            item-value="id"
            :error-messages="form.errors.get('template_id')"
          >
            <template #item="{ props: itemProps, item }">
              <VListItem
                v-bind="itemProps"
                :subtitle="`${item.raw.counts.milestones} milestones · ${item.raw.counts.tasks} tasks${item.raw.counts.duration_days ? ` · ${item.raw.counts.duration_days} days` : ''}`"
              />
            </template>
          </AppSelect>
          <VAlert variant="tonal" color="secondary" density="compact" icon="tabler-info-circle">
            The project code (like <span class="font-mono">PRJ-00012</span>) is assigned when it is created.
            Its company, branch and department come from the manager.
          </VAlert>
        </div>

        <div v-if="step === 2" class="d-flex flex-column gap-4">
          <EmployeePicker
            v-model="form.manager_id"
            label="Project manager"
            placeholder="You (default)"
            :known="projectStore.knownEmployees"
            :error-messages="form.errors.get('manager_id')"
          />
          <EmployeePicker
            v-model="form.member_ids"
            label="Team members"
            placeholder="People working on the project"
            multiple
            :known="projectStore.knownEmployees"
            :exclude-ids="form.manager_id ? [form.manager_id] : []"
            :error-messages="form.errors.get('member_ids') || form.errors.get('member_ids.0')"
          />
          <p class="text-body-2 text-medium-emphasis mb-0">
            Members can see the project. What they can do with its tasks still depends on their own task access.
          </p>
        </div>

        <div v-if="step === 3" class="d-flex flex-column gap-4">
          <VRow>
            <VCol cols="12" sm="6">
              <AppDateTimePicker
                v-model="form.planned_start_date"
                label="Planned start"
                placeholder="Select a date"
                clearable
                :config="{ dateFormat: 'Y-m-d' }"
                :error-messages="form.errors.get('planned_start_date')"
              />
            </VCol>
            <VCol v-if="form.template_id" cols="12" sm="6" class="d-flex align-center">
              <span class="text-body-2 text-medium-emphasis">The planned end and every milestone and task date follow the template from this start.</span>
            </VCol>
            <VCol v-else cols="12" sm="6">
              <AppDateTimePicker
                v-model="form.planned_end_date"
                label="Target end"
                placeholder="Select a date"
                clearable
                :config="{ dateFormat: 'Y-m-d', minDate: form.planned_start_date || null }"
                :error-messages="form.errors.get('planned_end_date')"
              />
            </VCol>
          </VRow>
          <div class="review">
            <div class="review__label">Name</div>
            <div class="font-weight-medium">{{ form.name || "—" }}</div>
            <div class="review__label">Manager</div>
            <div>{{ managerLabel }}</div>
            <div class="review__label">Members</div>
            <div>{{ form.member_ids?.length ? `${form.member_ids.length} selected` : "None yet" }}</div>
            <div class="review__label">Status</div>
            <div>Starts in Planning</div>
          </div>
        </div>

        <!-- Enter submits the step -->
        <button type="submit" hidden />
      </VForm>

      <div class="d-flex align-center gap-2 px-5 py-3 border-t footer">
        <span class="text-body-2 text-medium-emphasis">{{ summary }}</span>
        <VSpacer />
        <VBtn variant="outlined" color="secondary" :disabled="step === 1" @click="goTo(step - 1)">Back</VBtn>
        <VBtn :loading="form.busy" :disabled="form.busy" @click="next">
          {{ step < STEPS.length ? "Continue" : "Create project" }}
        </VBtn>
      </div>
    </div>
  </VNavigationDrawer>
</template>

<style scoped>
.steps {
  display: flex;
  background: rgba(var(--v-theme-on-surface), 0.02);
  gap: 6px;
}

.step {
  display: flex;
  flex: 1;
  align-items: center;
  border: 1px solid transparent;
  border-radius: 8px;
  color: rgba(var(--v-theme-on-surface), 0.55);
  font-size: 13px;
  font-weight: 500;
  gap: 8px;
  padding-block: 7px;
  padding-inline: 10px;
}

.step.is-current {
  border-color: rgba(var(--v-theme-primary), 0.35);
  background: rgba(var(--v-theme-primary), 0.08);
  color: rgb(var(--v-theme-primary));
  font-weight: 600;
}

.step.is-done {
  color: rgba(var(--v-theme-on-surface), 0.8);
}

.step__number {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  border-radius: 50%;
  background: rgba(var(--v-theme-on-surface), 0.08);
  block-size: 20px;
  font-family: var(--font-mono);
  font-size: 11px;
  inline-size: 20px;
}

.step.is-current .step__number {
  background: rgb(var(--v-theme-primary));
  color: rgb(var(--v-theme-on-primary));
}

.step.is-done .step__number {
  background: rgb(var(--v-theme-success));
  color: #fff;
}

.review {
  display: grid;
  border-block-start: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  font-size: 0.875rem;
  gap: 10px 16px;
  grid-template-columns: 7rem minmax(0, 1fr);
  padding-block-start: 16px;
}

.review__label {
  color: rgba(var(--v-theme-on-surface), var(--v-medium-emphasis-opacity));
}

.footer {
  background: rgba(var(--v-theme-on-surface), 0.02);
}
</style>

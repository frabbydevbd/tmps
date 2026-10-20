<script setup>
import { usePermissionStore } from "@/store/Permission.js";
import { useCommonStore } from "@/store/Common.js";
import { useProjectStore } from "@/store/features/project/Project.js";

/**
 * Reuse a project's plan: copy it into a new project, or keep it as a
 * template for later. People and money are never copied into a template.
 */
const props = defineProps({
  project: { type: Object, required: true },
});

const permission = usePermissionStore();
const projectStore = useProjectStore();
const commonStore = useCommonStore();
const router = useRouter();
const canDuplicate = computed(() => permission.getPermission.project?.create);
const canSaveTemplate = computed(() => permission.getPermission.projectTemplate?.create);
const companies = computed(() => commonStore.getActiveCompanies);
const firstError = (error, fallback) => Object.values(error.data?.errors ?? {})[0]?.[0] ?? error.data?.message ?? fallback;
const today = () => new Date().toISOString().slice(0, 10);

const isDuplicateOpen = ref(false);
const duplicate = reactive({ name: "", planned_start_date: null, include_members: true, include_milestones: true, include_tasks: true, request_id: null });
const openDuplicate = () => {
  Object.assign(duplicate, {
    name: `${props.project.name} (copy)`,
    planned_start_date: today(),
    include_members: true,
    include_milestones: true,
    include_tasks: true,
    request_id: crypto.randomUUID?.() ?? String(Date.now()),
  });
  isDuplicateOpen.value = true;
};
const isWorking = ref(false);
const submitDuplicate = async () => {
  isWorking.value = true;
  try {
    const response = await $api(`/project/project/${props.project.id}/duplicate`, { method: "POST", body: { ...duplicate } });
    isDuplicateOpen.value = false;
    succesAlert(response.message);
    if (projectStore.projects?.data) projectStore.get();
    router.push({ name: "project-project-id", params: { id: response.data.id } });
  } catch (error) {
    errorAlert(firstError(error, "Could not duplicate the project."));
  } finally {
    isWorking.value = false;
  }
};

const isTemplateOpen = ref(false);
const template = reactive({ name: "", description: "", company_id: null });
const openTemplate = () => {
  commonStore.fetchActiveCompanies();
  Object.assign(template, { name: `${props.project.name} template`, description: props.project.description ?? "", company_id: props.project.company_id });
  isTemplateOpen.value = true;
};
const submitTemplate = async () => {
  isWorking.value = true;
  try {
    const response = await $api(`/project/project/${props.project.id}/save-as-template`, {
      method: "POST",
      body: { ...template, description: template.description || null },
    });
    isTemplateOpen.value = false;
    succesAlert(response.message);
    projectStore.fetchActivities(props.project.id);
  } catch (error) {
    errorAlert(firstError(error, "Could not save the template."));
  } finally {
    isWorking.value = false;
  }
};
</script>

<template>
  <VCard v-if="canDuplicate || canSaveTemplate">
    <VCardText>
      <h6 class="text-h6 mb-3">Reuse this plan</h6>
      <div class="d-flex flex-column gap-3">
        <div v-if="canDuplicate" class="d-flex align-center gap-3">
          <div class="flex-grow-1">
            <div class="text-body-2 font-weight-medium">Duplicate project</div>
            <div class="text-caption text-medium-emphasis">A new project in Planning with the milestones, deliverables and tasks, dates moved to a new start.</div>
          </div>
          <VBtn variant="outlined" size="small" prepend-icon="tabler-copy" @click="openDuplicate">Duplicate</VBtn>
        </div>
        <div v-if="canSaveTemplate" class="d-flex align-center gap-3">
          <div class="flex-grow-1">
            <div class="text-body-2 font-weight-medium">Save as template</div>
            <div class="text-caption text-medium-emphasis">Keeps the plan, without people or budget, for new projects.</div>
          </div>
          <VBtn variant="outlined" size="small" prepend-icon="tabler-template" @click="openTemplate">Save</VBtn>
        </div>
      </div>
    </VCardText>

    <VDialog v-model="isDuplicateOpen" :width="$vuetify.display.smAndDown ? 'auto' : 520">
      <DialogCloseBtn @click="isDuplicateOpen = false" />
      <VCard title="Duplicate project" subtitle="Assignees, comments, files, time and budget are not copied.">
        <VCardText>
          <VForm class="d-flex flex-column gap-4" @submit.prevent="submitDuplicate">
            <AppTextField v-model="duplicate.name" label="Name" autofocus />
            <AppDateTimePicker v-model="duplicate.planned_start_date" label="Starts on" :config="{ dateFormat: 'Y-m-d' }" hint="Every date moves by the same number of days." persistent-hint />
            <div>
              <VCheckbox v-model="duplicate.include_members" label="Members" density="compact" hide-details />
              <VCheckbox v-model="duplicate.include_milestones" label="Milestones and deliverables" density="compact" hide-details />
              <VCheckbox v-model="duplicate.include_tasks" label="Tasks with subtasks and checklists (unassigned, To Do)" density="compact" hide-details />
            </div>
            <div class="d-flex justify-end gap-2">
              <VBtn variant="tonal" color="secondary" @click="isDuplicateOpen = false">Cancel</VBtn>
              <VBtn type="submit" :loading="isWorking" :disabled="!duplicate.name.trim()">Duplicate</VBtn>
            </div>
          </VForm>
        </VCardText>
      </VCard>
    </VDialog>

    <VDialog v-model="isTemplateOpen" :width="$vuetify.display.smAndDown ? 'auto' : 520">
      <DialogCloseBtn @click="isTemplateOpen = false" />
      <VCard title="Save as template" subtitle="Milestones, deliverables and open tasks are kept with their dates as days from the start.">
        <VCardText>
          <VForm class="d-flex flex-column gap-4" @submit.prevent="submitTemplate">
            <AppTextField v-model="template.name" label="Template name" autofocus />
            <AppTextarea v-model="template.description" label="When to use it" rows="2" auto-grow />
            <AppAutocomplete
              v-model="template.company_id"
              label="Available to"
              placeholder="All companies"
              clearable
              :items="companies"
              item-title="name"
              item-value="id"
              hint="Templates for all companies need access to every company."
              persistent-hint
            />
            <div class="d-flex justify-end gap-2">
              <VBtn variant="tonal" color="secondary" @click="isTemplateOpen = false">Cancel</VBtn>
              <VBtn type="submit" :loading="isWorking" :disabled="!template.name.trim()">Save template</VBtn>
            </div>
          </VForm>
        </VCardText>
      </VCard>
    </VDialog>
  </VCard>
</template>

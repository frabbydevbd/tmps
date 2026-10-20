<script setup>
import { usePermissionStore } from "@/store/Permission.js";
import { projectStatus, useProjectStore } from "@/store/features/project/Project.js";
import ProjectCopyCard from "@/views/pages/project/project/ProjectCopyCard.vue";
import ProjectStatusPill from "@/views/pages/project/project/ProjectStatusPill.vue";
import EmployeePicker from "@/views/pages/task/task/EmployeePicker.vue";

const props = defineProps({
  project: { type: Object, required: true },
  canEdit: { type: Boolean, default: false },
});

const projectStore = useProjectStore();
const permission = usePermissionStore();
const canArchive = computed(() => permission.getPermission.project?.delete && props.project.abilities?.manage);
const isArchived = computed(() => !!props.project.archived_at);

const FIELDS = ["name", "description", "manager_id", "planned_start_date", "planned_end_date"];
const fromProject = () => Object.fromEntries(FIELDS.map((field) => [field, props.project[field] ?? null]));
const draft = reactive(fromProject());
// What the form last loaded, so saves made elsewhere replace it only while nothing is unsaved here.
const baseline = ref(fromProject());
const isSaving = ref(false);

const differs = (a, b) => (a || null) !== (b || null);
const isDirty = computed(() => FIELDS.some((field) => differs(draft[field], baseline.value[field])));
const changes = computed(() =>
  Object.fromEntries(FIELDS.filter((field) => differs(draft[field], props.project[field])).map((field) => [field, draft[field] || null])),
);
const reload = () => {
  baseline.value = fromProject();
  Object.assign(draft, baseline.value);
};
watch(
  () => props.project,
  () => {
    if (!isDirty.value) reload();
  },
);

const discard = reload;
const save = async () => {
  if (!draft.name?.trim()) {
    errorAlert("A project needs a name.");

    return;
  }
  isSaving.value = true;
  try {
    await projectStore.patch(props.project, changes.value);
    reload();
    succesAlert("Project updated.");
  } catch {
    // patch() already showed the error.
  } finally {
    isSaving.value = false;
  }
};

const people = computed(() => [props.project.manager, ...(props.project.members ?? [])].filter(Boolean));
</script>

<template>
  <div class="settings-columns">
    <div class="d-flex flex-column gap-3 min-w-0">
      <VCard>
        <VCardText>
          <h6 class="text-h6 mb-4">General</h6>
          <VRow>
            <VCol cols="12" md="8">
              <AppTextField v-model="draft.name" label="Project name" :disabled="!props.canEdit" />
            </VCol>
            <VCol cols="12" md="4">
              <AppTextField :model-value="props.project.code" label="Project code" disabled class="font-mono" />
            </VCol>
            <VCol cols="12">
              <AppTextarea v-model="draft.description" label="Description" rows="4" auto-grow :disabled="!props.canEdit" />
            </VCol>
            <VCol cols="12" md="6">
              <EmployeePicker
                v-model="draft.manager_id"
                label="Manager"
                :known="people"
                :clearable="false"
                :disabled="!props.canEdit"
              />
            </VCol>
            <VCol cols="12" md="3">
              <AppDateTimePicker
                v-model="draft.planned_start_date"
                label="Planned start"
                clearable
                :disabled="!props.canEdit"
                :config="{ dateFormat: 'Y-m-d' }"
              />
            </VCol>
            <VCol cols="12" md="3">
              <AppDateTimePicker
                v-model="draft.planned_end_date"
                label="Planned end"
                clearable
                :disabled="!props.canEdit"
                :config="{ dateFormat: 'Y-m-d', minDate: draft.planned_start_date || null }"
              />
            </VCol>
          </VRow>
          <div v-if="props.canEdit" class="d-flex gap-2 mt-5 pt-4 border-t">
            <VBtn :loading="isSaving" :disabled="!isDirty || isSaving" @click="save">Save changes</VBtn>
            <VBtn variant="outlined" color="secondary" :disabled="!isDirty" @click="discard">Discard</VBtn>
          </div>
          <p v-else class="text-body-2 text-medium-emphasis mt-4 mb-0">
            {{ isArchived ? "Archived projects are read-only." : "Only the project's managers can change these settings." }}
          </p>
        </VCardText>
      </VCard>

      <VCard>
        <VCardText>
          <div class="d-flex align-center gap-2 mb-1">
            <h6 class="text-h6">Status</h6>
            <ProjectStatusPill :status="props.project.status" />
          </div>
          <p class="text-body-2 text-medium-emphasis">
            Projects move Planning → Active → Completed, and can be put on hold. Cancelling or reopening asks for a reason;
            a project completes only when none of its tasks are open.
          </p>
          <div v-if="props.canEdit && props.project.allowed_statuses?.length" class="d-flex flex-wrap gap-2">
            <VBtn
              v-for="option in props.project.allowed_statuses"
              :key="option.value"
              variant="tonal"
              :color="projectStatus(option.value).color"
              :prepend-icon="projectStatus(option.value).icon"
              size="small"
              @click="projectStore.changeStatus(props.project, option)"
            >
              {{ option.label }}
            </VBtn>
          </div>
        </VCardText>
      </VCard>
    </div>

    <div class="d-flex flex-column gap-3 min-w-0">
      <VCard>
        <VCardText>
          <h6 class="text-h6 mb-3">Organization</h6>
          <div class="org-grid text-body-2">
            <span class="text-medium-emphasis">Company</span><span>{{ props.project.company?.name ?? "—" }}</span>
            <span class="text-medium-emphasis">Branch</span><span>{{ props.project.branch?.name ?? "—" }}</span>
            <span class="text-medium-emphasis">Department</span><span>{{ props.project.department?.name ?? "—" }}</span>
          </div>
          <p class="text-caption text-medium-emphasis mt-3 mb-0">Taken from the manager when the project was created, so access stays predictable.</p>
        </VCardText>
      </VCard>

      <VCard>
        <VCardText>
          <h6 class="text-h6 mb-3">Who can do what</h6>
          <div class="d-flex flex-column gap-3 text-body-2">
            <div>
              <div class="font-weight-medium">Managers</div>
              <div class="text-medium-emphasis">Creator, manager, department superiors and company-wide project admins edit, change status and archive.</div>
            </div>
            <div>
              <div class="font-weight-medium">Members</div>
              <div class="text-medium-emphasis">See the project. Opening its tasks still needs task access.</div>
            </div>
          </div>
        </VCardText>
      </VCard>

      <ProjectCopyCard :project="props.project" />

      <VCard v-if="canArchive" class="danger-zone">
        <VCardText>
          <h6 class="text-h6 text-error mb-3">Danger zone</h6>
          <div class="d-flex align-center gap-3">
            <div class="flex-grow-1">
              <div class="text-body-2 font-weight-medium">{{ isArchived ? "Restore project" : "Archive project" }}</div>
              <div class="text-caption text-medium-emphasis">
                {{ isArchived ? "Makes the project editable again." : "Read-only for everyone. Its tasks and history are kept." }}
              </div>
            </div>
            <VBtn
              v-if="isArchived"
              variant="outlined"
              color="success"
              size="small"
              @click="projectStore.restore(props.project)"
            >
              Restore
            </VBtn>
            <VBtn v-else variant="outlined" color="error" size="small" @click="projectStore.archive(props.project)">Archive</VBtn>
          </div>
        </VCardText>
      </VCard>
    </div>
  </div>
</template>

<style scoped>
.settings-columns {
  display: grid;
  align-items: start;
  gap: 12px;
  grid-template-columns: minmax(0, 1.5fr) minmax(0, 1fr);
  max-inline-size: 1280px;
}

@media (max-width: 1099px) {
  .settings-columns {
    grid-template-columns: minmax(0, 1fr);
  }
}

.org-grid {
  display: grid;
  gap: 8px 16px;
  grid-template-columns: 6.5rem minmax(0, 1fr);
}

.danger-zone {
  border-color: rgba(var(--v-theme-error), 0.3) !important;
  background: rgba(var(--v-theme-error), 0.03);
}
</style>

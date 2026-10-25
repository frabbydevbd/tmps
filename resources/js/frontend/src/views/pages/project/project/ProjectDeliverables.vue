<script setup>
import { useProjectStore } from "@/store/features/project/Project.js";
import { shortDate } from "@/views/pages/project/project/projectDisplay.js";
import EmployeePicker from "@/views/pages/task/task/EmployeePicker.vue";
import { avatarColor, formatDateTime, initials } from "@/views/pages/task/task/taskDisplay.js";

const props = defineProps({
  project: { type: Object, required: true },
  canEdit: { type: Boolean, default: false },
});

const projectStore = useProjectStore();
const deliverables = computed(() => projectStore.deliverables.filter((item) => item.project_id === props.project.id));
const milestones = computed(() => projectStore.milestones.filter((item) => item.project_id === props.project.id));
const knownPeople = computed(() => [props.project.manager, ...(props.project.members ?? [])].filter(Boolean));

const STATUS_STYLE = {
  planned: { color: "secondary", icon: "tabler-circle-dashed" },
  in_progress: { color: "info", icon: "tabler-progress" },
  submitted: { color: "warning", icon: "tabler-send" },
  accepted: { color: "success", icon: "tabler-circle-check" },
  rejected: { color: "error", icon: "tabler-circle-x" },
};
const ACTION_LABELS = {
  in_progress: "Start work",
  planned: "Back to planned",
  submitted: "Submit for acceptance",
  accepted: "Accept",
  rejected: "Reject…",
};
const actionLabel = (deliverable, status) =>
  deliverable.status.value === "accepted" ? "Reopen…" : deliverable.status.value === "submitted" && status === "in_progress" ? "Take back" : ACTION_LABELS[status];

const isDialogOpen = ref(false);
const editing = ref(null);
const draft = reactive({ name: "", milestone_id: null, owner_id: null, due_date: null, description: "" });
const errors = ref({});
const isSaving = ref(false);

const openDialog = (deliverable = null) => {
  editing.value = deliverable;
  Object.assign(draft, {
    name: deliverable?.name ?? "",
    milestone_id: deliverable?.milestone_id ?? null,
    owner_id: deliverable?.owner_id ?? null,
    due_date: deliverable?.due_date ?? null,
    description: deliverable?.description ?? "",
  });
  errors.value = {};
  isDialogOpen.value = true;
};

const save = async () => {
  isSaving.value = true;
  errors.value = {};
  try {
    await projectStore.saveDeliverable(props.project.id, editing.value, {
      ...draft,
      name: draft.name.trim(),
      due_date: draft.due_date || null,
      description: draft.description?.trim() || null,
    });
    isDialogOpen.value = false;
  } catch (error) {
    errors.value = error.data?.errors ?? {};
  } finally {
    isSaving.value = false;
  }
};

const counts = computed(() => ({
  accepted: deliverables.value.filter((item) => item.status.value === "accepted").length,
  waiting: deliverables.value.filter((item) => item.status.value === "submitted").length,
  late: deliverables.value.filter((item) => item.is_overdue).length,
}));

onMounted(() => projectStore.fetchDeliverables(props.project.id));
watch(() => props.project.id, (id) => projectStore.fetchDeliverables(id));
</script>

<template>
  <VCard>
    <div class="d-flex align-center flex-wrap gap-2 px-4 py-3">
      <h6 class="text-h6">Deliverables</h6>
      <span class="text-caption text-medium-emphasis">
        {{ counts.accepted }} of {{ deliverables.length }} accepted
        <template v-if="counts.waiting"> · {{ counts.waiting }} waiting for acceptance</template>
        <span v-if="counts.late" class="text-error"> · {{ counts.late }} late</span>
      </span>
      <VSpacer />
      <VBtn v-if="props.canEdit" density="compact" variant="tonal" prepend-icon="tabler-package" @click="openDialog()">Add deliverable</VBtn>
    </div>
    <VDivider />

    <div v-if="!deliverables.length" class="text-center pa-8">
      <VIcon icon="tabler-package" size="32" class="text-disabled mb-2" />
      <div class="text-body-2 text-medium-emphasis">
        No deliverables yet. Add what this project hands over, such as a report, a release or signed documents.
      </div>
    </div>

    <VTable v-else class="deliverable-table">
      <thead>
        <tr>
          <th>Deliverable</th>
          <th>Milestone</th>
          <th>Owner</th>
          <th>Due</th>
          <th>Status</th>
          <th aria-label="Actions" />
        </tr>
      </thead>
      <tbody>
        <tr v-for="deliverable in deliverables" :key="deliverable.id">
          <td class="py-2">
            <div class="font-weight-medium text-high-emphasis">{{ deliverable.name }}</div>
            <div v-if="deliverable.decision_note && ['rejected', 'accepted'].includes(deliverable.status.value)" class="text-caption text-medium-emphasis text-truncate" style="max-inline-size: 22rem">
              “{{ deliverable.decision_note }}” — {{ deliverable.decidedBy?.name }}
            </div>
            <div v-else-if="deliverable.description" class="text-caption text-medium-emphasis text-truncate" style="max-inline-size: 22rem">
              {{ deliverable.description }}
            </div>
          </td>
          <td>
            <span v-if="deliverable.milestone" class="d-inline-flex align-center gap-1 text-no-wrap">
              <VIcon icon="tabler-flag" size="14" class="text-medium-emphasis" />{{ deliverable.milestone.name }}
            </span>
            <span v-else class="text-disabled">—</span>
          </td>
          <td>
            <div v-if="deliverable.owner" class="d-flex align-center gap-2 text-no-wrap">
              <VAvatar :color="avatarColor(deliverable.owner.id)" variant="tonal" size="24">
                <span class="avatar-initials">{{ initials(deliverable.owner.name) }}</span>
              </VAvatar>
              {{ deliverable.owner.name }}
            </div>
            <span v-else class="text-disabled">No owner</span>
          </td>
          <td class="text-no-wrap">
            <span class="font-mono text-body-2" :class="{ 'text-error': deliverable.is_overdue }">{{ shortDate(deliverable.due_date) ?? "—" }}</span>
          </td>
          <td>
            <VMenu v-if="deliverable.abilities?.statuses?.length" location="bottom start">
              <template #activator="{ props: menuProps }">
                <VChip v-bind="menuProps" size="small" variant="tonal" :color="STATUS_STYLE[deliverable.status.value]?.color" :prepend-icon="STATUS_STYLE[deliverable.status.value]?.icon" append-icon="tabler-chevron-down">
                  {{ deliverable.status.label }}
                </VChip>
              </template>
              <VList density="compact">
                <VListItem v-for="status in deliverable.abilities.statuses" :key="status" @click="projectStore.moveDeliverable(props.project.id, deliverable, status)">
                  <template #prepend>
                    <VIcon :icon="STATUS_STYLE[status]?.icon" :color="STATUS_STYLE[status]?.color" size="18" class="me-2" />
                  </template>
                  <VListItemTitle>{{ actionLabel(deliverable, status) }}</VListItemTitle>
                </VListItem>
              </VList>
            </VMenu>
            <VChip v-else size="small" variant="tonal" :color="STATUS_STYLE[deliverable.status.value]?.color" :prepend-icon="STATUS_STYLE[deliverable.status.value]?.icon">
              {{ deliverable.status.label }}
            </VChip>
            <VTooltip v-if="deliverable.decided_at" activator="parent">
              Decided {{ formatDateTime(deliverable.decided_at) }}
            </VTooltip>
          </td>
          <td class="text-end">
            <VMenu v-if="deliverable.abilities?.manage" location="bottom end">
              <template #activator="{ props: menuProps }">
                <VBtn v-bind="menuProps" icon variant="text" size="small" aria-label="Deliverable actions">
                  <VIcon icon="tabler-dots" />
                </VBtn>
              </template>
              <VList density="compact">
                <VListItem prepend-icon="tabler-edit" title="Edit" @click="openDialog(deliverable)" />
                <VListItem
                  v-if="deliverable.status.value !== 'accepted'"
                  prepend-icon="tabler-trash"
                  title="Remove"
                  class="text-error"
                  @click="projectStore.removeDeliverable(props.project.id, deliverable)"
                />
              </VList>
            </VMenu>
          </td>
        </tr>
      </tbody>
    </VTable>

    <VDialog v-model="isDialogOpen" :width="$vuetify.display.smAndDown ? 'auto' : 560">
      <DialogCloseBtn @click="isDialogOpen = false" />
      <VCard :title="editing ? 'Edit deliverable' : 'Add deliverable'" subtitle="The owner moves it along and submits it; a project manager accepts it.">
        <VCardText>
          <VForm class="d-flex flex-column gap-4" @submit.prevent="save">
            <AppTextField v-model="draft.name" label="Name" placeholder="e.g. Signed-off UAT report" autofocus :error-messages="errors.name" />
            <VRow>
              <VCol cols="12" md="6">
                <AppSelect
                  v-model="draft.milestone_id"
                  label="Milestone"
                  placeholder="None"
                  clearable
                  :items="milestones"
                  item-title="name"
                  item-value="id"
                  :error-messages="errors.milestone_id"
                />
              </VCol>
              <VCol cols="12" md="6">
                <AppDateTimePicker v-model="draft.due_date" label="Due date" placeholder="Select a date" clearable :config="{ dateFormat: 'Y-m-d' }" :error-messages="errors.due_date" />
              </VCol>
            </VRow>
            <div>
              <div class="v-label text-body-2 mb-1">Owner</div>
              <EmployeePicker v-model="draft.owner_id" :known="knownPeople" placeholder="No owner" density="compact" />
              <div v-if="errors.owner_id" class="text-caption text-error mt-1">{{ errors.owner_id[0] }}</div>
            </div>
            <AppTextarea v-model="draft.description" label="Description" placeholder="What exactly is handed over, and to whom?" rows="2" auto-grow />
            <div class="d-flex justify-end gap-2">
              <VBtn variant="tonal" color="secondary" @click="isDialogOpen = false">Cancel</VBtn>
              <VBtn type="submit" :loading="isSaving" :disabled="!draft.name.trim()">{{ editing ? "Save" : "Add deliverable" }}</VBtn>
            </div>
          </VForm>
        </VCardText>
      </VCard>
    </VDialog>
  </VCard>
</template>

<style scoped>
.avatar-initials {
  font-size: 10px;
  font-weight: 600;
}

.deliverable-table :deep(td) {
  vertical-align: middle;
}
</style>

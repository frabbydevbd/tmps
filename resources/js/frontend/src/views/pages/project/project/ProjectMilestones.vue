<script setup>
import { useProjectStore } from "@/store/features/project/Project.js";
import ProjectDeliverables from "@/views/pages/project/project/ProjectDeliverables.vue";
import { daysUntil, shortDate } from "@/views/pages/project/project/projectDisplay.js";
import { timeAgo } from "@/views/pages/task/task/taskDisplay.js";

const props = defineProps({
  project: { type: Object, required: true },
  canEdit: { type: Boolean, default: false },
});
const emit = defineEmits(["open-tasks"]);

const projectStore = useProjectStore();
const milestones = computed(() => projectStore.milestones);

const isDialogOpen = ref(false);
const editing = ref(null);
const draft = reactive({ name: "", due_date: null, description: "" });
const errors = ref({});
const isSaving = ref(false);

const openDialog = (milestone = null) => {
  editing.value = milestone;
  Object.assign(draft, {
    name: milestone?.name ?? "",
    due_date: milestone?.due_date ?? null,
    description: milestone?.description ?? "",
  });
  errors.value = {};
  isDialogOpen.value = true;
};

const save = async () => {
  isSaving.value = true;
  errors.value = {};
  try {
    await projectStore.saveMilestone(props.project.id, editing.value, {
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

const toggleComplete = (milestone) =>
  projectStore.saveMilestone(props.project.id, milestone, { is_completed: !milestone.is_completed }).catch(() => {});

/**
 * Where a milestone stands: done, late, due soon or upcoming. Shown as the
 * flag colour and the hint next to the target date.
 */
const stateOf = (milestone) => {
  if (milestone.is_completed) return { color: "success", icon: "tabler-flag-check", hint: `Completed ${timeAgo(milestone.completed_at)}` };
  const days = daysUntil(milestone.due_date);
  if (days === null) return { color: "secondary", icon: "tabler-flag", hint: "No target date" };
  if (days < 0) return { color: "error", icon: "tabler-flag-exclamation", hint: `${-days} day${days === -1 ? "" : "s"} late` };
  if (days === 0) return { color: "warning", icon: "tabler-flag", hint: "Due today" };
  if (days <= 7) return { color: "warning", icon: "tabler-flag", hint: `In ${days} day${days === 1 ? "" : "s"}` };

  return { color: "primary", icon: "tabler-flag", hint: `In ${days} days` };
};

const summary = computed(() => {
  const total = milestones.value.length;
  const done = milestones.value.filter((item) => item.is_completed).length;
  const late = milestones.value.filter((item) => item.is_overdue).length;
  const next = milestones.value.find((item) => !item.is_completed && item.due_date);

  return [
    { label: "Milestones", value: total, foot: `${done} completed` },
    { label: "Late", value: late, foot: "Open and past the target date", color: late ? "error" : null },
    { label: "Next up", value: next ? shortDate(next.due_date) : "—", foot: next ? next.name : "Nothing scheduled", small: true },
  ];
});

onMounted(() => projectStore.fetchMilestones(props.project.id));
watch(() => props.project.id, (id) => projectStore.fetchMilestones(id));
</script>

<template>
  <div class="d-flex flex-column gap-3">
    <div class="stat-grid">
      <VCard v-for="card in summary" :key="card.label" class="pa-4">
        <div class="stat-label">{{ card.label }}</div>
        <div class="stat-value my-1 text-truncate" :class="[card.color ? `text-${card.color}` : 'text-high-emphasis', { 'stat-value--small': card.small }]">
          {{ card.value }}
        </div>
        <div class="text-caption text-medium-emphasis text-truncate">{{ card.foot }}</div>
      </VCard>
    </div>

    <VCard>
      <div class="d-flex align-center flex-wrap gap-2 px-4 py-3">
        <h6 class="text-h6">Milestones</h6>
        <span class="text-caption text-medium-emphasis">Checkpoints with a target date. Progress counts their tasks, archived ones left out.</span>
        <VSpacer />
        <VBtn v-if="props.canEdit" density="compact" prepend-icon="tabler-flag-plus" @click="openDialog()">Add milestone</VBtn>
      </div>
      <VDivider />

      <VProgressLinear v-if="projectStore.isMilestonesLoading" indeterminate color="primary" height="2" />

      <div v-if="!milestones.length && !projectStore.isMilestonesLoading" class="text-center pa-10">
        <VAvatar color="primary" variant="tonal" size="56" class="mb-3">
          <VIcon icon="tabler-flag" size="28" />
        </VAvatar>
        <h6 class="text-h6 mb-1">No milestones yet</h6>
        <p class="text-body-2 text-medium-emphasis mb-4">Split the project into checkpoints such as “Design approved” or “Beta release” and link tasks to them.</p>
        <VBtn v-if="props.canEdit" prepend-icon="tabler-flag-plus" @click="openDialog()">Add the first milestone</VBtn>
      </div>

      <div v-for="milestone in milestones" :key="milestone.id" class="milestone-row" :class="{ 'is-done': milestone.is_completed }">
        <VCheckbox
          v-if="props.canEdit"
          :model-value="milestone.is_completed"
          density="compact"
          hide-details
          class="flex-grow-0"
          :aria-label="milestone.is_completed ? 'Reopen milestone' : 'Complete milestone'"
          @update:model-value="toggleComplete(milestone)"
        />
        <VIcon v-else :icon="stateOf(milestone).icon" :color="stateOf(milestone).color" size="20" />

        <div class="milestone-main min-w-0">
          <div class="d-flex align-center gap-2 min-w-0">
            <span class="milestone-name text-truncate">{{ milestone.name }}</span>
            <VTooltip v-if="milestone.description" location="top" max-width="320">
              <template #activator="{ props: tipProps }">
                <VIcon v-bind="tipProps" icon="tabler-info-circle" size="15" class="text-disabled" />
              </template>
              {{ milestone.description }}
            </VTooltip>
          </div>
          <div v-if="!milestone.task_stats?.total" class="text-caption text-disabled">No tasks linked yet</div>
          <div v-else class="text-caption text-medium-emphasis">
            <span class="font-mono">{{ milestone.task_stats.done }}/{{ milestone.task_stats.total - milestone.task_stats.cancelled }}</span> tasks done
            <template v-if="milestone.task_stats?.open"> · {{ milestone.task_stats.open }} open</template>
            <span v-if="milestone.task_stats?.overdue" class="text-error"> · {{ milestone.task_stats.overdue }} overdue</span>
          </div>
        </div>

        <div class="milestone-progress">
          <VProgressLinear
            :model-value="milestone.task_stats?.percent ?? 0"
            :color="milestone.is_completed ? 'success' : milestone.is_overdue ? 'error' : 'primary'"
            height="6"
            rounded
          />
          <span class="font-mono text-caption">{{ milestone.task_stats?.percent === null ? "—" : `${milestone.task_stats?.percent}%` }}</span>
        </div>

        <div class="milestone-date">
          <span class="date-pill font-mono">{{ shortDate(milestone.due_date) ?? "No date" }}</span>
          <span class="text-caption text-no-wrap" :class="`text-${stateOf(milestone).color}`">{{ stateOf(milestone).hint }}</span>
        </div>

        <VBtn variant="text" size="small" class="flex-shrink-0" @click="emit('open-tasks', milestone)">Tasks</VBtn>
        <VMenu v-if="props.canEdit" location="bottom end">
          <template #activator="{ props: menuProps }">
            <VBtn v-bind="menuProps" icon variant="text" size="small" aria-label="Milestone actions">
              <VIcon icon="tabler-dots" />
            </VBtn>
          </template>
          <VList density="compact">
            <VListItem prepend-icon="tabler-edit" title="Edit" @click="openDialog(milestone)" />
            <VListItem
              :prepend-icon="milestone.is_completed ? 'tabler-rotate' : 'tabler-flag-check'"
              :title="milestone.is_completed ? 'Reopen' : 'Mark complete'"
              @click="toggleComplete(milestone)"
            />
            <VListItem prepend-icon="tabler-trash" title="Remove" class="text-error" @click="projectStore.removeMilestone(props.project.id, milestone)" />
          </VList>
        </VMenu>
      </div>
    </VCard>

    <ProjectDeliverables :project="props.project" :can-edit="props.canEdit" />

    <VDialog v-model="isDialogOpen" :width="$vuetify.display.smAndDown ? 'auto' : 520">
      <DialogCloseBtn @click="isDialogOpen = false" />
      <VCard :title="editing ? 'Edit milestone' : 'Add milestone'" subtitle="Tasks of this project can be linked to it from the task's details.">
        <VCardText>
          <VForm class="d-flex flex-column gap-4" @submit.prevent="save">
            <AppTextField v-model="draft.name" label="Name" placeholder="e.g. Beta release" autofocus :error-messages="errors.name" />
            <AppDateTimePicker
              v-model="draft.due_date"
              label="Target date"
              placeholder="Select a date"
              clearable
              :config="{ dateFormat: 'Y-m-d' }"
              :error-messages="errors.due_date"
            />
            <AppTextarea v-model="draft.description" label="Description" placeholder="What does reaching this milestone mean?" rows="3" auto-grow :error-messages="errors.description" />
            <div class="d-flex justify-end gap-2">
              <VBtn variant="tonal" color="secondary" @click="isDialogOpen = false">Cancel</VBtn>
              <VBtn type="submit" :loading="isSaving" :disabled="!draft.name.trim()">{{ editing ? "Save" : "Add milestone" }}</VBtn>
            </div>
          </VForm>
        </VCardText>
      </VCard>
    </VDialog>
  </div>
</template>

<style scoped>
.stat-grid {
  display: grid;
  gap: 12px;
  grid-template-columns: repeat(auto-fit, minmax(170px, 1fr));
}

.stat-label {
  color: rgba(var(--v-theme-on-surface), 0.55);
  font-size: 11px;
  font-weight: 600;
  letter-spacing: 0.05em;
  text-transform: uppercase;
}

.stat-value {
  font-family: var(--font-mono);
  font-size: 22px;
  font-weight: 600;
  line-height: 1.2;
}

.stat-value--small {
  font-size: 18px;
}

.milestone-row {
  display: flex;
  align-items: center;
  border-block-end: 1px solid rgba(var(--v-border-color), 0.07);
  gap: 12px;
  padding-block: 10px;
  padding-inline: 12px 8px;
}

.milestone-row:last-child {
  border-block-end: 0;
}

.milestone-main {
  flex: 1 1 14rem;
}

.milestone-name {
  font-weight: 600;
}

.is-done .milestone-name {
  color: rgba(var(--v-theme-on-surface), 0.55);
  text-decoration: line-through;
}

.milestone-progress {
  display: flex;
  flex: 0 0 11rem;
  align-items: center;
  gap: 8px;
}

.milestone-progress > .font-mono {
  inline-size: 2.6rem;
  text-align: end;
}

.milestone-date {
  display: flex;
  flex: 0 0 10rem;
  flex-direction: column;
  align-items: flex-start;
}

.date-pill {
  border-radius: 6px;
  background: rgba(var(--v-theme-on-surface), 0.05);
  font-size: 12px;
  padding-block: 1px;
  padding-inline: 6px;
}

@media (max-width: 899px) {
  .milestone-row {
    flex-wrap: wrap;
  }

  .milestone-progress {
    flex-basis: 100%;
    order: 5;
  }
}
</style>

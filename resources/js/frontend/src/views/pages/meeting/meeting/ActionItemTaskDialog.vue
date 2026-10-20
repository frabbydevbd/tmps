<script setup>
import { useMeetingStore } from "@/store/features/meeting/Meeting.js";
import { TASK_PRIORITIES } from "@/store/features/task/Task.js";
import EmployeePicker from "@/views/pages/task/task/EmployeePicker.vue";
import { avatarColor, formatDate, initials } from "@/views/pages/task/task/taskDisplay.js";

// Turns meeting action items into tasks: one item with its details, or every
// open item at once with each one's own owner and due date.
const props = defineProps({
  meeting: { type: Object, required: true },
  // The item to convert; null converts every open item.
  item: { type: Object, default: null },
});

const isOpen = defineModel({ type: Boolean, default: false });

const meetingStore = useMeetingStore();
const NO_PROJECT = "none";

const form = reactive({ title: "", assignee_id: null, due_date: null, priority: 2, project: NO_PROJECT });
const projects = ref([]);
const isSaving = ref(false);
const failed = ref([]);

const isAll = computed(() => !props.item);
const openItems = computed(() => (props.meeting.action_items ?? []).filter((item) => !item.task));
const people = computed(() => [
  ...(props.meeting.participants ?? []).map((row) => row.employee),
  props.item?.assignee,
].filter(Boolean));

// The meeting's project comes first and is the default.
const projectItems = computed(() => {
  const list = [...projects.value];
  const own = props.meeting.project;
  if (own && !list.some((project) => project.id === own.id)) list.unshift(own);

  return [
    { value: NO_PROJECT, title: "No project" },
    ...list.map((project) => ({ value: project.id, title: `${project.code} · ${project.name}` })),
  ];
});

const reset = () => {
  failed.value = [];
  Object.assign(form, {
    title: props.item?.title ?? "",
    assignee_id: props.item?.assignee?.id ?? props.item?.assignee_id ?? null,
    due_date: props.item?.due_date ?? null,
    priority: 2,
    project: props.meeting.project?.id ?? NO_PROJECT,
  });
};

watch(isOpen, async (open) => {
  if (!open) return;
  reset();
  if (!projects.value.length) {
    projects.value = (await $api("/project/active/projects").catch(() => ({ data: [] }))).data ?? [];
  }
});

const projectId = computed(() => (form.project === NO_PROJECT ? null : form.project));

const submit = async () => {
  if (isSaving.value) return;
  if (!isAll.value && !form.title.trim()) return;
  isSaving.value = true;
  try {
    if (isAll.value) {
      const result = await meetingStore.convertAllActionItems(props.meeting, { project_id: projectId.value });
      failed.value = result.failed ?? [];
      if (!failed.value.length) isOpen.value = false;
    } else {
      await meetingStore.convertActionItem(props.meeting, props.item, {
        title: form.title.trim(),
        assignee_id: form.assignee_id,
        due_date: form.due_date || null,
        priority: form.priority,
        project_id: projectId.value,
      });
      isOpen.value = false;
    }
  } catch {
    // The error was shown.
  } finally {
    isSaving.value = false;
  }
};
</script>

<template>
  <VDialog v-model="isOpen" max-width="560">
    <VCard>
      <VCardItem class="pb-2">
        <VCardTitle>{{ isAll ? `Make ${openItems.length} task${openItems.length === 1 ? "" : "s"}` : "Make a task" }}</VCardTitle>
        <VCardSubtitle class="text-wrap">
          {{ isAll
            ? "Each open action item becomes its own task, with its owner and due date."
            : "The task appears in Tasks and in the owner's My Work. You can change anything before creating it." }}
        </VCardSubtitle>
        <template #append>
          <IconBtn size="small" aria-label="Close" @click="isOpen = false"><VIcon icon="tabler-x" /></IconBtn>
        </template>
      </VCardItem>

      <VCardText class="d-flex flex-column gap-4">
        <template v-if="!isAll">
          <AppTextField v-model="form.title" label="Task title" placeholder="What needs to be done" autofocus />
          <VRow dense>
            <VCol cols="12" sm="7">
              <EmployeePicker v-model="form.assignee_id" label="Owner" placeholder="Nobody yet" :known="people" show-workload />
            </VCol>
            <VCol cols="12" sm="5">
              <AppDateTimePicker v-model="form.due_date" label="Due date" placeholder="No due date" clearable :config="{ dateFormat: 'Y-m-d' }" />
            </VCol>
          </VRow>
          <div>
            <div class="field-label">Priority</div>
            <div class="segmented" role="radiogroup" aria-label="Priority">
              <button
                v-for="priority in TASK_PRIORITIES"
                :key="priority.value"
                type="button"
                role="radio"
                :aria-checked="form.priority === priority.value"
                :class="{ 'is-active': form.priority === priority.value }"
                @click="form.priority = priority.value"
              >
                <VIcon :icon="priority.value >= 4 ? 'tabler-flag-filled' : 'tabler-flag'" :color="priority.color" size="14" class="me-1" />{{ priority.title }}
              </button>
            </div>
          </div>
        </template>

        <div v-else class="item-list">
          <div v-for="row in openItems" :key="row.id" class="item-list__row">
            <VIcon icon="tabler-circle-dashed" size="16" class="text-medium-emphasis flex-shrink-0" />
            <span class="flex-grow-1 text-truncate">{{ row.title }}</span>
            <span v-if="row.assignee" class="d-flex align-center gap-1 text-caption text-medium-emphasis">
              <VAvatar :color="avatarColor(row.assignee.id)" variant="tonal" size="20"><span class="tiny">{{ initials(row.assignee.name) }}</span></VAvatar>
              {{ row.assignee.name }}
            </span>
            <span v-else class="text-caption text-disabled">No owner</span>
            <span v-if="row.due_date" class="text-caption text-medium-emphasis">· {{ formatDate(row.due_date) }}</span>
          </div>
        </div>

        <AppAutocomplete
          v-model="form.project"
          :items="projectItems"
          label="Project"
          prepend-inner-icon="tabler-folder"
          :hint="props.meeting.project ? `This meeting belongs to ${props.meeting.project.name}.` : 'This meeting is not linked to a project.'"
          persistent-hint
        />

        <VAlert v-if="failed.length" type="warning" variant="tonal" density="compact">
          <div class="font-weight-medium mb-1">These could not be made into tasks:</div>
          <div v-for="row in failed" :key="row.id" class="text-body-2">• {{ row.title }}: {{ row.message }}</div>
          <div class="text-body-2 mt-1">Change the owner on the item, then try again.</div>
        </VAlert>
      </VCardText>

      <VCardActions class="px-6 pb-5">
        <VSpacer />
        <VBtn variant="outlined" color="secondary" @click="isOpen = false">{{ failed.length ? "Close" : "Cancel" }}</VBtn>
        <VBtn
          v-if="!failed.length"
          variant="elevated"
          prepend-icon="tabler-checkbox"
          :loading="isSaving"
          :disabled="isAll ? !openItems.length : !form.title.trim()"
          @click="submit"
        >
          {{ isAll ? `Create ${openItems.length} task${openItems.length === 1 ? "" : "s"}` : "Create task" }}
        </VBtn>
      </VCardActions>
    </VCard>
  </VDialog>
</template>

<style scoped>
.field-label {
  color: rgba(var(--v-theme-on-surface), 0.7);
  font-size: 13px;
  margin-block-end: 6px;
}

.item-list {
  border: 1px solid var(--wm-line);
  border-radius: 8px;
  max-block-size: 15rem;
  overflow-y: auto;
}

.item-list__row {
  display: flex;
  align-items: center;
  font-size: 13px;
  gap: 8px;
  padding-block: 8px;
  padding-inline: 12px;
}

.item-list__row + .item-list__row {
  border-block-start: 1px solid var(--wm-line-soft);
}

.tiny {
  font-size: 9px;
}
</style>

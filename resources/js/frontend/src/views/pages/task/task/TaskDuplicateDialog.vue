<script setup>
import { useTaskStore } from "@/store/features/task/Task.js";

const props = defineProps({
  modelValue: { type: Boolean, default: false },
  task: { type: Object, default: null },
});

const emit = defineEmits(["update:modelValue"]);

const taskStore = useTaskStore();
const router = useRouter();
const isSaving = ref(false);

const OPTIONS = [
  { key: "include_subtasks", label: "Subtasks", hint: "Visible, non-archived subtasks and their own subtasks" },
  { key: "include_checklist", label: "Checklist", hint: "Items are copied unticked" },
  { key: "include_assignees", label: "Assignee & supporting members", hint: "Only people who can still be assigned" },
  { key: "include_followers", label: "Followers" },
  { key: "include_tags", label: "Tags" },
  { key: "include_dates", label: "Start and due dates" },
  { key: "include_dependencies", label: "Blockers", hint: "The copy waits on the same tasks" },
];

const form = reactive({ title: "", options: {} });

watch(
  () => props.modelValue,
  (open) => {
    if (!open || !props.task) return;
    form.title = `Copy of ${props.task.title}`.slice(0, 255);
    form.options = { include_subtasks: true, include_checklist: true, include_tags: true };
  },
);

const submit = async () => {
  isSaving.value = true;
  try {
    const copy = await taskStore.duplicate(props.task, { title: form.title, ...form.options });
    emit("update:modelValue", false);
    router.push({ name: "task-task-id", params: { id: copy.id } });
  } catch {
    // The store already shows the error.
  } finally {
    isSaving.value = false;
  }
};
</script>

<template>
  <VDialog
    :model-value="props.modelValue"
    :width="$vuetify.display.smAndDown ? 'auto' : 560"
    @update:model-value="emit('update:modelValue', $event)"
  >
    <DialogCloseBtn @click="emit('update:modelValue', false)" />
    <VCard title="Duplicate task" :subtitle="props.task ? `${props.task.code} · ${props.task.title}` : ''">
      <VCardText>
        <AppTextField v-model="form.title" label="Title of the copy" class="mb-4" />
        <div class="text-body-2 text-medium-emphasis mb-1">Also copy</div>
        <VCheckbox
          v-for="option in OPTIONS"
          :key="option.key"
          v-model="form.options[option.key]"
          :label="option.label"
          :hint="option.hint"
          :persistent-hint="!!option.hint"
          density="compact"
          class="mb-1"
        />
        <VAlert type="info" variant="tonal" density="compact" class="mt-3">
          The copy starts in the default status. Comments and attachments are not copied.
        </VAlert>
      </VCardText>
      <VDivider />
      <VCardActions class="justify-end px-6 py-4">
        <VBtn variant="outlined" @click="emit('update:modelValue', false)">Cancel</VBtn>
        <VBtn variant="elevated" :loading="isSaving" :disabled="!form.title.trim()" @click="submit">
          Duplicate
        </VBtn>
      </VCardActions>
    </VCard>
  </VDialog>
</template>

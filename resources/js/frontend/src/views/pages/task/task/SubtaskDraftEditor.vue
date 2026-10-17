<script setup>
import { TASK_PRIORITIES } from "@/store/features/task/Task.js";

const props = defineProps({
  modelValue: { type: Array, default: () => [] },
  dueMode: { type: String, default: "date" }, // "date" for tasks, "days" for templates
  errors: { type: Object, default: null },
  errorKey: { type: String, default: "subtasks" },
});

const emit = defineEmits(["update:modelValue"]);

const dueField = computed(() => (props.dueMode === "days" ? "due_in_days" : "due_date"));

const update = (rows) => emit("update:modelValue", rows);
const add = () =>
  update([...props.modelValue, { title: "", priority: 2, estimate_minutes: null, [dueField.value]: null }]);
const change = (index, field, value) =>
  update(props.modelValue.map((row, i) => (i === index ? { ...row, [field]: value } : row)));
const remove = (index) => update(props.modelValue.filter((_, i) => i !== index));
const errorFor = (index, field) => props.errors?.get(`${props.errorKey}.${index}.${field}`);
</script>

<template>
  <div>
    <VRow
      v-for="(row, index) in props.modelValue"
      :key="index"
      dense
      class="align-center mb-1"
    >
      <VCol cols="12" md="6">
        <AppTextField
          :model-value="row.title"
          density="compact"
          placeholder="Subtask title"
          prepend-inner-icon="tabler-subtask"
          :error-messages="errorFor(index, 'title')"
          @update:model-value="change(index, 'title', $event)"
        />
      </VCol>
      <VCol cols="5" md="2">
        <AppSelect
          :model-value="row.priority ?? 2"
          density="compact"
          :items="TASK_PRIORITIES"
          @update:model-value="change(index, 'priority', $event)"
        />
      </VCol>
      <VCol cols="5" md="3">
        <AppTextField
          v-if="props.dueMode === 'days'"
          :model-value="row.due_in_days"
          density="compact"
          type="number"
          min="0"
          placeholder="Due after (days)"
          :error-messages="errorFor(index, 'due_in_days')"
          @update:model-value="change(index, 'due_in_days', $event === '' ? null : Number($event))"
        />
        <AppDateTimePicker
          v-else
          :model-value="row.due_date"
          density="compact"
          placeholder="Due date"
          :config="{ dateFormat: 'Y-m-d' }"
          :error-messages="errorFor(index, 'due_date')"
          @update:model-value="change(index, 'due_date', $event || null)"
        />
      </VCol>
      <VCol cols="2" md="1" class="text-end">
        <IconBtn size="small" @click="remove(index)">
          <VIcon icon="tabler-x" size="18" />
        </IconBtn>
      </VCol>
    </VRow>
    <VBtn size="small" variant="tonal" prepend-icon="tabler-plus" @click="add">
      Add subtask
    </VBtn>
  </div>
</template>

<script setup>
import { ref, watch, nextTick } from "vue";

// Props
const props = defineProps({
  modelValue: {
    type: String,
    default: "",
  },
  variables: {
    type: Array,
    default: () => [],
  },
  rows: {
    type: Number,
    default: 5,
  },
  placeholder: String,
  label: String,
  errorMessages: {
    type: String,
    default: "",
  },
});

// Emits
const emit = defineEmits(["update:modelValue", "update:variables"]);

const variableList = computed(() => {
  return Object.entries(props.variables || {}).map(([key, value]) => ({
    key,
    ...value,
  }));
});

const textarea = ref(null);
const draggedVariable = ref(null);

// Local state (IMPORTANT: fallback to empty string)
const localValue = ref(props.modelValue || "");

// Sync parent → child
watch(
  () => props.modelValue,
  (val) => {
    localValue.value = val || "";
  },
);

// Sync child → parent
watch(localValue, (val) => {
  emit("update:modelValue", val);
  extractVariables(val);
});

const extractedVariables = ref([]);

const extractVariables = (text) => {
  if (!text) {
    extractedVariables.value = [];
    emit("update:variables", []);
    return;
  }

  const matches = text.match(/{{(.*?)}}/g);

  const vars = matches
    ? [...new Set(matches.map((v) => v.replace(/[{}]/g, "")))]
    : [];

  extractedVariables.value = vars;

  emit("update:variables", vars);
};

// 🧲 Drag start
const onDragStart = (v) => {
  draggedVariable.value = v;
};

// 🎯 Drop insert
const onDrop = (event) => {
  event.preventDefault();
  event.stopPropagation();

  if (!draggedVariable.value) return;

  insertAtCursor(draggedVariable.value.value);
  draggedVariable.value = null;
};

// 👇 CLICK INSERT
const insertVariable = (v) => {
  insertAtCursor(v.value);
};

// 🧠 SAFE insert logic (drag + click + manual safe)
const insertAtCursor = (value) => {
  const el = textarea.value?.$el?.querySelector("textarea");

  // fallback if textarea not found
  if (!el) {
    localValue.value += value;
    return;
  }

  const start = el.selectionStart ?? localValue.value.length;
  const end = el.selectionEnd ?? localValue.value.length;

  localValue.value =
    localValue.value.slice(0, start) +
    "{{" +
    value +
    "}}" +
    localValue.value.slice(end);

  nextTick(() => {
    el.selectionStart = el.selectionEnd = start + value.length;
  });
};
</script>

<template>
  <div class="flex flex-col gap-3">
    <div v-if="variableList?.length" class="d-flex gap-2 flex-wrap mb-2">
      <VChip
        v-for="v in variableList"
        :key="v.value"
        variant="outlined"
        draggable="true"
        @dragstart="onDragStart(v)"
        @click="insertVariable(v)"
        class="cursor-pointer"
        size="small"
      >
        {{ v.label }}
      </VChip>
    </div>

    <AppTextarea
      ref="textarea"
      :rows="rows"
      v-model="localValue"
      :label="label"
      :placeholder="placeholder"
      :error-messages="errorMessages"
      persistent-placeholder
      @drop.prevent.stop="onDrop"
      @dragover.prevent
    />
  </div>
</template>

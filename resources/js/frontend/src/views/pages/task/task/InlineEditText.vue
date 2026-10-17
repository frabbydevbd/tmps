<script setup>
const props = defineProps({
  modelValue: { type: [String, Number], default: null },
  editable: { type: Boolean, default: false },
  multiline: { type: Boolean, default: false },
  placeholder: { type: String, default: "Click to add" },
  emptyText: { type: String, default: "—" },
  type: { type: String, default: "text" },
  displayClass: { type: String, default: "" },
});

const emit = defineEmits(["save"]);

const isEditing = ref(false);
const draft = ref("");
const isSaving = ref(false);

const start = () => {
  if (!props.editable || isEditing.value) return;
  draft.value = props.modelValue ?? "";
  isEditing.value = true;
};

const cancel = () => {
  isEditing.value = false;
};

const save = async () => {
  if (!isEditing.value || isSaving.value) return;
  const value = typeof draft.value === "string" ? draft.value.trim() : draft.value;
  if ((value ?? "") === (props.modelValue ?? "")) {
    isEditing.value = false;

    return;
  }
  isSaving.value = true;
  try {
    await new Promise((resolve, reject) => emit("save", value === "" ? null : value, resolve, reject));
    isEditing.value = false;
  } catch {
    // Keep the editor open so the text is not lost.
  } finally {
    isSaving.value = false;
  }
};
</script>

<template>
  <div class="inline-edit">
    <template v-if="isEditing">
      <AppTextarea
        v-if="props.multiline"
        v-model="draft"
        auto-grow
        rows="3"
        autofocus
        :placeholder="props.placeholder"
        @keydown.esc="cancel"
      />
      <AppTextField
        v-else
        v-model="draft"
        :type="props.type"
        autofocus
        density="compact"
        :loading="isSaving"
        :placeholder="props.placeholder"
        @keydown.enter.prevent="save"
        @keydown.esc="cancel"
        @blur="save"
      />
      <div v-if="props.multiline" class="d-flex gap-2 mt-2">
        <VBtn size="small" :loading="isSaving" @click="save">Save</VBtn>
        <VBtn size="small" variant="text" @click="cancel">Cancel</VBtn>
      </div>
    </template>
    <div
      v-else
      class="inline-edit__display"
      :class="[props.displayClass, { 'inline-edit__display--editable': props.editable }]"
      :role="props.editable ? 'button' : undefined"
      :tabindex="props.editable ? 0 : undefined"
      @click="start"
      @keydown.enter="start"
    >
      <slot :value="props.modelValue">
        <span v-if="props.modelValue !== null && props.modelValue !== ''" :style="props.multiline ? 'white-space: pre-line' : ''">
          {{ props.modelValue }}
        </span>
        <span v-else class="text-disabled">{{ props.editable ? props.placeholder : props.emptyText }}</span>
      </slot>
    </div>
  </div>
</template>

<style scoped>
.inline-edit__display {
  border-radius: 6px;
  margin-inline: -6px;
  padding-block: 2px;
  padding-inline: 6px;
}

.inline-edit__display--editable {
  cursor: text;
}

.inline-edit__display--editable:hover,
.inline-edit__display--editable:focus-visible {
  background: rgba(var(--v-theme-on-surface), 0.05);
  outline: none;
}
</style>

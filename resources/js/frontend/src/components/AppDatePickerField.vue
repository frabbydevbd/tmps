<script setup>
import { ref, computed } from "vue";

const props = defineProps({
  modelValue: { type: [String, Date], default: null },
  label: { type: String, default: "" },
  placeholder: { type: String, default: "--" },
  variant: { type: String, default: "underlined" },
  errorMessages: { type: String, default: "" },
  clearable: { type: Boolean, default: false },
  disabled: { type: Boolean, default: false },
});

const emit = defineEmits(["update:modelValue"]);

const menu = ref(false);
const date_model = ref(null);

const model = computed({
  get: () => props.modelValue,
  set: (val) => emit("update:modelValue", val),
});

const getDateFormat = (value) => {
  const date = new Date(value);
  return (
    date.getFullYear() +
    "-" +
    String(date.getMonth() + 1).padStart(2, "0") +
    "-" +
    String(date.getDate()).padStart(2, "0")
  );
};

const formattedDate = computed(() => {
  if (!model.value && !date_model.value) return "";
  const d = new Date(date_model.value || model.value);
  return d.toLocaleDateString("en-GB", {
    day: "numeric",
    month: "long",
    year: "numeric",
  });
});

const onSelect = (value) => {
  date_model.value = value;
  model.value = getDateFormat(value);
  menu.value = false;
};
</script>

<template>
  <VMenu v-model="menu" :close-on-content-click="false">
    <template #activator="{ props: activatorProps }">
      <label v-if="label" class="custom-lable">{{ label }}</label>
      <VTextField
        v-model="formattedDate"
        :placeholder="placeholder"
        v-bind="activatorProps"
        :variant="variant"
        :error-messages="errorMessages"
        :disabled="disabled"
        :clearable="clearable"
        readonly
      />
    </template>
    <VDatePicker v-model="date_model" @update:model-value="onSelect" />
  </VMenu>
</template>

<style scoped>
.custom-lable {
  font-size: calc(14px * var(--font-scale, 1));
}
</style>

<script setup>
const props = defineProps({
  modelValue: { type: Array, default: () => [] },
  errors: { type: Object, default: null },
  errorKey: { type: String, default: "checklist" },
});

const emit = defineEmits(["update:modelValue"]);

const newItem = ref("");

const update = (items) => emit("update:modelValue", items);
const add = () => {
  const title = newItem.value.trim();
  if (!title) return;
  update([...props.modelValue, title]);
  newItem.value = "";
};
const change = (index, value) =>
  update(props.modelValue.map((item, i) => (i === index ? value : item)));
const remove = (index) => update(props.modelValue.filter((_, i) => i !== index));
const errorFor = (index) => props.errors?.get(`${props.errorKey}.${index}`);
</script>

<template>
  <div>
    <div
      v-for="(item, index) in props.modelValue"
      :key="index"
      class="d-flex align-center gap-2 mb-2"
    >
      <VIcon icon="tabler-square" size="18" class="text-disabled" />
      <AppTextField
        :model-value="item"
        density="compact"
        :error-messages="errorFor(index)"
        @update:model-value="change(index, $event)"
      />
      <IconBtn size="small" @click="remove(index)">
        <VIcon icon="tabler-x" size="18" />
      </IconBtn>
    </div>
    <AppTextField
      v-model="newItem"
      density="compact"
      placeholder="Add a checklist item and press Enter"
      prepend-inner-icon="tabler-plus"
      @keydown.enter.prevent="add"
      @blur="add"
    />
  </div>
</template>

<script setup>
// Filter-bar facet in the design's style: "Status  All statuses ▾" with a
// checked option list.
const props = defineProps({
  label: { type: String, required: true },
  modelValue: { type: [String, Number, null], default: null },
  items: { type: Array, required: true },
  itemTitle: { type: String, default: "title" },
  itemValue: { type: String, default: "value" },
  // Shown when nothing is picked; picking it clears the facet.
  allLabel: { type: String, default: "All" },
  clearable: { type: Boolean, default: true },
});

const emit = defineEmits(["update:modelValue"]);

const selected = computed(() => props.items.find((item) => item[props.itemValue] == props.modelValue) ?? null);
const isActive = computed(() => props.clearable && props.modelValue !== null && props.modelValue !== undefined && props.modelValue !== "");
</script>

<template>
  <VMenu location="bottom start">
    <template #activator="{ props: menuProps }">
      <button v-bind="menuProps" type="button" class="facet-btn" :class="{ 'is-active': isActive }">
        <span class="facet-btn__label">{{ props.label }}</span>
        <span class="facet-btn__value">{{ selected?.[props.itemTitle] ?? props.allLabel }}</span>
        <VIcon icon="tabler-chevron-down" size="14" class="text-disabled" />
      </button>
    </template>
    <VList min-width="210" class="py-1">
      <VListItem v-if="props.clearable" @click="emit('update:modelValue', null)">
        <template #prepend>
          <VIcon :icon="!isActive ? 'tabler-check' : 'tabler-point'" :class="isActive && 'invisible'" size="16" class="me-2 text-primary" />
        </template>
        <VListItemTitle>{{ props.allLabel }}</VListItemTitle>
      </VListItem>
      <VListItem v-for="item in props.items" :key="item[props.itemValue]" @click="emit('update:modelValue', item[props.itemValue])">
        <template #prepend>
          <VIcon icon="tabler-check" size="16" class="me-2 text-primary" :class="item[props.itemValue] != props.modelValue && 'invisible'" />
          <VIcon v-if="item.color" icon="tabler-circle-filled" :color="item.color" size="9" class="me-2" />
          <VIcon v-else-if="item.icon" :icon="item.icon" size="16" class="me-2" />
        </template>
        <VListItemTitle>{{ item[props.itemTitle] }}</VListItemTitle>
      </VListItem>
    </VList>
  </VMenu>
</template>

<style scoped>
.invisible {
  visibility: hidden;
}
</style>

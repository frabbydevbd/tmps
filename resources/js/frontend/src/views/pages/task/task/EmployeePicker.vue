<script setup>
import ApiCrud from "@/@core/utils/api/ApiCrud";
import { avatarColor, initials } from "@/views/pages/task/task/taskDisplay.js";

const props = defineProps({
  modelValue: { type: [Number, Array], default: null },
  multiple: { type: Boolean, default: false },
  // Employees already on the task, so selected values show names before any search.
  known: { type: Array, default: () => [] },
  excludeIds: { type: Array, default: () => [] },
  label: { type: String, default: undefined },
  placeholder: { type: String, default: "Search people" },
  density: { type: String, default: "default" },
  clearable: { type: Boolean, default: true },
  disabled: { type: Boolean, default: false },
  autofocus: { type: Boolean, default: false },
  // Open the suggestion list right away (e.g. inside a list-row menu).
  startOpen: { type: Boolean, default: false },
  errorMessages: { type: [String, Array], default: undefined },
});

const emit = defineEmits(["update:modelValue"]);

const api = new ApiCrud();
const results = ref([]);
const isLoading = ref(false);
const isMenuOpen = ref(false);

const items = computed(() => {
  const byId = new Map();
  [...props.known, ...results.value]
    .filter(Boolean)
    .forEach((employee) => byId.set(employee.id, { ...byId.get(employee.id), ...employee }));

  return [...byId.values()].filter((employee) => !props.excludeIds.includes(employee.id));
});

const describe = (employee) =>
  [employee.department?.name, employee.team?.name, employee.company?.name].filter(Boolean).join(" · ") ||
  employee.code ||
  "";

const search = async (text = "") => {
  isLoading.value = true;
  try {
    const { data } = await api.get("/task/assignable-employees", { search_data: text });
    results.value = data.data;
  } finally {
    isLoading.value = false;
  }
};
const searchLater = debounce((text) => search(text ?? ""), 300);

// Vuetify autocompletes do not re-emit native focus events, so load the first
// page when the field gains focus or its menu opens.
const loadFirstPage = (active) => {
  if (active && !results.value.length && !isLoading.value) search();
};

onMounted(async () => {
  if (!props.startOpen) return;
  await search();
  isMenuOpen.value = true;
});
</script>

<template>
  <AppAutocomplete
    :model-value="props.modelValue"
    :items="items"
    item-title="name"
    item-value="id"
    :multiple="props.multiple"
    :chips="props.multiple"
    :closable-chips="props.multiple"
    :label="props.label"
    :placeholder="props.placeholder"
    :density="props.density"
    :clearable="props.clearable"
    :disabled="props.disabled"
    :autofocus="props.autofocus"
    :loading="isLoading"
    :error-messages="props.errorMessages"
    no-filter
    no-data-text="No people found in your scope"
    @update:focused="loadFirstPage"
    v-model:menu="isMenuOpen"
    @update:menu="loadFirstPage"
    @update:search="searchLater"
    @update:model-value="emit('update:modelValue', $event ?? (props.multiple ? [] : null))"
  >
    <template #item="{ props: itemProps, item }">
      <VListItem v-bind="itemProps" :title="item.raw.name" :subtitle="describe(item.raw)">
        <template #prepend>
          <VAvatar :color="avatarColor(item.raw.id)" variant="tonal" size="30" class="me-2">
            <span class="text-sm">{{ initials(item.raw.name) }}</span>
          </VAvatar>
        </template>
      </VListItem>
    </template>
    <template v-if="!props.multiple" #prepend-inner>
      <VAvatar
        v-if="props.modelValue"
        :color="avatarColor(props.modelValue)"
        variant="tonal"
        size="24"
      >
        <span class="text-caption">{{ initials(items.find((e) => e.id === props.modelValue)?.name) }}</span>
      </VAvatar>
      <VIcon v-else icon="tabler-user" size="20" />
    </template>
  </AppAutocomplete>
</template>

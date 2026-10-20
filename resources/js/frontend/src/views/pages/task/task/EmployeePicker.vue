<script setup>
import ApiCrud from "@/@core/utils/api/ApiCrud";
import { formatHours, workloadStatus } from "@/store/features/workload/Workload.js";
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
  // Show each person's load this week and warn when picking someone who is full.
  showWorkload: { type: Boolean, default: false },
  // Per-person badges keyed by employee id, e.g. meeting availability:
  // { label, color, icon, detail }. Shown instead of the workload chip.
  annotations: { type: Object, default: null },
});

// "picked" carries the chosen people themselves, for callers that show their names.
// "results" carries the ids of the people just loaded, so callers can annotate them.
const emit = defineEmits(["update:modelValue", "picked", "results"]);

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
    const { data } = await api.get("/task/assignable-employees", {
      search_data: text,
      with_workload: props.showWorkload ? 1 : null,
    });
    results.value = data.data;
    emit("results", results.value.map((employee) => employee.id));
  } finally {
    isLoading.value = false;
  }
};
const loadLabel = (workload) => (workload.load_percent === null ? "Over" : `${workload.load_percent}%`);

// Assigning is never blocked; the field only warns about people who are full this week.
const workloadHint = computed(() => {
  if (!props.showWorkload || props.multiple || !props.modelValue) return undefined;
  const workload = items.value.find((employee) => employee.id === props.modelValue)?.workload;
  if (!workload || !["over", "busy"].includes(workload.status)) return undefined;

  return workload.status === "over"
    ? `Over capacity this week: ${formatHours(workload.assigned_minutes)} of ${formatHours(workload.capacity_minutes)} assigned.`
    : `Nearly full this week: ${formatHours(Math.max(0, workload.available_minutes))} free.`;
});

const searchLater = debounce((text) => search(text ?? ""), 300);

const update = (value) => {
  const normalized = value ?? (props.multiple ? [] : null);
  const ids = Array.isArray(normalized) ? normalized : [normalized].filter(Boolean);
  emit("update:modelValue", normalized);
  emit("picked", items.value.filter((employee) => ids.includes(employee.id)));
};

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
    :hint="workloadHint"
    :persistent-hint="!!workloadHint"
    :class="{ 'workload-warning': workloadHint }"
    no-filter
    no-data-text="No people found in your scope"
    @update:focused="loadFirstPage"
    v-model:menu="isMenuOpen"
    @update:menu="loadFirstPage"
    @update:search="searchLater"
    @update:model-value="update"
  >
    <template #item="{ props: itemProps, item }">
      <VListItem v-bind="itemProps" :title="item.raw.name" :subtitle="describe(item.raw)">
        <template #prepend>
          <VAvatar :color="avatarColor(item.raw.id)" variant="tonal" size="30" class="me-2">
            <span class="text-sm">{{ initials(item.raw.name) }}</span>
          </VAvatar>
        </template>
        <template v-if="props.annotations?.[item.raw.id]" #append>
          <VChip
            size="x-small"
            variant="tonal"
            :color="props.annotations[item.raw.id].color"
            :prepend-icon="props.annotations[item.raw.id].icon"
            class="annotation-chip"
          >
            {{ props.annotations[item.raw.id].label }}
          </VChip>
          <VTooltip v-if="props.annotations[item.raw.id].detail" activator="parent" location="end" max-width="300">
            {{ props.annotations[item.raw.id].detail }}
          </VTooltip>
        </template>
        <template v-else-if="props.showWorkload && item.raw.workload" #append>
          <VChip size="x-small" variant="tonal" :color="workloadStatus(item.raw.workload.status).color" class="font-mono">
            {{ loadLabel(item.raw.workload) }}
          </VChip>
          <VTooltip activator="parent" location="end">
            This week: {{ formatHours(item.raw.workload.assigned_minutes) }} of {{ formatHours(item.raw.workload.capacity_minutes) }} assigned
          </VTooltip>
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

<style scoped>
.annotation-chip {
  font-weight: 600;
}

.workload-warning :deep(.v-messages) {
  color: rgb(var(--v-theme-warning));
  opacity: 1;
}
</style>

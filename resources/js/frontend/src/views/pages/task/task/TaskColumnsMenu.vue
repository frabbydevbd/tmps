<script setup>
import { useTaskStore } from "@/store/features/task/Task.js";
import { DEFAULT_TABLE_COLUMNS, TABLE_COLUMNS } from "@/views/pages/task/task/taskTableColumns.js";

// Pick the table's columns; the choice is kept in this browser and saved with a view.
const props = defineProps({
  compact: { type: Boolean, default: false },
});

const taskStore = useTaskStore();
const isChosen = (key) => taskStore.tableColumns.includes(key);
const toggle = (key) => {
  taskStore.setTableColumns(isChosen(key) ? taskStore.tableColumns.filter((item) => item !== key) : [...taskStore.tableColumns, key]);
};
const isDefault = computed(() => taskStore.tableColumns.join() === DEFAULT_TABLE_COLUMNS.join());
</script>

<template>
  <VMenu location="bottom end" :close-on-content-click="false">
    <template #activator="{ props: menuProps }">
      <button v-bind="menuProps" type="button" class="facet-btn" :class="{ 'is-active': !isDefault }" aria-label="Choose columns">
        <VIcon icon="tabler-columns-3" size="14" />
        <template v-if="!props.compact">
          <span class="facet-btn__label">Columns</span>
          <span class="facet-btn__value">{{ taskStore.tableColumns.length + 2 }}</span>
        </template>
      </button>
    </template>
    <VCard width="260">
      <VList density="compact" class="py-1">
        <VListSubheader>Show columns</VListSubheader>
        <VListItem disabled>
          <template #prepend><VCheckboxBtn :model-value="true" density="compact" disabled class="me-1" /></template>
          <VListItemTitle>Key and summary</VListItemTitle>
        </VListItem>
        <VListItem v-for="column in TABLE_COLUMNS" :key="column.key" @click="toggle(column.key)">
          <template #prepend>
            <VCheckboxBtn :model-value="isChosen(column.key)" density="compact" class="me-1" tabindex="-1" />
          </template>
          <VListItemTitle>{{ column.title }}</VListItemTitle>
        </VListItem>
      </VList>
      <VDivider />
      <div class="d-flex align-center px-4 py-2">
        <span class="text-caption text-medium-emphasis">Saved with a view</span>
        <VSpacer />
        <VBtn size="small" variant="text" :disabled="isDefault" @click="taskStore.setTableColumns(DEFAULT_TABLE_COLUMNS)">Reset</VBtn>
      </div>
    </VCard>
  </VMenu>
</template>

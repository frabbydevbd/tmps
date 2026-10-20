<script setup>
import { TASK_LAYOUTS, useTaskStore } from "@/store/features/task/Task.js";
import Swal from "sweetalert2";

// Personal saved views: filters, layout and grouping under a name.
const props = defineProps({
  // Icon-only button unless a view is applied.
  compact: { type: Boolean, default: false },
});

const taskStore = useTaskStore();
const isOpen = ref(false);

const layoutIcon = (layout) => TASK_LAYOUTS.find((item) => item.value === layout)?.icon ?? "tabler-list";

const saveAsNew = async () => {
  isOpen.value = false;
  const result = await Swal.fire({
    title: "Save view",
    input: "text",
    inputLabel: "Name",
    inputPlaceholder: "e.g. My urgent work",
    inputAttributes: { maxlength: 60 },
    showCancelButton: true,
    confirmButtonText: "<span style='color: #ffffff'>Save</span>",
    cancelButtonText: "<span style='color: #ffffff'>Cancel</span>",
    confirmButtonColor: "#3085d6",
    cancelButtonColor: "#d33",
    inputValidator: (value) => (!value?.trim() ? "Please enter a name." : undefined),
  });
  if (!result.isConfirmed) return;

  await taskStore.saveView(result.value.trim()).catch(() => {});
};

const apply = (view) => {
  isOpen.value = false;
  taskStore.applyView(view);
};

onMounted(() => taskStore.fetchSavedViews());
</script>

<template>
  <VMenu v-model="isOpen" location="bottom start" :close-on-content-click="false">
    <template #activator="{ props: menuProps }">
      <button v-bind="menuProps" type="button" class="facet-btn views-btn" :class="{ 'is-active': taskStore.activeView }" aria-label="Saved views">
        <VIcon icon="tabler-bookmarks" size="14" />
        <span v-if="taskStore.activeView" class="facet-btn__value text-truncate">{{ taskStore.activeView.name }}</span>
        <span v-else-if="!props.compact" class="facet-btn__value">Views</span>
        <VIcon v-if="!props.compact || taskStore.activeView" icon="tabler-chevron-down" size="14" class="text-disabled" />
      </button>
    </template>

    <VCard width="300">
      <VList density="compact" class="py-1">
        <VListSubheader>Saved views</VListSubheader>
        <VListItem
          v-for="view in taskStore.savedViews"
          :key="view.id"
          :active="taskStore.activeViewId === view.id"
          color="primary"
          @click="apply(view)"
        >
          <template #prepend>
            <VIcon :icon="layoutIcon(view.layout)" size="18" class="me-2" />
          </template>
          <VListItemTitle>{{ view.name }}</VListItemTitle>
          <template #append>
            <IconBtn size="x-small" :aria-label="`Delete ${view.name}`" @click.stop="taskStore.deleteView(view)">
              <VIcon icon="tabler-trash" size="16" />
            </IconBtn>
          </template>
        </VListItem>
        <div v-if="!taskStore.savedViews.length" class="text-body-2 text-disabled px-4 pb-2">
          Save filters, layout and grouping you use often.
        </div>
      </VList>
      <VDivider />
      <VList density="compact" class="py-1">
        <VListItem
          v-if="taskStore.activeView"
          prepend-icon="tabler-device-floppy"
          :title="`Update “${taskStore.activeView.name}”`"
          subtitle="Save the current filters into this view"
          @click="isOpen = false; taskStore.updateView(taskStore.activeView).catch(() => {})"
        />
        <VListItem prepend-icon="tabler-plus" title="Save current view…" @click="saveAsNew" />
      </VList>
    </VCard>
  </VMenu>
</template>

<style scoped>
.views-btn {
  max-inline-size: 13rem;
}
</style>

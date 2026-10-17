<script setup>
import { useTaskStore } from "@/store/features/task/Task.js";
import { timeAgo } from "@/views/pages/task/task/taskDisplay.js";

const props = defineProps({
  task: { type: Object, required: true },
  editable: { type: Boolean, default: false },
});

const taskStore = useTaskStore();

const items = computed(() => props.task.checklist ?? []);
const completedCount = computed(() => items.value.filter((item) => item.is_completed).length);
const percent = computed(() =>
  items.value.length ? Math.floor((completedCount.value * 100) / items.value.length) : 0,
);

const newTitle = ref("");
const isAdding = ref(false);
const editingId = ref(null);
const editingTitle = ref("");
const busyId = ref(null);
const draggedId = ref(null);
const dropTargetId = ref(null);

const run = async (id, action) => {
  busyId.value = id;
  try {
    await action();
  } catch {
    // The store already shows the error.
  } finally {
    busyId.value = null;
  }
};

const addItem = async () => {
  const title = newTitle.value.trim();
  if (!title) return;
  isAdding.value = true;
  try {
    await taskStore.addChecklistItem(props.task, title);
    newTitle.value = "";
  } catch {
    // Keep the typed text so it can be retried.
  } finally {
    isAdding.value = false;
  }
};

const toggle = (item) =>
  run(item.id, () => taskStore.updateChecklistItem(props.task, item, { is_completed: !item.is_completed }));

const startEdit = (item) => {
  editingId.value = item.id;
  editingTitle.value = item.title;
};

const saveEdit = (item) => {
  const title = editingTitle.value.trim();
  editingId.value = null;
  if (!title || title === item.title) return;
  run(item.id, () => taskStore.updateChecklistItem(props.task, item, { title }));
};

const remove = (item) => run(item.id, () => taskStore.removeChecklistItem(props.task, item));

const onDrop = (target) => {
  const sourceId = draggedId.value;
  draggedId.value = null;
  dropTargetId.value = null;
  if (!sourceId || sourceId === target.id) return;

  const ids = items.value.map((item) => item.id).filter((id) => id !== sourceId);
  ids.splice(ids.indexOf(target.id), 0, sourceId);
  run(sourceId, () => taskStore.reorderChecklist(props.task, ids));
};
</script>

<template>
  <VCard>
    <VCardItem>
      <VCardTitle>Checklist</VCardTitle>
      <VCardSubtitle v-if="items.length">
        {{ completedCount }} of {{ items.length }} done
      </VCardSubtitle>
      <template #append>
        <VProgressCircular
          v-if="items.length"
          :model-value="percent"
          :color="percent === 100 ? 'success' : 'primary'"
          size="40"
          width="4"
        >
          <span class="text-caption">{{ percent }}%</span>
        </VProgressCircular>
      </template>
    </VCardItem>

    <VList v-if="items.length" class="py-0 checklist">
      <VListItem
        v-for="item in items"
        :key="item.id"
        class="checklist-item"
        :class="{
          'checklist-item--drop': dropTargetId === item.id,
          'checklist-item--busy': busyId === item.id,
        }"
        :draggable="props.editable && editingId !== item.id"
        @dragstart="draggedId = item.id"
        @dragover.prevent="dropTargetId = item.id"
        @dragleave="dropTargetId = null"
        @drop.prevent="onDrop(item)"
      >
        <template #prepend>
          <VIcon
            v-if="props.editable"
            icon="tabler-grip-vertical"
            size="18"
            class="drag-handle text-disabled me-1"
          />
          <VCheckboxBtn
            :model-value="item.is_completed"
            :disabled="!props.editable || busyId === item.id"
            color="success"
            @update:model-value="toggle(item)"
          />
        </template>

        <AppTextField
          v-if="editingId === item.id"
          v-model="editingTitle"
          density="compact"
          autofocus
          @keydown.enter.prevent="saveEdit(item)"
          @keydown.esc="editingId = null"
          @blur="saveEdit(item)"
        />
        <template v-else>
          <VListItemTitle
            class="text-wrap"
            :class="{ 'text-decoration-line-through text-medium-emphasis': item.is_completed }"
            @dblclick="props.editable && startEdit(item)"
          >
            {{ item.title }}
          </VListItemTitle>
          <VListItemSubtitle v-if="item.is_completed && item.completedBy">
            Done by {{ item.completedBy.name }} {{ timeAgo(item.completed_at) }}
          </VListItemSubtitle>
        </template>

        <template v-if="props.editable && editingId !== item.id" #append>
          <div class="item-actions">
            <IconBtn size="small" @click="startEdit(item)">
              <VIcon icon="tabler-pencil" size="18" />
              <VTooltip activator="parent">Rename</VTooltip>
            </IconBtn>
            <IconBtn size="small" color="error" @click="remove(item)">
              <VIcon icon="tabler-trash" size="18" />
              <VTooltip activator="parent">Remove</VTooltip>
            </IconBtn>
          </div>
        </template>
      </VListItem>
    </VList>

    <VCardText v-else-if="!props.editable" class="text-disabled pt-0">
      No checklist items.
    </VCardText>

    <VCardText v-if="props.editable" :class="{ 'pt-0': !items.length, 'pt-3': items.length }">
      <AppTextField
        v-model="newTitle"
        placeholder="Add an item and press Enter"
        prepend-inner-icon="tabler-plus"
        :loading="isAdding"
        :disabled="isAdding"
        @keydown.enter.prevent="addItem"
      />
      <div v-if="items.length > 1" class="text-caption text-disabled mt-2">
        Drag items to reorder · double-click to rename
      </div>
    </VCardText>
  </VCard>
</template>

<style scoped>
.checklist-item {
  border-block-start: 1px solid transparent;
  transition: background-color 0.15s ease;
}

.checklist-item--drop {
  border-block-start-color: rgb(var(--v-theme-primary));
}

.checklist-item--busy {
  opacity: 0.6;
}

.drag-handle {
  cursor: grab;
}

.item-actions {
  opacity: 0;
  transition: opacity 0.15s ease;
}

.checklist-item:hover .item-actions,
.checklist-item:focus-within .item-actions {
  opacity: 1;
}

@media (hover: none) {
  .item-actions {
    opacity: 1;
  }
}
</style>

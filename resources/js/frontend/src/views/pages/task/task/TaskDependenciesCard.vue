<script setup>
import ApiCrud from "@/@core/utils/api/ApiCrud";
import { useTaskStore } from "@/store/features/task/Task.js";
import { formatDate } from "@/views/pages/task/task/taskDisplay.js";

const props = defineProps({
  task: { type: Object, required: true },
  editable: { type: Boolean, default: false },
});

const taskStore = useTaskStore();
const api = new ApiCrud();

const isAdding = ref(false);
const selectedId = ref(null);
const options = ref([]);

const existingIds = computed(() => [
  props.task.id,
  ...(props.task.blocked_by ?? []).map((blocker) => blocker.id),
]);

const fetchOptions = async (search = "") => {
  const { data } = await api.get("/task/active/tasks", {
    company_id: props.task.company_id,
    exclude_id: props.task.id,
    search_data: search,
  });
  options.value = data.data
    .filter((task) => !existingIds.value.includes(task.id))
    .map((task) => ({ ...task, label: `${task.code} — ${task.title}` }));
};
const searchOptions = debounce((text) => fetchOptions(text ?? ""), 400);

const openPicker = () => {
  isAdding.value = true;
  selectedId.value = null;
  fetchOptions();
};

const addBlocker = async () => {
  if (!selectedId.value) return;
  try {
    await taskStore.addBlocker(props.task, selectedId.value);
    isAdding.value = false;
  } catch {
    // The store already shows why the dependency was rejected.
  }
};
</script>

<template>
  <VCard>
    <VCardItem>
      <VCardTitle>Dependencies</VCardTitle>
      <template v-if="props.editable && !isAdding" #append>
        <VBtn size="small" variant="tonal" prepend-icon="tabler-link" @click="openPicker">
          Add blocker
        </VBtn>
      </template>
    </VCardItem>

    <VCardText v-if="isAdding" class="pt-0">
      <div class="d-flex gap-2 align-start">
        <AppAutocomplete
          v-model="selectedId"
          class="flex-grow-1"
          placeholder="Search a task this one waits for"
          :items="options"
          item-title="label"
          item-value="id"
          no-data-text="No open tasks in this company"
          autofocus
          @update:search="searchOptions"
        />
        <VBtn :disabled="!selectedId" @click="addBlocker">Add</VBtn>
        <VBtn variant="text" @click="isAdding = false">Cancel</VBtn>
      </div>
    </VCardText>

    <VCardText class="pt-0">
      <div class="text-caption text-medium-emphasis mb-2">BLOCKED BY</div>
      <VList v-if="props.task.blocked_by?.length" density="compact" class="py-0 mb-2">
        <VListItem
          v-for="blocker in props.task.blocked_by"
          :key="blocker.id"
          :to="{ name: 'task-task-id', params: { id: blocker.id } }"
          class="px-0"
        >
          <template #prepend>
            <VIcon
              :icon="blocker.is_open ? 'tabler-lock' : 'tabler-lock-open'"
              :color="blocker.is_open ? 'warning' : 'success'"
              size="20"
              class="me-2"
            />
          </template>
          <VListItemTitle class="text-wrap">{{ blocker.code }} · {{ blocker.title }}</VListItemTitle>
          <VListItemSubtitle>
            {{ blocker.status?.name }}
            <template v-if="blocker.due_date"> · due {{ formatDate(blocker.due_date) }}</template>
          </VListItemSubtitle>
          <template v-if="props.editable" #append>
            <IconBtn size="small" @click.prevent.stop="taskStore.removeBlocker(props.task, blocker)">
              <VIcon icon="tabler-unlink" size="18" />
              <VTooltip activator="parent">Remove dependency</VTooltip>
            </IconBtn>
          </template>
        </VListItem>
      </VList>
      <p v-else-if="!props.task.hidden_blockers_count" class="text-disabled mb-2">
        Nothing blocks this task.
      </p>
      <p v-if="props.task.hidden_blockers_count" class="text-body-2 text-medium-emphasis mb-2">
        <VIcon icon="tabler-eye-off" size="16" />
        {{ props.task.hidden_blockers_count }} more blocker(s) you do not have access to.
      </p>

      <div class="text-caption text-medium-emphasis mt-4 mb-2">WAITING ON THIS TASK</div>
      <VList v-if="props.task.blocking?.length" density="compact" class="py-0">
        <VListItem
          v-for="waiting in props.task.blocking"
          :key="waiting.id"
          :to="{ name: 'task-task-id', params: { id: waiting.id } }"
          class="px-0"
        >
          <template #prepend>
            <VIcon icon="tabler-hourglass" size="20" class="me-2 text-medium-emphasis" />
          </template>
          <VListItemTitle class="text-wrap">{{ waiting.code }} · {{ waiting.title }}</VListItemTitle>
          <VListItemSubtitle>{{ waiting.status?.name }}</VListItemSubtitle>
        </VListItem>
      </VList>
      <p v-else class="text-disabled mb-0">No tasks are waiting on this one.</p>
    </VCardText>
  </VCard>
</template>

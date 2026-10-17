<script setup>
import { useTaskStore } from "@/store/features/task/Task.js";
import TaskRepeatDialog from "@/views/pages/task/task/TaskRepeatDialog.vue";
import { formatDate } from "@/views/pages/task/task/taskDisplay.js";

const props = defineProps({
  task: { type: Object, required: true },
  editable: { type: Boolean, default: false },
});

const taskStore = useTaskStore();
const isDialogOpen = ref(false);
const series = computed(() => props.task.recurrence);
</script>

<template>
  <VCard>
    <VCardItem>
      <VCardTitle>Repeat</VCardTitle>
      <template v-if="props.editable && !props.task.parent_id" #append>
        <VBtn size="small" variant="tonal" :prepend-icon="series ? 'tabler-edit' : 'tabler-repeat'" @click="isDialogOpen = true">
          {{ series ? (series.is_active ? "Edit" : "Resume") : "Set up" }}
        </VBtn>
      </template>
    </VCardItem>

    <VCardText v-if="!series" class="pt-0 text-disabled">
      <template v-if="props.task.parent_id">Subtasks cannot repeat.</template>
      <template v-else>This task does not repeat.</template>
    </VCardText>

    <VCardText v-else class="pt-0">
      <div class="d-flex align-center gap-2 mb-1">
        <VIcon icon="tabler-repeat" :color="series.is_active ? 'primary' : 'secondary'" />
        <span class="font-weight-medium">{{ series.summary }}</span>
        <VChip v-if="!series.is_active" size="x-small" variant="outlined">Stopped</VChip>
      </div>
      <div class="text-body-2 text-medium-emphasis mb-3">
        {{ series.occurrences_count }} created ·
        <template v-if="series.is_active && series.next_occurrence_date">
          next {{ formatDate(series.next_occurrence_date) }}
          {{ series.generate_when === "completion" ? "(after this one is closed)" : "" }}
        </template>
        <template v-else-if="series.is_active">no more occurrences</template>
        <template v-else>no new occurrences</template>
        · {{ series.timezone }}
      </div>

      <div class="text-caption text-medium-emphasis mb-1">RECENT OCCURRENCES</div>
      <VList density="compact" class="py-0">
        <VListItem
          v-for="occurrence in props.task.occurrences"
          :key="occurrence.id"
          :to="occurrence.id === props.task.id ? undefined : { name: 'task-task-id', params: { id: occurrence.id } }"
          class="px-0"
          :active="occurrence.id === props.task.id"
        >
          <template #prepend>
            <VIcon icon="tabler-circle-filled" :color="occurrence.status?.color" size="10" class="me-2" />
          </template>
          <VListItemTitle>{{ formatDate(occurrence.occurrence_date) }}</VListItemTitle>
          <VListItemSubtitle>
            {{ occurrence.code }} · {{ occurrence.status?.name }}
            <template v-if="occurrence.id === props.task.id"> · this task</template>
          </VListItemSubtitle>
        </VListItem>
      </VList>

      <VBtn
        v-if="props.editable && series.is_active"
        variant="text"
        color="error"
        size="small"
        class="mt-2 px-0"
        prepend-icon="tabler-player-stop"
        @click="taskStore.stopRecurrence(props.task)"
      >
        Stop repeating
      </VBtn>
    </VCardText>

    <TaskRepeatDialog v-model="isDialogOpen" :task="props.task" />
  </VCard>
</template>

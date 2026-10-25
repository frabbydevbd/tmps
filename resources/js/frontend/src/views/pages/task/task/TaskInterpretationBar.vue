<script setup>
import { useTaskStore } from "@/store/features/task/Task.js";

// What a typed request was understood as, with a way back to plain text.
const taskStore = useTaskStore();
const result = computed(() => taskStore.interpretation);

const EXAMPLES = [
  ["Whose", ["my tasks", "assigned to Karim", "created by me", "to review", "unassigned", "আমার কাজ", "karim er kaj"]],
  ["When", ["overdue", "due today", "tomorrow", "this week", "next week", "আজকের", "আগামীকাল", "এই সপ্তাহে"]],
  ["Priority", ["urgent", "high priority", "low priority", "জরুরি", "গুরুত্বপূর্ণ"]],
  ["State", ["blocked", "in progress", "not started", "done", "আটকে আছে", "চলমান", "সম্পন্ন"]],
  ["Where", ["project PRJ-00001", "in project portal", "#billing"]],
];
</script>

<template>
  <div v-if="result" class="interpretation">
    <VIcon icon="tabler-filter-bolt" size="16" class="text-primary" />
    <span class="text-medium-emphasis">Showing</span>
    <VChip v-for="item in result.understood" :key="item.label" size="small" color="primary" variant="tonal">{{ item.label }}</VChip>
    <span v-if="result.keyword" class="text-medium-emphasis">with “{{ result.keyword }}” in the title</span>
    <VSpacer />
    <button type="button" class="interpretation__plain" @click="taskStore.searchAsPlainText()">
      Search “{{ result.query }}” as plain text
    </button>
    <VMenu location="bottom end" :close-on-content-click="false">
      <template #activator="{ props: menuProps }">
        <IconBtn v-bind="menuProps" size="x-small" aria-label="What can I type?"><VIcon icon="tabler-help-circle" size="18" /></IconBtn>
      </template>
      <VCard width="360" class="pa-4">
        <div class="text-body-2 font-weight-medium mb-1">Type a request in English or Bangla</div>
        <p class="text-caption text-medium-emphasis mb-3">These phrases become filters; other words are searched in task titles. Fixed rules, no AI service.</p>
        <div v-for="[label, phrases] in EXAMPLES" :key="label" class="mb-2">
          <div class="text-caption text-medium-emphasis">{{ label }}</div>
          <div class="d-flex flex-wrap gap-1">
            <VChip v-for="phrase in phrases" :key="phrase" size="x-small" variant="outlined">{{ phrase }}</VChip>
          </div>
        </div>
      </VCard>
    </VMenu>
  </div>
</template>

<style scoped>
.interpretation {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  border-block-start: 1px dashed var(--wm-line);
  font-size: 12.5px;
  gap: 6px;
  margin-block-start: 10px;
  padding-block-start: 10px;
}

.interpretation__plain {
  color: rgb(var(--v-theme-primary));
  font-size: 12px;
}
</style>

<script setup>
import { useTaskStore } from "@/store/features/task/Task.js";

/**
 * The task search box. A request such as "my overdue tasks" or "আজকের জরুরি
 * কাজ" is turned into filters by fixed rules on the server; anything not
 * recognised is searched as plain text.
 */
const props = defineProps({
  placeholder: { type: String, default: "Search, or try “my overdue tasks”" },
});

const taskStore = useTaskStore();
const text = ref(taskStore.search.search_data ?? "");

// Filters reset or a saved view applied elsewhere: show its text.
watch(() => taskStore.search.search_data, (value) => {
  if (!taskStore.interpretation && (value ?? "") !== text.value) text.value = value ?? "";
});

const run = debounce(async (value) => {
  const query = (value ?? "").trim();
  const plain = () => {
    taskStore.clearInterpretation();
    taskStore.search.search_data = query;
  };
  if (!query || taskStore.plainQuery === query) return plain();
  try {
    const result = (await $api("/task/interpret", { query: { q: query } })).data;
    // The text changed while waiting; a newer request will answer.
    if (text.value.trim() !== query) return;
    if (result.understood.length) taskStore.applyInterpretation(result);
    else plain();
  } catch {
    plain();
  }
}, 450);
watch(text, (value) => {
  if ((value ?? "").trim() !== taskStore.plainQuery) taskStore.plainQuery = null;
  run(value);
});
</script>

<template>
  <AppTextField
    v-model="text"
    class="filter-search"
    density="compact"
    clearable
    prepend-inner-icon="tabler-search"
    :placeholder="props.placeholder"
    maxlength="200"
  />
</template>

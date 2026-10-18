<script setup>
/**
 * Progress bar for a project's task figures. Progress is done ÷ (all tasks −
 * cancelled); archived tasks are not counted.
 */
const props = defineProps({
  stats: { type: Object, default: null },
  compact: { type: Boolean, default: false },
});

const eligible = computed(() => (props.stats ? props.stats.total - props.stats.cancelled : 0));
const color = computed(() => {
  if (!props.stats || props.stats.percent === null) return "secondary";
  if (props.stats.percent >= 100) return "success";

  return props.stats.overdue ? "warning" : "primary";
});
</script>

<template>
  <div v-if="!props.stats?.total" class="text-body-2 text-disabled">No tasks yet</div>
  <div v-else class="project-progress">
    <div class="d-flex align-center gap-2">
      <VProgressLinear
        :model-value="props.stats.percent ?? 0"
        :color="color"
        :height="props.compact ? 6 : 10"
        rounded
        class="flex-grow-1"
      />
      <span class="text-body-2 font-weight-medium" style="min-inline-size: 2.5rem; text-align: end">
        {{ props.stats.percent === null ? "—" : `${props.stats.percent}%` }}
      </span>
    </div>
    <div class="d-flex flex-wrap align-center gap-x-3 text-caption text-medium-emphasis mt-1">
      <span>{{ props.stats.done }} of {{ eligible }} done</span>
      <span v-if="props.stats.overdue" class="text-error d-flex align-center gap-1">
        <VIcon icon="tabler-alarm" size="13" />{{ props.stats.overdue }} overdue
      </span>
      <span v-if="props.stats.blocked" class="text-warning d-flex align-center gap-1">
        <VIcon icon="tabler-lock" size="13" />{{ props.stats.blocked }} blocked
      </span>
    </div>
  </div>
</template>

<style scoped>
.project-progress {
  min-inline-size: 11rem;
}
</style>

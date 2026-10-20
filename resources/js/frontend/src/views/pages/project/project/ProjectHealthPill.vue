<script setup>
import { projectHealth } from "@/views/pages/project/project/projectDisplay.js";

const props = defineProps({
  project: { type: Object, required: true },
});

const health = computed(() => projectHealth(props.project));
</script>

<template>
  <span v-if="health" class="health-pill" :class="`health-pill--${health.color}`">
    {{ health.label }}
    <VTooltip activator="parent" location="top" max-width="280">
      <div v-for="reason in health.reasons" :key="reason">{{ reason }}</div>
    </VTooltip>
  </span>
  <span v-else class="text-disabled">—</span>
</template>

<style scoped>
.health-pill {
  display: inline-block;
  border-radius: 6px;
  cursor: default;
  font-size: 11px;
  font-weight: 600;
  padding-block: 2px;
  padding-inline: 7px;
  white-space: nowrap;
}

.health-pill--success {
  background: rgba(var(--v-theme-success), 0.12);
  color: rgb(var(--v-theme-success));
}

.health-pill--warning {
  background: rgba(var(--v-theme-warning), 0.14);
  color: rgb(var(--v-theme-warning));
}

.health-pill--error {
  background: rgba(var(--v-theme-error), 0.1);
  color: rgb(var(--v-theme-error));
}
</style>

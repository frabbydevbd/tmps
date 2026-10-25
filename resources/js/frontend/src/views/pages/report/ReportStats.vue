<script setup>
// The headline numbers above a report.
const props = defineProps({
  stats: { type: Array, required: true },
});
</script>

<template>
  <div class="report-stats mb-3">
    <VCard v-for="stat in props.stats" :key="stat.title" class="report-stat">
      <span class="report-stat__title">{{ stat.title }}</span>
      <span class="report-stat__value" :class="stat.tone && `text-${stat.tone}`">{{ stat.value }}</span>
      <span class="report-stat__hint">{{ stat.hint }}</span>
    </VCard>
  </div>
</template>

<style scoped>
.report-stats {
  display: grid;
  gap: 12px;
  grid-template-columns: repeat(auto-fit, minmax(140px, 1fr));
}

.report-stat {
  display: flex;
  flex-direction: column;
  gap: 2px;
  padding-block: 14px;
  padding-inline: 16px;
}

.report-stat__title {
  color: var(--wm-muted);
  font-size: 11px;
  font-weight: 600;
  letter-spacing: 0.07em;
  text-transform: uppercase;
}

.report-stat__value {
  font-size: 24px;
  font-weight: 700;
  letter-spacing: -0.015em;
}

.report-stat__hint {
  color: var(--wm-muted);
  font-size: 12px;
}
</style>

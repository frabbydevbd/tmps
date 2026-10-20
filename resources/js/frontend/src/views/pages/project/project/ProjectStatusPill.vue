<script setup>
const props = defineProps({
  status: { type: Object, default: null },
  clickable: { type: Boolean, default: false },
});
</script>

<template>
  <span class="status-pill" :class="[`status-pill--${props.status?.value ?? 'planning'}`, { 'is-clickable': props.clickable }]">
    {{ props.status?.label }}
    <VIcon v-if="props.clickable" icon="tabler-chevron-down" size="12" />
  </span>
</template>

<style scoped>
.status-pill {
  display: inline-flex;
  align-items: center;
  border-radius: 20px;
  font-size: 11px;
  font-weight: 600;
  gap: 5px;
  padding-block: 2px;
  padding-inline: 8px;
  white-space: nowrap;
}

.status-pill::before {
  border-radius: 50%;
  background: currentcolor;
  block-size: 6px;
  content: "";
  inline-size: 6px;
}

.status-pill.is-clickable {
  cursor: pointer;
}

.status-pill--planning {
  background: rgba(var(--v-theme-info), 0.1);
  color: rgb(var(--v-theme-info));
}

.status-pill--active {
  background: rgba(var(--v-theme-success), 0.12);
  color: rgb(var(--v-theme-success));
}

.status-pill--on_hold {
  background: rgba(var(--v-theme-warning), 0.14);
  color: rgb(var(--v-theme-warning));
}

.status-pill--completed {
  background: rgba(var(--v-theme-on-surface), 0.06);
  color: rgba(var(--v-theme-on-surface), 0.7);
}

.status-pill--cancelled {
  background: rgba(var(--v-theme-error), 0.1);
  color: rgb(var(--v-theme-error));
}
</style>

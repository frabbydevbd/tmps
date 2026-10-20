<script setup>
import { formatHours } from "@/store/features/workload/Workload.js";

// Logged time per day as bars on a capacity track, with the planned load as a tick.
const props = defineProps({
  days: { type: Array, default: () => [] },
  height: { type: Number, default: 120 },
  compact: { type: Boolean, default: false },
  selected: { type: String, default: null },
});
const emit = defineEmits(["select"]);

const today = (() => {
  const now = new Date();

  return `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, "0")}-${String(now.getDate()).padStart(2, "0")}`;
})();

const scale = computed(() =>
  Math.max(60, ...props.days.map((day) => Math.max(day.capacity_minutes, day.logged_minutes, day.planned_minutes ?? 0))),
);

const percent = (minutes) => `${Math.min(100, (minutes / scale.value) * 100)}%`;

const label = (date) => {
  const value = new Date(`${date}T00:00:00`);

  return {
    weekday: value.toLocaleDateString(undefined, { weekday: "short" }),
    day: value.getDate(),
    long: value.toLocaleDateString(undefined, { weekday: "long", day: "numeric", month: "short" }),
  };
};
</script>

<template>
  <div class="week-chart" :class="{ 'week-chart--compact': props.compact }" role="list">
    <button
      v-for="day in props.days"
      :key="day.date"
      type="button"
      role="listitem"
      class="week-chart__day"
      :class="{
        'is-off': !day.working,
        'is-today': day.date === today,
        'is-selected': day.date === props.selected,
      }"
      :aria-label="`${label(day.date).long}: ${formatHours(day.logged_minutes)} logged of ${formatHours(day.capacity_minutes)}`"
      @click="emit('select', day.date)"
    >
      <span class="week-chart__value">{{ day.logged_minutes ? formatHours(day.logged_minutes) : "" }}</span>
      <span class="week-chart__plot" :style="{ height: `${props.height}px` }">
        <span v-if="day.capacity_minutes" class="week-chart__track" :style="{ height: percent(day.capacity_minutes) }" />
        <span
          v-if="day.logged_minutes"
          class="week-chart__bar"
          :class="{ 'is-over': day.capacity_minutes && day.logged_minutes > day.capacity_minutes }"
          :style="{ height: percent(day.logged_minutes) }"
        />
        <span v-if="!props.compact && day.planned_minutes" class="week-chart__plan" :style="{ bottom: percent(day.planned_minutes) }" />
      </span>
      <span class="week-chart__label">
        {{ label(day.date).weekday }}<template v-if="!props.compact"> {{ label(day.date).day }}</template>
      </span>
      <VTooltip activator="parent" location="top">
        <div class="font-weight-medium mb-1">{{ label(day.date).long }}</div>
        <div>Logged {{ formatHours(day.logged_minutes) }}<template v-if="day.billable_minutes"> · billable {{ formatHours(day.billable_minutes) }}</template></div>
        <div>{{ day.working ? `Capacity ${formatHours(day.capacity_minutes)}` : "Not a working day" }}</div>
        <div v-if="day.planned_minutes !== undefined">Planned {{ formatHours(day.planned_minutes) }}</div>
      </VTooltip>
    </button>
  </div>
</template>

<style scoped>
.week-chart {
  display: flex;
  align-items: flex-end;
  gap: 6px;
}

.week-chart__day {
  display: flex;
  flex: 1;
  flex-direction: column;
  align-items: center;
  border-radius: 8px;
  gap: 6px;
  min-inline-size: 0;
  padding-block: 6px 4px;
}

.week-chart__day:hover,
.week-chart__day.is-selected {
  background: rgba(var(--v-theme-on-surface), 0.04);
}

.week-chart__value {
  color: var(--wm-muted);
  font-family: var(--font-mono);
  font-size: 10.5px;
  min-block-size: 14px;
}

.week-chart__plot {
  position: relative;
  display: block;
  inline-size: 100%;
  max-inline-size: 30px;
}

.week-chart__track,
.week-chart__bar {
  position: absolute;
  border-radius: 4px 4px 0 0;
  inset-block-end: 0;
  inset-inline: 0;
}

.week-chart__track {
  background: rgba(var(--v-theme-on-surface), 0.06);
}

.week-chart__bar {
  background: rgb(var(--v-theme-primary));
}

.week-chart__bar.is-over {
  background: rgb(var(--v-theme-warning));
}

.week-chart__plan {
  position: absolute;
  border-block-start: 2px dashed rgba(var(--v-theme-on-surface), 0.45);
  inset-inline: -3px;
}

.week-chart__label {
  color: var(--wm-muted);
  font-size: 11px;
  white-space: nowrap;
}

.week-chart__day.is-today .week-chart__label {
  color: rgb(var(--v-theme-primary));
  font-weight: 600;
}

.week-chart__day.is-off .week-chart__label {
  opacity: 0.6;
}

.week-chart--compact {
  gap: 4px;
}
</style>

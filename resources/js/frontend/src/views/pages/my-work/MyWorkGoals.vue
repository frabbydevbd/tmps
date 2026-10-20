<script setup>
import { usePermissionStore } from "@/store/Permission.js";
import ProjectHealthPill from "@/views/pages/project/project/ProjectHealthPill.vue";
import { projectHealth } from "@/views/pages/project/project/projectDisplay.js";
import { formatDate } from "@/views/pages/task/task/taskDisplay.js";

// The projects the person manages or belongs to, read as their goals.
const props = defineProps({
  goals: { type: Array, default: () => [] },
});

const permission = usePermissionStore();
const canOpenProjects = computed(() => permission.getPermission.project?.access);
// Same health rules as the Projects pages, so a project reads the same everywhere.
const barColor = (goal) => projectHealth(goal)?.color ?? "primary";
</script>

<template>
  <VCard>
    <VCardItem>
      <VCardTitle class="text-body-1 font-weight-semibold">My goals</VCardTitle>
      <template #append>
        <VChip size="small" variant="tonal">{{ props.goals.length }} project{{ props.goals.length === 1 ? "" : "s" }}</VChip>
      </template>
    </VCardItem>
    <VDivider />

    <div v-if="!props.goals.length" class="pa-6 text-center text-body-2 text-medium-emphasis">
      You are not managing or working on an open project.
    </div>

    <component
      :is="canOpenProjects ? 'RouterLink' : 'div'"
      v-for="goal in props.goals"
      :key="goal.id"
      :to="canOpenProjects ? { name: 'project-project-id', params: { id: goal.id } } : undefined"
      class="goal"
    >
      <div class="d-flex align-baseline gap-2">
        <span class="goal__title">{{ goal.name }}</span>
        <span class="goal__percent">{{ goal.task_stats.percent ?? 0 }}%</span>
      </div>
      <div class="goal__track">
        <div class="goal__bar" :class="`bg-${barColor(goal)}`" :style="{ width: `${goal.task_stats.percent ?? 0}%` }" />
      </div>
      <div class="goal__meta">
        <ProjectHealthPill :project="goal" />
        <span>{{ goal.task_stats.done }} of {{ goal.task_stats.total - goal.task_stats.cancelled }} done</span>
        <span v-if="goal.my_open_tasks">· {{ goal.my_open_tasks }} yours open</span>
        <span v-if="goal.task_stats.overdue" class="text-error">· {{ goal.task_stats.overdue }} overdue</span>
        <span v-if="goal.planned_end_date" class="ms-auto">{{ goal.role === "manager" ? "You lead · " : "" }}ends {{ formatDate(goal.planned_end_date) }}</span>
        <span v-else-if="goal.role === 'manager'" class="ms-auto">You lead</span>
      </div>
    </component>
  </VCard>
</template>

<style scoped>
.goal {
  display: flex;
  flex-direction: column;
  border-block-end: 1px solid rgba(var(--v-theme-on-surface), 0.05);
  color: inherit;
  gap: 7px;
  padding-block: 11px;
  padding-inline: 16px;
}

.goal:last-child {
  border-block-end: none;
}

a.goal:hover {
  background: rgba(var(--v-theme-on-surface), 0.03);
}

.goal__title {
  flex: 1;
  font-size: 13px;
  font-weight: 500;
  line-height: 1.35;
}

.goal__percent {
  font-family: var(--font-mono);
  font-size: 11.5px;
  font-weight: 600;
}

.goal__track {
  overflow: hidden;
  border-radius: 3px;
  background: rgba(var(--v-theme-on-surface), 0.07);
  block-size: 5px;
}

.goal__bar {
  border-radius: 3px;
  block-size: 100%;
}

.goal__meta {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  color: var(--wm-muted);
  font-size: 11.5px;
  gap: 4px 6px;
}
</style>

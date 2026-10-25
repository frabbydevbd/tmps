<script setup>
import { useTaskStore } from "@/store/features/task/Task.js";
import { formatDate, formatEstimate } from "@/views/pages/task/task/taskDisplay.js";

/**
 * Suggested start and due dates from the assignee's free time, the estimate
 * and the tasks this one waits on. Nothing changes until "Use these dates".
 */
const props = defineProps({
  task: { type: Object, required: true },
});
const isOpen = defineModel({ type: Boolean, default: false });
const taskStore = useTaskStore();

const suggestion = ref(null);
const problem = ref(null);
const isLoading = ref(false);
const isApplying = ref(false);

watch(isOpen, async (open) => {
  if (!open) return;
  suggestion.value = null;
  problem.value = null;
  isLoading.value = true;
  try {
    suggestion.value = (await $api(`/task/task/${props.task.id}/schedule-suggestion`)).data;
  } catch (error) {
    problem.value = Object.values(error.data?.errors ?? {})[0]?.[0] ?? error.data?.message ?? "No suggestion could be made.";
  } finally {
    isLoading.value = false;
  }
});

const maxDay = computed(() => Math.max(1, ...(suggestion.value?.days ?? []).map((day) => day.free_minutes)));
const apply = async () => {
  isApplying.value = true;
  try {
    await taskStore.patchTask(props.task, { start_date: suggestion.value.start_date, due_date: suggestion.value.due_date });
    isOpen.value = false;
  } catch {
    // The store shows why the dates were refused.
  } finally {
    isApplying.value = false;
  }
};
const dayLabel = (date) => new Date(`${date}T00:00:00`).toLocaleDateString(undefined, { weekday: "short", day: "numeric", month: "short" });
</script>

<template>
  <VDialog v-model="isOpen" max-width="540">
    <VCard>
      <VCardItem>
        <VCardTitle>Suggested dates</VCardTitle>
        <VCardSubtitle>{{ props.task.code }} · worked out from free time and dependencies, rules v{{ suggestion?.rules_version ?? 1 }}</VCardSubtitle>
      </VCardItem>
      <VDivider />
      <VCardText>
        <VSkeletonLoader v-if="isLoading" type="paragraph" />
        <VAlert v-else-if="problem" type="info" variant="tonal">{{ problem }}</VAlert>
        <template v-else-if="suggestion">
          <div v-if="suggestion.feasible" class="suggested">
            <div>
              <span class="suggested__label">Start</span>
              <span class="suggested__date">{{ formatDate(suggestion.start_date) }}</span>
            </div>
            <VIcon icon="tabler-arrow-right" class="text-disabled" />
            <div>
              <span class="suggested__label">Due</span>
              <span class="suggested__date" :class="suggestion.later_than_due && 'text-warning'">{{ formatDate(suggestion.due_date) }}</span>
            </div>
            <VSpacer />
            <span class="text-caption text-medium-emphasis">for {{ suggestion.assignee.name }}</span>
          </div>

          <div v-if="suggestion.days?.length" class="plan mb-4">
            <div v-for="day in suggestion.days" :key="day.date" class="plan__row">
              <span class="plan__day">{{ dayLabel(day.date) }}</span>
              <div class="plan__track">
                <span class="plan__planned" :style="{ inlineSize: `${(day.planned_minutes / (day.planned_minutes + day.free_minutes || 1)) * 100}%` }" />
                <span class="plan__this" :style="{ inlineSize: `${(day.minutes / (day.planned_minutes + day.free_minutes || 1)) * 100}%` }" />
              </div>
              <span class="plan__minutes">{{ formatEstimate(day.minutes) }}</span>
            </div>
            <div class="plan__legend"><i class="is-planned" /> Other work <i class="is-this" /> This task</div>
          </div>

          <div class="text-overline text-medium-emphasis">Why</div>
          <ul class="reasons">
            <li v-for="reason in suggestion.reasons" :key="reason">{{ reason }}</li>
          </ul>
        </template>
      </VCardText>
      <VCardActions class="px-6 pb-5">
        <span class="text-caption text-medium-emphasis">A suggestion only; nothing changes until you use it.</span>
        <VSpacer />
        <VBtn variant="text" @click="isOpen = false">Close</VBtn>
        <VBtn v-if="suggestion?.feasible" variant="flat" prepend-icon="tabler-calendar-check" :loading="isApplying" @click="apply">Use these dates</VBtn>
      </VCardActions>
    </VCard>
  </VDialog>
</template>

<style scoped>
.suggested {
  display: flex;
  align-items: center;
  border-radius: 8px;
  background: rgba(var(--v-theme-primary), 0.06);
  gap: 16px;
  margin-block-end: 16px;
  padding-block: 12px;
  padding-inline: 16px;
}

.suggested__label {
  display: block;
  color: var(--wm-muted);
  font-size: 11px;
  font-weight: 600;
  letter-spacing: 0.07em;
  text-transform: uppercase;
}

.suggested__date {
  font-size: 18px;
  font-weight: 700;
}

.plan__row {
  display: grid;
  align-items: center;
  font-size: 12.5px;
  gap: 10px;
  grid-template-columns: 96px 1fr 56px;
  padding-block: 3px;
}

.plan__track {
  display: flex;
  overflow: hidden;
  border-radius: 3px;
  background: rgba(var(--v-theme-on-surface), 0.06);
  block-size: 10px;
  gap: 2px;
}

.plan__planned,
.plan__legend .is-planned {
  background: rgba(var(--v-theme-on-surface), 0.25);
}

.plan__this,
.plan__legend .is-this {
  background: rgb(var(--v-theme-primary));
}

.plan__minutes {
  font-family: var(--font-mono);
  text-align: end;
}

.plan__legend {
  display: flex;
  align-items: center;
  color: var(--wm-muted);
  font-size: 11.5px;
  gap: 6px;
  margin-block-start: 6px;
}

.plan__legend i {
  display: inline-block;
  border-radius: 2px;
  block-size: 10px;
  inline-size: 10px;
  margin-inline-start: 8px;
}

.reasons {
  font-size: 13px;
  line-height: 1.6;
  padding-inline-start: 18px;
}
</style>

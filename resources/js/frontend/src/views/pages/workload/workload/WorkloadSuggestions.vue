<script setup>
import { formatHours, useWorkloadStore } from "@/store/features/workload/Workload.js";
import { formatDate } from "@/views/pages/task/task/taskDisplay.js";

/**
 * Suggestions to balance the week: move a not-started task from someone over
 * capacity to a teammate with room, or to next week. Each one says why, and
 * nothing changes until it is applied.
 */
const props = defineProps({
  from: { type: String, default: null },
  to: { type: String, default: null },
  departmentId: { type: [Number, String], default: null },
  teamId: { type: [Number, String], default: null },
});

const workloadStore = useWorkloadStore();
const data = ref(null);
const isOpen = ref(true);
const busyId = ref(null);
const expanded = ref([]);

const load = async () => {
  if (!props.from) return;
  try {
    data.value = (await $api("/workload/recommendations", {
      query: { from: props.from, to: props.to, department_id: props.departmentId ?? undefined, team_id: props.teamId ?? undefined },
    })).data;
  } catch {
    data.value = null;
  }
};
watch(() => [props.from, props.to, props.departmentId, props.teamId], load, { immediate: true });

const apply = async (item) => {
  busyId.value = item.task.id;
  const body = item.type === "reassign"
    ? { assignee_id: item.to.id, lock_version: item.task.lock_version }
    : { start_date: item.new_start_date, due_date: item.new_due_date, lock_version: item.task.lock_version };
  try {
    await $api(`/task/task/${item.task.id}`, { method: "PATCH", body });
    succesAlert(item.type === "reassign" ? `${item.task.code} now belongs to ${item.to.name}.` : `${item.task.code} moved to next week.`);
    await Promise.all([load(), workloadStore.get()]);
  } catch (error) {
    const firstError = Object.values(error.data?.errors ?? {})[0]?.[0];
    errorAlert(error.status === 409 ? "The task changed since the suggestion was made. The list was refreshed." : firstError ?? error.data?.message ?? "Could not apply the suggestion.");
    load();
  } finally {
    busyId.value = null;
  }
};
const toggle = (id) => {
  expanded.value = expanded.value.includes(id) ? expanded.value.filter((item) => item !== id) : [...expanded.value, id];
};
</script>

<template>
  <VCard v-if="data && data.suggestions.length" class="mb-3 suggestions">
    <VCardItem class="py-3">
      <template #prepend>
        <VAvatar color="warning" variant="tonal" rounded size="32"><VIcon icon="tabler-scale" size="18" /></VAvatar>
      </template>
      <VCardTitle class="text-body-1 font-weight-semibold">Suggestions to balance the week</VCardTitle>
      <VCardSubtitle>{{ data.overloaded }} {{ data.overloaded === 1 ? "person is" : "people are" }} over capacity · rules v{{ data.rules_version }} · nothing changes until you apply one</VCardSubtitle>
      <template #append>
        <IconBtn size="small" :aria-label="isOpen ? 'Hide suggestions' : 'Show suggestions'" :aria-expanded="isOpen" @click="isOpen = !isOpen">
          <VIcon :icon="isOpen ? 'tabler-chevron-up' : 'tabler-chevron-down'" size="18" />
        </IconBtn>
      </template>
    </VCardItem>
    <VExpandTransition>
      <div v-if="isOpen">
        <VDivider />
        <div v-for="item in data.suggestions" :key="item.task.id" class="suggestion">
          <div class="min-w-0 flex-grow-1">
            <div class="d-flex flex-wrap align-center gap-2">
              <span class="code-key">{{ item.task.code }}</span>
              <span class="text-high-emphasis text-truncate">{{ item.task.title }}</span>
              <span class="text-caption text-medium-emphasis">{{ formatHours(item.minutes) }} this week<template v-if="item.task.due_date"> · due {{ formatDate(item.task.due_date) }}</template></span>
            </div>
            <div class="move">
              <span>{{ item.from.name }} <b class="text-error">{{ item.from.load_percent }}%</b> → {{ item.from.load_percent_after }}%</span>
              <template v-if="item.type === 'reassign'">
                <VIcon icon="tabler-arrow-right" size="14" class="text-disabled" />
                <span>{{ item.to.name }} {{ item.to.load_percent }}% → <b>{{ item.to.load_percent_after }}%</b></span>
              </template>
              <span v-else class="text-medium-emphasis">· move to {{ formatDate(item.new_start_date) }}–{{ formatDate(item.new_due_date) }}</span>
              <button type="button" class="why" :aria-expanded="expanded.includes(item.task.id)" @click="toggle(item.task.id)">Why?</button>
            </div>
            <ul v-if="expanded.includes(item.task.id)" class="reasons">
              <li v-for="reason in item.reasons" :key="reason">{{ reason }}</li>
            </ul>
          </div>
          <VBtn
            size="small"
            :variant="item.type === 'reassign' ? 'tonal' : 'outlined'"
            :prepend-icon="item.type === 'reassign' ? 'tabler-user-share' : 'tabler-calendar-time'"
            :disabled="!item.task.can_manage"
            :loading="busyId === item.task.id"
            @click="apply(item)"
          >
            {{ item.type === "reassign" ? `Give to ${item.to.name.split(" ")[0]}` : "Move to next week" }}
            <VTooltip v-if="!item.task.can_manage" activator="parent">Only people who manage this task can change it</VTooltip>
          </VBtn>
        </div>
      </div>
    </VExpandTransition>
  </VCard>
</template>

<style scoped>
.suggestion {
  display: flex;
  align-items: center;
  border-block-end: 1px solid var(--wm-line);
  font-size: 13px;
  gap: 14px;
  padding-block: 10px;
  padding-inline: 20px;
}

.suggestion:last-child {
  border-block-end: none;
}

.move {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  color: rgba(var(--v-theme-on-surface), 0.8);
  font-size: 12.5px;
  gap: 6px;
  margin-block-start: 2px;
}

.why {
  color: rgb(var(--v-theme-primary));
  font-size: 12px;
}

.reasons {
  color: var(--wm-muted);
  font-size: 12.5px;
  line-height: 1.55;
  margin-block-start: 4px;
  padding-inline-start: 18px;
}
</style>

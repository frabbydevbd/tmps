<script setup>
import { useProjectStore } from "@/store/features/project/Project.js";
import { ACTIVITY_KINDS, describeChanges, eventOf } from "@/views/pages/project/project/projectDisplay.js";
import { avatarColor, formatDate, formatDateTime, initials } from "@/views/pages/task/task/taskDisplay.js";

const props = defineProps({
  project: { type: Object, required: true },
});

const projectStore = useProjectStore();
const activities = computed(() => projectStore.activities.data ?? []);
const hasMore = computed(() => {
  const meta = projectStore.activities.meta;

  return !!meta && meta.current_page < meta.last_page;
});
const isLoadingMore = ref(false);
const kind = ref(null);

const dayKey = (value) => new Date(value).toDateString();
const dayLabel = (value) => {
  const today = new Date();
  const yesterday = new Date(today);
  yesterday.setDate(today.getDate() - 1);
  if (dayKey(value) === today.toDateString()) return "Today";
  if (dayKey(value) === yesterday.toDateString()) return "Yesterday";

  return formatDate(value);
};
const timeOf = (value) => new Date(value).toLocaleTimeString(undefined, { hour: "numeric", minute: "2-digit" });

const groups = computed(() => {
  const result = [];
  activities.value
    .filter((activity) => !kind.value || eventOf(activity).kind === kind.value)
    .forEach((activity) => {
      const key = dayKey(activity.created_at);
      let group = result.at(-1);
      if (group?.key !== key) {
        group = { key, label: dayLabel(activity.created_at), items: [] };
        result.push(group);
      }
      group.items.push(activity);
    });

  return result;
});

// Last 7 days, from the loaded history.
const lastWeek = computed(() => {
  const since = Date.now() - 7 * 86400000;

  return activities.value.filter((activity) => new Date(activity.created_at).getTime() >= since);
});
const weekStats = computed(() => {
  const counts = ACTIVITY_KINDS.filter((item) => item.value).map((item) => ({
    label: item.title,
    value: lastWeek.value.filter((activity) => eventOf(activity).kind === item.value).length,
  }));
  const busiest = Math.max(1, ...counts.map((item) => item.value));

  return counts.map((item) => ({ ...item, share: (item.value * 100) / busiest }));
});
const mostActive = computed(() => {
  const byUser = {};
  activities.value.forEach((activity) => {
    if (!activity.user) return;
    byUser[activity.user.id] ??= { user: activity.user, count: 0 };
    byUser[activity.user.id].count++;
  });

  return Object.values(byUser).sort((a, b) => b.count - a.count).slice(0, 5);
});

const loadMore = async () => {
  isLoadingMore.value = true;
  try {
    await projectStore.loadMoreActivities(props.project.id);
  } finally {
    isLoadingMore.value = false;
  }
};
</script>

<template>
  <div class="activity-columns">
    <VCard class="min-w-0">
      <div class="d-flex flex-wrap align-center gap-2 px-4 py-3">
        <h6 class="text-h6 me-2">Activity</h6>
        <VChip
          v-for="item in ACTIVITY_KINDS"
          :key="item.title"
          size="small"
          :color="kind === item.value ? 'primary' : undefined"
          :variant="kind === item.value ? 'tonal' : 'outlined'"
          @click="kind = item.value"
        >
          {{ item.title }}
        </VChip>
      </div>
      <VDivider />

      <template v-for="group in groups" :key="group.key">
        <div class="day-header">{{ group.label }}</div>
        <div v-for="activity in group.items" :key="activity.id" class="activity-row">
          <VAvatar :color="avatarColor(activity.user?.id)" variant="tonal" size="28">
            <span class="avatar-initials">{{ initials(activity.user?.name ?? "System") }}</span>
          </VAvatar>
          <div class="flex-grow-1 min-w-0">
            <div class="text-body-2">
              <span class="font-weight-medium text-high-emphasis">{{ activity.user?.name ?? "System" }}</span>
              {{ eventOf(activity).label }}
            </div>
            <div v-for="line in describeChanges(activity.changes)" :key="line" class="text-caption text-medium-emphasis">{{ line }}</div>
            <div v-if="activity.reason" class="reason text-caption mt-1">
              <VIcon icon="tabler-quote" size="12" class="me-1" />{{ activity.reason }}
            </div>
          </div>
          <VChip size="x-small" :color="eventOf(activity).color" variant="tonal" class="flex-shrink-0">
            <VIcon :icon="eventOf(activity).icon" size="12" start />
            {{ ACTIVITY_KINDS.find((item) => item.value === eventOf(activity).kind)?.title }}
          </VChip>
          <span class="time font-mono text-caption text-disabled">
            {{ timeOf(activity.created_at) }}
            <VTooltip activator="parent">{{ formatDateTime(activity.created_at) }}</VTooltip>
          </span>
        </div>
      </template>

      <VCardText v-if="!groups.length" class="text-body-2 text-medium-emphasis text-center py-8">
        {{ kind ? "No activity of this kind in the loaded history." : "No activity yet." }}
      </VCardText>

      <div v-if="hasMore" class="d-flex justify-center pa-3">
        <VBtn variant="outlined" color="secondary" size="small" :loading="isLoadingMore" @click="loadMore">Load earlier activity</VBtn>
      </div>
    </VCard>

    <div class="d-flex flex-column gap-3 min-w-0">
      <VCard>
        <VCardText>
          <h6 class="text-h6 mb-3">Last 7 days</h6>
          <div v-for="item in weekStats" :key="item.label" class="d-flex align-center gap-3 mb-2">
            <span class="text-body-2 flex-grow-1">{{ item.label }}</span>
            <VProgressLinear :model-value="item.share" color="primary" height="5" rounded class="week-bar" />
            <span class="font-mono text-body-2 font-weight-medium count">{{ item.value }}</span>
          </div>
        </VCardText>
      </VCard>

      <VCard>
        <VCardItem class="py-3">
          <VCardTitle class="text-h6">Most active</VCardTitle>
        </VCardItem>
        <VDivider />
        <div v-for="row in mostActive" :key="row.user.id" class="d-flex align-center gap-2 px-4 py-2">
          <VAvatar :color="avatarColor(row.user.id)" variant="tonal" size="26">
            <span class="avatar-initials">{{ initials(row.user.name) }}</span>
          </VAvatar>
          <span class="text-body-2 flex-grow-1">{{ row.user.name }}</span>
          <span class="font-mono text-caption">{{ row.count }}</span>
        </div>
        <VCardText v-if="!mostActive.length" class="text-body-2 text-medium-emphasis">Nobody yet.</VCardText>
      </VCard>
    </div>
  </div>
</template>

<style scoped>
.activity-columns {
  display: grid;
  align-items: start;
  gap: 12px;
  grid-template-columns: minmax(0, 1.6fr) minmax(0, 1fr);
}

@media (max-width: 1099px) {
  .activity-columns {
    grid-template-columns: minmax(0, 1fr);
  }
}

.day-header {
  border-block-end: 1px solid rgba(var(--v-border-color), 0.07);
  background: rgba(var(--v-theme-on-surface), 0.02);
  color: rgba(var(--v-theme-on-surface), 0.55);
  font-size: 11px;
  font-weight: 600;
  letter-spacing: 0.06em;
  padding-block: 7px;
  padding-inline: 16px;
  text-transform: uppercase;
}

.activity-row {
  display: flex;
  align-items: flex-start;
  border-block-end: 1px solid rgba(var(--v-border-color), 0.07);
  gap: 10px;
  padding-block: 10px;
  padding-inline: 16px;
}

.time {
  flex-shrink: 0;
  inline-size: 4.5rem;
  text-align: end;
}

.reason {
  display: inline-block;
  border-radius: 6px;
  background: rgba(var(--v-theme-on-surface), 0.04);
  padding-block: 2px;
  padding-inline: 8px;
}

.week-bar {
  flex: 0 0 6rem;
}

.count {
  inline-size: 2rem;
  text-align: end;
}

.avatar-initials {
  font-size: 10px;
  font-weight: 600;
}
</style>

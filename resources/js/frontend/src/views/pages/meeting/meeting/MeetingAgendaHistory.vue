<script setup>
import { useMeetingStore } from "@/store/features/meeting/Meeting.js";
import { formatDateTime, timeAgo } from "@/views/pages/task/task/taskDisplay.js";

/**
 * Every saved agenda, newest first, with what changed. An older one can be
 * made current again; that is saved as a new version, nothing is lost.
 */
const props = defineProps({
  meeting: { type: Object, required: true },
  canManage: { type: Boolean, default: false },
});
const isOpen = defineModel({ type: Boolean, default: false });

const meetingStore = useMeetingStore();
const versions = ref([]);
const isLoading = ref(false);
const expanded = ref(null);

const load = async () => {
  isLoading.value = true;
  try {
    versions.value = await meetingStore.fetchAgendaVersions(props.meeting);
    expanded.value = versions.value[0]?.version ?? null;
  } finally {
    isLoading.value = false;
  }
};
watch(isOpen, (open) => open && load());

const changes = (summary) =>
  summary
    ? [
        summary.added && `${summary.added} added`,
        summary.removed && `${summary.removed} removed`,
        summary.changed && `${summary.changed} edited`,
        summary.reordered && "reordered",
      ].filter(Boolean)
    : [];

const restore = async (version) => {
  try {
    await meetingStore.restoreAgendaVersion(props.meeting, version.version);
    await load();
  } catch {
    // The error was shown.
  }
};
</script>

<template>
  <VDialog v-model="isOpen" scrollable :width="$vuetify.display.smAndDown ? 'auto' : 640">
    <DialogCloseBtn @click="isOpen = false" />
    <VCard title="Agenda history" subtitle="Every saved agenda. Restoring one saves it as a new version.">
      <VCardText class="pt-2">
        <VSkeletonLoader v-if="isLoading && !versions.length" type="list-item-two-line@3" />
        <div v-else-if="!versions.length" class="text-body-2 text-medium-emphasis py-4">The agenda has not been saved yet.</div>

        <div v-for="version in versions" :key="version.version" class="version" :class="{ 'is-current': version.is_current }">
          <button type="button" class="version__head" @click="expanded = expanded === version.version ? null : version.version">
            <span class="version__no font-mono">v{{ version.version }}</span>
            <div class="flex-grow-1 min-w-0 text-start">
              <div class="text-body-2">
                <span class="font-weight-medium">{{ version.createdBy?.name ?? "Someone" }}</span>
                <span class="text-medium-emphasis">
                  · {{ timeAgo(version.created_at) }}
                  <VTooltip activator="parent">{{ formatDateTime(version.created_at) }}</VTooltip>
                </span>
              </div>
              <div class="text-caption text-medium-emphasis">
                {{ version.items.length }} item{{ version.items.length === 1 ? "" : "s" }} · {{ version.total_minutes }} min
                <template v-for="change in changes(version.summary)" :key="change"> · {{ change }}</template>
                <template v-if="version.note"> · “{{ version.note }}”</template>
              </div>
            </div>
            <VChip v-if="version.is_current" size="x-small" color="primary" variant="tonal">Current</VChip>
            <VIcon :icon="expanded === version.version ? 'tabler-chevron-up' : 'tabler-chevron-down'" size="16" />
          </button>
          <div v-if="expanded === version.version" class="version__body">
            <ol class="ps-5 mb-2">
              <li v-for="(item, index) in version.items" :key="index" class="text-body-2">
                {{ item.title }}
                <span class="text-medium-emphasis">
                  <template v-if="item.owner"> · {{ item.owner.name }}</template><template v-if="item.duration_minutes"> · {{ item.duration_minutes }}m</template>
                </span>
              </li>
            </ol>
            <div v-if="props.canManage && !version.is_current" class="d-flex justify-end">
              <VBtn size="small" variant="tonal" prepend-icon="tabler-history" @click="restore(version)">Restore this version</VBtn>
            </div>
          </div>
        </div>
      </VCardText>
    </VCard>
  </VDialog>
</template>

<style scoped>
.version {
  border: 1px solid rgba(var(--v-border-color), 0.1);
  border-radius: 8px;
  margin-block-end: 8px;
}

.version.is-current {
  border-color: rgba(var(--v-theme-primary), 0.4);
}

.version__head {
  display: flex;
  align-items: center;
  border: 0;
  background: none;
  gap: 10px;
  inline-size: 100%;
  padding-block: 8px;
  padding-inline: 12px;
}

.version__no {
  border-radius: 6px;
  background: rgba(var(--v-theme-on-surface), 0.06);
  font-size: 12px;
  font-weight: 600;
  padding-block: 2px;
  padding-inline: 6px;
}

.version__body {
  border-block-start: 1px solid rgba(var(--v-border-color), 0.08);
  padding-block: 8px;
  padding-inline: 12px;
}
</style>

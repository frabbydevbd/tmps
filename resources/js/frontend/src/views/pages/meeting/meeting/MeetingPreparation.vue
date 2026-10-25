<script setup>
import { useMeetingStore } from "@/store/features/meeting/Meeting.js";
import EmployeePicker from "@/views/pages/task/task/EmployeePicker.vue";
import { avatarColor, formatDateTime, initials } from "@/views/pages/task/task/taskDisplay.js";

/**
 * Readiness worked out by the server from documented checks, and the
 * preparation checklist. Owners tick their own steps.
 */
const props = defineProps({
  meeting: { type: Object, required: true },
  canManage: { type: Boolean, default: false },
});

const meetingStore = useMeetingStore();
const readiness = computed(() => props.meeting.readiness);
const people = computed(() => (props.meeting.participants ?? []).map((row) => row.employee));
const LEVEL_COLORS = { ready: "success", in_progress: "warning", not_started: "secondary" };
const autoChecks = computed(() => (readiness.value?.checks ?? []).filter((check) => !check.code.startsWith("prep_item:")));
const isChecksOpen = ref(false);

const draft = reactive({ title: "", owner_id: null, is_required: true, busy: false });
const add = async () => {
  if (!draft.title.trim() || draft.busy) return;
  draft.busy = true;
  try {
    await meetingStore.addPrepItem(props.meeting, { title: draft.title.trim(), owner_id: draft.owner_id, is_required: draft.is_required });
    Object.assign(draft, { title: "", owner_id: null, is_required: true });
  } catch {
    // The error was shown.
  } finally {
    draft.busy = false;
  }
};
const toggle = (item) => meetingStore.updatePrepItem(props.meeting, item, { is_done: !item.is_done }).catch(() => {});
const toggleRequired = (item) => meetingStore.updatePrepItem(props.meeting, item, { is_required: !item.is_required }).catch(() => {});
</script>

<template>
  <VCard>
    <VCardItem class="py-3">
      <VCardTitle class="text-h6">Preparation</VCardTitle>
      <VCardSubtitle v-if="readiness">
        {{ (meeting.preparation ?? []).filter((item) => item.is_done).length }} of {{ meeting.preparation?.length ?? 0 }} steps done
      </VCardSubtitle>
      <template v-if="readiness" #append>
        <div class="d-flex align-center gap-2">
          <VProgressCircular :model-value="readiness.percent" :color="LEVEL_COLORS[readiness.level]" size="38" width="4">
            <span class="text-caption font-mono">{{ readiness.percent }}</span>
          </VProgressCircular>
          <VChip size="small" :color="LEVEL_COLORS[readiness.level]" variant="tonal">{{ readiness.label }}</VChip>
        </div>
      </template>
    </VCardItem>
    <VDivider />

    <template v-if="readiness">
      <button type="button" class="checks-toggle" @click="isChecksOpen = !isChecksOpen">
        <VIcon :icon="isChecksOpen ? 'tabler-chevron-down' : 'tabler-chevron-right'" size="16" />
        Readiness checks
        <span class="text-medium-emphasis">· {{ autoChecks.filter((check) => check.passed).length }}/{{ autoChecks.length }} met</span>
      </button>
      <div v-if="isChecksOpen" class="checks">
        <div v-for="check in autoChecks" :key="check.code" class="check-row">
          <VIcon :icon="check.passed ? 'tabler-circle-check-filled' : 'tabler-circle-dashed'" :color="check.passed ? 'success' : 'secondary'" size="16" />
          <span class="text-body-2" :class="{ 'text-medium-emphasis': check.passed }">{{ check.label }}</span>
        </div>
        <div class="text-caption text-disabled mt-1">Every required checklist step below also counts.</div>
      </div>
      <VDivider />
    </template>

    <div v-for="item in meeting.preparation" :key="item.id" class="prep-row" :class="{ 'is-done': item.is_done }">
      <VCheckbox
        :model-value="item.is_done"
        :disabled="!item.can_tick"
        density="compact"
        hide-details
        class="flex-grow-0"
        :aria-label="item.is_done ? 'Mark not done' : 'Mark done'"
        @update:model-value="toggle(item)"
      />
      <div class="flex-grow-1 min-w-0">
        <div class="text-body-2 prep-title">{{ item.title }}</div>
        <div class="text-caption text-medium-emphasis">
          <template v-if="item.owner">{{ item.owner.name }}</template><template v-else>No owner</template>
          <template v-if="!item.is_required"> · optional</template>
          <template v-if="item.is_done && item.doneBy">
            · done by {{ item.doneBy.name }}
            <VTooltip activator="parent">{{ formatDateTime(item.done_at) }}</VTooltip>
          </template>
        </div>
      </div>
      <VAvatar v-if="item.owner" :color="avatarColor(item.owner.id)" variant="tonal" size="24">
        <span class="avatar-initials">{{ initials(item.owner.name) }}</span>
      </VAvatar>
      <VMenu v-if="props.canManage" location="bottom end">
        <template #activator="{ props: menuProps }">
          <IconBtn v-bind="menuProps" size="x-small" aria-label="Step actions"><VIcon icon="tabler-dots" size="16" /></IconBtn>
        </template>
        <VList density="compact">
          <VListItem :prepend-icon="item.is_required ? 'tabler-circle-minus' : 'tabler-asterisk'" :title="item.is_required ? 'Make optional' : 'Make required'" @click="toggleRequired(item)" />
          <VListItem prepend-icon="tabler-trash" title="Remove" class="text-error" @click="meetingStore.removePrepItem(meeting, item).catch(() => {})" />
        </VList>
      </VMenu>
    </div>
    <VCardText v-if="!meeting.preparation?.length && !props.canManage" class="text-body-2 text-medium-emphasis">No preparation steps.</VCardText>

    <div v-if="props.canManage" class="prep-add">
      <AppTextField
        v-model="draft.title"
        density="compact"
        placeholder="Add a step, e.g. Share the slides"
        prepend-inner-icon="tabler-plus"
        @keydown.enter.prevent="add"
      />
      <div class="d-flex align-center gap-2 mt-2">
        <EmployeePicker v-model="draft.owner_id" density="compact" placeholder="Owner" :known="people" class="flex-grow-1" />
        <VCheckbox v-model="draft.is_required" label="Required" density="compact" hide-details class="flex-grow-0" />
        <VBtn size="small" :loading="draft.busy" :disabled="!draft.title.trim()" @click="add">Add</VBtn>
      </div>
    </div>
  </VCard>
</template>

<style scoped>
.checks-toggle {
  display: flex;
  align-items: center;
  border: 0;
  background: none;
  font-size: 0.8125rem;
  font-weight: 500;
  gap: 4px;
  inline-size: 100%;
  padding-block: 8px;
  padding-inline: 16px;
  text-align: start;
}

.checks {
  padding-block: 0 10px;
  padding-inline: 20px 16px;
}

.check-row {
  display: flex;
  align-items: center;
  gap: 8px;
  padding-block: 2px;
}

.prep-row {
  display: flex;
  align-items: center;
  border-block-end: 1px solid rgba(var(--v-border-color), 0.06);
  gap: 8px;
  padding-block: 4px;
  padding-inline: 8px 12px;
}

.is-done .prep-title {
  color: rgba(var(--v-theme-on-surface), 0.5);
  text-decoration: line-through;
}

.prep-add {
  padding: 12px;
}

.avatar-initials {
  font-size: 10px;
  font-weight: 600;
}
</style>

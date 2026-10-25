<script setup>
import { useMeetingStore } from "@/store/features/meeting/Meeting.js";
import { formatDate } from "@/views/pages/task/task/taskDisplay.js";
import { localDate, shortDate } from "@/views/pages/meeting/meeting/meetingDisplay.js";

/**
 * Review the previous occurrence's unresolved action items and bring the
 * chosen ones into this meeting. Items that became tasks carry on through
 * their task, so they are shown but not copied.
 */
const props = defineProps({
  meeting: { type: Object, required: true },
});
const isOpen = defineModel({ type: Boolean, default: false });

const meetingStore = useMeetingStore();
const candidates = ref({ previous: null, items: [] });
const selected = ref([]);
const isLoading = ref(false);
const isSaving = ref(false);
const skipped = ref([]);

const carryable = computed(() => candidates.value.items.filter((item) => item.can_carry));
const asTasks = computed(() => candidates.value.items.filter((item) => item.task));
const carried = computed(() => candidates.value.items.filter((item) => item.already_carried));

const load = async () => {
  isLoading.value = true;
  skipped.value = [];
  try {
    candidates.value = await meetingStore.fetchCarryForward(props.meeting);
    selected.value = carryable.value.map((item) => item.id);
  } finally {
    isLoading.value = false;
  }
};
watch(isOpen, (open) => open && load());

const submit = async () => {
  isSaving.value = true;
  try {
    const result = await meetingStore.carryForward(props.meeting, selected.value);
    skipped.value = result.skipped ?? [];
    if (!skipped.value.length) isOpen.value = false;
    else await load();
  } catch {
    // The error was shown.
  } finally {
    isSaving.value = false;
  }
};
</script>

<template>
  <VDialog v-model="isOpen" scrollable :width="$vuetify.display.smAndDown ? 'auto' : 600">
    <DialogCloseBtn @click="isOpen = false" />
    <VCard title="Carry forward open action items">
      <div v-if="candidates.previous" class="text-body-2 text-medium-emphasis px-6 pb-2">
        From {{ candidates.previous.code }} · {{ shortDate(localDate(candidates.previous.starts_at)) }}. Each item is copied once and stays linked to where it came from.
      </div>
      <VCardText>
        <VSkeletonLoader v-if="isLoading" type="list-item-two-line@3" />
        <template v-else>
          <VAlert v-for="item in skipped" :key="item.id" type="warning" variant="tonal" density="compact" class="mb-2">{{ item.message }}</VAlert>

          <div v-if="!candidates.previous" class="text-body-2 text-medium-emphasis">This meeting has no earlier occurrence.</div>
          <div v-else-if="!candidates.items.length" class="text-body-2 text-medium-emphasis">Everything from the previous meeting is done.</div>

          <template v-if="carryable.length">
            <div class="section-label">Open, not yet tasks</div>
            <div v-for="item in carryable" :key="item.id" class="candidate">
              <VCheckbox v-model="selected" :value="item.id" density="compact" hide-details class="flex-grow-0" />
              <div class="min-w-0 flex-grow-1">
                <div class="text-body-1">{{ item.title }}</div>
                <div class="text-caption text-medium-emphasis">
                  {{ item.assignee?.name ?? "No owner" }}<template v-if="item.due_date"> · due {{ formatDate(item.due_date) }}</template>
                  <span v-if="item.times_carried" class="text-warning"> · carried {{ item.times_carried }}× already</span>
                </div>
              </div>
            </div>
          </template>

          <template v-if="asTasks.length">
            <div class="section-label mt-3">Still open as tasks</div>
            <div v-for="item in asTasks" :key="item.id" class="candidate">
              <VIcon icon="tabler-checkbox" size="18" class="text-medium-emphasis mx-2" />
              <div class="min-w-0 flex-grow-1">
                <div class="text-body-2">{{ item.title }}</div>
                <div class="text-caption text-medium-emphasis">
                  <span class="font-mono">{{ item.task.code }}</span><template v-if="item.task.status"> · {{ item.task.status }}</template> · followed through its task
                </div>
              </div>
            </div>
          </template>

          <div v-if="carried.length" class="text-caption text-medium-emphasis mt-3">
            {{ carried.length }} item{{ carried.length === 1 ? " was" : "s were" }} already carried here.
          </div>
        </template>
      </VCardText>
      <VCardActions class="justify-end px-6 pb-4">
        <VBtn variant="tonal" color="secondary" @click="isOpen = false">Close</VBtn>
        <VBtn v-if="carryable.length" variant="flat" color="primary" :loading="isSaving" :disabled="!selected.length" prepend-icon="tabler-arrow-forward-up" @click="submit">
          Carry {{ selected.length }} item{{ selected.length === 1 ? "" : "s" }}
        </VBtn>
      </VCardActions>
    </VCard>
  </VDialog>
</template>

<style scoped>
.section-label {
  color: rgba(var(--v-theme-on-surface), 0.55);
  font-size: 11px;
  font-weight: 600;
  letter-spacing: 0.05em;
  margin-block-end: 4px;
  text-transform: uppercase;
}

.candidate {
  display: flex;
  align-items: center;
  gap: 6px;
  padding-block: 4px;
}
</style>

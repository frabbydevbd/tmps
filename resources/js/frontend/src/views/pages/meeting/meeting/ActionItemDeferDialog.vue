<script setup>
import { useMeetingStore } from "@/store/features/meeting/Meeting.js";
import { addDays, toDateString } from "@/store/features/workload/Workload.js";
import { formatDate } from "@/views/pages/task/task/taskDisplay.js";

// Move an action item to a later date. A reason is required and kept, so a
// deferral is never a silent date change.
const props = defineProps({
  meeting: { type: Object, required: true },
  item: { type: Object, default: null },
});
const isOpen = defineModel({ type: Boolean, default: false });
const meetingStore = useMeetingStore();

const form = reactive({ due_date: null, reason: "" });
const errors = ref({});
const isSaving = ref(false);
const today = toDateString(new Date());
const current = computed(() => props.item?.effective_due_date ?? null);
// The new date must be after the current one, and not in the past.
const earliest = computed(() => {
  const next = current.value ? addDays(current.value, 1) : today;

  return next > today ? next : today;
});

watch(isOpen, (open) => {
  if (!open) return;
  errors.value = {};
  form.reason = "";
  form.due_date = addDays(earliest.value, 6);
});

const save = async () => {
  isSaving.value = true;
  errors.value = {};
  try {
    await meetingStore.deferActionItem(props.meeting, props.item, { due_date: form.due_date, reason: form.reason.trim() });
    isOpen.value = false;
  } catch (error) {
    if (error.status === 422 && error.data?.errors) errors.value = error.data.errors;
    else errorAlert(error.data?.message ?? "The action item could not be deferred.");
  } finally {
    isSaving.value = false;
  }
};
</script>

<template>
  <VDialog v-model="isOpen" max-width="480">
    <VCard v-if="props.item" title="Defer action item">
      <VForm @submit.prevent="save">
        <VCardText class="d-flex flex-column gap-4">
          <div>
            <div class="text-body-1 text-high-emphasis">{{ props.item.title }}</div>
            <div class="text-caption text-medium-emphasis">
              {{ props.item.assignee?.name ?? "No owner" }} · {{ current ? `due ${formatDate(current)}` : "no due date yet" }}
              <template v-if="props.item.deferral_count"> · deferred {{ props.item.deferral_count }} time{{ props.item.deferral_count === 1 ? "" : "s" }} before</template>
            </div>
          </div>
          <AppDateTimePicker
            v-model="form.due_date"
            label="New due date"
            :config="{ dateFormat: 'Y-m-d', minDate: earliest }"
            :error-messages="errors.due_date"
          />
          <AppTextarea
            v-model="form.reason"
            label="Why is it deferred?"
            placeholder="e.g. Waiting for the client's sign-off"
            rows="2"
            auto-grow
            counter="500"
            autofocus
            :error-messages="errors.reason"
          />
          <p v-if="props.item.task" class="text-caption text-medium-emphasis mb-0">
            The task {{ props.item.task.code }} gets the new due date; the date agreed in the meeting stays on record.
          </p>
        </VCardText>
        <VCardActions class="px-6 pb-5">
          <VSpacer />
          <VBtn variant="text" @click="isOpen = false">Cancel</VBtn>
          <VBtn type="submit" variant="flat" color="warning" prepend-icon="tabler-calendar-time" :loading="isSaving" :disabled="!form.reason.trim() || !form.due_date">Defer</VBtn>
        </VCardActions>
      </VForm>
    </VCard>
  </VDialog>
</template>

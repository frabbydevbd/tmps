<script setup>
import { formatDate, timeAgo } from "@/views/pages/task/task/taskDisplay.js";

/**
 * After a meeting: participants rate it, everyone who can see the meeting sees
 * the totals, and the people running it read unsigned comments.
 */
const props = defineProps({
  meeting: { type: Object, required: true },
});

const feedback = ref(null);
const form = reactive({ rating: 0, clear_outcomes: null, comment: "" });
const isEditing = ref(false);
const isSaving = ref(false);
const LABELS = ["", "Not useful", "Slightly useful", "Useful", "Very useful", "Excellent"];

const load = async () => {
  try {
    feedback.value = (await $api(`/meeting/meeting/${props.meeting.id}/feedback`)).data;
    const mine = feedback.value.mine;
    Object.assign(form, { rating: mine?.rating ?? 0, clear_outcomes: mine?.clear_outcomes ?? null, comment: mine?.comment ?? "" });
    isEditing.value = !mine && feedback.value.can_answer;
  } catch {
    feedback.value = null;
  }
};
watch(() => props.meeting.id, load, { immediate: true });

const save = async () => {
  isSaving.value = true;
  try {
    const response = await $api(`/meeting/meeting/${props.meeting.id}/feedback`, {
      method: "PUT",
      body: { rating: form.rating, clear_outcomes: form.clear_outcomes, comment: form.comment.trim() || null },
    });
    feedback.value = response.data;
    isEditing.value = false;
    succesAlert(response.message);
  } catch (error) {
    errorAlert(Object.values(error.data?.errors ?? {})[0]?.[0] ?? error.data?.message ?? "Your feedback could not be saved.");
  } finally {
    isSaving.value = false;
  }
};

const summary = computed(() => feedback.value?.summary);
const maxCount = computed(() => Math.max(1, ...Object.values(summary.value?.ratings ?? {})));
</script>

<template>
  <VCard v-if="feedback">
    <VCardItem class="py-3">
      <VCardTitle class="text-h6">Feedback</VCardTitle>
      <VCardSubtitle>
        {{ summary.responses }} of {{ summary.participants }} answered<template v-if="feedback.can_answer"> · open until {{ formatDate(feedback.open_until) }}</template>
      </VCardSubtitle>
    </VCardItem>
    <VDivider />

    <VCardText v-if="isEditing" class="d-flex flex-column gap-3">
      <div>
        <div class="text-body-2 mb-1">How useful was this meeting?</div>
        <div class="d-flex align-center gap-2">
          <VRating v-model="form.rating" length="5" density="comfortable" color="warning" active-color="warning" hover aria-label="Rating from 1 to 5" />
          <span class="text-caption text-medium-emphasis">{{ LABELS[form.rating] }}</span>
        </div>
      </div>
      <div>
        <div class="text-body-2 mb-1">Were the outcomes clear?</div>
        <VBtnToggle v-model="form.clear_outcomes" density="compact" variant="outlined" divided color="primary">
          <VBtn :value="true">Yes</VBtn>
          <VBtn :value="false">No</VBtn>
        </VBtnToggle>
      </div>
      <AppTextarea v-model="form.comment" label="Anything to improve? (optional)" rows="2" auto-grow counter="1000" />
      <p class="text-caption text-medium-emphasis mb-0">Your name is not shown with your answer.</p>
      <div class="d-flex justify-end gap-2">
        <VBtn v-if="feedback.mine" variant="text" @click="isEditing = false">Cancel</VBtn>
        <VBtn variant="flat" :disabled="!form.rating" :loading="isSaving" @click="save">Send feedback</VBtn>
      </div>
    </VCardText>

    <VCardText v-else>
      <div v-if="summary.responses" class="d-flex align-center gap-4 mb-3">
        <div class="text-center">
          <div class="feedback-score">{{ summary.average }}</div>
          <VRating :model-value="summary.average" length="5" half-increments readonly density="compact" size="16" color="warning" />
        </div>
        <div class="flex-grow-1 d-flex flex-column gap-1">
          <div v-for="rating in [5, 4, 3, 2, 1]" :key="rating" class="rating-row">
            <span>{{ rating }}</span>
            <div class="rating-track"><span :style="{ inlineSize: `${(summary.ratings[rating] / maxCount) * 100}%` }" /></div>
            <span class="text-medium-emphasis">{{ summary.ratings[rating] }}</span>
          </div>
        </div>
      </div>
      <div v-else class="text-body-2 text-medium-emphasis mb-3">No answers yet.</div>
      <div v-if="summary.clear_outcomes_percent !== null" class="text-body-2 mb-3">
        <VIcon icon="tabler-target-arrow" size="16" /> {{ summary.clear_outcomes_percent }}% found the outcomes clear
      </div>
      <VBtn v-if="feedback.can_answer" size="small" variant="tonal" prepend-icon="tabler-star" @click="isEditing = true">
        {{ feedback.mine ? `Your rating: ${feedback.mine.rating} · change` : "Give feedback" }}
      </VBtn>

      <template v-if="feedback.comments?.length">
        <div class="text-overline text-medium-emphasis mt-4">Comments</div>
        <div v-for="(item, index) in feedback.comments" :key="index" class="feedback-comment">
          <span class="text-warning text-no-wrap">{{ "★".repeat(item.rating) }}</span>
          <span class="flex-grow-1">{{ item.comment }}</span>
          <span class="text-caption text-disabled text-no-wrap">{{ timeAgo(item.at) }}</span>
        </div>
      </template>
    </VCardText>
  </VCard>
</template>

<style scoped>
.feedback-score {
  font-size: 30px;
  font-weight: 700;
  line-height: 1.1;
}

.rating-row {
  display: grid;
  align-items: center;
  font-size: 11.5px;
  gap: 8px;
  grid-template-columns: 10px 1fr 22px;
}

.rating-track {
  overflow: hidden;
  border-radius: 3px;
  background: rgba(var(--v-theme-on-surface), 0.06);
  block-size: 6px;
}

.rating-track span {
  display: block;
  border-radius: 3px;
  background: rgb(var(--v-theme-warning));
  block-size: 100%;
}

.feedback-comment {
  display: flex;
  border-block-start: 1px solid var(--wm-line);
  font-size: 13px;
  gap: 10px;
  padding-block: 8px;
}
</style>

<script setup>
import { REQUEST_ANSWERS, requestProgressText } from "@/views/pages/meeting/meeting/meetingDisplay.js";

// How people answered a request: a segmented bar and a one-line count.
const props = defineProps({
  request: { type: Object, required: true },
  showText: { type: Boolean, default: true },
});
</script>

<template>
  <div class="request-progress">
    <div class="request-progress__bar" role="img" :aria-label="requestProgressText(props.request)">
      <template v-for="answer in REQUEST_ANSWERS" :key="answer.key">
        <span
          v-if="props.request.counts[answer.key]"
          class="request-progress__part"
          :class="answer.key === 'waiting' ? 'is-waiting' : `bg-${answer.color}`"
          :style="{ flexGrow: props.request.counts[answer.key] }"
        />
      </template>
    </div>
    <div v-if="props.showText" class="request-progress__text">{{ requestProgressText(props.request) }}</div>
  </div>
</template>

<style scoped>
.request-progress__bar {
  display: flex;
  overflow: hidden;
  border-radius: 3px;
  block-size: 6px;
  gap: 2px;
}

.request-progress__part {
  min-inline-size: 4px;
}

.request-progress__part.is-waiting {
  background: rgba(var(--v-theme-on-surface), 0.15);
}

.request-progress__text {
  color: var(--wm-muted);
  font-size: 12px;
  margin-block-start: 4px;
}
</style>

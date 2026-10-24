<script setup>
import { usePermissionStore } from "@/store/Permission.js";
import { formatClock, useTimerStore } from "@/store/features/time-tracking/Timer.js";

// Start, or stop and log, the timer for one task.
const props = defineProps({
  task: { type: Object, required: true },
  size: { type: String, default: "default" },
});

const timer = useTimerStore();
const permission = usePermissionStore();
const canTime = computed(() => permission.getPermission.timeEntry?.create && !props.task.archived_at);
const isMine = computed(() => timer.isRunningOn(props.task.id));

onMounted(() => {
  if (canTime.value && !timer.isLoaded) timer.fetch();
});
</script>

<template>
  <template v-if="canTime">
    <VBtnGroup v-if="isMine" density="compact" divided variant="tonal" color="primary" class="task-timer">
      <VBtn :size="props.size" :disabled="timer.isBusy" @click="timer.timer.is_running ? timer.pause() : timer.resume()">
        <VIcon :icon="timer.timer.is_running ? 'tabler-player-pause' : 'tabler-player-play'" start />
        <span class="task-timer__clock">{{ formatClock(timer.seconds) }}</span>
        <VTooltip activator="parent">{{ timer.timer.is_running ? "Pause" : "Resume" }}</VTooltip>
      </VBtn>
      <VBtn :size="props.size" :loading="timer.isBusy" aria-label="Stop and log" @click="timer.stop()">
        <VIcon icon="tabler-player-stop-filled" :start="props.size !== 'small'" />
        <span v-if="props.size !== 'small'">Stop</span>
        <VTooltip activator="parent">Stop and log the time</VTooltip>
      </VBtn>
    </VBtnGroup>
    <VBtn v-else :size="props.size" variant="outlined" prepend-icon="tabler-player-play" :disabled="timer.isBusy" @click="timer.start(props.task)">
      Start timer
    </VBtn>
  </template>
</template>

<style scoped>
.task-timer__clock {
  font-family: var(--font-mono);
  font-variant-numeric: tabular-nums;
}
</style>

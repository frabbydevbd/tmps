<script setup>
import { usePermissionStore } from "@/store/Permission.js";
import { formatClock, useTimerStore } from "@/store/features/time-tracking/Timer.js";

// The running timer in the top bar, visible on every page.
const timer = useTimerStore();
const router = useRouter();
const permission = usePermissionStore();
const canTime = computed(() => permission.getPermission.timeEntry?.create);
const isMenuOpen = ref(false);
const note = ref("");

let interval = null;
const startTicking = () => {
  clearInterval(interval);
  interval = timer.timer?.is_running ? setInterval(() => timer.tick(), 1000) : null;
};
watch(() => timer.timer?.is_running, startTicking);
watch(canTime, (allowed) => {
  if (allowed && !timer.isLoaded) timer.fetch();
}, { immediate: true });
onBeforeUnmount(() => clearInterval(interval));

// Another tab may have stopped or started the timer.
const onFocus = () => canTime.value && timer.fetch();
onMounted(() => window.addEventListener("focus", onFocus));
onBeforeUnmount(() => window.removeEventListener("focus", onFocus));

watch(isMenuOpen, (open) => {
  if (open) note.value = timer.timer?.description ?? "";
});

const stop = async () => {
  await timer.stop({ description: note.value.trim() || undefined });
  isMenuOpen.value = false;
};
const openTask = () => {
  isMenuOpen.value = false;
  router.push({ name: "task-task-id", params: { id: timer.timer.task.id } });
};
</script>

<template>
  <VMenu v-if="canTime && timer.timer" v-model="isMenuOpen" location="bottom end" :close-on-content-click="false">
    <template #activator="{ props: menuProps }">
      <button v-bind="menuProps" type="button" class="timer-pill" :class="{ 'is-paused': !timer.timer.is_running }" :aria-label="`Timer on ${timer.timer.task?.code}`">
        <span class="timer-pill__dot" />
        <span class="timer-pill__clock">{{ formatClock(timer.seconds) }}</span>
        <span class="timer-pill__code d-none d-sm-inline">{{ timer.timer.task?.code }}</span>
      </button>
    </template>

    <VCard width="320">
      <VCardText class="pb-2">
        <div class="text-caption text-medium-emphasis mb-1">{{ timer.timer.is_running ? "Timing" : "Paused" }}</div>
        <a href="#" class="timer-pill__task" @click.prevent="openTask">
          <span class="code-key">{{ timer.timer.task?.code }}</span>
          <span class="text-truncate">{{ timer.timer.task?.title }}</span>
        </a>
        <div class="timer-pill__big">{{ formatClock(timer.seconds) }}</div>
        <AppTextField v-model="note" density="compact" placeholder="What are you working on? (optional)" maxlength="500" @keydown.enter="stop" />
      </VCardText>
      <VCardActions class="px-4 pb-4 gap-2">
        <VBtn v-if="timer.timer.is_running" variant="tonal" size="small" prepend-icon="tabler-player-pause" :disabled="timer.isBusy" @click="timer.pause()">Pause</VBtn>
        <VBtn v-else variant="tonal" size="small" prepend-icon="tabler-player-play" :disabled="timer.isBusy" @click="timer.resume()">Resume</VBtn>
        <VBtn size="small" variant="flat" prepend-icon="tabler-player-stop-filled" :loading="timer.isBusy" @click="stop">Stop &amp; log</VBtn>
        <VSpacer />
        <IconBtn size="small" color="error" aria-label="Discard timer" :disabled="timer.isBusy" @click="timer.discard()">
          <VIcon icon="tabler-trash" size="18" />
          <VTooltip activator="parent">Discard without logging</VTooltip>
        </IconBtn>
      </VCardActions>
    </VCard>
  </VMenu>
</template>

<style scoped>
.timer-pill {
  display: inline-flex;
  align-items: center;
  border: 1px solid rgba(var(--v-theme-primary), 0.35);
  border-radius: 999px;
  background: rgba(var(--v-theme-primary), 0.08);
  color: rgb(var(--v-theme-primary));
  cursor: pointer;
  flex-shrink: 0;
  font-size: 12.5px;
  gap: 7px;
  white-space: nowrap;
  padding-block: 4px;
  padding-inline: 10px 12px;
}

.timer-pill.is-paused {
  border-color: rgba(var(--v-theme-on-surface), 0.18);
  background: rgba(var(--v-theme-on-surface), 0.04);
  color: rgba(var(--v-theme-on-surface), 0.7);
}

.timer-pill__dot {
  border-radius: 50%;
  animation: timer-pulse 1.6s ease-in-out infinite;
  background: rgb(var(--v-theme-error));
  block-size: 8px;
  inline-size: 8px;
}

.timer-pill.is-paused .timer-pill__dot {
  animation: none;
  background: rgba(var(--v-theme-on-surface), 0.35);
}

.timer-pill__clock {
  font-family: var(--font-mono);
  font-variant-numeric: tabular-nums;
  font-weight: 600;
}

.timer-pill__code {
  font-family: var(--font-mono);
  opacity: 0.75;
}

.timer-pill__task {
  display: flex;
  align-items: center;
  color: rgb(var(--v-theme-on-surface));
  font-size: 13px;
  gap: 6px;
  min-inline-size: 0;
}

.timer-pill__big {
  font-family: var(--font-mono);
  font-size: 30px;
  font-variant-numeric: tabular-nums;
  font-weight: 700;
  letter-spacing: -0.02em;
  margin-block: 6px 10px;
}

@keyframes timer-pulse {
  50% {
    opacity: 0.35;
  }
}

@media (prefers-reduced-motion: reduce) {
  .timer-pill__dot {
    animation: none;
  }
}
</style>

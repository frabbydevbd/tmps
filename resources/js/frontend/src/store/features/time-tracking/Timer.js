import { browserTimezone } from "@/views/pages/meeting/meeting/meetingDisplay.js";
import { defineStore } from "pinia";
import Swal from "sweetalert2";

/** "1:05:09" or "05:09" from seconds. */
export const formatClock = (total) => {
  const seconds = Math.max(0, Math.floor(total ?? 0));
  const hours = Math.floor(seconds / 3600);
  const minutes = String(Math.floor((seconds % 3600) / 60)).padStart(2, "0");
  const rest = String(seconds % 60).padStart(2, "0");

  return hours ? `${hours}:${minutes}:${rest}` : `${minutes}:${rest}`;
};

/**
 * The signed-in person's one timer. The server counts the time; the client
 * only adds the seconds since the last response, so a wrong device clock
 * cannot change what gets logged.
 */
export const useTimerStore = defineStore("TimerStore", {
  state: () => ({
    timer: null,
    receivedAt: 0,
    now: Date.now(),
    isBusy: false,
    isLoaded: false,
  }),

  getters: {
    seconds: (state) => {
      if (!state.timer) return 0;

      return state.timer.seconds + (state.timer.is_running ? (state.now - state.receivedAt) / 1000 : 0);
    },
    isRunningOn: (state) => (taskId) => state.timer?.task?.id === taskId,
  },

  actions: {
    tick() {
      this.now = Date.now();
    },

    set(timer) {
      this.timer = timer;
      this.receivedAt = Date.now();
      this.now = this.receivedAt;
      this.isLoaded = true;
    },

    async fetch() {
      try {
        const response = await $api("/time-tracking/timer");
        this.set(response.data);
      } catch {
        this.isLoaded = true;
      }
    },

    async call(method, url, body = undefined, { quiet = false } = {}) {
      this.isBusy = true;
      try {
        const response = await $api(url, { method, body });
        if (!quiet && response.message) succesAlert(response.message);

        return response;
      } catch (error) {
        const fieldError = Object.values(error.data?.errors ?? {})[0]?.[0];
        errorAlert(fieldError ?? error.data?.message ?? "The timer could not be updated.");
        throw error;
      } finally {
        this.isBusy = false;
      }
    },

    /**
     * Start on a task. When another task is being timed, offer to log that
     * one first, since only one timer runs at a time.
     */
    async start(task) {
      if (this.timer && this.timer.task?.id !== task.id) {
        const result = await Swal.fire({
          title: "Switch the timer?",
          html: `The timer on <b>${escapeHtml(this.timer.task?.code ?? "another task")}</b> stops and its time is logged, then <b>${escapeHtml(task.code)}</b> starts.`,
          icon: "question",
          showCancelButton: true,
          confirmButtonText: "Log and switch",
          cancelButtonText: "Cancel",
        });
        if (!result.isConfirmed) return;
        await this.stop({ quiet: true });
      }

      const response = await this.call("POST", "/time-tracking/timer/start", { task_id: task.id }, { quiet: true });
      this.set(response.data);
    },

    async pause() {
      const response = await this.call("POST", "/time-tracking/timer/pause", undefined, { quiet: true });
      this.set(response.data);
    },

    async resume() {
      const response = await this.call("POST", "/time-tracking/timer/resume", undefined, { quiet: true });
      this.set(response.data);
    },

    /** Log the time on the task. Under a minute logs nothing. */
    async stop({ description, quiet = false } = {}) {
      const taskId = this.timer?.task?.id;
      const response = await this.call("POST", "/time-tracking/timer/stop", {
        timezone: browserTimezone,
        ...(description ? { description } : {}),
      }, { quiet });
      this.set(null);
      await refreshAfterLog(taskId);

      return response.data?.entry ?? null;
    },

    async discard() {
      const result = await Swal.fire({
        title: "Discard the timer?",
        text: `${formatClock(this.seconds)} will not be logged.`,
        icon: "warning",
        showCancelButton: true,
        confirmButtonText: "Discard",
        confirmButtonColor: "#d33",
      });
      if (!result.isConfirmed) return;
      await this.call("DELETE", "/time-tracking/timer", undefined, { quiet: true });
      this.set(null);
    },
  },
});

const escapeHtml = (text) => String(text).replace(/[&<>"']/g, (char) => `&#${char.charCodeAt(0)};`);

/** Logged time shows on My Work and on the task; reload whichever is open. */
const refreshAfterLog = async (taskId) => {
  const [{ useMyWorkStore }, { useTaskStore }] = await Promise.all([
    import("@/store/features/my-work/MyWork.js"),
    import("@/store/features/task/Task.js"),
  ]);
  const myWork = useMyWorkStore();
  const tasks = useTaskStore();
  await Promise.all([
    myWork.overview ? myWork.refreshAfterTimeChange() : null,
    taskId && tasks.task?.id === taskId ? tasks.fetchTask(taskId).catch(() => null) : null,
  ]);
};

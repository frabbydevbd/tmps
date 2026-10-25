import ApiCrud from "@/@core/utils/api/ApiCrud";
import { addDays, toDateString } from "@/store/features/workload/Workload.js";
import { browserTimezone } from "@/views/pages/meeting/meeting/meetingDisplay.js";
import { defineStore } from "pinia";

const api = new ApiCrud({
  involvement: "assigned",
  group_by: "due",
  search_data: "",
});

export const INVOLVEMENTS = [
  { value: "assigned", title: "Assigned" },
  { value: "reviewing", title: "Reviewing" },
  { value: "supporting", title: "Supporting" },
  { value: "following", title: "Following" },
  { value: "created", title: "Created" },
];

export const GROUPINGS = [
  { value: "due", title: "Due date" },
  { value: "project", title: "Project" },
  { value: "status", title: "Status" },
  { value: "priority", title: "Priority" },
];

const emptyEntryForm = {
  id: null,
  task_id: null,
  work_date: null,
  hours: 1,
  is_billable: false,
  description: null,
};

/** Minutes from a duration typed as hours ("1.5") or hours and minutes ("1:30"). */
export const parseHours = (value) => {
  const text = String(value ?? "").trim();
  if (text.includes(":")) {
    const [hours, minutes] = text.split(":").map(Number);

    return Math.round((hours || 0) * 60 + (minutes || 0));
  }

  return Math.round(Number(text || 0) * 60);
};

export const useMyWorkStore = defineStore("MyWorkStore", {
  state: () => ({
    overview: null,
    overviewError: null,
    isOverviewLoading: false,
    tasks: null,
    isTasksLoading: false,
    search: api.search,
    timesheet: null,
    timesheetFrom: null,
    isTimesheetLoading: false,
    week: null,
    isWeekBusy: false,
    history: null,
    historyTo: null,
    isHistoryLoading: false,
    meetings: null,
    isMeetingsLoading: false,
    isEntryDialogVisible: false,
    entryTask: null,
    form: api.form({ ...emptyEntryForm }),
  }),

  actions: {
    async fetchOverview() {
      this.isOverviewLoading = true;
      try {
        // A login without an employee has no personal work; say so on the page instead of an alert.
        const { data } = await api.get("/my-work/overview", { timezone: browserTimezone }, { errorHide: true });
        this.overview = data.data;
        this.overviewError = null;
      } catch (error) {
        this.overviewError = error.data?.message ?? "My work could not be loaded.";
      } finally {
        this.isOverviewLoading = false;
      }
    },

    async fetchTasks() {
      this.isTasksLoading = true;
      try {
        const { data } = await api.get("/my-work/tasks", this.search);
        this.tasks = data.data;
      } finally {
        this.isTasksLoading = false;
      }
    },

    async fetchTimesheet() {
      this.isTimesheetLoading = true;
      try {
        const { data } = await api.get("/my-work/timesheet", { from: this.timesheetFrom });
        this.timesheet = data.data;
        this.timesheetFrom = data.data.window.from;
        await this.fetchWeek();
      } finally {
        this.isTimesheetLoading = false;
      }
    },

    /** Approval status and lock date of the week on screen. */
    async fetchWeek() {
      try {
        const response = await $api("/time-tracking/timesheets/mine", { query: { week: this.timesheetFrom } });
        this.week = response.data;
      } catch {
        this.week = null;
      }
    },

    async submitWeek(note = null) {
      await this.changeWeek("/time-tracking/timesheets/submit", { week_start: this.week.week_start, note: note || null });
    },

    async withdrawWeek() {
      await this.changeWeek("/time-tracking/timesheets/withdraw", { week_start: this.week.week_start });
    },

    async changeWeek(url, body) {
      this.isWeekBusy = true;
      try {
        const response = await $api(url, { method: "POST", body });
        this.week = response.data;
        succesAlert(response.message);
      } catch (error) {
        errorAlert(error.data?.message ?? "The timesheet could not be updated.");
      } finally {
        this.isWeekBusy = false;
      }
    },

    /** Why time on a day cannot change, or null when it can. */
    lockReason(date) {
      if (!this.week || !date) return null;
      if (this.week.locked_until && date <= this.week.locked_until) return "locked";
      if (date >= this.week.week_start && date <= this.week.week_end && ["submitted", "approved"].includes(this.week.status.value)) {
        return this.week.status.value;
      }

      return null;
    },

    shiftWeek(direction) {
      if (!this.timesheetFrom) return;
      this.timesheetFrom = addDays(this.timesheetFrom, direction * 7);
      this.fetchTimesheet();
    },

    currentWeek() {
      this.timesheetFrom = null;
      this.fetchTimesheet();
    },

    async fetchHistory() {
      this.isHistoryLoading = true;
      try {
        const to = this.historyTo ?? toDateString(new Date());
        const { data } = await api.get("/my-work/history", { from: addDays(to, -13), to, timezone: browserTimezone });
        this.history = data.data;
      } finally {
        this.isHistoryLoading = false;
      }
    },

    shiftHistory(direction) {
      const today = toDateString(new Date());
      const to = addDays(this.historyTo ?? today, direction * 14);
      this.historyTo = to > today ? null : to;
      this.fetchHistory();
    },

    async fetchMeetings() {
      this.isMeetingsLoading = true;
      try {
        const { data } = await api.get("/my-work/meetings", { timezone: browserTimezone });
        this.meetings = data.data;
      } finally {
        this.isMeetingsLoading = false;
      }
    },

    /** Everything a time change can move: the week, today's focus and the task rows. */
    refreshAfterTimeChange() {
      return Promise.all([
        this.fetchOverview(),
        this.timesheet ? this.fetchTimesheet() : null,
        this.tasks ? this.fetchTasks() : null,
        this.history ? this.fetchHistory() : null,
      ]);
    },

    openEntry({ entry = null, task = null, date = null } = {}) {
      this.form.reset();
      this.form.fill({
        ...emptyEntryForm,
        ...(entry
          ? {
              id: entry.id,
              task_id: entry.task_id,
              work_date: entry.work_date,
              hours: Math.round((entry.minutes / 60) * 100) / 100,
              is_billable: entry.is_billable,
              description: entry.description,
            }
          : {
              task_id: task?.id ?? null,
              work_date: date ?? toDateString(new Date()),
            }),
      });
      this.entryTask = entry?.task ?? task ?? null;
      this.isEntryDialogVisible = true;
    },

    closeEntry() {
      this.isEntryDialogVisible = false;
      this.entryTask = null;
    },

    async saveEntry() {
      const body = {
        task_id: this.form.task_id,
        work_date: this.form.work_date,
        minutes: parseHours(this.form.hours),
        is_billable: !!this.form.is_billable,
        description: this.form.description || null,
      };
      const isEditing = !!this.form.id;
      const url = isEditing ? `/time-tracking/time-entry/${this.form.id}` : "/time-tracking/time-entry";

      // The form edits hours; the API takes minutes. A minutes error is shown on the hours field.
      try {
        await this.form.submit(isEditing ? "put" : "post", url, { showMessage: true, body });
        this.closeEntry();
        await this.refreshAfterTimeChange();
      } catch {
        // Validation errors are shown on the form.
      }
    },

    async deleteEntry(entry) {
      try {
        const response = await api.delete(`/time-tracking/time-entry/${entry.id}`, { showMessage: true });
        if (response) {
          this.closeEntry();
          await this.refreshAfterTimeChange();
        }
      } catch (error) {
        // A locked day answers 422, which the form helper does not announce.
        if (error.status === 422) errorAlert(error.data?.errors?.work_date?.[0] ?? error.data?.message);
      }
    },
  },
});

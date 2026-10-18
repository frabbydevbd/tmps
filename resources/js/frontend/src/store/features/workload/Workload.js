import ApiCrud from "@/@core/utils/api/ApiCrud";
import { defineStore } from "pinia";

const api = new ApiCrud({
  page: 1,
  paginate: 25,
  search_data: "",
  department_id: null,
  team_id: null,
  status: null,
  sort_by: "load",
  from: null,
  to: null,
});

export const WORKLOAD_STATUSES = [
  { value: "over", title: "Over capacity", color: "error" },
  { value: "busy", title: "Nearly full", color: "warning" },
  { value: "available", title: "Has room", color: "success" },
  { value: "off", title: "Not working", color: "secondary" },
];

export const workloadStatus = (value) =>
  WORKLOAD_STATUSES.find((status) => status.value === value) ?? WORKLOAD_STATUSES[2];

// ISO weekday numbers (1 = Monday … 7 = Sunday) in the order of a Saturday-first week.
export const WEEKDAYS = [
  { value: 6, short: "Sat", title: "Saturday" },
  { value: 7, short: "Sun", title: "Sunday" },
  { value: 1, short: "Mon", title: "Monday" },
  { value: 2, short: "Tue", title: "Tuesday" },
  { value: 3, short: "Wed", title: "Wednesday" },
  { value: 4, short: "Thu", title: "Thursday" },
  { value: 5, short: "Fri", title: "Friday" },
];

export const formatHours = (minutes) => {
  if (minutes === null || minutes === undefined) return "—";
  const hours = Math.round((minutes / 60) * 10) / 10;

  return `${Number.isInteger(hours) ? hours : hours.toFixed(1)}h`;
};

export const describeWorkingDays = (days = []) =>
  WEEKDAYS.filter((day) => days.includes(day.value))
    .map((day) => day.short)
    .join(", ") || "No working days";

const pad = (value) => String(value).padStart(2, "0");
const parseDate = (value) => new Date(`${value}T00:00:00`);
export const toDateString = (date) => `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;
export const addDays = (value, days) => {
  const date = parseDate(value);
  date.setDate(date.getDate() + days);

  return toDateString(date);
};
export const daysBetween = (from, to) => Math.round((parseDate(to) - parseDate(from)) / 86400000) + 1;

const emptyCapacityForm = {
  id: null,
  effective_from: null,
  daily_hours: 8,
  working_days: [6, 7, 1, 2, 3, 4],
  note: null,
};

export const useWorkloadStore = defineStore("WorkloadStore", {
  state: () => ({
    workload: {},
    isLoading: false,
    search: api.search,
    capacityEmployee: null,
    capacity: { records: [], current: null, default: null },
    isCapacityLoading: false,
    isCapacityDialogVisible: false,
    isCapacityFormVisible: false,
    form: api.form({ ...emptyCapacityForm }),
  }),

  getters: {
    getWorkload: (state) => state.workload,
  },

  actions: {
    async get() {
      this.isLoading = true;
      try {
        const { data } = await api.get("/workload/workload", {
          ...this.search,
          status: this.search.status ? [this.search.status] : null,
        });
        this.workload = data;
        // Keep the window the server used, so moving by a week starts from it.
        this.search.from = data.window?.from ?? this.search.from;
        this.search.to = data.window?.to ?? this.search.to;
      } finally {
        this.isLoading = false;
      }
    },

    shiftWindow(direction) {
      const { from, to } = this.workload.window ?? {};
      if (!from || !to) return;
      const length = daysBetween(from, to);
      this.search.from = addDays(from, direction * length);
      this.search.to = addDays(to, direction * length);
      this.search.page = 1;
      this.get();
    },

    setWindowLength(days) {
      const from = this.search.from ?? this.workload.window?.from;
      if (!from) return;
      this.search.to = addDays(from, days - 1);
      this.search.page = 1;
      this.get();
    },

    resetWindow() {
      this.search.from = null;
      this.search.to = null;
      this.search.page = 1;
      this.get();
    },

    async openCapacity(employee) {
      this.capacityEmployee = employee;
      this.isCapacityFormVisible = false;
      this.isCapacityDialogVisible = true;
      await this.fetchCapacity();
    },

    async fetchCapacity() {
      if (!this.capacityEmployee) return;
      this.isCapacityLoading = true;
      try {
        const { data } = await api.get(`/workload/employee/${this.capacityEmployee.id}/capacity`);
        this.capacity = data.data;
      } finally {
        this.isCapacityLoading = false;
      }
    },

    closeCapacity() {
      this.isCapacityDialogVisible = false;
      this.isCapacityFormVisible = false;
      this.capacityEmployee = null;
    },

    newCapacity() {
      const base = this.capacity.current ?? this.capacity.default;
      this.form.reset();
      this.form.fill({
        ...emptyCapacityForm,
        effective_from: toDateString(new Date()),
        daily_hours: base ? base.daily_minutes / 60 : emptyCapacityForm.daily_hours,
        working_days: base ? [...base.working_days] : [...emptyCapacityForm.working_days],
      });
      this.isCapacityFormVisible = true;
    },

    editCapacity(record) {
      this.form.reset();
      this.form.fill({
        id: record.id,
        effective_from: record.effective_from,
        daily_hours: record.daily_minutes / 60,
        working_days: [...record.working_days],
        note: record.note,
      });
      this.isCapacityFormVisible = true;
    },

    async saveCapacity() {
      const body = {
        effective_from: this.form.effective_from,
        daily_minutes: Math.round(Number(this.form.daily_hours || 0) * 60),
        working_days: this.form.working_days,
        note: this.form.note,
      };
      const isEditing = !!this.form.id;
      const url = isEditing ? `/workload/capacity/${this.form.id}` : `/workload/employee/${this.capacityEmployee.id}/capacity`;

      // The form edits hours; the API takes minutes, so send the converted body.
      try {
        await this.form.submit(isEditing ? "put" : "post", url, { showMessage: true, body });
        this.isCapacityFormVisible = false;
        await Promise.all([this.fetchCapacity(), this.get()]);
      } catch {
        // Validation errors are shown on the form.
      }
    },

    async deleteCapacity(record) {
      const response = await api.delete(`/workload/capacity/${record.id}`, { showMessage: true });
      if (response) await Promise.all([this.fetchCapacity(), this.get()]);
    },
  },
});

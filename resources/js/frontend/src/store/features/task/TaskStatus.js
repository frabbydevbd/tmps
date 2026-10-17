import ApiCrud from "@/@core/utils/api/ApiCrud";
import { defineStore } from "pinia";

const api = new ApiCrud({
  page: 1,
  paginate: 25,
  search_data: "",
  category: null,
  is_active: null,
});

export const TASK_STATUS_CATEGORIES = [
  { value: "todo", title: "To Do" },
  { value: "in_progress", title: "In Progress" },
  { value: "review", title: "Review" },
  { value: "done", title: "Done" },
  { value: "cancelled", title: "Cancelled" },
];

export const useTaskStatusStore = defineStore("TaskStatusStore", {
  state: () => ({
    taskStatuses: {},
    activeTaskStatuses: [],
    isDialogVisible: false,
    isLoading: false,
    search: api.search,
    form: api.form({
      id: null,
      name: null,
      category: "todo",
      color: "#808390",
      description: null,
      is_default: false,
      is_active: true,
      next_status_ids: [],
    }),
  }),

  getters: {
    dialog: (state) => state.isDialogVisible,
    getTaskStatuses: (state) => state.taskStatuses,
    getActiveTaskStatuses: (state) => state.activeTaskStatuses,
  },

  actions: {
    async get(isMethod) {
      this.isLoading = true;
      api
        .all("/task/task-status", this.taskStatuses, isMethod)
        .then(({ data }) => {
          this.taskStatuses = data;
        })
        .finally(() => {
          this.isLoading = false;
        });
    },

    async fetchActive() {
      const { data } = await api.show("/task/active/task-statuses");
      this.activeTaskStatuses = data.data;
    },

    store() {
      this.form
        .post("/task/task-status", {
          clean: true,
          showMessage: true,
        })
        .then(() => {
          this.get();
          this.fetchActive();
          this.closeDialog();
        });
    },

    edit(id) {
      this.form.edit(`/task/task-status/${id}`).then(({ data }) => {
        this.form.next_status_ids = (data.data.next_statuses ?? []).map(
          (status) => status.id,
        );
        this.isDialogVisible = true;
      });
    },

    update() {
      this.form
        .put(`/task/task-status/${this.form.id}`, {
          clean: true,
          showMessage: true,
        })
        .then(() => {
          this.get();
          this.fetchActive();
          this.closeDialog();
        });
    },

    destroy(id) {
      api
        .delete(`/task/task-status/${id}`, {
          showMessage: true,
          payload: "none",
        })
        .then(() => {
          this.get("delete");
          this.fetchActive();
        });
    },

    closeDialog() {
      this.isDialogVisible = false;
      this.form.reset();
      this.form.errors.clear();
    },
  },
});

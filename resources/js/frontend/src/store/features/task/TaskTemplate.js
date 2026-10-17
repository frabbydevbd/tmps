import ApiCrud from "@/@core/utils/api/ApiCrud";
import { defineStore } from "pinia";

const api = new ApiCrud({
  page: 1,
  paginate: 25,
  search_data: "",
  company_id: null,
  is_active: null,
});

const toForm = (template) => ({
  id: template.id,
  company_id: template.company_id,
  name: template.name,
  description: template.description,
  task_title: template.task_title,
  task_description: template.task_description,
  acceptance_criteria: template.acceptance_criteria,
  priority: template.priority?.value ?? 2,
  estimate_minutes: template.estimate_minutes,
  due_in_days: template.due_in_days,
  tags: template.tags ?? [],
  checklist: template.checklist ?? [],
  subtasks: template.subtasks ?? [],
  is_active: template.is_active,
});

export const useTaskTemplateStore = defineStore("TaskTemplateStore", {
  state: () => ({
    templates: {},
    isDialogVisible: false,
    isLoading: false,
    search: api.search,
    form: api.form({
      id: null,
      company_id: null,
      name: null,
      description: null,
      task_title: null,
      task_description: null,
      acceptance_criteria: null,
      priority: 2,
      estimate_minutes: null,
      due_in_days: null,
      tags: [],
      checklist: [],
      subtasks: [],
      is_active: true,
    }),
  }),

  getters: {
    dialog: (state) => state.isDialogVisible,
    getTemplates: (state) => state.templates,
  },

  actions: {
    async get(isMethod) {
      this.isLoading = true;
      api
        .all("/task/task-template", this.templates, isMethod)
        .then(({ data }) => {
          this.templates = data;
        })
        .finally(() => {
          this.isLoading = false;
        });
    },

    create() {
      this.form.reset();
      this.isDialogVisible = true;
    },

    async edit(id) {
      const { data } = await api.show(`/task/task-template/${id}`);
      this.form.reset();
      this.form.fill(toForm(data.data));
      this.isDialogVisible = true;
    },

    store() {
      this.form
        .post("/task/task-template", { showMessage: true })
        .then(() => {
          this.closeDialog();
          this.get();
        })
        .catch(() => {});
    },

    update() {
      this.form
        .put(`/task/task-template/${this.form.id}`, { showMessage: true })
        .then(() => {
          this.closeDialog();
          this.get();
        })
        .catch(() => {});
    },

    destroy(id) {
      api
        .delete(`/task/task-template/${id}`, { showMessage: true, payload: "none" })
        .then(() => this.get("delete"))
        .catch(() => {});
    },

    closeDialog() {
      this.isDialogVisible = false;
      this.form.reset();
      this.form.errors.clear();
    },
  },
});

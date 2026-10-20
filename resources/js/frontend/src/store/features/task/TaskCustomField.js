import ApiCrud from "@/@core/utils/api/ApiCrud";
import { defineStore } from "pinia";

const api = new ApiCrud({
  page: 1,
  paginate: 25,
  search_data: "",
  is_active: null,
});

export const CUSTOM_FIELD_TYPES = [
  { value: "text", title: "Text", icon: "tabler-forms" },
  { value: "number", title: "Number", icon: "tabler-123" },
  { value: "date", title: "Date", icon: "tabler-calendar" },
  { value: "select", title: "Dropdown", icon: "tabler-list" },
  { value: "checkbox", title: "Checkbox", icon: "tabler-checkbox" },
];

export const customFieldType = (value) => CUSTOM_FIELD_TYPES.find((type) => type.value === value) ?? CUSTOM_FIELD_TYPES[0];

export const useTaskCustomFieldStore = defineStore("TaskCustomFieldStore", {
  state: () => ({
    fields: {},
    isDialogVisible: false,
    isLoading: false,
    // Values already saved on tasks lock the type and company in the form.
    editingValuesCount: 0,
    search: api.search,
    form: api.form({
      id: null,
      name: null,
      type: "text",
      company_id: null,
      options: [],
      help_text: null,
      is_active: true,
    }),
  }),

  getters: {
    dialog: (state) => state.isDialogVisible,
    getFields: (state) => state.fields,
  },

  actions: {
    async get(isMethod) {
      this.isLoading = true;
      api
        .all("/task/task-custom-field", this.fields, isMethod)
        .then(({ data }) => {
          this.fields = data;
        })
        .finally(() => {
          this.isLoading = false;
        });
    },

    create() {
      this.form.reset();
      this.editingValuesCount = 0;
      this.isDialogVisible = true;
    },

    store() {
      this.form.post("/task/task-custom-field", { clean: true, showMessage: true }).then(() => {
        this.get();
        this.closeDialog();
      });
    },

    edit(field) {
      this.form.edit(`/task/task-custom-field/${field.id}`).then(({ data }) => {
        this.form.options = data.data.options ?? [];
        this.editingValuesCount = data.data.values_count ?? 0;
        this.isDialogVisible = true;
      });
    },

    update() {
      this.form.put(`/task/task-custom-field/${this.form.id}`, { clean: true, showMessage: true }).then(() => {
        this.get();
        this.closeDialog();
      });
    },

    destroy(id) {
      api.delete(`/task/task-custom-field/${id}`, { showMessage: true, payload: "none" }).then(() => {
        this.get("delete");
      });
    },

    closeDialog() {
      this.isDialogVisible = false;
      this.form.reset();
      this.form.errors.clear();
    },
  },
});

import ApiCrud from "@/@core/utils/api/ApiCrud";
import { defineStore } from "pinia";

const api = new ApiCrud({
  page: 1,
  paginate: 10,
  search_data: "",
  company_id: null,
  branch_id: null,
  is_active: null,
});

export const useDepartmentStore = defineStore("DepartmentStore", {
  state: () => ({
    departments: {},
    isDialogVisible: false,
    isLoading: false,
    search: api.search,
    form: api.form({
      id: null,
      company_id: null,
      branch_id: null,
      name: null,
      code: null,
      remark: null,
      is_active: true,
    }),
  }),

  getters: {
    dialog: (state) => state.isDialogVisible,
    getDepartments: (state) => state.departments,
  },

  actions: {
    async get(isMethod) {
      this.isLoading = true;
      api
        .all("/organization/department", this.departments, isMethod)
        .then(({ data }) => {
          this.departments = data;
          this.isLoading = false;
          this.isDialogVisible = false;
        });
    },

    store() {
      this.form
        .post("/organization/department", {
          clean: true,
          showMessage: true,
          data: this.departments,
        })
        .then(({ data }) => {
          this.get("store");
          this.closeDialog();
        });
    },

    edit(id) {
      this.form.edit(`/organization/department/${id}`).then(({ data }) => {
        this.isDialogVisible = true;
      });
    },

    update() {
      this.form
        .put(`/organization/department/${this.form.id}`, {
          clean: true,
          showMessage: true,
          data: this.departments,
        })
        .then(({ data }) => {
          this.get("update");
          this.closeDialog();
        });
    },

    destroy(id) {
      api
        .delete(`/organization/department/${id}`, {
          showMessage: true,
          data: this.departments,
          payload: "none",
        })
        .then(({ data }) => {
          this.get("delete");
        });
    },
    closeDialog() {
      this.isDialogVisible = false;
      this.form.reset();
      this.form.errors.clear();
    },

    async close() {
      this.form.reset();
      this.form.errors.clear();
    },
  },
});

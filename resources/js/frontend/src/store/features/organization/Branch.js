import ApiCrud from "@/@core/utils/api/ApiCrud";
import { defineStore } from "pinia";

const api = new ApiCrud({
  page: 1,
  paginate: 10,
  search_data: "",
  company_id: null,
  is_active: null,
});

export const useBranchStore = defineStore("BranchStore", {
  state: () => ({
    branches: {},
    isDialogVisible: false,
    isLoading: false,
    search: api.search,
    form: api.form({
      id: null,
      company_id: null,
      name: null,
      code: null,
      address_line_one: null,
      address_line_two: null,
      city: null,
      state: null,
      postal_code: null,
      country: null,
      is_head_office: false,
      is_active: true,
    }),
  }),

  getters: {
    dialog: (state) => state.isDialogVisible,
    getBranches: (state) => state.branches,
  },

  actions: {
    async get(isMethod) {
      this.isLoading = true;
      api.all("/organization/branch", this.branches, isMethod).then(({ data }) => {
        this.branches = data;
        this.isLoading = false;
        this.isDialogVisible = false;
      });
    },

    store() {
      this.form
        .post("/organization/branch", {
          clean: true,
          showMessage: true,
          data: this.branches,
        })
        .then(({ data }) => {
          this.get("store");
          this.closeDialog();
        });
    },

    edit(id) {
      this.form.edit(`/organization/branch/${id}`).then(({ data }) => {
        this.isDialogVisible = true;
      });
    },

    update() {
      this.form
        .put(`/organization/branch/${this.form.id}`, {
          clean: true,
          showMessage: true,
          data: this.branches,
        })
        .then(({ data }) => {
          this.get("update");
          this.closeDialog();
        });
    },

    destroy(id) {
      api
        .delete(`/organization/branch/${id}`, {
          showMessage: true,
          data: this.branches,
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

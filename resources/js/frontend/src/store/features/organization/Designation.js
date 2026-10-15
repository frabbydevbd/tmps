import ApiCrud from "@/@core/utils/api/ApiCrud";
import { defineStore } from "pinia";

const api = new ApiCrud({
  page: 1,
  paginate: 10,
  search_data: "",
  company_id: null,
  is_active: null,
});

export const useDesignationStore = defineStore("DesignationStore", {
  state: () => ({
    designations: {},
    isDialogVisible: false,
    isLoading: false,
    search: api.search,
    form: api.form({
      id: null,
      company_id: null,
      name: null,
      code: null,
      is_active: true,
    }),
  }),

  getters: {
    dialog: (state) => state.isDialogVisible,
    getDesignations: (state) => state.designations,
  },

  actions: {
    async get(isMethod) {
      this.isLoading = true;
      api
        .all("/organization/designation", this.designations, isMethod)
        .then(({ data }) => {
          this.designations = data;
          this.isLoading = false;
          this.isDialogVisible = false;
        });
    },

    store() {
      this.form
        .post("/organization/designation", {
          clean: true,
          showMessage: true,
          data: this.designations,
        })
        .then(({ data }) => {
          this.get("store");
          this.closeDialog();
        });
    },

    edit(id) {
      this.form.edit(`/organization/designation/${id}`).then(({ data }) => {
        this.isDialogVisible = true;
      });
    },

    update() {
      this.form
        .put(`/organization/designation/${this.form.id}`, {
          clean: true,
          showMessage: true,
          data: this.designations,
        })
        .then(({ data }) => {
          this.get("update");
          this.closeDialog();
        });
    },

    destroy(id) {
      api
        .delete(`/organization/designation/${id}`, {
          showMessage: true,
          data: this.designations,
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

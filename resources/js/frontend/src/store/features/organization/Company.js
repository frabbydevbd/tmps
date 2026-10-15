import ApiCrud from "@/@core/utils/api/ApiCrud";
import { defineStore } from "pinia";

const api = new ApiCrud({
  page: 1,
  paginate: 10,
  search_data: "",
  is_active: null,
});

export const useCompanyStore = defineStore("CompanyStore", {
  state: () => ({
    companies: {},
    isDialogVisible: false,
    isLoading: false,
    search: api.search,
    form: api.form({
      id: null,
      name: null,
      legal_name: null,
      registration_number: null,
      tax_id: null,
      industry: null,
      logo: null,
      logo_url: null,
      is_active: true,
    }),
  }),

  getters: {
    dialog: (state) => state.isDialogVisible,
    getCompanies: (state) => state.companies,
  },

  actions: {
    async get(isMethod) {
      this.isLoading = true;
      api.all("/organization/company", this.companies, isMethod).then(({ data }) => {
        this.companies = data;
        this.isLoading = false;
        this.isDialogVisible = false;
      });
    },

    store() {
      this.form
        .post("/organization/company", {
          clean: true,
          showMessage: true,
          data: this.companies,
        })
        .then(({ data }) => {
          this.get("store");
          this.closeDialog();
        });
    },

    edit(id) {
      this.form.edit(`/organization/company/${id}`).then(({ data }) => {
        this.form.logo = null;
        this.form.logo_url = data.data.logo;
        this.isDialogVisible = true;
      });
    },

    update() {
      this.form
        .put(`/organization/company/${this.form.id}`, {
          clean: true,
          showMessage: true,
          data: this.companies,
        })
        .then(({ data }) => {
          this.get("update");
          this.closeDialog();
        });
    },

    destroy(id) {
      api
        .delete(`/organization/company/${id}`, {
          showMessage: true,
          data: this.companies,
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

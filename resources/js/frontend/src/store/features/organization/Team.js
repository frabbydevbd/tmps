import ApiCrud from "@/@core/utils/api/ApiCrud";
import { defineStore } from "pinia";

const api = new ApiCrud({
  page: 1,
  paginate: 10,
  search_data: "",
  company_id: null,
  branch_id: null,
  department_id: null,
  is_active: null,
});

export const useTeamStore = defineStore("TeamStore", {
  state: () => ({
    teams: {},
    isDialogVisible: false,
    isLoading: false,
    search: api.search,
    form: api.form({
      id: null,
      company_id: null,
      branch_id: null,
      department_id: null,
      name: null,
      code: null,
      is_active: true,
    }),
  }),

  getters: {
    dialog: (state) => state.isDialogVisible,
    getTeams: (state) => state.teams,
  },

  actions: {
    async get(isMethod) {
      this.isLoading = true;
      api
        .all("/organization/team", this.teams, isMethod)
        .then(({ data }) => {
          this.teams = data;
          this.isLoading = false;
          this.isDialogVisible = false;
        });
    },

    store() {
      this.form
        .post("/organization/team", {
          clean: true,
          showMessage: true,
          data: this.teams,
        })
        .then(({ data }) => {
          this.get("store");
          this.closeDialog();
        });
    },

    edit(id) {
      this.form.edit(`/organization/team/${id}`).then(({ data }) => {
        this.isDialogVisible = true;
      });
    },

    update() {
      this.form
        .put(`/organization/team/${this.form.id}`, {
          clean: true,
          showMessage: true,
          data: this.teams,
        })
        .then(({ data }) => {
          this.get("update");
          this.closeDialog();
        });
    },

    destroy(id) {
      api
        .delete(`/organization/team/${id}`, {
          showMessage: true,
          data: this.teams,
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

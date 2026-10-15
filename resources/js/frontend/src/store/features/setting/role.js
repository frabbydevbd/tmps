import ApiCrud from "@/@core/utils/api/ApiCrud";
import { defineStore } from "pinia";

const api = new ApiCrud({
  page: 1,
  paginate: 10,
  search_data: "",
  is_active: null,
});
export const useRoleStore = defineStore("RoleStore", {
  state: () => ({
    roles: {},
    permissionGroups: [],
    isDialogVisible: false,
    search: api.search,
    form: api.form({
      id: null,
      name: null,
      permissions: [],
      is_active: true,
    }),
  }),

  getters: {
    getRoles: (state) => state.roles,
    dialog: (state) => state.isDialogVisible,
    getDataPermissionGroups: (state) => state.permissionGroups,
  },

  actions: {
    async get(isMethod) {
      api.all("/role", this.roles, isMethod).then(({ data }) => {
        this.roles = data;
      });
    },

    store() {
      this.form
        .post("/role", {
          clean: true,
          showMessage: true,
          data: this.roles,
        })
        .then(({ data }) => {
          this.get("store");
          this.closeDialog();
        });
    },

    getPermissions() {
      api.show(`/all-permissions`).then(({ data }) => {
        this.permissionGroups = data;
      });
    },

    edit(id) {
      this.form.edit(`/role/${id}`).then(({ data }) => {
        this.isDialogVisible = true;
      });
    },

    update() {
      this.form
        .put(`/role/${this.form.id}`, {
          clean: true,
          showMessage: true,
          data: this.roles,
        })
        .then(({ data }) => {
          this.get("update");
          this.closeDialog();
        });
    },

    destroy(id) {
      api
        .delete(`/role/${id}`, {
          showMessage: true,
          data: this.roles,
          payload: "none",
        })
        .then(({ data }) => {
          this.get("delete");
        });
    },

    async closeDialog() {
      this.isDialogVisible = false;
      this.form.reset();
      this.form.errors.clear();
    },
  },
});

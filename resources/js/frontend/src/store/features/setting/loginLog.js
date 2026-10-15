import ApiCrud from "@/@core/utils/api/ApiCrud";
import { defineStore } from "pinia";

const api = new ApiCrud();

export const useLoginLogStore = defineStore("LoginLogStore", {
  state: () => ({
    logs: [],
    verified: false,
    form: api.form({
      password: null,
    }),
  }),

  getters: {
    getLogs: (state) => state.logs,
    activeDeviceCount: (state) =>
      state.logs.filter((log) => log.is_active).length,
  },

  actions: {
    verify() {
      return this.form
        .post("/account/login-logs", { clean: true })
        .then(({ data }) => {
          this.logs = data.data;
          this.verified = true;
        });
    },

    logoutDevice(id) {
      const form = api.form({});

      return form
        .post(`/account/login-logs/${id}/logout`, { showMessage: true })
        .then(() => {
          const log = this.logs.find((log) => log.id === id);
          if (log) {
            log.is_active = false;
            log.logged_out_at = new Date().toISOString();
          }
        });
    },

    reset() {
      this.verified = false;
      this.logs = [];
      this.form.reset();
    },
  },
});

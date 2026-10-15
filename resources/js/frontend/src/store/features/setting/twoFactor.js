import ApiCrud from "@/@core/utils/api/ApiCrud";
import { defineStore } from "pinia";

const api = new ApiCrud();

export const useTwoFactorStore = defineStore("TwoFactorStore", {
  state: () => ({
    enabled: false,
    setupData: null,
    recoveryCodes: [],
    passwordForm: api.form({
      password: null,
    }),
    enableForm: api.form({
      code: null,
    }),
    disableForm: api.form({
      password: null,
      code: null,
    }),
  }),

  actions: {
    async fetchStatus() {
      return api.show("/account/two-factor").then(({ data }) => {
        this.enabled = data.data.enabled;
      });
    },

    generateSecret() {
      return this.passwordForm
        .post("/account/two-factor/generate-secret", { clean: true })
        .then(({ data }) => {
          this.setupData = data.data;
        });
    },

    enable() {
      return this.enableForm
        .post("/account/two-factor/enable", { clean: true })
        .then(({ data }) => {
          this.recoveryCodes = data.data.recovery_codes;
          this.setupData = null;
          this.enabled = true;
        });
    },

    disable() {
      return this.disableForm
        .post("/account/two-factor/disable", {
          clean: true,
          showMessage: true,
        })
        .then(() => {
          this.enabled = false;
          this.recoveryCodes = [];
        });
    },

    regenerateRecoveryCodes() {
      return this.passwordForm
        .post("/account/two-factor/recovery-codes", { clean: true })
        .then(({ data }) => {
          this.recoveryCodes = data.data.recovery_codes;
        });
    },

    cancelSetup() {
      this.setupData = null;
      this.passwordForm.reset();
      this.enableForm.reset();
    },

    acknowledgeRecoveryCodes() {
      this.recoveryCodes = [];
    },
  },
});

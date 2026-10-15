import ApiCrud from "@/@core/utils/api/ApiCrud";
import { defineStore } from "pinia";

const api = new ApiCrud();

export const useChangePasswordStore = defineStore("ChangePasswordStore", {
  state: () => ({
    form: api.form({
      current_password: null,
      password: null,
      password_confirmation: null,
    }),
  }),

  actions: {
    change() {
      return this.form.post("/account/change-password", {
        clean: true,
        showMessage: true,
      });
    },
  },
});

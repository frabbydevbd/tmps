import ApiCrud from "@/@core/utils/api/ApiCrud";
import { useAuthStore } from "@/store/Auth";
import { defineStore } from "pinia";

const authStore = useAuthStore();

const api = new ApiCrud();

export const useProfileStore = defineStore("ProfileStore", {
  state: () => ({
    profile: {},
    isDialogVisible: false,
    form: api.form({
      image: null,
    }),
    changesPasswordForm: api.form({
      old_password: null,
      password: null,
      password_confirmation: null,
    }),
  }),

  getters: {
    dialog: (state) => state.isDialogVisible,
  },

  actions: {
    async show(id = null) {
      return api
        .show(`settings/profile${id ? "/" + id : ""}`)
        .then(({ data }) => {
          this.profile = data.data;
          return data;
        });
    },

    update() {
      this.form
        .put(`settings/profile`, {
          clean: true,
          showMessage: true,
        })
        .then(({ data }) => {
          this.profile.image = data.data;
          let user = useCookie("userData").value;
          useCookie("userData").value = {
            ...user,
            image: data.data,
          };
          authStore.user.image = data.data;
        });
    },

    clear() {
      this.profile = {};
    },

    changePassword() {
      this.changesPasswordForm
        .post(`settings/password-change`, {
          clean: true,
          showMessage: true,
        })
        .then(({ data }) => {
          this.closeDialog();
        })
        .catch((error) => {
          if (error.status != 422) this.closeDialog();
        });
    },

    closeDialog() {
      this.isDialogVisible = false;
      this.changesPasswordForm.reset();
      this.changesPasswordForm.errors.clear();
    },
  },
});

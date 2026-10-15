import ApiCrud from "@/@core/utils/api/ApiCrud";
import { defineStore } from "pinia";

const api = new ApiCrud({
  page: 1,
  paginate: 100,
  search_data: "",
  is_active: null,
});

export const useGenderStore = defineStore("GenderStore", {
  state: () => ({
    genders: {},
    isDialogVisible: false,
    isLoading: false,
    search: api.search,
    form: api.form({
      id: null,
      name: null,
      description: null,
      is_active: true,
    }),
  }),

  getters: {
    dialog: (state) => state.isDialogVisible,
    getAllGender: (state) => state.genders,
  },

  actions: {
    async get(isMethod) {
      this.isLoading = true;
      api
        .all("/configuration/gender", this.genders, isMethod)
        .then(({ data }) => {
          this.genders = data;
          this.isLoading = false;
        });
    },

    store() {
      this.form
        .post("/configuration/gender", {
          clean: true,
          showMessage: true,
          data: this.genders,
        })
        .then(() => {
          this.get("store");
          this.closeDialog();
        });
    },

    edit(id) {
      this.form.edit(`/configuration/gender/${id}`).then(() => {
        this.isDialogVisible = true;
      });
    },

    update() {
      this.form
        .put(`/configuration/gender/${this.form.id}`, {
          clean: true,
          showMessage: true,
          data: this.genders,
        })
        .then(() => {
          this.get("update");
          this.closeDialog();
        });
    },

    destroy(id) {
      api
        .delete(`/configuration/gender/${id}`, {
          showMessage: true,
          data: this.genders,
          payload: "none",
        })
        .then(() => {
          this.get("delete");
        });
    },

    rearrange() {
      const ids = (this.genders.data ?? []).map((gender) => gender.id);

      $api("/configuration/gender/rearrange", {
        method: "POST",
        body: { gender_ids: ids },
      }).then(() => {
        succesAlert("Order updated successfully.");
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

import ApiCrud from "@/@core/utils/api/ApiCrud";
import { defineStore } from "pinia";

const api = new ApiCrud({
  page: 1,
  paginate: 10,
  search_data: "",
  is_active: null,
});

export const useEmployeeStore = defineStore("EmployeeStore", {
  state: () => ({
    employees: {},
    employee: {},
    isDialogVisible: false,
    isViewDialogVisible: false,
    isLoading: false,
    search: api.search,
    form: api.form({
      code: null,
      first_name: null,
      last_name: null,
      email: null,
      country_code: "BD",
      number: null,
      image: null,
      joining_at: null,
      is_active: true,
      is_auth: false,
      role_id: null,
      company_id: [],
      branch_id: [],
    }),

    basicForm: api.form({
      id: null,
      code: null,
      first_name: null,
      last_name: null,
      gender_id: null,
      date_of_birth: null,
      status: null,
      token: null,
    }),
  }),

  getters: {
    dialog: (state) => state.isDialogVisible,
    getEmployees: (state) => state.employees,
    getSelectedEmployee: (state) => state.employee,
  },

  actions: {
    async get(isMethod) {
      this.isLoading = true;
      api
        .all("/employee/employee", this.employees, isMethod)
        .then(({ data }) => {
          this.employees = data;
          this.isLoading = false;
        });
    },

    store() {
      this.form
        .post("/employee/employee", {
          clean: true,
          showMessage: true,
          data: this.employees,
        })
        .then(() => {
          this.get("store");
          this.closeDialog();
        });
    },

    update() {
      this.basicForm
        .put(`/employee/employee/${this.basicForm.id}`, {
          clean: false,
          showMessage: true,
        })
        .then(({ data }) => {
          this.show(data.data.id);
        });
    },

    async show(id) {
      return api.show(`/employee/employee/${id}`).then(({ data }) => {
        this.employee = data.data;
        this.basicForm.id = data.data.id;
        this.basicForm.code = data.data.code;
        this.basicForm.first_name = data.data.first_name;
        this.basicForm.last_name = data.data.last_name;
        this.basicForm.gender_id = data.data.gender_id;
        this.basicForm.date_of_birth = data.data.date_of_birth;
        this.basicForm.status = data.data.is_active == true ? 1 : 2;
        this.basicForm.token = data.data.token;
        return data.data;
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

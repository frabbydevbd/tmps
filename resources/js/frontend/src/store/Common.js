import ApiCrud from "@/@core/utils/api/ApiCrud";
import { defineStore } from "pinia";

const api = new ApiCrud();

export const useCommonStore = defineStore("CommonStore", {
  state: () => ({
    activeCompanies: [],
    activeBranches: [],
    activeDepartments: [],
    activeTeams: [],
    activeDesignations: [],
    activeGenders: [],
    activeRoles: [],
  }),

  getters: {
    getActiveCompanies: (state) => state.activeCompanies,
    getActiveBranches: (state) => state.activeBranches,
    getActiveDepartments: (state) => state.activeDepartments,
    getActiveTeams: (state) => state.activeTeams,
    getActiveDesignations: (state) => state.activeDesignations,
    getActiveGenders: (state) => state.activeGenders,
    getActiveRoles: (state) => state.activeRoles,
  },

  actions: {
    async fetchActiveCompanies() {
      const { data } = await api.show("/organization/active/companies");
      this.activeCompanies = data.data;
    },

    async fetchActiveBranches() {
      const { data } = await api.show("/organization/active/branches");
      this.activeBranches = data.data;
    },

    async fetchActiveDepartments() {
      const { data } = await api.show("/organization/active/departments");
      this.activeDepartments = data.data;
    },

    async fetchActiveTeams() {
      const { data } = await api.show("/organization/active/teams");
      this.activeTeams = data.data;
    },

    async fetchActiveDesignations() {
      const { data } = await api.show("/organization/active/designations");
      this.activeDesignations = data.data;
    },

    async fetchActiveGenders() {
      const { data } = await api.show("/configuration/active/genders");
      this.activeGenders = data.data;
    },

    async fetchActiveRoles() {
      const { data } = await api.show("/roles/active");
      this.activeRoles = data.data;
    },
  },
});

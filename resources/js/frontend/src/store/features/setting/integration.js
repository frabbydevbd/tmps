import { defineStore } from "pinia";

const BASE_URL = "/setting/integrations";

/**
 * The editable copy of one integration's fields: plain fields start from their
 * current value, secrets start empty (empty means "keep the saved secret").
 */
const draftFor = (integration) =>
  Object.fromEntries(
    integration.fields.map((field) => [
      field.key,
      field.secret ? "" : field.type === "boolean" ? Boolean(field.value) : field.value ?? "",
    ]),
  );

export const useIntegrationStore = defineStore("IntegrationStore", {
  state: () => ({
    integrations: [],
    selectedKey: null,
    draft: {},
    original: {},
    clear: [],
    errors: {},
    isLoading: false,
    isSaving: false,
    isTesting: false,
    testResult: null,
  }),

  getters: {
    selected: (state) =>
      state.integrations.find((integration) => integration.key === state.selectedKey) ?? null,

    changedValues: (state) =>
      Object.fromEntries(
        Object.entries(state.draft).filter(([key, value]) => value !== state.original[key]),
      ),

    isDirty() {
      return Object.keys(this.changedValues).length > 0 || this.clear.length > 0;
    },
  },

  actions: {
    async fetch() {
      this.isLoading = true;
      try {
        const { data } = await $api(BASE_URL);
        this.integrations = data;
        this.select(this.selectedKey ?? data[0]?.key);
      } finally {
        this.isLoading = false;
      }
    },

    select(key) {
      this.selectedKey = key;
      this.testResult = null;
      this.resetDraft();
    },

    resetDraft() {
      const integration = this.selected;
      this.draft = integration ? draftFor(integration) : {};
      this.original = { ...this.draft };
      this.clear = [];
      this.errors = {};
    },

    /** Send a field back to its .env value on the next save. */
    useEnvValue(fieldKey) {
      if (!this.clear.includes(fieldKey)) this.clear.push(fieldKey);
      this.draft[fieldKey] = this.original[fieldKey];
    },

    keepSavedValue(fieldKey) {
      this.clear = this.clear.filter((key) => key !== fieldKey);
    },

    replaceIntegration(integration) {
      const index = this.integrations.findIndex((item) => item.key === integration.key);
      if (index !== -1) this.integrations.splice(index, 1, integration);
    },

    async save() {
      this.isSaving = true;
      this.errors = {};
      try {
        const response = await $api(`${BASE_URL}/${this.selectedKey}`, {
          method: "PUT",
          body: { values: this.changedValues, clear: this.clear },
        });
        this.replaceIntegration(response.data);
        this.resetDraft();
        this.testResult = null;
        succesAlert(response.message);
      } catch (error) {
        if (error.status === 422) {
          this.errors = Object.fromEntries(
            Object.entries(error.data?.errors ?? {}).map(([key, messages]) => [
              key.replace(/^values\./, ""),
              messages,
            ]),
          );
        } else {
          errorAlert(error.data?.message || "The settings could not be saved.");
        }
      } finally {
        this.isSaving = false;
      }
    },

    async test(email = null) {
      this.isTesting = true;
      this.testResult = null;
      try {
        const response = await $api(`${BASE_URL}/${this.selectedKey}/test`, {
          method: "POST",
          body: email ? { email } : {},
        });
        this.testResult = { ok: true, message: response.message, at: new Date() };
      } catch (error) {
        this.testResult = {
          ok: false,
          message:
            error.status === 429
              ? "Too many tests in a short time. Wait a minute and try again."
              : error.data?.message || "The connection test failed.",
          at: new Date(),
        };
      } finally {
        this.isTesting = false;
      }
    },
  },
});

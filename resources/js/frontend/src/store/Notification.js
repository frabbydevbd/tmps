import { defineStore } from "pinia";

const POLL_MS = 60000;

// The signed-in user's in-app notifications for the top bar.
export const useNotificationStore = defineStore("NotificationStore", {
  state: () => ({
    items: [],
    meta: null,
    unreadCount: 0,
    filter: "all",
    isLoading: false,
    preferences: [],
    timer: null,
  }),

  getters: {
    hasMore: (state) => !!state.meta && state.meta.current_page < state.meta.last_page,
  },

  actions: {
    async fetch() {
      this.isLoading = true;
      try {
        const response = await $api("/notifications", { query: { filter: this.filter, paginate: 15 } });
        this.items = response.data;
        this.meta = response.meta;
        this.unreadCount = response.unread_count;
      } finally {
        this.isLoading = false;
      }
    },

    async loadMore() {
      if (!this.hasMore) return;
      const response = await $api("/notifications", {
        query: { filter: this.filter, paginate: 15, page: this.meta.current_page + 1 },
      });
      const known = new Set(this.items.map((item) => item.id));
      this.items = [...this.items, ...response.data.filter((item) => !known.has(item.id))];
      this.meta = response.meta;
    },

    async refreshCount() {
      try {
        const response = await $api("/notifications/unread-count");
        this.unreadCount = response.data.unread_count;
      } catch {
        // Offline or logged out: try again on the next tick.
      }
    },

    startPolling() {
      this.stopPolling();
      this.refreshCount();
      this.timer = setInterval(() => {
        if (document.visibilityState === "visible") this.refreshCount();
      }, POLL_MS);
    },

    stopPolling() {
      if (this.timer) clearInterval(this.timer);
      this.timer = null;
    },

    async markRead(notification) {
      if (notification.read_at) return;
      const response = await $api(`/notifications/${notification.id}/read`, { method: "POST" });
      notification.read_at = new Date().toISOString();
      this.unreadCount = response.data.unread_count;
      if (this.filter === "unread") this.items = this.items.filter((item) => item.id !== notification.id);
    },

    async markAllRead() {
      await $api("/notifications/read-all", { method: "POST" });
      this.unreadCount = 0;
      this.items = this.filter === "unread" ? [] : this.items.map((item) => ({ ...item, read_at: item.read_at ?? new Date().toISOString() }));
    },

    async fetchPreferences() {
      const response = await $api("/notifications/preferences");
      this.preferences = response.data;
    },

    async savePreference(kind, enabled) {
      try {
        const response = await $api("/notifications/preferences", { method: "PUT", body: { settings: { [kind]: enabled } } });
        this.preferences = response.data;
      } catch (error) {
        errorAlert(error.data?.message ?? "Could not save the setting.");
        await this.fetchPreferences();
      }
    },
  },
});

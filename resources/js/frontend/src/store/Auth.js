import { router } from "@/plugins/1.router";
import { defineStore } from "pinia";
import * as Sentry from "@sentry/vue";

export const useAuthStore = defineStore("AuthStore", {
  state: () => ({
    authStatus: null,
    user: useCookie("userData").value || null,
    accessToken: useCookie("accessToken").value || null,
    message: null,
    loading: false,
    errors: [],
    resetLinkSent: false,
    challengeToken: null,
  }),

  getters: {
    getUser: (state) => state.user,
    getLoading: (state) => state.loading,
    getAccessToken: (state) => state.accessToken,
  },

  actions: {
    setSession(data) {
      useCookie("userData").value = {
        name: data.name,
        email: data.email,
        role: data.role,
        designation: data.designation,
        image: data.image,
      };
      this.user = data;
      this.accessToken = data.token;
      useCookie("accessToken").value = data.token;

      Sentry.setUser({ id: data.id, email: data.email, username: data.name });
    },

    redirectAfterLogin(router, route) {
      return nextTick(() => {
        router.replace(route.query.to ? String(route.query.to) : "/");
      });
    },

    async authCheck() {
      try {
        const response = await $api("/check");

        this.authStatus = response.status;
        if (!response.status) {
          this.infoClean();
        }
      } catch (error) {
        this.infoClean();
      }
    },

    async infoClean() {
      useCookie("userData").value = null;
      useCookie("accessToken").value = null;
      this.user = null;
      this.accessToken = null;
      router.replace("/login");
      window.location.reload();
    },

    async loginWithSso(code, router, route) {
      try {
        this.loading = true;
        if (code) {
          const res = await $api("/login-sso", {
            method: "POST",
            body: { code: code },
          });

          this.setSession(res.data);

          await this.redirectAfterLogin(router, route);
          route.query.code = "";

          this.loading = false;
        }
      } catch (err) {
        console.error(err);
        this.loading = false;
        await nextTick(() => {
          route.query.code = "";
        });
      }
    },

    async loginWithEmail(form, router, route) {
      this.loading = true;
      try {
        const res = await $api("/login", {
          method: "POST",
          body: form,
        });

        this.errors = [];

        if (res.data.two_factor_required) {
          this.message = null;
          this.challengeToken = res.data.challenge_token;
          this.loading = false;
          await router.push({
            path: "/two-factor-challenge",
            query: route.query.to ? { to: route.query.to } : {},
          });
          return;
        }

        this.setSession(res.data);

        await this.redirectAfterLogin(router, route);
        this.loading = false;
      } catch (err) {
        if (err.response?._data.errors) {
          this.errors = err.response?._data.errors;
          this.message = null;
        }
        if (err.response?._data.message) {
          this.errors = [];
          this.message = err.response?._data.message;
        }
        this.loading = false;
      }
    },

    async twoFactorChallenge(code, router, route) {
      this.loading = true;
      try {
        const res = await $api("/login/two-factor-challenge", {
          method: "POST",
          body: { challenge_token: this.challengeToken, code },
        });

        this.errors = [];
        this.challengeToken = null;
        this.setSession(res.data);

        await this.redirectAfterLogin(router, route);
        this.loading = false;
      } catch (err) {
        if (err.response?._data.errors) {
          this.errors = err.response?._data.errors;
          this.message = null;
        }
        if (err.response?._data.message) {
          this.errors = [];
          this.message = err.response?._data.message;
        }
        this.loading = false;
      }
    },

    async forgotPassword(email) {
      this.loading = true;
      this.resetLinkSent = false;
      try {
        const res = await $api("/forgot-password", {
          method: "POST",
          body: { email },
        });

        this.message = res.message;
        this.errors = [];
        this.resetLinkSent = true;
        this.loading = false;
      } catch (err) {
        if (err.response?._data.errors) {
          this.errors = err.response?._data.errors;
          this.message = null;
        }
        if (err.response?._data.message) {
          this.errors = [];
          this.message = err.response?._data.message;
        }
        this.loading = false;
      }
    },

    async resetPassword(form, router) {
      this.loading = true;
      try {
        const res = await $api("/reset-password", {
          method: "POST",
          body: form,
        });

        this.message = res.message;
        this.errors = [];
        this.loading = false;

        await nextTick(() => {
          router.replace("/login");
        });
      } catch (err) {
        if (err.response?._data.errors) {
          this.errors = err.response?._data.errors;
          this.message = null;
        }
        if (err.response?._data.message) {
          this.errors = [];
          this.message = err.response?._data.message;
        }
        this.loading = false;
      }
    },

    async logout(router, route) {
      try {
        await $api("/logout", { method: "POST" });

        useCookie("userData").value = "";
        useCookie("accessToken").value = "";
        this.user = null;
        Sentry.setUser(null);
        await nextTick(() => {
          router.replace(route.query.to ? String(route.query.to) : "/login");
        });
        window.location.reload();
      } catch (err) {
        console.error(err);
      }
    },
  },
});

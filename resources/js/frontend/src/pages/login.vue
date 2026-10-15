<script setup>
import { useAuthStore } from "@/store/Auth";
import { useGenerateImageVariant } from "@core/composable/useGenerateImageVariant";
import authV2LoginIllustrationBorderedDark from "@images/pages/auth-v2-login-illustration-bordered-dark.png";
import authV2LoginIllustrationBorderedLight from "@images/pages/auth-v2-login-illustration-bordered-light.png";
import authV2LoginIllustrationDark from "@images/pages/auth-v2-login-illustration-dark.png";
import authV2LoginIllustrationLight from "@images/pages/auth-v2-login-illustration-light.png";
import authV2MaskDark from "@images/pages/misc-mask-dark.png";
import authV2MaskLight from "@images/pages/misc-mask-light.png";
import { VNodeRenderer } from "@layouts/components/VNodeRenderer";
import { themeConfig } from "@themeConfig";
import { useRoute, useRouter } from "vue-router";

definePage({
  meta: {
    layout: "blank",
    public: true,
  },
});

const form = ref({
  email: null,
  password: null,
  remember: false,
});

const baseUrl = import.meta.env.VITE_APP_URL + "/";

const isPasswordVisible = ref(false);
const authThemeImg = useGenerateImageVariant(
  authV2LoginIllustrationLight,
  authV2LoginIllustrationDark,
  authV2LoginIllustrationBorderedLight,
  authV2LoginIllustrationBorderedDark,
  true
);
const authThemeMask = useGenerateImageVariant(authV2MaskLight, authV2MaskDark);

const route = useRoute();
const router = useRouter();

const authStore = useAuthStore();

const loginWithSso = async () => {
  if (route.query.code) {
    authStore.loginWithSso(route.query.code, router, route);
  }
};

loginWithSso();

const loginWithEmail = async () => {
  authStore.loginWithEmail(form.value, router, route);
};

const isLoading = computed(() => authStore.getLoading);
</script>

<template>
  <a href="javascript:void(0)" v-if="!isLoading">
    <div class="auth-logo d-flex align-center gap-x-3">
      <VNodeRenderer :nodes="themeConfig.app.logo" />
      <h1 class="auth-title">
        {{ themeConfig.app.title }}
      </h1>
    </div>
  </a>

  <VRow no-gutters class="auth-wrapper bg-surface">
    <VCol v-if="!isLoading" md="8" class="d-none d-md-flex">
      <div class="position-relative bg-background w-100 me-0">
        <div
          class="d-flex align-center justify-center w-100 h-100"
          style="padding-inline: 6.25rem"
        >
          <VImg
            max-width="613"
            :src="authThemeImg"
            class="auth-illustration mt-16 mb-2"
          />
        </div>

        <img
          class="auth-footer-mask flip-in-rtl"
          :src="authThemeMask"
          alt="auth-footer-mask"
          height="280"
          width="100"
        />
      </div>
    </VCol>

    <VCol
      v-if="!isLoading"
      cols="12"
      md="4"
      class="auth-card-v2 d-flex align-center justify-center"
    >
      <VCard flat :max-width="500" class="mt-12 mt-sm-0 pa-6">
        <VCardText>
          <h4 class="text-h4 mb-1">
            Welcome to<span class="text-capitalize">{{
              themeConfig.app.title
            }}</span
            >! 👋🏻
          </h4>
          <p class="mb-0">
            Please sign-in to your account and start the adventure
          </p>
        </VCardText>
        <VCardText>
          <VForm @submit.prevent="loginWithEmail">
            <VRow>
              <VCol cols="12">
                <AppTextField
                  v-model="form.email"
                  autofocus
                  label="Email or Username"
                  type="email"
                  placeholder="example@email.com"
                  :error-messages="
                    authStore.$state?.errors
                      ? authStore.$state?.errors['email']
                      : ''
                  "
                />
              </VCol>

              <VCol cols="12">
                <AppTextField
                  v-model="form.password"
                  label="Password"
                  placeholder="············"
                  :type="isPasswordVisible ? 'text' : 'password'"
                  :append-inner-icon="
                    isPasswordVisible ? 'tabler-eye-off' : 'tabler-eye'
                  "
                  @click:append-inner="isPasswordVisible = !isPasswordVisible"
                  :error-messages="
                    authStore.$state.errors
                      ? authStore.$state?.errors['password']
                      : ''
                  "
                />
                <div class="mt-2" v-if="authStore.$state.message">
                  <span style="color: #f44336">{{
                    authStore.$state.message
                  }}</span>
                </div>
                <div
                  class="d-flex align-center flex-wrap justify-space-between my-6"
                >
                  <VCheckbox v-model="form.remember" label="Remember me" />
                  <RouterLink to="/forgot-password">
                    Forgot Password?
                  </RouterLink>
                </div>

                <VBtn
                  type="submit"
                  block
                  :disabled="!form.email || !form.password || isLoading"
                >
                  Login
                </VBtn>
              </VCol>
              <VCol cols="12" class="d-flex align-center">
                <VDivider />
                <span class="mx-4">or</span>
                <VDivider />
              </VCol>
              <VCol>
                <VBtn
                  block
                  variant="outlined"
                  :href="baseUrl + 'login-process'"
                  :disabled="isLoading"
                >
                  SSO
                </VBtn>
              </VCol>
            </VRow>
          </VForm>
        </VCardText>
      </VCard>
    </VCol>
    <VCol
      cols="12"
      class="auth-card-v2 d-flex align-center justify-center flex-column"
      v-if="isLoading"
    >
      <div>
        <VProgressCircular indeterminate :size="50" color="primary" />
      </div>
    </VCol>
  </VRow>
</template>

<style lang="scss">
@use "@core/scss/template/pages/page-auth.scss";
</style>

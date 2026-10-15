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

const route = useRoute();
const router = useRouter();
const authStore = useAuthStore();

if (!authStore.challengeToken) {
  router.replace("/login");
}

const code = ref(null);
const useRecoveryCode = ref(false);

const authThemeImg = useGenerateImageVariant(
  authV2LoginIllustrationLight,
  authV2LoginIllustrationDark,
  authV2LoginIllustrationBorderedLight,
  authV2LoginIllustrationBorderedDark,
  true
);
const authThemeMask = useGenerateImageVariant(authV2MaskLight, authV2MaskDark);

const isLoading = computed(() => authStore.getLoading);

const submit = () => {
  authStore.twoFactorChallenge(code.value, router, route);
};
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
          <h4 class="text-h4 mb-1">Two-Factor Authentication 🔐</h4>
          <p class="mb-0">
            <template v-if="!useRecoveryCode">
              Enter the 6-digit code from your authenticator app.
            </template>
            <template v-else>
              Enter one of your unused recovery codes.
            </template>
          </p>
        </VCardText>
        <VCardText>
          <VForm @submit.prevent="submit">
            <VRow>
              <VCol cols="12">
                <AppTextField
                  v-model="code"
                  autofocus
                  :label="useRecoveryCode ? 'Recovery Code' : 'Authentication Code'"
                  :placeholder="useRecoveryCode ? 'XXXXXXXXXX-XXXXXXXXXX' : '123456'"
                  :error-messages="
                    authStore.$state?.errors
                      ? authStore.$state?.errors['code']
                      : ''
                  "
                />
                <div class="mt-2" v-if="authStore.$state.message">
                  <span style="color: #f44336">{{
                    authStore.$state.message
                  }}</span>
                </div>

                <VBtn
                  type="submit"
                  block
                  class="mt-6"
                  :disabled="!code || isLoading"
                >
                  Verify
                </VBtn>
              </VCol>

              <VCol cols="12" class="text-center">
                <a
                  href="javascript:void(0)"
                  @click="useRecoveryCode = !useRecoveryCode"
                >
                  {{
                    useRecoveryCode
                      ? "Use an authentication code instead"
                      : "Use a recovery code instead"
                  }}
                </a>
              </VCol>

              <VCol cols="12" class="text-center">
                <RouterLink
                  class="d-flex align-center justify-center"
                  to="/login"
                >
                  <VIcon icon="tabler-chevron-left" size="20" class="me-1" />
                  <span>Back to login</span>
                </RouterLink>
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

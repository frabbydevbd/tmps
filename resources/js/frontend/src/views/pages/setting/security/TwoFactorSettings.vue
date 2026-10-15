<script setup>
import { useTwoFactorStore } from "@/store/features/setting/twoFactor";
import QRCode from "qrcode";
import { computed, onMounted, ref, watch } from "vue";

const store = useTwoFactorStore();

const passwordForm = computed(() => store.passwordForm);
const enableForm = computed(() => store.enableForm);
const disableForm = computed(() => store.disableForm);
const setupData = computed(() => store.setupData);

const qrDataUrl = ref(null);
const isPasswordVisible = ref(false);
const showDisableForm = ref(false);
const showRegenerateForm = ref(false);

watch(
  () => store.setupData,
  async (data) => {
    qrDataUrl.value = data?.qr_code_url
      ? await QRCode.toDataURL(data.qr_code_url)
      : null;
  }
);

onMounted(() => {
  store.fetchStatus();
});

const startSetup = () => {
  store.generateSecret();
};

const confirmEnable = () => {
  store.enable();
};

const cancelSetup = () => {
  store.cancelSetup();
};

const confirmDisable = () => {
  store.disable().then(() => {
    showDisableForm.value = false;
  });
};

const confirmRegenerate = () => {
  store.regenerateRecoveryCodes().then(() => {
    showRegenerateForm.value = false;
  });
};
</script>

<template>
  <v-card class="mt-4">
    <VCardText class="d-flex flex-wrap align-center py-4 gap-4">
      <v-card-title class="pl-0">Two-Factor Authentication</v-card-title>
      <VSpacer />
      <VChip :color="store.enabled ? 'success' : 'secondary'">
        {{ store.enabled ? "Enabled" : "Disabled" }}
      </VChip>
    </VCardText>

    <VCardText v-if="store.recoveryCodes.length">
      <VAlert type="warning" variant="tonal" class="mb-4">
        Save these recovery codes somewhere safe. Each one can be used once
        to sign in if you lose access to your authenticator app. They won't
        be shown again.
      </VAlert>
      <v-row>
        <v-col
          cols="6"
          md="3"
          v-for="recoveryCode in store.recoveryCodes"
          :key="recoveryCode"
        >
          <code>{{ recoveryCode }}</code>
        </v-col>
      </v-row>
      <VBtn class="mt-4" @click="store.acknowledgeRecoveryCodes()">
        I've saved these codes
      </VBtn>
    </VCardText>

    <template v-else-if="!store.enabled">
      <VCardText v-if="!setupData" style="max-inline-size: 25rem">
        <p class="mb-4">
          Add an extra layer of security to your account by requiring an
          authentication code from an app like Google Authenticator or
          Microsoft Authenticator, in addition to your password.
        </p>
        <v-form @submit.prevent="startSetup">
          <AppTextField
            v-model="passwordForm.password"
            label="Confirm Password"
            placeholder="············"
            :type="isPasswordVisible ? 'text' : 'password'"
            :append-inner-icon="
              isPasswordVisible ? 'tabler-eye-off' : 'tabler-eye'
            "
            @click:append-inner="isPasswordVisible = !isPasswordVisible"
            :error-messages="
              passwordForm.errors.get('password') ||
              passwordForm.errors.get('error')
            "
          />
          <VBtn
            type="submit"
            class="mt-4"
            :disabled="!passwordForm.password || passwordForm.busy"
          >
            Enable Two-Factor Authentication
          </VBtn>
        </v-form>
      </VCardText>

      <VCardText v-else style="max-inline-size: 25rem">
        <p class="mb-4">
          Scan this QR code with your authenticator app, then enter the
          6-digit code it generates below.
        </p>
        <VImg v-if="qrDataUrl" :src="qrDataUrl" width="200" class="mb-4" />
        <VAlert
          :text="setupData.secret"
          variant="tonal"
          color="warning"
          class="mb-4"
        >
          If you're unable to scan the QR code, you can manually enter this
          secret key in your app instead.
        </VAlert>
        <v-form @submit.prevent="confirmEnable">
          <AppTextField
            v-model="enableForm.code"
            label="Authentication Code"
            placeholder="123456"
            :error-messages="
              enableForm.errors.get('code') || enableForm.errors.get('error')
            "
          />
          <div class="d-flex gap-4 mt-4">
            <VBtn
              type="submit"
              :disabled="!enableForm.code || enableForm.busy"
            >
              Confirm and Enable
            </VBtn>
            <VBtn variant="tonal" color="secondary" @click="cancelSetup">
              Cancel
            </VBtn>
          </div>
        </v-form>
      </VCardText>
    </template>

    <VCardText v-else class="d-flex flex-wrap gap-4">
      <VBtn variant="outlined" @click="showRegenerateForm = true">
        Regenerate Recovery Codes
      </VBtn>
      <VBtn variant="outlined" color="error" @click="showDisableForm = true">
        Disable Two-Factor Authentication
      </VBtn>
    </VCardText>

    <VDialog v-model="showRegenerateForm" max-width="450">
      <VCard>
        <VCardText>
          <h5 class="text-h5 mb-4">Regenerate Recovery Codes</h5>
          <v-form @submit.prevent="confirmRegenerate">
            <AppTextField
              v-model="passwordForm.password"
              label="Confirm Password"
              type="password"
              :error-messages="
                passwordForm.errors.get('password') ||
                passwordForm.errors.get('error')
              "
            />
            <div class="d-flex gap-4 mt-4 justify-end">
              <VBtn
                variant="tonal"
                color="secondary"
                @click="showRegenerateForm = false"
              >
                Cancel
              </VBtn>
              <VBtn
                type="submit"
                :disabled="!passwordForm.password || passwordForm.busy"
              >
                Regenerate
              </VBtn>
            </div>
          </v-form>
        </VCardText>
      </VCard>
    </VDialog>

    <VDialog v-model="showDisableForm" max-width="450">
      <VCard>
        <VCardText>
          <h5 class="text-h5 mb-4">Disable Two-Factor Authentication</h5>
          <v-form @submit.prevent="confirmDisable">
            <AppTextField
              v-model="disableForm.password"
              label="Confirm Password"
              type="password"
              class="mb-4"
              :error-messages="disableForm.errors.get('password')"
            />
            <AppTextField
              v-model="disableForm.code"
              label="Authentication Code"
              placeholder="123456"
              :error-messages="
                disableForm.errors.get('code') ||
                disableForm.errors.get('error')
              "
            />
            <div class="d-flex gap-4 mt-4 justify-end">
              <VBtn
                variant="tonal"
                color="secondary"
                @click="showDisableForm = false"
              >
                Cancel
              </VBtn>
              <VBtn
                type="submit"
                color="error"
                :disabled="
                  !disableForm.password ||
                  !disableForm.code ||
                  disableForm.busy
                "
              >
                Disable
              </VBtn>
            </div>
          </v-form>
        </VCardText>
      </VCard>
    </VDialog>
  </v-card>
</template>

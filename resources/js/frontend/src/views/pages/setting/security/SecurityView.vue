<script setup>
import { useAuthStore } from "@/store/Auth";
import { useLoginLogStore } from "@/store/features/setting/loginLog";
import { onUnmounted } from "vue";
import { useRoute, useRouter } from "vue-router";
import TwoFactorSettings from "@/views/pages/setting/security/TwoFactorSettings.vue";
import ChangePasswordSettings from "@/views/pages/setting/security/ChangePasswordSettings.vue";

const loginLogStore = useLoginLogStore();
const authStore = useAuthStore();
const router = useRouter();
const route = useRoute();

const form = computed(() => loginLogStore.form);
const logs = computed(() => loginLogStore.getLogs);

const isPasswordVisible = ref(false);

const verify = () => {
  loginLogStore.verify();
};

const logoutDevice = (log) => {
  if (log.is_current_device) {
    authStore.logout(router, route);
    return;
  }
  loginLogStore.logoutDevice(log.id);
};

onUnmounted(() => {
  loginLogStore.reset();
});
</script>

<template>
  <v-card class="pb-4">
    <template v-if="!loginLogStore.verified">
      <VCardText>
        <v-card-title class="pl-0">Login Activity</v-card-title>
        <p class="mb-0">
          For your security, please confirm your password to view your login
          activity and manage signed-in devices.
        </p>
      </VCardText>
      <VCardText style="max-inline-size: 25rem">
        <v-form @submit.prevent="verify">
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
              form.errors.get('password') || form.errors.get('error')
            "
          />
          <v-btn
            type="submit"
            class="mt-4"
            block
            :disabled="!form.password || form.busy"
          >
            View Login Activity
          </v-btn>
        </v-form>
      </VCardText>
    </template>

    <template v-else>
      <VCardText class="d-flex flex-wrap align-center py-4 gap-4">
        <v-card-title class="pl-0">Login Activity</v-card-title>
        <VSpacer />
        <VChip color="primary">
          {{ loginLogStore.activeDeviceCount }} device(s) currently logged in
        </VChip>
      </VCardText>

      <VTable class="text-no-wrap">
        <thead>
          <tr>
            <th class="text-uppercase">Device</th>
            <th class="text-uppercase">IP Address</th>
            <th class="text-uppercase">Login At</th>
            <th class="text-uppercase text-center">Status</th>
            <th class="text-uppercase text-center">Action</th>
          </tr>
        </thead>

        <tbody>
          <tr v-if="logs?.length" v-for="log in logs" :key="log.id">
            <td>
              <b>{{ log.device }}</b>
              <VChip v-if="log.is_current_device" size="small" class="ml-2">
                This device
              </VChip>
            </td>
            <td>{{ log.ip_address }}</td>
            <td>{{ getFormatDate(log.login_at) }}</td>
            <td class="text-center">
              <VChip :color="log.is_active ? 'success' : 'secondary'">
                {{ log.is_active ? "Active" : "Logged out" }}
              </VChip>
            </td>
            <td class="text-center">
              <VBtn
                v-if="log.is_active"
                size="small"
                color="error"
                variant="outlined"
                @click="logoutDevice(log)"
              >
                Logout
              </VBtn>
            </td>
          </tr>
          <tr v-else>
            <td colspan="5" class="text-center">
              <h4 style="color: #d9ba81">No data available!</h4>
            </td>
          </tr>
        </tbody>
      </VTable>
    </template>
  </v-card>

  <ChangePasswordSettings />
  <TwoFactorSettings />
</template>

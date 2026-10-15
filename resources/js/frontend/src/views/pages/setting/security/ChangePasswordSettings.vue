<script setup>
import { useChangePasswordStore } from "@/store/features/setting/changePassword";
import { computed, ref } from "vue";

const store = useChangePasswordStore();
const form = computed(() => store.form);

const isCurrentPasswordVisible = ref(false);
const isPasswordVisible = ref(false);
const isConfirmPasswordVisible = ref(false);

const changePassword = () => {
  store.change();
};
</script>

<template>
  <v-card class="mt-4">
    <VCardText>
      <v-card-title class="pl-0">Change Password</v-card-title>
      <p class="mb-0">
        Changing your password will sign you out of all other devices.
      </p>
    </VCardText>
    <VCardText style="max-inline-size: 25rem">
      <v-form @submit.prevent="changePassword">
        <AppTextField
          v-model="form.current_password"
          label="Current Password"
          placeholder="············"
          class="mb-4"
          :type="isCurrentPasswordVisible ? 'text' : 'password'"
          :append-inner-icon="
            isCurrentPasswordVisible ? 'tabler-eye-off' : 'tabler-eye'
          "
          @click:append-inner="
            isCurrentPasswordVisible = !isCurrentPasswordVisible
          "
          :error-messages="
            form.errors.get('current_password') || form.errors.get('error')
          "
        />
        <AppTextField
          v-model="form.password"
          label="New Password"
          placeholder="············"
          class="mb-4"
          :type="isPasswordVisible ? 'text' : 'password'"
          :append-inner-icon="
            isPasswordVisible ? 'tabler-eye-off' : 'tabler-eye'
          "
          @click:append-inner="isPasswordVisible = !isPasswordVisible"
          :error-messages="form.errors.get('password')"
        />
        <AppTextField
          v-model="form.password_confirmation"
          label="Confirm New Password"
          placeholder="············"
          :type="isConfirmPasswordVisible ? 'text' : 'password'"
          :append-inner-icon="
            isConfirmPasswordVisible ? 'tabler-eye-off' : 'tabler-eye'
          "
          @click:append-inner="
            isConfirmPasswordVisible = !isConfirmPasswordVisible
          "
        />
        <VBtn
          type="submit"
          class="mt-4"
          :disabled="
            !form.current_password ||
            !form.password ||
            !form.password_confirmation ||
            form.busy
          "
        >
          Change Password
        </VBtn>
      </v-form>
    </VCardText>
  </v-card>
</template>

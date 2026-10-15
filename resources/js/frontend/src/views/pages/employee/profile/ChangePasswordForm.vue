<script setup>
import { useProfileStore } from "@/store/features/profile/Profile.js";
import { computed } from "vue";

const profileStore = useProfileStore();
const form = computed(() => profileStore.changesPasswordForm);

const changePassword = () => {
  profileStore.changePassword();
};
</script>

<template>
  <div>
    <v-dialog
      v-model="profileStore.dialog"
      persistent
      :width="$vuetify.display.smAndDown ? 'auto' : 600"
    >
      <DialogCloseBtn @click="profileStore.closeDialog()" />
      <v-card title="Change Password">
        <v-form @submit.prevent="changePassword">
          <v-card-text>
            <div class="mb-4">
              <AppTextField
                class="mb-4"
                label="Old Password"
                type="password"
                id="old_password"
                v-model="form.old_password"
                placeholder="Enter old password."
                :error-messages="form.errors.get('old_password')"
              />
              <AppTextField
                class="mb-4"
                label="Password"
                type="password"
                id="password"
                v-model="form.password"
                placeholder="Enter new password."
                :error-messages="form.errors.get('password')"
              />
              <AppTextField
                class="mb-4"
                label="Confirm Password"
                type="password"
                id="password_confirmation"
                v-model="form.password_confirmation"
                placeholder="Confirm password."
                :error-messages="form.errors.get('password')"
              />
            </div>

            <div class="text-right">
              <v-btn class="mr-4" variant="outlined" @click="form.reset()">
                Clear
              </v-btn>
              <v-btn type="submit" :disabled="form.busy"> Submit </v-btn>
            </div>
          </v-card-text>
        </v-form>
      </v-card>
    </v-dialog>
  </div>
</template>

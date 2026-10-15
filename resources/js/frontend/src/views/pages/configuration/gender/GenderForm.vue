<script setup>
import { usePermissionStore } from "@/store/Permission.js";
import { useGenderStore } from "@/store/features/configuration/Gender.js";
import { computed } from "vue";

const permission = usePermissionStore();
const genderPermission = computed(() => permission.getPermission.gender);

const genderStore = useGenderStore();
const form = computed(() => genderStore.form);

const dialog = (status) => {
  genderStore.isDialogVisible = status;
};

const storeGender = () => {
  genderStore.store();
};

const updateGender = () => {
  genderStore.update();
};
</script>

<template>
  <div>
    <VBtn v-if="genderPermission?.create" @click="dialog(true)">
      Create
    </VBtn>

    <v-dialog
      v-model="genderStore.dialog"
      persistent
      :width="$vuetify.display.smAndDown ? 'auto' : 600"
    >
      <DialogCloseBtn @click="genderStore.closeDialog()" />
      <v-card :title="form.id ? 'Update Gender' : 'Create Gender'">
        <v-form @submit.prevent="form.id ? updateGender() : storeGender()">
          <v-card-text>
            <v-row>
              <v-col cols="12">
                <AppTextField
                  label="Name"
                  id="name"
                  v-model="form.name"
                  placeholder="Enter Name"
                  :error-messages="form.errors.get('name')"
                />
              </v-col>
              <v-col cols="12">
                <AppTextarea
                  label="Description"
                  id="description"
                  v-model="form.description"
                  placeholder="Enter Description"
                  :error-messages="form.errors.get('description')"
                />
              </v-col>
            </v-row>

            <v-row align="center" class="mt-2">
              <v-col cols="12" sm="6" class="d-flex align-center gap-4">
                <VSwitch
                  v-model="form.is_active"
                  :label="form.is_active ? 'Active' : 'Inactive'"
                  :error-messages="form.errors.get('is_active')"
                />
              </v-col>
              <v-col cols="12" sm="6" class="text-right">
                <v-btn
                  class="mr-2"
                  variant="outlined"
                  @click="genderStore.close()"
                >
                  Clear
                </v-btn>
                <v-btn type="submit" class="ml-2" :disabled="form.busy">
                  {{ form.id ? "Update" : "Create" }}
                </v-btn>
              </v-col>
            </v-row>
          </v-card-text>
        </v-form>
      </v-card>
    </v-dialog>
  </div>
</template>

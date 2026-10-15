<script setup>
import { useCommonStore } from "@/store/Common.js";
import { computed } from "vue";
import Croppie from "../../Common/Croppie.vue";
import { useCompanyStore } from "@/store/features/organization/Company.js";

const commonStore = useCommonStore();

const companyStore = useCompanyStore();
const form = computed(() => companyStore.form);
const storeCompany = () => {
  companyStore.store(form.value);
};

const updateCompany = () => {
  companyStore.update(form.value);
};
</script>

<template>
  <div>
    <v-row>
      <v-dialog
        v-model="companyStore.dialog"
        persistent
        :width="$vuetify.display.smAndDown ? 'auto' : 600"
      >
        <DialogCloseBtn @click="companyStore.closeDialog()" />
        <v-card :title="form.id ? 'Update Company' : 'Create Company'">
          <v-form @submit.prevent="form.id ? updateCompany() : storeCompany()">
            <v-card-text>
              <div class="mb-4">
                <v-row justify="center" align="center">
                  <v-col cols="12" md="8">
                    <div
                      class="mt-5 text-center"
                      style="padding: 25px; border: 1px dotted #d1cece"
                    >
                      <img
                        :src="
                          form.logo ||
                          form.logo_url ||
                          'https://placehold.co/300x150'
                        "
                        class="mb-1 mb-md-0 mt-5 rounded"
                        style="height: 127.5px; width: 255px"
                      />
                      <Croppie
                        name="Photo"
                        :width="300"
                        :height="150"
                        :cardWidth="400"
                        v-model="form.logo"
                      />
                      <small
                        v-if="form.errors.get('logo')"
                        style="color: #ff4c51"
                      >
                        {{ form.errors.get("logo") }}
                      </small>
                    </div>
                  </v-col>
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
                    <AppTextField
                      label="Legal Name"
                      id="legal_name"
                      v-model="form.legal_name"
                      placeholder="Enter Legal Name"
                      :error-messages="form.errors.get('legal_name')"
                    />
                  </v-col>
                  <v-col cols="12"  md="6">
                    <AppTextField
                      v-model="form.registration_number"
                      label="Registration Number"
                      placeholder="Enter Registration Number"
                      :error-messages="form.errors.get('registration_number')"
                    />
                  </v-col>
                  <v-col cols="12" md="6">
                    <AppTextField
                      v-model="form.tax_id"
                      label="Tax ID"
                      placeholder="Enter Tax ID"
                      :error-messages="form.errors.get('tax_id')"
                      type="text"
                    />
                  </v-col>
                  <v-col cols="12">
                    <AppTextField
                      v-model="form.industry"
                      label="Industry"
                      placeholder="Enter Industry"
                      :error-messages="form.errors.get('industry')"
                      type="text"
                    />
                  </v-col>
                </v-row>
              </div>

              <v-row align="center">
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
                    @click="companyStore.close()"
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
    </v-row>
  </div>
</template>

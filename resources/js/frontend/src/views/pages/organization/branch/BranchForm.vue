<script setup>
import { useCommonStore } from "@/store/Common.js";
import { useBranchStore } from "@/store/features/organization/Branch.js";
import { computed, onMounted } from "vue";

const branchStore = useBranchStore();
const form = computed(() => branchStore.form);

const commonStore = useCommonStore();
const companies = computed(() => commonStore.getActiveCompanies);

const storeBranch = () => {
  branchStore.store(form.value);
};

const updateBranch = () => {
  branchStore.update(form.value);
};

onMounted(() => {
  commonStore.fetchActiveCompanies();
});
</script>

<template>
  <div>
    <v-row>
      <v-dialog
        v-model="branchStore.dialog"
        persistent
        :width="$vuetify.display.smAndDown ? 'auto' : 700"
      >
        <DialogCloseBtn @click="branchStore.closeDialog()" />
        <v-card :title="form.id ? 'Update Branch' : 'Create Branch'">
          <v-form @submit.prevent="form.id ? updateBranch() : storeBranch()">
            <v-card-text>
              <v-row>
                <v-col cols="12" md="6">
                  <AppAutocomplete
                    v-model="form.company_id"
                    label="Company"
                    :items="companies"
                    item-title="name"
                    item-value="id"
                    placeholder="Select Company"
                    :error-messages="form.errors.get('company_id')"
                  />
                </v-col>
                <v-col cols="12" md="6">
                  <AppTextField
                    label="Code"
                    id="code"
                    v-model="form.code"
                    placeholder="Enter Code"
                    :error-messages="form.errors.get('code')"
                  />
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
                    label="Address Line 1"
                    id="address_line_one"
                    v-model="form.address_line_one"
                    placeholder="Enter Address Line 1"
                    :error-messages="form.errors.get('address_line_one')"
                  />
                </v-col>
                <v-col cols="12">
                  <AppTextField
                    label="Address Line 2"
                    id="address_line_two"
                    v-model="form.address_line_two"
                    placeholder="Enter Address Line 2"
                    :error-messages="form.errors.get('address_line_two')"
                  />
                </v-col>
                <v-col cols="12" md="6">
                  <AppTextField
                    label="City"
                    id="city"
                    v-model="form.city"
                    placeholder="Enter City"
                    :error-messages="form.errors.get('city')"
                  />
                </v-col>
                <v-col cols="12" md="6">
                  <AppTextField
                    label="State"
                    id="state"
                    v-model="form.state"
                    placeholder="Enter State"
                    :error-messages="form.errors.get('state')"
                  />
                </v-col>
                <v-col cols="12" md="6">
                  <AppTextField
                    label="Postal Code"
                    id="postal_code"
                    v-model="form.postal_code"
                    placeholder="Enter Postal Code"
                    :error-messages="form.errors.get('postal_code')"
                  />
                </v-col>
                <v-col cols="12" md="6">
                  <AppTextField
                    label="Country"
                    id="country"
                    v-model="form.country"
                    placeholder="Enter Country"
                    :error-messages="form.errors.get('country')"
                  />
                </v-col>
              </v-row>

              <v-row align="center" class="mt-2">
                <v-col cols="12" sm="4" class="d-flex align-center gap-4">
                  <VSwitch
                    v-model="form.is_head_office"
                    label="Head Office"
                    :error-messages="form.errors.get('is_head_office')"
                  />
                </v-col>
                <v-col cols="12" sm="4" class="d-flex align-center gap-4">
                  <VSwitch
                    v-model="form.is_active"
                    :label="form.is_active ? 'Active' : 'Inactive'"
                    :error-messages="form.errors.get('is_active')"
                  />
                </v-col>
                <v-col cols="12" sm="4" class="text-right">
                  <v-btn
                    class="mr-2"
                    variant="outlined"
                    @click="branchStore.close()"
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

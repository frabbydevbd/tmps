<script setup>
import { useCommonStore } from "@/store/Common.js";
import { useEmployeeStore } from "@/store/features/employee/Employee.js";
import { computed, onMounted } from "vue";
import Croppie from "../../Common/Croppie.vue";

const employeeStore = useEmployeeStore();
const form = computed(() => employeeStore.form);

const commonStore = useCommonStore();
const roles = computed(() => commonStore.getActiveRoles);
const companies = computed(() => commonStore.getActiveCompanies);
const branches = computed(() => commonStore.getActiveBranches);

const storeEmployee = () => {
  employeeStore.store();
};

const accessTypes = [
  {
    icon: { icon: "tabler-user-check", size: "28" },
    title: "Allow System Access",
    desc: "They will be able to login using the access level you choose.",
    value: true,
  },
  {
    icon: { icon: "tabler-ban", size: "28" },
    title: "No Access",
    desc: "They won't have access and will not be able to login.",
    value: false,
  },
];

onMounted(() => {
  commonStore.fetchActiveRoles();
  commonStore.fetchActiveCompanies();
  commonStore.fetchActiveBranches();
});
</script>

<template>
  <div>
    <v-dialog
      v-model="employeeStore.dialog"
      persistent
      :width="$vuetify.display.smAndDown ? 'auto' : 900"
    >
      <DialogCloseBtn @click="employeeStore.closeDialog()" />
      <v-card title="Create Employee">
        <v-form @submit.prevent="storeEmployee()">
          <v-card-text>
            <v-row justify="center">
              <v-col cols="12" md="6">
                <div
                  class="mt-5 text-center rounded"
                  style="padding: 25px; border: 1px dotted #d1cece"
                >
                  <img
                    :src="form.image || 'https://placehold.co/300x300'"
                    class="mb-1 mb-md-0 mt-5 rounded"
                    style="height: 190px; width: 190px; object-fit: cover"
                  />
                  <Croppie
                    name="Photo"
                    :width="300"
                    :height="300"
                    :cardWidth="400"
                    v-model="form.image"
                  />
                  <small v-if="form.errors.get('image')" style="color: #ff4c51">
                    {{ form.errors.get("image") }}
                  </small>
                </div>
              </v-col>
              <v-col cols="12" md="6">
                <v-row class="mt-2">
                  <v-col cols="12" md="6">
                    <AppTextField
                      label="Employee #"
                      id="code"
                      v-model="form.code"
                      placeholder="Enter Code"
                      :error-messages="form.errors.get('code')"
                    />
                  </v-col>
                  <v-col cols="12" md="6">
                    <AppDateTimePicker
                      v-model="form.joining_at"
                      label="Joining Date"
                      placeholder="Select Joining Date"
                      :config="{ dateFormat: 'Y-m-d' }"
                      :error-messages="form.errors.get('joining_at')"
                    />
                  </v-col>
                  <v-col cols="12" md="6">
                    <AppTextField
                      label="First Name"
                      id="first_name"
                      v-model="form.first_name"
                      placeholder="Enter First Name"
                      :error-messages="form.errors.get('first_name')"
                    />
                  </v-col>
                  <v-col cols="12" md="6">
                    <AppTextField
                      label="Last Name"
                      id="last_name"
                      v-model="form.last_name"
                      placeholder="Enter Last Name"
                      :error-messages="form.errors.get('last_name')"
                    />
                  </v-col>
                  <v-col cols="12">
                    <AppTextField
                      label="Email"
                      id="email"
                      type="email"
                      v-model="form.email"
                      placeholder="Enter Email"
                      :error-messages="form.errors.get('email')"
                    />
                  </v-col>
                  <v-col cols="12" md="4">
                    <AppTextField
                      label="Country Code"
                      id="country_code"
                      v-model="form.country_code"
                      placeholder="e.g. +880"
                      :error-messages="form.errors.get('country_code')"
                    />
                  </v-col>
                  <v-col cols="12" md="8">
                    <AppTextField
                      label="Phone Number"
                      id="number"
                      v-model="form.number"
                      placeholder="Enter Phone Number"
                      :error-messages="form.errors.get('number')"
                    />
                  </v-col>
                </v-row>
              </v-col>
            </v-row>

            <v-row class="mt-2">
              <v-col cols="12">
                <CustomRadiosWithIcon
                  v-model:selected-radio="form.is_auth"
                  :radio-content="accessTypes"
                  :grid-column="{ sm: '6', cols: '12' }"
                />
                <small v-if="form.errors.get('is_auth')" style="color: #ff4c51">
                  {{ form.errors.get("is_auth") }}
                </small>
              </v-col>
            </v-row>

            <v-row v-if="form.is_auth">
              <v-col cols="12" md="6">
                <AppAutocomplete
                  v-model="form.role_id"
                  label="Role"
                  :items="roles"
                  item-title="name"
                  item-value="id"
                  placeholder="Select Role"
                  :error-messages="form.errors.get('role_id')"
                />
              </v-col>
              <v-col cols="12" md="6">
                <AppAutocomplete
                  v-model="form.company_id"
                  label="User Company Access"
                  :items="companies"
                  item-title="name"
                  item-value="id"
                  multiple
                  chips
                  closable-chips
                  placeholder="Select Companies"
                  :error-messages="form.errors.get('company_id')"
                />
              </v-col>
              <v-col cols="12">
                <AppAutocomplete
                  v-model="form.branch_id"
                  label="User Branch Access"
                  :items="branches"
                  item-title="name"
                  item-value="id"
                  multiple
                  chips
                  closable-chips
                  placeholder="Select Branches"
                  :error-messages="form.errors.get('branch_id')"
                >
                  <template #item="{ props, item }">
                    <VListItem
                      v-bind="props"
                      :title="item?.raw?.name"
                      :subtitle="item?.raw?.company?.name"
                    />
                  </template>
                </AppAutocomplete>
              </v-col>
            </v-row>

            <v-row class="mt-2">
              <v-col cols="12" sm="6" class="d-flex align-center gap-4">
                <VSwitch
                  v-model="form.is_active"
                  :label="form.is_active ? 'Active' : 'Inactive'"
                  :error-messages="form.errors.get('is_active')"
                />
              </v-col>
              <v-col cols="6" class="text-right">
                <v-btn
                  class="mr-2"
                  variant="outlined"
                  @click="employeeStore.close()"
                >
                  Clear
                </v-btn>
                <v-btn type="submit" class="ml-2" :disabled="form.busy">
                  Create
                </v-btn>
              </v-col>
            </v-row>
          </v-card-text>
        </v-form>
      </v-card>
    </v-dialog>
  </div>
</template>

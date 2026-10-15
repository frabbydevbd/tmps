<script setup>
import { useCommonStore } from "@/store/Common.js";
import { useDepartmentStore } from "@/store/features/organization/Department.js";
import { computed, onMounted } from "vue";

const departmentStore = useDepartmentStore();
const form = computed(() => departmentStore.form);

const commonStore = useCommonStore();
const companies = computed(() => commonStore.getActiveCompanies);
const branches = computed(() => {
  if (!form.value.company_id) {
    return [];
  }

  return commonStore.getActiveBranches.filter(
    (branch) => branch.company_id == form.value.company_id,
  );
});

const storeDepartment = () => {
  departmentStore.store(form.value);
};

const updateDepartment = () => {
  departmentStore.update(form.value);
};

onMounted(() => {
  commonStore.fetchActiveCompanies();
  commonStore.fetchActiveBranches();
});
</script>

<template>
  <div>
    <v-row>
      <v-dialog
        v-model="departmentStore.dialog"
        persistent
        :width="$vuetify.display.smAndDown ? 'auto' : 700"
      >
        <DialogCloseBtn @click="departmentStore.closeDialog()" />
        <v-card :title="form.id ? 'Update Department' : 'Create Department'">
          <v-form
            @submit.prevent="form.id ? updateDepartment() : storeDepartment()"
          >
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
                  <AppAutocomplete
                    v-model="form.branch_id"
                    label="Branch"
                    clearable
                    :items="branches"
                    item-title="name"
                    item-value="id"
                    placeholder="Select Branch"
                    :error-messages="form.errors.get('branch_id')"
                  />
                </v-col>
                <v-col cols="12" md="6">
                  <AppTextField
                    label="Name"
                    id="name"
                    v-model="form.name"
                    placeholder="Enter Name"
                    :error-messages="form.errors.get('name')"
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
                <v-col cols="12" md="6">
                  <AppTextField
                    label="Remark"
                    id="remark"
                    v-model="form.remark"
                    placeholder="Enter Remark"
                    :error-messages="form.errors.get('remark')"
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
                    @click="departmentStore.close()"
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

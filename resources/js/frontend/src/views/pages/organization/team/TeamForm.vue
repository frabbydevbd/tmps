<script setup>
import { useCommonStore } from "@/store/Common.js";
import { useTeamStore } from "@/store/features/organization/Team.js";
import { computed, onMounted } from "vue";

const teamStore = useTeamStore();
const form = computed(() => teamStore.form);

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
const departments = computed(() => {
  if (!form.value.company_id) {
    return [];
  }

  return commonStore.getActiveDepartments.filter(
    (department) => department.company_id == form.value.company_id,
  );
});

const storeTeam = () => {
  teamStore.store(form.value);
};

const updateTeam = () => {
  teamStore.update(form.value);
};

onMounted(() => {
  commonStore.fetchActiveCompanies();
  commonStore.fetchActiveBranches();
  commonStore.fetchActiveDepartments();
});
</script>

<template>
  <div>
    <v-row>
      <v-dialog
        v-model="teamStore.dialog"
        persistent
        :width="$vuetify.display.smAndDown ? 'auto' : 700"
      >
        <DialogCloseBtn @click="teamStore.closeDialog()" />
        <v-card :title="form.id ? 'Update Team' : 'Create Team'">
          <v-form @submit.prevent="form.id ? updateTeam() : storeTeam()">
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
                  <AppAutocomplete
                    v-model="form.department_id"
                    label="Department"
                    clearable
                    :items="departments"
                    item-title="name"
                    item-value="id"
                    placeholder="Select Department"
                    :error-messages="form.errors.get('department_id')"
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
                  <v-row align="center" class="mt-2">
                    <v-col cols="12" sm="4" class="d-flex align-center gap-4">
                      <VSwitch
                        v-model="form.is_active"
                        :label="form.is_active ? 'Active' : 'Inactive'"
                        :error-messages="form.errors.get('is_active')"
                      />
                    </v-col>
                    <v-col cols="12" sm="8" class="text-right">
                      <v-btn
                        class="mr-2"
                        variant="outlined"
                        @click="teamStore.close()"
                      >
                        Clear
                      </v-btn>
                      <v-btn type="submit" class="ml-2" :disabled="form.busy">
                        {{ form.id ? "Update" : "Create" }}
                      </v-btn>
                    </v-col>
                  </v-row>
                </v-col>
              </v-row>
            </v-card-text>
          </v-form>
        </v-card>
      </v-dialog>
    </v-row>
  </div>
</template>

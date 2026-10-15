<script setup>
import { useCommonStore } from "@/store/Common.js";
import { useDesignationStore } from "@/store/features/organization/Designation.js";
import { computed, onMounted } from "vue";

const designationStore = useDesignationStore();
const form = computed(() => designationStore.form);

const commonStore = useCommonStore();
const companies = computed(() => commonStore.getActiveCompanies);

const storeDesignation = () => {
  designationStore.store(form.value);
};

const updateDesignation = () => {
  designationStore.update(form.value);
};

onMounted(() => {
  commonStore.fetchActiveCompanies();
});
</script>

<template>
  <div>
    <v-row>
      <v-dialog
        v-model="designationStore.dialog"
        persistent
        :width="$vuetify.display.smAndDown ? 'auto' : 700"
      >
        <DialogCloseBtn @click="designationStore.closeDialog()" />
        <v-card :title="form.id ? 'Update Designation' : 'Create Designation'">
          <v-form
            @submit.prevent="form.id ? updateDesignation() : storeDesignation()"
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
                    @click="designationStore.close()"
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

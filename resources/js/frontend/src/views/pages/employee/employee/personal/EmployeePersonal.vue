<script setup>
import { useCommonStore } from "@/store/Common";
import { useEmployeeStore } from "@/store/features/employee/Employee";
import { usePermissionStore } from "@/store/Permission.js";
import { ref } from "vue";

const commonStore = useCommonStore();
const employeeStore = useEmployeeStore();
const permission = usePermissionStore();
const employeePermission = computed(() => permission.getPermission.employee);
const form = computed(() => employeeStore.basicForm);
const genders = computed(() => commonStore.getActiveGenders);

const isEdit = ref(false);
const openPanels = ref(["basic"]);

const updateData = () => {
  isEdit.value = true;
};

const updateCancel = () => {
  isEdit.value = false;
};

const update = () => {
  employeeStore.update();
};
</script>
<template>
  <VExpansionPanels multiple v-model="openPanels">
    <VExpansionPanel value="basic">
      <VExpansionPanelTitle> Basic Information </VExpansionPanelTitle>
      <VExpansionPanelText>
        <v-form @submit.prevent="update()">
          <v-row class="mb-1">
            <v-col cols="12" md="4">
              <label class="custom-lable"> Employee # </label>
              <VTextField
                v-model="form.code"
                placeholder="--"
                variant="underlined"
                @blur="updateData()"
                :error-messages="form.errors.get('code')"
              />
            </v-col>
            <v-col cols="12" md="4">
              <label class="custom-lable"> First Name</label>
              <VTextField
                v-model="form.first_name"
                placeholder="--"
                variant="underlined"
                @blur="updateData()"
                :error-messages="form.errors.get('first_name')"
              />
            </v-col>
            <v-col cols="12" md="4">
              <label class="custom-lable"> Last Name</label>
              <VTextField
                v-model="form.last_name"
                placeholder="--"
                variant="underlined"
                @blur="updateData()"
                :error-messages="form.errors.get('last_name')"
              />
            </v-col>
            <v-col cols="12" md="4">
              <label class="custom-lable"> Gender </label>
              <VAutocomplete
                v-model="form.gender_id"
                variant="underlined"
                placeholder="--"
                item-title="name"
                item-value="id"
                :items="genders"
                @blur="updateData()"
                :error-messages="form.errors.get('gender_id')"
              />
            </v-col>
            <v-col cols="12" md="4">
              <AppDatePickerField
                v-model="form.date_of_birth"
                label="Date Of Birth"
                @update:model-value="updateData()"
                :error-messages="form.errors.get('date_of_birth')"
              />
            </v-col>
            <v-col cols="12" md="4">
              <label class="custom-lable"> Status </label>
              <VAutocomplete
                v-model="form.status"
                variant="underlined"
                placeholder="--"
                item-title="label"
                item-value="id"
                :items="[
                  {
                    id: 1,
                    label: 'Active',
                  },
                  {
                    id: 2,
                    label: 'Inactive',
                  },
                ]"
                @blur="updateData()"
                :error-messages="form.errors.get('status')"
              />
            </v-col>
          </v-row>
          <div class="mt-2 text-right" v-if="isEdit && employeePermission?.edit">
            <v-btn class="mr-2" variant="outlined" @click="updateCancel">
              Cancel
            </v-btn>
            <v-btn type="submit" class="ml-2" :disabled="form.busy">
              Save
            </v-btn>
          </div>
        </v-form>
      </VExpansionPanelText>
    </VExpansionPanel>
  </VExpansionPanels>
</template>

<style scoped>
.v-input--density-comfortable {
  --v-input-padding-top: 0px;
}
.custom-lable {
  font-size: calc(14px * var(--font-scale, 1));
}
</style>

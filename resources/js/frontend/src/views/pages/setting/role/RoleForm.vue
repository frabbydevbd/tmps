<script setup>
import { useRoleStore } from "@/store/features/setting/role";
import { onMounted } from "vue";

const role = useRoleStore();
const permissionGroups = computed(() => role.getDataPermissionGroups);
const form = role.form;

const storeRole = () => {
  role.store();
};

const updateRole = async () => {
  role.update();
};

const getPermissionGroups = () => {
  role.getPermissions();
};

const createRole = () => {
  role.isDialogVisible = true;
};

const closeDialogue = () => {
  role.closeDialog();
};

onMounted(() => getPermissionGroups());
</script>

<template>
  <VBtn @click="createRole"> Create </VBtn>
  <VDialog v-model="role.dialog" width="1024">
    <DialogCloseBtn @click="closeDialogue" />
    <VCard :title="form.id ? 'Update' : 'Create'">
      <v-card-text>
        <div class="mb-5">
          <AppTextField
            label="Enter Role Name"
            id="name"
            v-model="form.name"
            placeholder="Enter Role name"
            persistent-placeholder
            :error-messages="form.errors.get('name')"
          />
        </div>
        <v-row>
          <v-col
            cols="6"
            md="4"
            class="mb-3"
            v-for="(group, index) in permissionGroups.data"
            :key="index"
          >
            <h4 class="ms-2 mb-1">{{ group.name }}</h4>
            <VCheckbox
              v-for="(permission, per_index) in group.permissions"
              :key="'per' + per_index"
              v-model="form.permissions"
              :label="permission.name"
              :value="permission.id"
            />
          </v-col>
        </v-row>

        <v-row align="center">
          <v-col cols="6">
            <VSwitch
              v-model="form.is_active"
              :label="form.is_active ? 'Active' : 'Inactive'"
              :error-messages="form.errors.get('is_active')"
            />
          </v-col>
          <v-col cols="6" class="text-right">
            <VBtn class="mr-2" variant="outlined" @click="form.reset()">
              Clear
            </VBtn>
            <VBtn @click="form.id == null ? storeRole() : updateRole()">
              {{ form.id == null ? "Create" : "Update" }}
            </VBtn>
          </v-col>
        </v-row>
      </v-card-text>
    </VCard>
  </VDialog>
</template>

<script setup>
import UserInfoCard from "@/components/UserInfoCard.vue";
import { useRoleStore } from "@/store/features/setting/role";
import { usePermissionStore } from "@/store/Permission";
import RoleForm from "@/views/pages/setting/role/RoleForm.vue";
import { onMounted } from "vue";

const permission = usePermissionStore();
const rolePermission = computed(() => permission.getPermission.role);

const role = useRoleStore();
const roles = computed(() => role.getRoles);
const search = role.search;

const getRoles = (page) => {
  search.page = page == null ? search.page : page;
  role.get();
};

const destroyRole = async (id) => {
  role.destroy(id);
};

const getRole = (id) => {
  role.edit(id);
};

const searchData = debounce(() => {
  search.page = 1;
  getRoles();
}, 1000);

onMounted(() => getRoles());

watch(
  [() => search.search_data, () => search.is_active, () => search.paginate],
  () => {
    searchData();
  }
);
</script>

<template>
  <div>
  <PageHeader title="Roles" subtitle="Roles decide which modules and actions each user can reach.">
    <RoleForm v-if="rolePermission?.create"></RoleForm>
  </PageHeader>
  <v-card class="pb-4">
    <VCardText class="filter-bar d-flex flex-wrap gap-2">
      <div class="app-user-search-filter d-flex align-center flex-wrap gap-4">
        <div style="inline-size: 12rem">
          <v-text-field
            v-model="search.search_data"
            label="Search"
            prepend-inner-icon="tabler-search"
            variant="outlined"
            hide-details
            single-line
            clearable
            clear-icon="tabler-x"
          ></v-text-field>
        </div>
        <v-select
          v-model="search.is_active"
          placeholder="Select status"
          clearable
          clear-icon="tabler-x"
          :items="[
            { value: 1, title: 'Active' },
            { value: 2, title: 'Inactive' },
          ]"
          style="inline-size: 10.25rem"
        />
        <v-select
          v-model="search.paginate"
          :items="[
            { value: 10, title: '10' },
            { value: 25, title: '25' },
            { value: 50, title: '50' },
            { value: 100, title: '100' },
          ]"
          style="inline-size: 6.25rem"
        />
      </div>
    </VCardText>

    <VTable class="text-no-wrap">
      <thead>
        <tr>
          <th class="text-uppercase">SL</th>
          <th class="text-uppercase">Name</th>
          <th class="text-uppercase text-center">Permissions</th>
          <th class="text-uppercase">Created By</th>
          <th class="text-uppercase">Updated By</th>
          <th class="text-uppercase text-center">Status</th>
          <th
            class="text-uppercase text-center"
            v-if="rolePermission?.edit || rolePermission?.delete"
          >
            Action
          </th>
        </tr>
      </thead>

      <tbody>
        <tr
          v-if="roles?.data?.length"
          v-for="(role, index) in roles.data"
          :key="index"
        >
          <td>
            <b>{{ roles.meta.from + index }}</b>
          </td>
          <td>
            <b>{{ role.name }}</b>
          </td>

          <td class="text-center">
            {{ role?.permissions_count }}
          </td>
          <td>
            <UserInfoCard :user="role?.createdBy" :time="role?.created_at" />
          </td>
          <td>
            <UserInfoCard :user="role?.updatedBy" :time="role?.updated_at" />
          </td>
          <td class="text-center">
            <VChip :color="role.is_active == 1 ? 'success' : 'error'">
              {{ role.is_active == 1 ? "Active" : "Inactive" }}
            </VChip>
          </td>
          <td
            class="text-center"
            v-if="rolePermission?.edit || rolePermission?.delete"
          >
            <IconBtn
              size="38"
              class="mr-2"
              @click="getRole(role.id)"
              v-if="rolePermission?.edit"
              color="primary"
            >
              <VIcon icon="tabler-edit" size="20" />
            </IconBtn>
            <IconBtn
              size="38"
              color="error"
              @click="destroyRole(role.id)"
              v-if="rolePermission?.delete"
            >
              <VIcon icon="tabler-trash" size="20" />
            </IconBtn>
          </td>
        </tr>
        <tr v-else>
          <td colspan="7" class="text-center">
            <h4 style="color: #d9ba81">No data available!</h4>
          </td>
        </tr>
      </tbody>
    </VTable>
    <table-pagination
      v-if="roles && roles.meta"
      :lastPage="roles.meta.last_page"
      :page="roles.meta.current_page"
      @update:page="getRoles"
      :itemsPerPage="roles.meta.per_page"
      :totalItems="roles.meta.total"
    />
  </v-card>
  </div>
</template>

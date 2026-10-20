<script setup>
import { useCommonStore } from "@/store/Common.js";
import { usePermissionStore } from "@/store/Permission.js";
import { useDepartmentStore } from "@/store/features/organization/Department.js";
import { onMounted } from "vue";

const permission = usePermissionStore();
const departmentPermission = computed(
  () => permission.getPermission.department,
);

const departmentStore = useDepartmentStore();
const departments = computed(() => departmentStore.getDepartments);
const search = departmentStore.search;

const commonStore = useCommonStore();
const companies = computed(() => commonStore.getActiveCompanies);
const branches = computed(() =>
  commonStore.getActiveBranches.filter(
    (branch) => !search.company_id || branch.company_id === search.company_id,
  ),
);

const getDepartments = (page) => {
  search.page = page == null ? search.page : page;
  departmentStore.get();
};

const getDepartment = (id) => {
  departmentStore.edit(id);
  departmentStore.isDialogVisible = true;
};

const destroyDepartment = async (id) => {
  departmentStore.destroy(id);
};

const dialog = async (status) => {
  departmentStore.isDialogVisible = status;
};

const searchData = debounce(() => {
  search.page = 1;
  getDepartments();
}, 1000);

onMounted(() => {
  getDepartments();
  commonStore.fetchActiveCompanies();
  commonStore.fetchActiveBranches();
});

watch(
  [
    () => search.search_data,
    () => search.company_id,
    () => search.branch_id,
    () => search.is_active,
    () => search.paginate,
  ],
  () => {
    searchData();
  },
);
</script>

<template>
  <div>
    <v-card class="mb-4">
      <v-card-text>
        <v-row>
          <v-col cols="12" md="6">
            <AppAutocomplete
              v-model="search.company_id"
              placeholder="Select company"
              clearable
              clear-icon="tabler-x"
              :items="companies"
              item-title="name"
              item-value="id"
            />
          </v-col>
          <v-col cols="12" md="6">
            <AppAutocomplete
              v-model="search.branch_id"
              placeholder="Select branch"
              clearable
              clear-icon="tabler-x"
              :items="branches"
              item-title="name"
              item-value="id"
            />
          </v-col>
        </v-row>
      </v-card-text>
    </v-card>
    <PageHeader title="Departments" subtitle="Departments and the superiors who oversee their work.">
      <VBtn v-if="departmentPermission?.create" density="compact" prepend-icon="tabler-plus" @click="dialog(true)">New department</VBtn>
    </PageHeader>
    <v-card>
      <VCardText class="filter-bar d-flex flex-wrap gap-2">
        <div class="app-user-search-filter d-flex align-center flex-wrap gap-2">
          <div style="inline-size: 17.5rem">
            <AppTextField
              v-model="search.search_data"
              clearable
              placeholder="Search"
            />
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
      <div class="w-full text-center mb-2" v-if="departmentStore.isLoading">
        <VProgressCircular :size="40" color="primary" indeterminate />
      </div>
      <VTable class="text-no-wrap" v-else>
        <thead>
          <tr>
            <th class="text-uppercase">#</th>
            <th class="text-uppercase">Department Info.</th>
            <th class="text-uppercase">Company / Branch / Cost Center</th>
            <th class="text-uppercase">Create Info</th>
            <th class="text-uppercase text-center">Status</th>
            <th
              class="text-uppercase text-center"
              v-if="departmentPermission?.edit || departmentPermission?.delete"
            >
              Action
            </th>
          </tr>
        </thead>
        <tbody>
          <template v-if="departments?.data?.length">
            <tr v-for="(department, index) in departments?.data" :key="index">
              <td>
                <b>{{ departments.meta.from + index }}</b>
              </td>
              <td class="py-2 pr-0" style="word-break: break-all">
                <p class="mb-0">
                  <b>{{ department.name }}</b>
                </p>
                <p class="mb-0">
                  <span
                    v-if="department?.code"
                    class="text-sm text-medium-emphasis"
                  >
                    {{ department.code }}
                  </span>
                </p>
              </td>
              <td>
                <p
                  v-if="department?.company?.name"
                  class="mb-0 d-flex align-center gap-1"
                >
                  <VIcon icon="tabler-building" size="16" />
                  {{ department?.company?.name }}
                </p>
                <p
                  v-if="department?.branch?.name"
                  class="mb-0 d-flex align-center gap-1"
                >
                  <VIcon icon="tabler-building-store" size="16" />
                  {{ department?.branch?.name }}
                </p>
              </td>
              <td>
                <UserInfoCard
                  :user="department?.createdBy"
                  :time="department?.created_at"
                />
              </td>
              <td class="text-center">
                <VChip
                  :color="department.is_active == 1 ? 'success' : 'error'"
                  size="small"
                  :class="department.is_active == 1 ? 'px-4' : ''"
                >
                  {{ department.is_active == 1 ? "Active" : "Inactive" }}
                </VChip>
              </td>

              <td
                class="text-center pr-0"
                v-if="
                  departmentPermission?.access ||
                  departmentPermission?.edit ||
                  departmentPermission?.delete
                "
              >
                <IconBtn
                  @click="getDepartment(department.id)"
                  v-if="departmentPermission?.edit"
                >
                  <VIcon icon="tabler-edit" />
                </IconBtn>

                <IconBtn
                  v-if="departmentPermission?.delete"
                  size="38"
                  color="error"
                  @click="destroyDepartment(department.id)"
                >
                  <VIcon icon="tabler-trash" size="20" />
                </IconBtn>
              </td>
            </tr>
          </template>
          <tr v-else>
            <td colspan="8" class="text-center">
              <h4 style="color: #d9ba81">No data available!</h4>
            </td>
          </tr>
        </tbody>
      </VTable>
      <table-pagination
        v-if="departments && departments.meta"
        :lastPage="departments.meta.last_page"
        :page="departments.meta.current_page"
        @update:page="getDepartments"
        :itemsPerPage="departments.meta.per_page"
        :totalItems="departments.meta.total"
      />
    </v-card>
  </div>
</template>

<script setup>
import UserInfoCard from "@/components/UserInfoCard.vue";
import { usePermissionStore } from "@/store/Permission.js";
import { useEmployeeStore } from "@/store/features/employee/Employee.js";
import { onMounted } from "vue";

const permission = usePermissionStore();
const employeePermission = computed(() => permission.getPermission.employee);

const employeeStore = useEmployeeStore();
const employees = computed(() => employeeStore.getEmployees);
const search = employeeStore.search;

const getEmployees = (page) => {
  search.page = page == null ? search.page : page;
  employeeStore.get();
};

const dialog = async (status) => {
  employeeStore.isDialogVisible = status;
};

const searchData = debounce(() => {
  search.page = 1;
  getEmployees();
}, 1000);

onMounted(() => {
  getEmployees();
});

watch(
  [() => search.search_data, () => search.is_active, () => search.paginate],
  () => {
    searchData();
  },
);
</script>

<template>
  <div>
    <PageHeader title="Employees" subtitle="Everyone in the organization and their placement.">
      <VBtn v-if="employeePermission?.create" density="compact" prepend-icon="tabler-plus" @click="dialog(true)">New employee</VBtn>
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
      <div class="w-full text-center mb-2" v-if="employeeStore.isLoading">
        <VProgressCircular :size="40" color="primary" indeterminate />
      </div>
      <VTable class="text-no-wrap" v-else>
        <thead>
          <tr>
            <th class="text-uppercase">#</th>
            <th class="text-uppercase">Employee Info.</th>
            <th class="text-uppercase">Joining Date</th>
            <th class="text-uppercase">Create Info</th>
            <th class="text-uppercase text-center">Status</th>
          </tr>
        </thead>
        <tbody>
          <template v-if="employees?.data?.length">
            <tr v-for="(employee, index) in employees?.data" :key="index">
              <td>
                <b>{{ employees.meta.from + index }}</b>
              </td>
              <td class="py-2 pr-0" style="word-break: break-all">
                <UserInfoCard
                  :user="{
                    id: employee.id,
                    name: employee.name,
                    email: employee.email,
                    code: employee.code,
                  }"
                />
              </td>
              <td>
                {{
                  employee.joining_at
                    ? getFormatDate(employee.joining_at, { includeTime: false })
                    : "-"
                }}
              </td>
              <td>
                <UserInfoCard
                  :user="employee?.createdBy"
                  :time="employee?.created_at"
                />
              </td>
              <td class="text-center">
                <div class="d-flex flex-column gap-1 align-center">
                  <VChip
                    :color="employee.is_active == 1 ? 'success' : 'error'"
                    size="small"
                    :class="employee.is_active == 1 ? 'px-4' : ''"
                  >
                    {{ employee.is_active == 1 ? "Active" : "Inactive" }}
                  </VChip>
                </div>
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
        v-if="employees && employees.meta"
        :lastPage="employees.meta.last_page"
        :page="employees.meta.current_page"
        @update:page="getEmployees"
        :itemsPerPage="employees.meta.per_page"
        :totalItems="employees.meta.total"
      />
    </v-card>
  </div>
</template>

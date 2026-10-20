<script setup>
import { usePermissionStore } from "@/store/Permission.js";
import { useCompanyStore } from "@/store/features/organization/Company.js";
import { onMounted } from "vue";

const permission = usePermissionStore();
const companyPermission = computed(() => permission.getPermission.company);

const companyStore = useCompanyStore();
const companies = computed(() => companyStore.getCompanies);
const search = companyStore.search;

const getCompanies = (page) => {
  search.page = page == null ? search.page : page;
  companyStore.get();
};

const getCompany = (id) => {
  companyStore.edit(id);
  companyStore.isDialogVisible = true;
};

const destroyCompany = async (id) => {
  companyStore.destroy(id);
};

const dialog = async (status) => {
  companyStore.isDialogVisible = status;
};

const searchData = debounce(() => {
  search.page = 1;
  getCompanies();
}, 1000);

onMounted(() => {
  getCompanies();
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
    <PageHeader title="Companies" subtitle="Legal entities that employees, projects and tasks belong to.">
      <VBtn v-if="companyPermission?.create" density="compact" prepend-icon="tabler-plus" @click="dialog(true)">New company</VBtn>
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
      <div class="w-full text-center mb-2" v-if="companyStore.isLoading">
        <VProgressCircular :size="40" color="primary" indeterminate />
      </div>
      <VTable class="text-no-wrap" v-else>
        <thead>
          <tr>
            <th class="text-uppercase">#</th>
            <th class="text-uppercase">Company Info.</th>
            <th class="text-uppercase">Create Info</th>
            <th class="text-uppercase text-center">Status</th>
            <th
              class="text-uppercase text-center"
              v-if="companyPermission?.edit || companyPermission?.delete"
            >
              Action
            </th>
          </tr>
        </thead>
        <tbody>
          <template v-if="companies?.data?.length">
            <tr v-for="(company, index) in companies?.data" :key="index">
              <td>
                <b>{{ companies.meta.from + index }}</b>
              </td>
              <td class="py-2 pr-0" style="word-break: break-all">
                <div class="d-flex gap-2 align-center">
                  <div>
                    <v-img
                      v-if="company.logo"
                      class="rounded"
                      :src="company.logo"
                      height="40"
                      width="80"
                    />
                  </div>
                  <div class="pl-2">
                    <p class="mb-0">
                      <b>{{ company.name }}</b>
                    </p>
                    <p class="mb-0">
                      <span
                        v-if="company?.legal_name || company.industry"
                        class="text-sm text-medium-emphasis"
                      >
                        {{ company.industry || company.legal_name }}
                      </span>
                    </p>
                  </div>
                </div>
              </td>
              <td>
                <UserInfoCard
                  :user="company?.createdBy"
                  :time="company?.created_at"
                />
              </td>
              <td class="text-center">
                <div class="d-flex flex-column gap-1 align-center">
                  <VChip
                    :color="company.is_active == 1 ? 'success' : 'error'"
                    size="small"
                    :class="company.is_active == 1 ? 'px-4' : ''"
                  >
                    {{ company.is_active == 1 ? "Active" : "Inactive" }}
                  </VChip>
                </div>
              </td>

              <td
                class="text-center pr-0"
                v-if="
                  companyPermission?.access ||
                  companyPermission?.edit ||
                  companyPermission?.delete
                "
              >
                <IconBtn
                  @click="getCompany(company.id)"
                  v-if="companyPermission?.edit"
                >
                  <VIcon icon="tabler-edit" />
                </IconBtn>

                <IconBtn
                  v-if="companyPermission?.delete"
                  size="38"
                  color="error"
                  @click="destroyCompany(company.id)"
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
        v-if="companies && companies.meta"
        :lastPage="companies.meta.last_page"
        :page="companies.meta.current_page"
        @update:page="getCompanies"
        :itemsPerPage="companies.meta.per_page"
        :totalItems="companies.meta.total"
      />
    </v-card>
  </div>
</template>

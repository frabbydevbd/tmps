<script setup>
import { useCommonStore } from "@/store/Common.js";
import { usePermissionStore } from "@/store/Permission.js";
import { useBranchStore } from "@/store/features/organization/Branch.js";
import { onMounted } from "vue";

const permission = usePermissionStore();
const branchPermission = computed(() => permission.getPermission.branch);

const branchStore = useBranchStore();
const branches = computed(() => branchStore.getBranches);
const search = branchStore.search;

const commonStore = useCommonStore();
const companies = computed(() => commonStore.getActiveCompanies);

const getBranches = (page) => {
  search.page = page == null ? search.page : page;
  branchStore.get();
};

const getBranch = (id) => {
  branchStore.edit(id);
  branchStore.isDialogVisible = true;
};

const destroyBranch = async (id) => {
  branchStore.destroy(id);
};

const dialog = async (status) => {
  branchStore.isDialogVisible = status;
};

const searchData = debounce(() => {
  search.page = 1;
  getBranches();
}, 1000);

onMounted(() => {
  getBranches();
  commonStore.fetchActiveCompanies();
});

watch(
  [
    () => search.search_data,
    () => search.company_id,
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
    <PageHeader title="Branches" subtitle="Offices and sites of each company.">
      <VBtn v-if="branchPermission?.create" density="compact" prepend-icon="tabler-plus" @click="dialog(true)">New branch</VBtn>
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
          <AppAutocomplete
            v-model="search.company_id"
            placeholder="Select company"
            clearable
            clear-icon="tabler-x"
            :items="companies"
            item-title="name"
            item-value="id"
            style="inline-size: 12.5rem"
          />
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
      <div class="w-full text-center mb-2" v-if="branchStore.isLoading">
        <VProgressCircular :size="40" color="primary" indeterminate />
      </div>
      <VTable class="text-no-wrap" v-else>
        <thead>
          <tr>
            <th class="text-uppercase">#</th>
            <th class="text-uppercase">Branch Info.</th>
            <th class="text-uppercase">Address</th>
            <th class="text-uppercase">Create Info</th>
            <th class="text-uppercase text-center">Status</th>
            <th
              class="text-uppercase text-center"
              v-if="branchPermission?.edit || branchPermission?.delete"
            >
              Action
            </th>
          </tr>
        </thead>
        <tbody>
          <template v-if="branches?.data?.length">
            <tr v-for="(branch, index) in branches?.data" :key="index">
              <td>
                <b>{{ branches.meta.from + index }}</b>
              </td>
              <td class="py-2 pr-0" style="word-break: break-all">
                <p class="mb-0">
                  <b>{{ branch.name }}</b>
                </p>
                <p class="mb-0">
                  <span
                    v-if="branch?.code || branch?.company?.name"
                    class="text-sm text-medium-emphasis"
                  >
                    {{ [branch?.code, branch?.company?.name].filter(Boolean).join(" · ") }}
                  </span>
                </p>
              </td>
              <td style="word-break: break-all; max-inline-size: 15rem">
                <span
                  class="text-sm text-medium-emphasis clamp-text text-wrap"
                  style="-webkit-line-clamp: 3; line-clamp: 3"
                >
                  {{
                    [
                      branch.address_line_one,
                      branch.address_line_two,
                      branch.city,
                      branch.state,
                      branch.postal_code,
                      branch.country,
                    ]
                      .filter(Boolean)
                      .join(", ")
                  }}
                </span>
              </td>
              <td>
                <UserInfoCard
                  :user="branch?.createdBy"
                  :time="branch?.created_at"
                />
              </td>
              <td class="text-center">
                <div class="d-flex flex-column gap-1 align-center">
                  <VChip
                    :color="branch.is_active == 1 ? 'success' : 'error'"
                    size="small"
                    :class="branch.is_active == 1 ? 'px-4' : ''"
                  >
                    {{ branch.is_active == 1 ? "Active" : "Inactive" }}
                  </VChip>
                  <VChip v-if="branch.is_head_office" color="primary" size="small">
                    Head Office
                  </VChip>
                </div>
              </td>

              <td
                class="text-center pr-0"
                v-if="
                  branchPermission?.access ||
                  branchPermission?.edit ||
                  branchPermission?.delete
                "
              >
                <IconBtn
                  @click="getBranch(branch.id)"
                  v-if="branchPermission?.edit"
                >
                  <VIcon icon="tabler-edit" />
                </IconBtn>

                <IconBtn
                  v-if="branchPermission?.delete"
                  size="38"
                  color="error"
                  @click="destroyBranch(branch.id)"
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
        v-if="branches && branches.meta"
        :lastPage="branches.meta.last_page"
        :page="branches.meta.current_page"
        @update:page="getBranches"
        :itemsPerPage="branches.meta.per_page"
        :totalItems="branches.meta.total"
      />
    </v-card>
  </div>
</template>

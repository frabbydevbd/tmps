<script setup>
import { useCommonStore } from "@/store/Common.js";
import { usePermissionStore } from "@/store/Permission.js";
import { useDesignationStore } from "@/store/features/organization/Designation.js";
import { onMounted } from "vue";

const permission = usePermissionStore();
const designationPermission = computed(
  () => permission.getPermission.designation,
);

const designationStore = useDesignationStore();
const designations = computed(() => designationStore.getDesignations);
const search = designationStore.search;

const commonStore = useCommonStore();
const companies = computed(() => commonStore.getActiveCompanies);

const getDesignations = (page) => {
  search.page = page == null ? search.page : page;
  designationStore.get();
};

const getDesignation = (id) => {
  designationStore.edit(id);
  designationStore.isDialogVisible = true;
};

const destroyDesignation = async (id) => {
  designationStore.destroy(id);
};

const dialog = async (status) => {
  designationStore.isDialogVisible = status;
};

const searchData = debounce(() => {
  search.page = 1;
  getDesignations();
}, 1000);

onMounted(() => {
  getDesignations();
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
    <PageHeader title="Designations" subtitle="Job titles used across the organization.">
      <VBtn v-if="designationPermission?.create" density="compact" prepend-icon="tabler-plus" @click="dialog(true)">New designation</VBtn>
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
      <div class="w-full text-center mb-2" v-if="designationStore.isLoading">
        <VProgressCircular :size="40" color="primary" indeterminate />
      </div>
      <VTable class="text-no-wrap" v-else>
        <thead>
          <tr>
            <th class="text-uppercase">#</th>
            <th class="text-uppercase">Designation Info.</th>
            <th class="text-uppercase">Company</th>
            <th class="text-uppercase">Create Info</th>
            <th class="text-uppercase text-center">Status</th>
            <th
              class="text-uppercase text-center"
              v-if="designationPermission?.edit || designationPermission?.delete"
            >
              Action
            </th>
          </tr>
        </thead>
        <tbody>
          <template v-if="designations?.data?.length">
            <tr v-for="(designation, index) in designations?.data" :key="index">
              <td>
                <b>{{ designations.meta.from + index }}</b>
              </td>
              <td class="py-2 pr-0" style="word-break: break-all">
                <p class="mb-0">
                  <b>{{ designation.name }}</b>
                </p>
                <p class="mb-0">
                  <span
                    v-if="designation?.code"
                    class="text-sm text-medium-emphasis"
                  >
                    {{ designation.code }}
                  </span>
                </p>
              </td>
              <td>
                <p
                  v-if="designation?.company?.name"
                  class="mb-0 d-flex align-center gap-1"
                >
                  <VIcon icon="tabler-building" size="16" />
                  {{ designation?.company?.name }}
                </p>
              </td>
              <td>
                <UserInfoCard
                  :user="designation?.createdBy"
                  :time="designation?.created_at"
                />
              </td>
              <td class="text-center">
                <VChip
                  :color="designation.is_active == 1 ? 'success' : 'error'"
                  size="small"
                  :class="designation.is_active == 1 ? 'px-4' : ''"
                >
                  {{ designation.is_active == 1 ? "Active" : "Inactive" }}
                </VChip>
              </td>

              <td
                class="text-center pr-0"
                v-if="
                  designationPermission?.access ||
                  designationPermission?.edit ||
                  designationPermission?.delete
                "
              >
                <IconBtn
                  @click="getDesignation(designation.id)"
                  v-if="designationPermission?.edit"
                >
                  <VIcon icon="tabler-edit" />
                </IconBtn>

                <IconBtn
                  v-if="designationPermission?.delete"
                  size="38"
                  color="error"
                  @click="destroyDesignation(designation.id)"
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
        v-if="designations && designations.meta"
        :lastPage="designations.meta.last_page"
        :page="designations.meta.current_page"
        @update:page="getDesignations"
        :itemsPerPage="designations.meta.per_page"
        :totalItems="designations.meta.total"
      />
    </v-card>
  </div>
</template>

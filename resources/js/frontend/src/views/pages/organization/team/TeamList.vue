<script setup>
import { useCommonStore } from "@/store/Common.js";
import { usePermissionStore } from "@/store/Permission.js";
import { useTeamStore } from "@/store/features/organization/Team.js";
import { onMounted } from "vue";

const permission = usePermissionStore();
const teamPermission = computed(() => permission.getPermission.team);

const teamStore = useTeamStore();
const teams = computed(() => teamStore.getTeams);
const search = teamStore.search;

const commonStore = useCommonStore();
const companies = computed(() => commonStore.getActiveCompanies);
const branches = computed(() =>
  commonStore.getActiveBranches.filter(
    (branch) => !search.company_id || branch.company_id === search.company_id,
  ),
);
const departments = computed(() =>
  commonStore.getActiveDepartments.filter(
    (department) =>
      !search.company_id || department.company_id === search.company_id,
  ),
);

const getTeams = (page) => {
  search.page = page == null ? search.page : page;
  teamStore.get();
};

const getTeam = (id) => {
  teamStore.edit(id);
  teamStore.isDialogVisible = true;
};

const destroyTeam = async (id) => {
  teamStore.destroy(id);
};

const dialog = async (status) => {
  teamStore.isDialogVisible = status;
};

const searchData = debounce(() => {
  search.page = 1;
  getTeams();
}, 1000);

onMounted(() => {
  getTeams();
  commonStore.fetchActiveCompanies();
  commonStore.fetchActiveBranches();
  commonStore.fetchActiveDepartments();
});

watch(
  [
    () => search.search_data,
    () => search.company_id,
    () => search.branch_id,
    () => search.department_id,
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
          <v-col cols="12" md="4">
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
          <v-col cols="12" md="4">
            <AppAutocomplete
              v-model="search.department_id"
              placeholder="Select department"
              clearable
              clear-icon="tabler-x"
              :items="departments"
              item-title="name"
              item-value="id"
            />
          </v-col>
          <v-col cols="12" md="4">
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
    <PageHeader title="Teams" subtitle="Teams inside departments and their leads.">
      <VBtn v-if="teamPermission?.create" density="compact" prepend-icon="tabler-plus" @click="dialog(true)">New team</VBtn>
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
      <div class="w-full text-center mb-2" v-if="teamStore.isLoading">
        <VProgressCircular :size="40" color="primary" indeterminate />
      </div>
      <VTable class="text-no-wrap" v-else>
        <thead>
          <tr>
            <th class="text-uppercase">#</th>
            <th class="text-uppercase">Team Info.</th>
            <th class="text-uppercase">Company / Branch / Department</th>
            <th class="text-uppercase">Create Info</th>
            <th class="text-uppercase text-center">Status</th>
            <th
              class="text-uppercase text-center"
              v-if="teamPermission?.edit || teamPermission?.delete"
            >
              Action
            </th>
          </tr>
        </thead>
        <tbody>
          <template v-if="teams?.data?.length">
            <tr v-for="(team, index) in teams?.data" :key="index">
              <td>
                <b>{{ teams.meta.from + index }}</b>
              </td>
              <td class="py-2 pr-0" style="word-break: break-all">
                <p class="mb-0">
                  <b>{{ team.name }}</b>
                </p>
                <p class="mb-0">
                  <span
                    v-if="team?.code"
                    class="text-sm text-medium-emphasis"
                  >
                    {{ team.code }}
                  </span>
                </p>
              </td>
              <td>
                <p
                  v-if="team?.company?.name"
                  class="mb-0 d-flex align-center gap-1"
                >
                  <VIcon icon="tabler-building" size="16" />
                  {{ team?.company?.name }}
                </p>
                <p
                  v-if="team?.branch?.name"
                  class="mb-0 d-flex align-center gap-1"
                >
                  <VIcon icon="tabler-building-store" size="16" />
                  {{ team?.branch?.name }}
                </p>
                <p
                  v-if="team?.department?.name"
                  class="mb-0 d-flex align-center gap-1"
                >
                  <VIcon icon="tabler-sitemap" size="16" />
                  {{ team?.department?.name }}
                </p>
              </td>
              <td>
                <UserInfoCard
                  :user="team?.createdBy"
                  :time="team?.created_at"
                />
              </td>
              <td class="text-center">
                <VChip
                  :color="team.is_active == 1 ? 'success' : 'error'"
                  size="small"
                  :class="team.is_active == 1 ? 'px-4' : ''"
                >
                  {{ team.is_active == 1 ? "Active" : "Inactive" }}
                </VChip>
              </td>

              <td
                class="text-center pr-0"
                v-if="
                  teamPermission?.access ||
                  teamPermission?.edit ||
                  teamPermission?.delete
                "
              >
                <IconBtn @click="getTeam(team.id)" v-if="teamPermission?.edit">
                  <VIcon icon="tabler-edit" />
                </IconBtn>

                <IconBtn
                  v-if="teamPermission?.delete"
                  size="38"
                  color="error"
                  @click="destroyTeam(team.id)"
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
        v-if="teams && teams.meta"
        :lastPage="teams.meta.last_page"
        :page="teams.meta.current_page"
        @update:page="getTeams"
        :itemsPerPage="teams.meta.per_page"
        :totalItems="teams.meta.total"
      />
    </v-card>
  </div>
</template>

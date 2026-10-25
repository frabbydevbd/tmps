<script setup>
import { DECISION_STATUSES, decisionStatus, localDate, shortDate } from "@/views/pages/meeting/meeting/meetingDisplay.js";
import { formatDate } from "@/views/pages/task/task/taskDisplay.js";

/**
 * Every decision from meetings the user can see, newest first, with where
 * it was made and whether it has been carried out.
 */
const search = reactive({ search_data: "", status: null, page: 1, paginate: 25 });
const decisions = ref({ data: [], meta: null });
const isLoading = ref(false);
const statusItems = DECISION_STATUSES.map((item) => ({ value: item.value, title: item.title }));

const load = async () => {
  isLoading.value = true;
  try {
    decisions.value = await $api("/meeting/decisions", {
      query: {
        search_data: search.search_data || undefined,
        "status[]": search.status || undefined,
        page: search.page,
        paginate: search.paginate,
      },
    });
  } finally {
    isLoading.value = false;
  }
};
const reload = debounce(() => {
  search.page = 1;
  load();
}, 500);
watch(() => [search.search_data, search.status], reload);
onMounted(load);
</script>

<template>
  <div>
    <PageHeader title="Decision log" :subtitle="decisions.meta ? `${decisions.meta.total} decisions from meetings you can see` : 'Decisions from meetings you can see'" />
    <VCard class="mb-3">
      <VCardText class="filter-bar">
        <div class="d-flex flex-wrap align-center gap-2">
          <AppTextField v-model="search.search_data" class="filter-search" density="compact" clearable prepend-inner-icon="tabler-search" placeholder="Search decisions" />
          <FacetMenu v-model="search.status" label="Status" all-label="Any" :items="statusItems" />
        </div>
      </VCardText>
    </VCard>
    <VCard>
      <VProgressLinear v-if="isLoading" indeterminate color="primary" height="2" />
      <VTable v-if="decisions.data.length">
        <thead>
          <tr>
            <th>Decision</th>
            <th>Meeting</th>
            <th>Owner</th>
            <th>Carried out by</th>
            <th>Status</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="decision in decisions.data" :key="decision.id">
            <td class="py-3">
              <div class="font-weight-medium text-high-emphasis">{{ decision.statement }}</div>
              <div v-if="decision.rationale" class="text-body-2 text-medium-emphasis">{{ decision.rationale }}</div>
              <div class="text-caption text-medium-emphasis">{{ formatDate(decision.decided_on) }}</div>
            </td>
            <td>
              <RouterLink :to="{ name: 'meeting-meeting-id', params: { id: decision.meeting.id } }" class="text-body-2">{{ decision.meeting.title }}</RouterLink>
              <div class="text-caption text-medium-emphasis">
                <span class="font-mono">{{ decision.meeting.code }}</span> · {{ shortDate(localDate(decision.meeting.starts_at)) }}
                <template v-if="decision.meeting.project"> · {{ decision.meeting.project.code }}</template>
              </div>
            </td>
            <td class="text-body-2">{{ decision.owner?.name ?? "—" }}</td>
            <td>
              <template v-if="decision.task">
                <RouterLink v-if="decision.task.id" :to="{ name: 'task-task-id', params: { id: decision.task.id } }" class="font-mono text-body-2">{{ decision.task.code }}</RouterLink>
                <span v-else class="font-mono text-body-2">{{ decision.task.code }}</span>
                <div v-if="decision.task.status" class="text-caption" :style="{ color: decision.task.status.color }">{{ decision.task.status.name }}</div>
              </template>
              <span v-else class="text-disabled">—</span>
            </td>
            <td>
              <VChip size="small" variant="tonal" :color="decisionStatus(decision.status.value).color" :prepend-icon="decisionStatus(decision.status.value).icon">{{ decision.status.label }}</VChip>
            </td>
          </tr>
        </tbody>
      </VTable>
      <div v-else-if="!isLoading" class="text-center pa-10">
        <VIcon icon="tabler-gavel" size="32" class="text-disabled mb-2" />
        <div class="text-body-2 text-medium-emphasis">No decisions found.</div>
      </div>
      <TablePagination
        v-if="decisions.meta && decisions.data.length"
        :last-page="decisions.meta.last_page"
        :page="decisions.meta.current_page"
        :items-per-page="decisions.meta.per_page"
        :total-items="decisions.meta.total"
        @update:page="(page) => { search.page = page; load(); }"
      />
    </VCard>
  </div>
</template>

<style scoped>
.filter-search {
  flex: 1 1 8rem;
  min-inline-size: 0;
}
</style>

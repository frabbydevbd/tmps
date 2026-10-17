<script setup>
import { usePermissionStore } from "@/store/Permission.js";
import {
  TASK_STATUS_CATEGORIES,
  useTaskStatusStore,
} from "@/store/features/task/TaskStatus.js";
import TaskStatusForm from "@/views/pages/task/task-status/TaskStatusForm.vue";
import { onMounted } from "vue";

const permission = usePermissionStore();
const taskStatusPermission = computed(
  () => permission.getPermission.taskStatus,
);

const taskStatusStore = useTaskStatusStore();
const taskStatuses = computed(() => taskStatusStore.getTaskStatuses);
const search = taskStatusStore.search;

const getTaskStatuses = (page) => {
  search.page = page == null ? search.page : page;
  taskStatusStore.get();
};

const searchData = debounce(() => {
  search.page = 1;
  getTaskStatuses();
}, 800);

onMounted(() => {
  getTaskStatuses();
  taskStatusStore.fetchActive();
});

watch(
  [() => search.search_data, () => search.category, () => search.is_active],
  () => searchData(),
);

const CATEGORY_STYLE = {
  todo: { color: "secondary", icon: "tabler-circle-dashed" },
  in_progress: { color: "info", icon: "tabler-progress" },
  review: { color: "warning", icon: "tabler-eye-check" },
  done: { color: "success", icon: "tabler-circle-check" },
  cancelled: { color: "error", icon: "tabler-circle-x" },
};
</script>

<template>
  <div>
    <VCard>
      <VCardText class="d-flex flex-wrap align-center gap-4">
        <div>
          <h5 class="text-h5">Task statuses</h5>
          <div class="text-body-2 text-medium-emphasis">
            Define the workflow every task moves through.
          </div>
        </div>
        <VSpacer />
        <VBtn
          v-if="taskStatusPermission?.create"
          prepend-icon="tabler-plus"
          @click="taskStatusStore.isDialogVisible = true"
        >
          New status
        </VBtn>
      </VCardText>
      <VDivider />

      <VCardText class="pb-0">
        <VAlert type="info" variant="tonal" icon="tabler-route">
          New tasks start in the <b>default</b> status. Moving into a <b>Done</b>
          status sets the completion time; <b>Cancelled</b> and reopening ask for a
          reason. Leave "Allowed next" empty to allow moves to any active status.
        </VAlert>
      </VCardText>

      <VCardText class="d-flex flex-wrap gap-3">
        <div style="inline-size: 16rem">
          <AppTextField
            v-model="search.search_data"
            clearable
            prepend-inner-icon="tabler-search"
            placeholder="Search statuses"
          />
        </div>
        <div style="inline-size: 11rem">
          <AppSelect
            v-model="search.category"
            placeholder="Any category"
            clearable
            :items="TASK_STATUS_CATEGORIES"
          />
        </div>
        <div style="inline-size: 12rem">
          <AppSelect
            v-model="search.is_active"
            placeholder="Active and inactive"
            clearable
            :items="[
              { value: 1, title: 'Active' },
              { value: 2, title: 'Inactive' },
            ]"
          />
        </div>
      </VCardText>
      <VDivider />

      <VSkeletonLoader
        v-if="taskStatusStore.isLoading && !taskStatuses?.data"
        type="table-row@5"
      />
      <VTable v-else class="text-no-wrap">
        <thead>
          <tr>
            <th>Status</th>
            <th>Category</th>
            <th>Allowed next</th>
            <th class="text-center">Active</th>
            <th
              v-if="taskStatusPermission?.edit || taskStatusPermission?.delete"
              class="text-end"
            >
              Actions
            </th>
          </tr>
        </thead>
        <tbody>
          <template v-if="taskStatuses?.data?.length">
            <tr v-for="status in taskStatuses.data" :key="status.id">
              <td class="py-3">
                <div class="d-flex align-center gap-2">
                  <VIcon icon="tabler-circle-filled" :color="status.color" size="12" />
                  <span class="font-weight-medium text-high-emphasis">{{ status.name }}</span>
                  <VChip v-if="status.is_default" size="x-small" color="primary" variant="tonal">
                    Default
                  </VChip>
                </div>
                <div v-if="status.description" class="text-body-2 text-medium-emphasis text-wrap">
                  {{ status.description }}
                </div>
              </td>
              <td>
                <VChip
                  size="small"
                  variant="tonal"
                  :color="CATEGORY_STYLE[status.category]?.color"
                  :prepend-icon="CATEGORY_STYLE[status.category]?.icon"
                >
                  {{ status.category_label }}
                </VChip>
              </td>
              <td>
                <span v-if="!status.next_statuses?.length" class="text-disabled">
                  Any active status
                </span>
                <div v-else class="d-flex flex-wrap align-center gap-1">
                  <VIcon icon="tabler-arrow-right" size="16" class="text-medium-emphasis" />
                  <VChip
                    v-for="next in status.next_statuses"
                    :key="next.id"
                    size="small"
                    variant="outlined"
                  >
                    <VIcon icon="tabler-circle-filled" :color="next.color" size="8" start />
                    {{ next.name }}
                  </VChip>
                </div>
              </td>
              <td class="text-center">
                <VIcon
                  :icon="status.is_active ? 'tabler-circle-check-filled' : 'tabler-circle-minus'"
                  :color="status.is_active ? 'success' : 'secondary'"
                />
              </td>
              <td
                v-if="taskStatusPermission?.edit || taskStatusPermission?.delete"
                class="text-end"
              >
                <IconBtn
                  v-if="taskStatusPermission?.edit"
                  @click="taskStatusStore.edit(status.id)"
                >
                  <VIcon icon="tabler-edit" />
                  <VTooltip activator="parent">Edit</VTooltip>
                </IconBtn>
                <IconBtn
                  v-if="taskStatusPermission?.delete && !status.is_default"
                  color="error"
                  @click="taskStatusStore.destroy(status.id)"
                >
                  <VIcon icon="tabler-trash" />
                  <VTooltip activator="parent">Delete (only if unused)</VTooltip>
                </IconBtn>
              </td>
            </tr>
          </template>
          <tr v-else>
            <td colspan="5" class="text-center pa-8 text-medium-emphasis">
              No statuses match these filters.
            </td>
          </tr>
        </tbody>
      </VTable>
      <table-pagination
        v-if="taskStatuses?.meta && taskStatuses?.data?.length"
        :last-page="taskStatuses.meta.last_page"
        :page="taskStatuses.meta.current_page"
        :items-per-page="taskStatuses.meta.per_page"
        :total-items="taskStatuses.meta.total"
        @update:page="getTaskStatuses"
      />
    </VCard>
    <TaskStatusForm />
  </div>
</template>

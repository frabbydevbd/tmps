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
</script>

<template>
  <v-card>
    <VCardText class="d-flex flex-wrap py-4 gap-4">
      <v-card-title class="pa-0">Task Statuses</v-card-title>
      <VSpacer />
      <div class="d-flex align-center flex-wrap gap-2">
        <div style="inline-size: 15rem">
          <AppTextField
            v-model="search.search_data"
            clearable
            placeholder="Search"
          />
        </div>
        <v-select
          v-model="search.category"
          placeholder="Category"
          clearable
          clear-icon="tabler-x"
          :items="TASK_STATUS_CATEGORIES"
          style="inline-size: 10rem"
        />
        <v-select
          v-model="search.is_active"
          placeholder="Status"
          clearable
          clear-icon="tabler-x"
          :items="[
            { value: 1, title: 'Active' },
            { value: 2, title: 'Inactive' },
          ]"
          style="inline-size: 9rem"
        />
        <VBtn
          v-if="taskStatusPermission?.create"
          @click="taskStatusStore.isDialogVisible = true"
        >
          Create
        </VBtn>
      </div>
    </VCardText>

    <div v-if="taskStatusStore.isLoading" class="text-center mb-2">
      <VProgressCircular :size="40" color="primary" indeterminate />
    </div>
    <VTable v-else class="text-no-wrap">
      <thead>
        <tr>
          <th class="text-uppercase">#</th>
          <th class="text-uppercase">Name</th>
          <th class="text-uppercase">Category</th>
          <th class="text-uppercase">Allowed Next</th>
          <th class="text-uppercase text-center">Status</th>
          <th
            v-if="taskStatusPermission?.edit || taskStatusPermission?.delete"
            class="text-uppercase text-center"
          >
            Action
          </th>
        </tr>
      </thead>
      <tbody>
        <template v-if="taskStatuses?.data?.length">
          <tr v-for="(status, index) in taskStatuses.data" :key="status.id">
            <td>{{ taskStatuses.meta.from + index }}</td>
            <td>
              <div class="d-flex align-center gap-2">
                <VAvatar :color="status.color" size="12" />
                <b>{{ status.name }}</b>
                <VChip v-if="status.is_default" size="x-small" color="primary">
                  Default
                </VChip>
              </div>
            </td>
            <td>{{ status.category_label }}</td>
            <td>
              <span v-if="!status.next_statuses?.length" class="text-disabled">
                Any active status
              </span>
              <VChip
                v-for="next in status.next_statuses"
                :key="next.id"
                size="x-small"
                class="me-1"
              >
                {{ next.name }}
              </VChip>
            </td>
            <td class="text-center">
              <VChip :color="status.is_active ? 'success' : 'error'" size="small">
                {{ status.is_active ? "Active" : "Inactive" }}
              </VChip>
            </td>
            <td
              v-if="taskStatusPermission?.edit || taskStatusPermission?.delete"
              class="text-center"
            >
              <IconBtn
                v-if="taskStatusPermission?.edit"
                @click="taskStatusStore.edit(status.id)"
              >
                <VIcon icon="tabler-edit" />
              </IconBtn>
              <IconBtn
                v-if="taskStatusPermission?.delete && !status.is_default"
                color="error"
                @click="taskStatusStore.destroy(status.id)"
              >
                <VIcon icon="tabler-trash" size="20" />
              </IconBtn>
            </td>
          </tr>
        </template>
        <tr v-else>
          <td colspan="6" class="text-center">
            <h4 style="color: #d9ba81">No data available!</h4>
          </td>
        </tr>
      </tbody>
    </VTable>
    <table-pagination
      v-if="taskStatuses?.meta"
      :last-page="taskStatuses.meta.last_page"
      :page="taskStatuses.meta.current_page"
      :items-per-page="taskStatuses.meta.per_page"
      :total-items="taskStatuses.meta.total"
      @update:page="getTaskStatuses"
    />
    <TaskStatusForm />
  </v-card>
</template>

<script setup>
import { useCommonStore } from "@/store/Common.js";
import { usePermissionStore } from "@/store/Permission.js";
import {
  TASK_PRIORITIES,
  priorityColor,
  useTaskStore,
} from "@/store/features/task/Task.js";
import { useTaskStatusStore } from "@/store/features/task/TaskStatus.js";
import TaskForm from "@/views/pages/task/task/TaskForm.vue";
import { onMounted } from "vue";

const permission = usePermissionStore();
const taskPermission = computed(() => permission.getPermission.task);

const taskStore = useTaskStore();
const tasks = computed(() => taskStore.getTasks);
const search = taskStore.search;

const taskStatusStore = useTaskStatusStore();
const statuses = computed(() => taskStatusStore.getActiveTaskStatuses);

const commonStore = useCommonStore();
const companies = computed(() => commonStore.getActiveCompanies);

const sortOptions = [
  { value: null, title: "Newest first" },
  { value: "due_date:asc", title: "Due date (soonest)" },
  { value: "priority:desc", title: "Priority (highest)" },
  { value: "updated_at:desc", title: "Recently updated" },
];
const sort = ref(
  search.sort_by ? `${search.sort_by}:${search.sort_direction}` : null,
);

const getTasks = (page) => {
  search.page = page == null ? search.page : page;
  taskStore.get();
};

const searchData = debounce(() => {
  search.page = 1;
  getTasks();
}, 800);

watch(sort, (value) => {
  const [sortBy, direction] = value ? value.split(":") : [null, null];
  search.sort_by = sortBy;
  search.sort_direction = direction;
});

watch(
  [
    () => search.search_data,
    () => search.company_id,
    () => search.task_status_id,
    () => search.priority,
    () => search.overdue,
    () => search.archived,
    () => search.sort_by,
    () => search.sort_direction,
    () => search.paginate,
  ],
  () => searchData(),
);

onMounted(() => {
  getTasks();
  taskStatusStore.fetchActive();
  commonStore.fetchActiveCompanies();
});
</script>

<template>
  <div>
    <v-card class="mb-4">
      <v-card-text>
        <v-row>
          <v-col cols="12" md="3">
            <AppAutocomplete
              v-model="search.company_id"
              placeholder="Company"
              clearable
              clear-icon="tabler-x"
              :items="companies"
              item-title="name"
              item-value="id"
            />
          </v-col>
          <v-col cols="12" md="3">
            <AppSelect
              v-model="search.task_status_id"
              placeholder="Status"
              clearable
              clear-icon="tabler-x"
              :items="statuses"
              item-title="name"
              item-value="id"
            />
          </v-col>
          <v-col cols="12" md="2">
            <AppSelect
              v-model="search.priority"
              placeholder="Priority"
              clearable
              clear-icon="tabler-x"
              :items="TASK_PRIORITIES"
            />
          </v-col>
          <v-col cols="12" md="2">
            <AppSelect
              v-model="search.archived"
              placeholder="Active tasks"
              clearable
              clear-icon="tabler-x"
              :items="[
                { value: 'with', title: 'Active + archived' },
                { value: 'only', title: 'Archived only' },
              ]"
            />
          </v-col>
          <v-col cols="12" md="2" class="d-flex align-center">
            <VCheckbox
              v-model="search.overdue"
              :true-value="1"
              :false-value="null"
              label="Overdue only"
              hide-details
            />
          </v-col>
        </v-row>
      </v-card-text>
    </v-card>

    <v-card>
      <VCardText class="d-flex flex-wrap py-4 gap-4">
        <v-card-title class="pa-0">Tasks</v-card-title>
        <VSpacer />
        <div class="d-flex align-center flex-wrap gap-2">
          <div style="inline-size: 16rem">
            <AppTextField
              v-model="search.search_data"
              clearable
              placeholder="Search title or code"
            />
          </div>
          <v-select v-model="sort" :items="sortOptions" style="inline-size: 12rem" />
          <v-select
            v-model="search.paginate"
            :items="[10, 25, 50, 100]"
            style="inline-size: 6rem"
          />
          <VBtn v-if="taskPermission?.create" @click="taskStore.create()">
            Create
          </VBtn>
        </div>
      </VCardText>

      <div v-if="taskStore.isLoading" class="text-center mb-2">
        <VProgressCircular :size="40" color="primary" indeterminate />
      </div>
      <VTable v-else class="text-no-wrap">
        <thead>
          <tr>
            <th class="text-uppercase">Task</th>
            <th class="text-uppercase">Status</th>
            <th class="text-uppercase">Priority</th>
            <th class="text-uppercase">Assignee</th>
            <th class="text-uppercase">Due</th>
            <th class="text-uppercase text-center">Subtasks</th>
            <th class="text-uppercase text-center">Action</th>
          </tr>
        </thead>
        <tbody>
          <template v-if="tasks?.data?.length">
            <tr v-for="task in tasks.data" :key="task.id">
              <td class="py-2" style="max-inline-size: 26rem; white-space: normal">
                <RouterLink
                  :to="{ name: 'task-task-id', params: { id: task.id } }"
                  class="font-weight-medium"
                >
                  {{ task.title }}
                </RouterLink>
                <div class="text-sm text-medium-emphasis">
                  {{ task.code }}
                  <span v-if="task.parent"> · in {{ task.parent.code }}</span>
                  <span v-if="task.company"> · {{ task.company.name }}</span>
                  <VChip v-if="task.archived_at" size="x-small" class="ms-1">
                    Archived
                  </VChip>
                </div>
              </td>
              <td>
                <VChip size="small" :color="task.status?.color" variant="tonal">
                  {{ task.status?.name }}
                </VChip>
              </td>
              <td>
                <VChip size="small" :color="priorityColor(task.priority?.value)">
                  {{ task.priority?.label }}
                </VChip>
              </td>
              <td>
                <span v-if="task.assignee">{{ task.assignee.name }}</span>
                <span v-else class="text-disabled">Unassigned</span>
              </td>
              <td :class="{ 'text-error font-weight-medium': task.is_overdue }">
                {{ task.due_date ?? "—" }}
              </td>
              <td class="text-center">
                <span v-if="task.subtasks_count">
                  {{ task.subtasks_count - task.open_subtasks_count }}/{{
                    task.subtasks_count
                  }}
                </span>
                <span v-else class="text-disabled">—</span>
              </td>
              <td class="text-center">
                <IconBtn :to="{ name: 'task-task-id', params: { id: task.id } }">
                  <VIcon icon="tabler-eye" />
                </IconBtn>
                <IconBtn
                  v-if="taskPermission?.edit && !task.archived_at"
                  @click="taskStore.edit(task.id)"
                >
                  <VIcon icon="tabler-edit" />
                </IconBtn>
                <IconBtn
                  v-if="taskPermission?.delete && !task.archived_at"
                  color="error"
                  @click="taskStore.archive(task)"
                >
                  <VIcon icon="tabler-archive" size="20" />
                </IconBtn>
                <IconBtn
                  v-if="taskPermission?.delete && task.archived_at"
                  color="success"
                  @click="taskStore.restore(task)"
                >
                  <VIcon icon="tabler-restore" size="20" />
                </IconBtn>
              </td>
            </tr>
          </template>
          <tr v-else>
            <td colspan="7" class="text-center">
              <h4 style="color: #d9ba81">No tasks found.</h4>
            </td>
          </tr>
        </tbody>
      </VTable>
      <table-pagination
        v-if="tasks?.meta"
        :last-page="tasks.meta.last_page"
        :page="tasks.meta.current_page"
        :items-per-page="tasks.meta.per_page"
        :total-items="tasks.meta.total"
        @update:page="getTasks"
      />
    </v-card>
    <TaskForm />
  </div>
</template>

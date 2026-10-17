<script setup>
import { useCommonStore } from "@/store/Common.js";
import { usePermissionStore } from "@/store/Permission.js";
import { priorityColor } from "@/store/features/task/Task.js";
import { useTaskTemplateStore } from "@/store/features/task/TaskTemplate.js";
import TaskTemplateForm from "@/views/pages/task/task-template/TaskTemplateForm.vue";
import { formatEstimate } from "@/views/pages/task/task/taskDisplay.js";

const permission = usePermissionStore();
const templatePermission = computed(() => permission.getPermission.taskTemplate);

const templateStore = useTaskTemplateStore();
const templates = computed(() => templateStore.getTemplates);
const search = templateStore.search;

const commonStore = useCommonStore();
const companies = computed(() => commonStore.getActiveCompanies);

const getTemplates = (page) => {
  search.page = page == null ? search.page : page;
  templateStore.get();
};
const searchData = debounce(() => {
  search.page = 1;
  getTemplates();
}, 500);

watch([() => search.search_data, () => search.company_id, () => search.is_active], () => searchData());

onMounted(() => {
  getTemplates();
  commonStore.fetchActiveCompanies();
});
</script>

<template>
  <div>
    <VCard>
      <VCardText class="d-flex flex-wrap align-center gap-4">
        <div>
          <h5 class="text-h5">Task templates</h5>
          <div class="text-body-2 text-medium-emphasis">
            Reusable blueprints for recurring kinds of work, with checklists and subtasks.
          </div>
        </div>
        <VSpacer />
        <VBtn v-if="templatePermission?.create" prepend-icon="tabler-plus" @click="templateStore.create()">
          New template
        </VBtn>
      </VCardText>
      <VDivider />

      <VCardText class="d-flex flex-wrap gap-3">
        <div style="inline-size: 16rem">
          <AppTextField v-model="search.search_data" clearable prepend-inner-icon="tabler-search" placeholder="Search templates" />
        </div>
        <div style="inline-size: 14rem">
          <AppAutocomplete
            v-model="search.company_id"
            placeholder="Any company"
            clearable
            :items="companies"
            item-title="name"
            item-value="id"
          />
        </div>
        <div style="inline-size: 12rem">
          <AppSelect
            v-model="search.is_active"
            placeholder="Active and inactive"
            clearable
            :items="[{ value: 1, title: 'Active' }, { value: 2, title: 'Inactive' }]"
          />
        </div>
      </VCardText>
      <VDivider />

      <VSkeletonLoader v-if="templateStore.isLoading && !templates?.data" type="table-row@4" />
      <div v-else-if="!templates?.data?.length" class="text-center pa-10">
        <VAvatar color="primary" variant="tonal" size="64" class="mb-4">
          <VIcon icon="tabler-template" size="32" />
        </VAvatar>
        <h5 class="text-h5 mb-1">No templates yet</h5>
        <p class="text-medium-emphasis mb-4">
          Create one here, or open any task and choose "Save as template".
        </p>
      </div>
      <VTable v-else class="text-no-wrap">
        <thead>
          <tr>
            <th>Template</th>
            <th>Creates</th>
            <th>Includes</th>
            <th>Available to</th>
            <th class="text-center">Active</th>
            <th v-if="templatePermission?.edit || templatePermission?.delete" class="text-end">Actions</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="template in templates.data" :key="template.id">
            <td class="py-3" style="white-space: normal; max-inline-size: 22rem">
              <div class="font-weight-medium text-high-emphasis">{{ template.name }}</div>
              <div v-if="template.description" class="text-body-2 text-medium-emphasis">{{ template.description }}</div>
            </td>
            <td style="white-space: normal; max-inline-size: 18rem">
              <div>{{ template.task_title }}</div>
              <div class="d-flex flex-wrap align-center gap-x-2 text-caption text-medium-emphasis text-no-wrap">
                <VIcon icon="tabler-flag" :color="priorityColor(template.priority?.value)" size="14" />
                {{ template.priority?.label }}
                <span v-if="template.estimate_minutes">· {{ formatEstimate(template.estimate_minutes) }}</span>
                <span v-if="template.due_in_days !== null">· due in {{ template.due_in_days }}d</span>
              </div>
            </td>
            <td>
              <div class="d-flex flex-wrap gap-1">
                <VChip size="x-small" variant="tonal" prepend-icon="tabler-list-check">
                  {{ template.checklist?.length ?? 0 }} {{ template.checklist?.length === 1 ? "item" : "items" }}
                </VChip>
                <VChip size="x-small" variant="tonal" prepend-icon="tabler-subtask">
                  {{ template.subtasks?.length ?? 0 }} {{ template.subtasks?.length === 1 ? "subtask" : "subtasks" }}
                </VChip>
                <VChip v-for="tag in template.tags" :key="tag" size="x-small" variant="outlined">{{ tag }}</VChip>
              </div>
            </td>
            <td>
              <span v-if="template.company">{{ template.company.name }}</span>
              <VChip v-else size="small" variant="outlined" prepend-icon="tabler-world">Shared</VChip>
            </td>
            <td class="text-center">
              <VIcon
                :icon="template.is_active ? 'tabler-circle-check-filled' : 'tabler-circle-minus'"
                :color="template.is_active ? 'success' : 'secondary'"
              />
            </td>
            <td v-if="templatePermission?.edit || templatePermission?.delete" class="text-end">
              <IconBtn v-if="templatePermission?.edit" @click="templateStore.edit(template.id)">
                <VIcon icon="tabler-edit" />
                <VTooltip activator="parent">Edit</VTooltip>
              </IconBtn>
              <IconBtn v-if="templatePermission?.delete" color="error" @click="templateStore.destroy(template.id)">
                <VIcon icon="tabler-trash" />
                <VTooltip activator="parent">Delete (only if never used)</VTooltip>
              </IconBtn>
            </td>
          </tr>
        </tbody>
      </VTable>
      <table-pagination
        v-if="templates?.meta && templates?.data?.length"
        :last-page="templates.meta.last_page"
        :page="templates.meta.current_page"
        :items-per-page="templates.meta.per_page"
        :total-items="templates.meta.total"
        @update:page="getTemplates"
      />
    </VCard>
    <TaskTemplateForm />
  </div>
</template>

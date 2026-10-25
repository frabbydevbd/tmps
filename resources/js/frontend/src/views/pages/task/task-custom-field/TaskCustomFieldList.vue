<script setup>
import { usePermissionStore } from "@/store/Permission.js";
import { customFieldType, useTaskCustomFieldStore } from "@/store/features/task/TaskCustomField.js";
import TaskCustomFieldForm from "@/views/pages/task/task-custom-field/TaskCustomFieldForm.vue";

const permission = usePermissionStore();
const fieldPermission = computed(() => permission.getPermission.taskCustomField);

const fieldStore = useTaskCustomFieldStore();
const fields = computed(() => fieldStore.getFields);
const search = fieldStore.search;

const getFields = (page) => {
  search.page = page == null ? search.page : page;
  fieldStore.get();
};

const searchData = debounce(() => {
  search.page = 1;
  getFields();
}, 800);

onMounted(() => getFields());
watch([() => search.search_data, () => search.is_active], () => searchData());
</script>

<template>
  <div>
    <PageHeader title="Task custom fields" subtitle="Extra details every task can carry, such as a ticket number or the platform it ships on.">
      <VBtn v-if="fieldPermission?.create" density="compact" prepend-icon="tabler-plus" @click="fieldStore.create()">
        New field
      </VBtn>
    </PageHeader>
    <VCard>
      <VCardText class="pb-0">
        <VAlert type="info" variant="tonal" icon="tabler-forms">
          Fields show in each task's details, where the people who manage the task fill them in. A field already used by
          tasks keeps its type; deactivate it to hide it from tasks that have no value yet.
        </VAlert>
      </VCardText>

      <VCardText class="d-flex flex-wrap gap-3">
        <div style="inline-size: 16rem">
          <AppTextField v-model="search.search_data" clearable prepend-inner-icon="tabler-search" placeholder="Search fields" />
        </div>
        <div style="inline-size: 12rem">
          <AppSelect
            v-model="search.is_active"
            placeholder="Active and inactive"
            clearable
            :items="[{ value: 1, title: 'Active' }, { value: 0, title: 'Inactive' }]"
          />
        </div>
      </VCardText>
      <VDivider />

      <VSkeletonLoader v-if="fieldStore.isLoading && !fields?.data" type="table-row@5" />
      <VTable v-else class="text-no-wrap">
        <thead>
          <tr>
            <th>Field</th>
            <th>Type</th>
            <th>Available to</th>
            <th class="text-end">Used by</th>
            <th class="text-center">Active</th>
            <th v-if="fieldPermission?.edit || fieldPermission?.delete" class="text-end">Actions</th>
          </tr>
        </thead>
        <tbody>
          <template v-if="fields?.data?.length">
            <tr v-for="field in fields.data" :key="field.id">
              <td class="py-3">
                <div class="font-weight-medium text-high-emphasis">{{ field.name }}</div>
                <div v-if="field.help_text" class="text-body-2 text-medium-emphasis text-wrap">{{ field.help_text }}</div>
              </td>
              <td>
                <div class="d-flex align-center gap-2">
                  <VIcon :icon="customFieldType(field.type).icon" size="18" class="text-medium-emphasis" />
                  {{ field.type_label }}
                </div>
                <div v-if="field.options?.length" class="text-caption text-medium-emphasis text-truncate" style="max-inline-size: 16rem">
                  {{ field.options.join(" · ") }}
                </div>
              </td>
              <td>
                <span v-if="field.company">{{ field.company.name }}</span>
                <span v-else class="text-medium-emphasis">All companies</span>
              </td>
              <td class="text-end font-mono">{{ field.values_count }} task{{ field.values_count === 1 ? "" : "s" }}</td>
              <td class="text-center">
                <VIcon
                  :icon="field.is_active ? 'tabler-circle-check-filled' : 'tabler-circle-minus'"
                  :color="field.is_active ? 'success' : 'secondary'"
                />
              </td>
              <td v-if="fieldPermission?.edit || fieldPermission?.delete" class="text-end">
                <IconBtn v-if="fieldPermission?.edit" @click="fieldStore.edit(field)">
                  <VIcon icon="tabler-edit" />
                  <VTooltip activator="parent">Edit</VTooltip>
                </IconBtn>
                <IconBtn v-if="fieldPermission?.delete && !field.values_count" color="error" @click="fieldStore.destroy(field.id)">
                  <VIcon icon="tabler-trash" />
                  <VTooltip activator="parent">Delete</VTooltip>
                </IconBtn>
              </td>
            </tr>
          </template>
          <tr v-else>
            <td colspan="6" class="text-center pa-8 text-medium-emphasis">
              {{ search.search_data || search.is_active !== null ? "No fields match these filters." : "No custom fields yet." }}
            </td>
          </tr>
        </tbody>
      </VTable>
      <TablePagination
        v-if="fields?.meta && fields?.data?.length"
        :last-page="fields.meta.last_page"
        :page="fields.meta.current_page"
        :items-per-page="fields.meta.per_page"
        :total-items="fields.meta.total"
        @update:page="getFields"
      />
    </VCard>
    <TaskCustomFieldForm />
  </div>
</template>

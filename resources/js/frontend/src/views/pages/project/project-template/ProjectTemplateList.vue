<script setup>
import { usePermissionStore } from "@/store/Permission.js";
import { formatDate } from "@/views/pages/task/task/taskDisplay.js";
import Swal from "sweetalert2";

const permission = usePermissionStore();
const templatePermission = computed(() => permission.getPermission.projectTemplate);

const templates = ref({ data: [], meta: null });
const search = reactive({ search_data: "", is_active: null, page: 1 });
const isLoading = ref(false);
const firstError = (error, fallback) => Object.values(error.data?.errors ?? {})[0]?.[0] ?? error.data?.message ?? fallback;

const load = async (page) => {
  if (page) search.page = page;
  isLoading.value = true;
  try {
    templates.value = await $api("/project/project-template", {
      query: Object.fromEntries(Object.entries(search).filter(([, value]) => value !== null && value !== "")),
    });
  } finally {
    isLoading.value = false;
  }
};
const searchData = debounce(() => load(1), 600);
watch(() => [search.search_data, search.is_active], searchData);

const isEditOpen = ref(false);
const draft = reactive({ id: null, name: "", description: "" });
const openEdit = (template) => {
  Object.assign(draft, { id: template.id, name: template.name, description: template.description ?? "" });
  isEditOpen.value = true;
};
const update = async (template, body) => {
  try {
    const response = await $api(`/project/project-template/${template.id}`, { method: "PUT", body });
    succesAlert(response.message);
    isEditOpen.value = false;
    await load();
  } catch (error) {
    errorAlert(firstError(error, "Could not save the template."));
  }
};
const remove = async (template) => {
  const result = await Swal.fire({
    title: `Delete “${template.name}”?`,
    text: "Templates already used by projects can only be deactivated.",
    icon: "warning",
    showCancelButton: true,
    confirmButtonText: "<span style='color: #ffffff'>Delete</span>",
    cancelButtonText: "<span style='color: #ffffff'>Cancel</span>",
    confirmButtonColor: "#d33",
    cancelButtonColor: "#3085d6",
  });
  if (!result.isConfirmed) return;
  try {
    const response = await $api(`/project/project-template/${template.id}`, { method: "DELETE" });
    succesAlert(response.message);
    await load();
  } catch (error) {
    errorAlert(firstError(error, "Could not delete the template."));
  }
};

onMounted(() => load());
</script>

<template>
  <div>
    <PageHeader title="Project templates" subtitle="Reusable plans: milestones, deliverables and tasks with dates counted from the start." />
    <VCard>
      <VCardText class="pb-0">
        <VAlert type="info" variant="tonal" icon="tabler-template">
          Save a template from a project's <b>Settings → Reuse this plan</b>, then pick it when creating a project.
          Templates never hold people or money.
        </VAlert>
      </VCardText>
      <VCardText class="d-flex flex-wrap gap-3">
        <div style="inline-size: 16rem">
          <AppTextField v-model="search.search_data" clearable prepend-inner-icon="tabler-search" placeholder="Search templates" />
        </div>
        <div style="inline-size: 12rem">
          <AppSelect v-model="search.is_active" placeholder="Active and inactive" clearable :items="[{ value: 1, title: 'Active' }, { value: 0, title: 'Inactive' }]" />
        </div>
      </VCardText>
      <VDivider />
      <VSkeletonLoader v-if="isLoading && !templates.data.length" type="table-row@4" />
      <VTable v-else class="text-no-wrap">
        <thead>
          <tr>
            <th>Template</th>
            <th>Plan</th>
            <th>Available to</th>
            <th>Saved from</th>
            <th class="text-center">Active</th>
            <th v-if="templatePermission?.edit || templatePermission?.delete" class="text-end">Actions</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="template in templates.data" :key="template.id">
            <td class="py-3">
              <div class="font-weight-medium text-high-emphasis">{{ template.name }}</div>
              <div v-if="template.description" class="text-body-2 text-medium-emphasis text-wrap" style="max-inline-size: 26rem">{{ template.description }}</div>
            </td>
            <td class="text-body-2">
              <div>{{ template.counts.milestones }} milestones · {{ template.counts.deliverables }} deliverables</div>
              <div class="text-medium-emphasis">
                {{ template.counts.tasks }} tasks, {{ template.counts.subtasks }} subtasks<template v-if="template.counts.duration_days"> · {{ template.counts.duration_days }} days</template>
              </div>
            </td>
            <td>{{ template.company?.name ?? "All companies" }}</td>
            <td>
              <RouterLink v-if="template.source_project" :to="{ name: 'project-project-id', params: { id: template.source_project.id } }" class="font-mono text-body-2">
                {{ template.source_project.code }}
              </RouterLink>
              <span v-else class="text-disabled">—</span>
              <div class="text-caption text-medium-emphasis">{{ formatDate(template.created_at?.slice(0, 10)) }}</div>
            </td>
            <td class="text-center">
              <VSwitch
                :model-value="template.is_active"
                :disabled="!templatePermission?.edit"
                density="compact"
                hide-details
                inset
                class="d-inline-flex"
                @update:model-value="update(template, { is_active: $event })"
              />
            </td>
            <td v-if="templatePermission?.edit || templatePermission?.delete" class="text-end">
              <IconBtn v-if="templatePermission?.edit" @click="openEdit(template)">
                <VIcon icon="tabler-edit" />
              </IconBtn>
              <IconBtn v-if="templatePermission?.delete" color="error" @click="remove(template)">
                <VIcon icon="tabler-trash" />
              </IconBtn>
            </td>
          </tr>
          <tr v-if="!templates.data.length">
            <td colspan="6" class="text-center pa-8 text-medium-emphasis">No project templates yet.</td>
          </tr>
        </tbody>
      </VTable>
      <TablePagination
        v-if="templates.meta && templates.data.length"
        :last-page="templates.meta.last_page"
        :page="templates.meta.current_page"
        :items-per-page="templates.meta.per_page"
        :total-items="templates.meta.total"
        @update:page="load"
      />
    </VCard>

    <VDialog v-model="isEditOpen" :width="$vuetify.display.smAndDown ? 'auto' : 480">
      <DialogCloseBtn @click="isEditOpen = false" />
      <VCard title="Edit template">
        <VCardText>
          <VForm class="d-flex flex-column gap-4" @submit.prevent="update(draft, { name: draft.name, description: draft.description || null })">
            <AppTextField v-model="draft.name" label="Name" autofocus />
            <AppTextarea v-model="draft.description" label="When to use it" rows="2" auto-grow />
            <div class="d-flex justify-end gap-2">
              <VBtn variant="tonal" color="secondary" @click="isEditOpen = false">Cancel</VBtn>
              <VBtn type="submit" :disabled="!draft.name.trim()">Save</VBtn>
            </div>
          </VForm>
        </VCardText>
      </VCard>
    </VDialog>
  </div>
</template>

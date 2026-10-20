<script setup>
import { useProjectStore } from "@/store/features/project/Project.js";
import { shortDate } from "@/views/pages/project/project/projectDisplay.js";
import Swal from "sweetalert2";

/**
 * Projects this one waits on and projects waiting on it. Linked projects the
 * viewer cannot open are counted but not named.
 */
const props = defineProps({
  project: { type: Object, required: true },
});

const projectStore = useProjectStore();
const links = ref({ depends_on: [], blocking: [], can_edit: false });
const isAdding = ref(false);
const options = ref([]);
const draft = reactive({ depends_on_id: null, note: "" });
const firstError = (error, fallback) => Object.values(error.data?.errors ?? {})[0]?.[0] ?? error.data?.message ?? fallback;

const HEALTH_COLORS = { on_track: "success", at_risk: "warning", off_track: "error" };

const load = async () => {
  const response = await $api(`/project/project/${props.project.id}/dependencies`);
  links.value = response.data;
};

const search = async (text = "") => {
  const response = await $api("/project/active/projects", { query: { search_data: text ?? "" } });
  const linked = links.value.depends_on.map((item) => item.project_id);
  options.value = (response.data ?? []).filter((item) => item.id !== props.project.id && !linked.includes(item.id));
};

const add = async () => {
  try {
    const response = await $api(`/project/project/${props.project.id}/dependencies`, {
      method: "POST",
      body: { depends_on_id: draft.depends_on_id, note: draft.note.trim() || null },
    });
    links.value = response.data;
    Object.assign(draft, { depends_on_id: null, note: "" });
    isAdding.value = false;
    succesAlert(response.message);
    projectStore.refreshProject();
  } catch (error) {
    errorAlert(firstError(error, "Could not add the dependency."));
  }
};

const remove = async (item) => {
  const result = await Swal.fire({
    title: `Stop waiting on ${item.code}?`,
    icon: "warning",
    showCancelButton: true,
    confirmButtonText: "<span style='color: #ffffff'>Remove</span>",
    cancelButtonText: "<span style='color: #ffffff'>Cancel</span>",
    confirmButtonColor: "#d33",
    cancelButtonColor: "#3085d6",
  });
  if (!result.isConfirmed) return;
  try {
    const response = await $api(`/project/project/${props.project.id}/dependencies/${item.project_id}`, { method: "DELETE" });
    links.value = response.data;
    projectStore.refreshProject();
  } catch (error) {
    errorAlert(firstError(error, "Could not remove the dependency."));
  }
};

const sections = computed(() => [
  { key: "depends_on", title: "Waits on", empty: "Nothing; this project can run on its own.", items: links.value.depends_on, removable: true },
  { key: "blocking", title: "Waited on by", empty: "No other project waits on this one.", items: links.value.blocking, removable: false },
]);

onMounted(load);
watch(() => props.project.id, load);
</script>

<template>
  <VCard>
    <VCardText>
      <div class="d-flex align-center gap-2 mb-3">
        <h6 class="text-h6">Dependencies</h6>
        <span class="text-caption text-medium-emphasis">Projects that must finish first</span>
        <VSpacer />
        <VBtn v-if="links.can_edit && !isAdding" variant="text" size="small" prepend-icon="tabler-link-plus" @click="isAdding = true; search()">
          Add
        </VBtn>
      </div>

      <div v-if="isAdding" class="add-box mb-4">
        <AppAutocomplete
          v-model="draft.depends_on_id"
          :items="options"
          :item-title="(item) => `${item.code} · ${item.name}`"
          item-value="id"
          placeholder="Project this one waits on"
          density="compact"
          no-filter
          autofocus
          no-data-text="No other open projects found"
          @update:search="search"
        />
        <AppTextField v-model="draft.note" density="compact" placeholder="Why? (optional)" class="mt-2" />
        <div class="d-flex justify-end gap-2 mt-2">
          <VBtn variant="text" size="small" color="secondary" @click="isAdding = false">Cancel</VBtn>
          <VBtn size="small" :disabled="!draft.depends_on_id" @click="add">Add dependency</VBtn>
        </div>
      </div>

      <div v-for="section in sections" :key="section.key" class="mb-3">
        <div class="section-label">{{ section.title }}</div>
        <div v-if="!section.items.length" class="text-body-2 text-disabled">{{ section.empty }}</div>
        <div v-for="(item, index) in section.items" :key="`${section.key}-${item.project_id ?? `hidden-${index}`}`" class="link-row">
          <template v-if="item.is_visible">
            <VIcon :icon="section.key === 'depends_on' ? 'tabler-arrow-back-up' : 'tabler-arrow-forward-up'" size="16" class="text-medium-emphasis" />
            <div class="min-w-0 flex-grow-1">
              <RouterLink :to="{ name: 'project-project-id', params: { id: item.project_id } }" class="text-body-2 font-weight-medium">
                <span class="font-mono">{{ item.code }}</span> · {{ item.name }}
              </RouterLink>
              <div class="text-caption text-medium-emphasis">
                {{ item.status.label }}<template v-if="item.planned_end_date"> · ends {{ shortDate(item.planned_end_date) }}</template>
                <span v-if="item.is_late" class="text-error"> · late</span>
                <template v-if="item.note"> · “{{ item.note }}”</template>
              </div>
            </div>
            <VChip v-if="item.health" size="x-small" variant="tonal" :color="HEALTH_COLORS[item.health.level]">{{ item.health.label }}</VChip>
            <IconBtn v-if="section.removable && links.can_edit" size="x-small" aria-label="Remove dependency" @click="remove(item)">
              <VIcon icon="tabler-x" size="14" />
            </IconBtn>
          </template>
          <template v-else>
            <VIcon icon="tabler-lock" size="16" class="text-disabled" />
            <span class="text-body-2 text-disabled">A project you cannot see</span>
          </template>
        </div>
      </div>
    </VCardText>
  </VCard>
</template>

<style scoped>
.section-label {
  color: rgba(var(--v-theme-on-surface), 0.55);
  font-size: 11px;
  font-weight: 600;
  letter-spacing: 0.05em;
  margin-block-end: 4px;
  text-transform: uppercase;
}

.link-row {
  display: flex;
  align-items: center;
  gap: 8px;
  padding-block: 6px;
}

.add-box {
  border: 1px solid rgba(var(--v-border-color), 0.12);
  border-radius: 8px;
  padding: 12px;
}
</style>

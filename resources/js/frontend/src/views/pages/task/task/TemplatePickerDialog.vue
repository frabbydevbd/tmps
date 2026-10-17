<script setup>
import { useCommonStore } from "@/store/Common.js";
import { usePermissionStore } from "@/store/Permission.js";
import { useTaskStore } from "@/store/features/task/Task.js";

const props = defineProps({
  modelValue: { type: Boolean, default: false },
  companyId: { type: Number, default: null },
});

const emit = defineEmits(["update:modelValue"]);

const taskStore = useTaskStore();
const commonStore = useCommonStore();
const permission = usePermissionStore();
const companies = computed(() => commonStore.getActiveCompanies);
const selectedCompanyId = ref(null);
const isLoading = ref(false);
const openingId = ref(null);

const load = async () => {
  isLoading.value = true;
  try {
    await taskStore.fetchTemplateOptions(selectedCompanyId.value);
  } finally {
    isLoading.value = false;
  }
};

const pick = async (template) => {
  openingId.value = template.id;
  try {
    await taskStore.createFromTemplate(template, selectedCompanyId.value);
    emit("update:modelValue", false);
  } finally {
    openingId.value = null;
  }
};

watch(
  () => props.modelValue,
  (open) => {
    if (!open) return;
    selectedCompanyId.value = props.companyId ?? (companies.value.length === 1 ? companies.value[0].id : null);
    load();
  },
);
watch(selectedCompanyId, () => props.modelValue && load());
</script>

<template>
  <VDialog
    :model-value="props.modelValue"
    :width="$vuetify.display.smAndDown ? 'auto' : 720"
    scrollable
    @update:model-value="emit('update:modelValue', $event)"
  >
    <DialogCloseBtn @click="emit('update:modelValue', false)" />
    <VCard title="New task from a template" subtitle="You can review and change everything before it is created.">
      <VCardText>
        <AppAutocomplete
          v-model="selectedCompanyId"
          label="Company"
          placeholder="Choose a company to include its own templates"
          clearable
          :items="companies"
          item-title="name"
          item-value="id"
          class="mb-4"
        />

        <VSkeletonLoader v-if="isLoading" type="list-item-two-line@3" />
        <div v-else-if="!taskStore.templateOptions.length" class="text-center pa-6">
          <VAvatar color="primary" variant="tonal" size="56" class="mb-3">
            <VIcon icon="tabler-template" size="28" />
          </VAvatar>
          <h6 class="text-h6 mb-1">No templates available</h6>
          <p class="text-medium-emphasis mb-3">
            Create one under Task Templates, or use "Save as template" on an existing task.
          </p>
          <VBtn
            v-if="permission.getPermission.taskTemplate?.access"
            variant="tonal"
            :to="{ name: 'task-task-template' }"
          >
            Open templates
          </VBtn>
        </div>
        <VList v-else lines="two" class="py-0">
          <VListItem
            v-for="template in taskStore.templateOptions"
            :key="template.id"
            :disabled="openingId !== null"
            rounded
            class="mb-1 border"
            @click="pick(template)"
          >
            <template #prepend>
              <VAvatar color="primary" variant="tonal" rounded>
                <VIcon icon="tabler-template" />
              </VAvatar>
            </template>
            <VListItemTitle class="font-weight-medium">{{ template.name }}</VListItemTitle>
            <VListItemSubtitle>
              {{ template.description || `Creates "${template.task_title}"` }}
            </VListItemSubtitle>
            <template #append>
              <VChip v-if="!template.company_id" size="x-small" variant="outlined">Shared</VChip>
              <VProgressCircular v-if="openingId === template.id" size="20" width="2" indeterminate class="ms-2" />
              <VIcon v-else icon="tabler-chevron-right" class="ms-2" />
            </template>
          </VListItem>
        </VList>
      </VCardText>
    </VCard>
  </VDialog>
</template>

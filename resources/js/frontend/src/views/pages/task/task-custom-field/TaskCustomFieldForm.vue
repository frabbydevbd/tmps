<script setup>
import { useCommonStore } from "@/store/Common.js";
import { CUSTOM_FIELD_TYPES, useTaskCustomFieldStore } from "@/store/features/task/TaskCustomField.js";

const fieldStore = useTaskCustomFieldStore();
const form = computed(() => fieldStore.form);
const isLocked = computed(() => !!form.value.id && fieldStore.editingValuesCount > 0);
const commonStore = useCommonStore();
const companies = computed(() => commonStore.getActiveCompanies);

onMounted(() => commonStore.fetchActiveCompanies());
</script>

<template>
  <VDialog v-model="fieldStore.dialog" persistent :width="$vuetify.display.smAndDown ? 'auto' : 620">
    <DialogCloseBtn @click="fieldStore.closeDialog()" />
    <VCard :title="form.id ? 'Edit field' : 'New field'">
      <VForm @submit.prevent="form.id ? fieldStore.update() : fieldStore.store()">
        <VCardText>
          <VAlert v-if="isLocked" type="info" variant="tonal" density="compact" class="mb-4" icon="tabler-lock">
            {{ fieldStore.editingValuesCount }} task{{ fieldStore.editingValuesCount === 1 ? " has" : "s have" }} a value
            for this field, so its type and company stay as they are.
          </VAlert>
          <VRow>
            <VCol cols="12" md="6">
              <AppTextField v-model="form.name" label="Name" placeholder="e.g. Platform" :error-messages="form.errors.get('name')" />
            </VCol>
            <VCol cols="12" md="6">
              <AppSelect
                v-model="form.type"
                label="Type"
                :items="CUSTOM_FIELD_TYPES"
                :disabled="isLocked"
                :error-messages="form.errors.get('type')"
              >
                <template #item="{ props: itemProps, item }">
                  <VListItem v-bind="itemProps" :prepend-icon="item.raw.icon" />
                </template>
              </AppSelect>
            </VCol>
            <VCol v-if="form.type === 'select'" cols="12">
              <AppCombobox
                v-model="form.options"
                label="Options"
                placeholder="Type an option and press Enter"
                multiple
                chips
                closable-chips
                :error-messages="form.errors.get('options') || form.errors.get('options.0')"
                hint="Options in use by tasks cannot be removed."
                persistent-hint
              />
            </VCol>
            <VCol cols="12">
              <AppAutocomplete
                v-model="form.company_id"
                label="Available to"
                placeholder="All companies"
                clearable
                :disabled="isLocked"
                :items="companies"
                item-title="name"
                item-value="id"
                :hint="form.company_id ? 'Only tasks of this company show the field.' : 'Every task shows the field. Needs access to all companies.'"
                persistent-hint
                :error-messages="form.errors.get('company_id')"
              />
            </VCol>
            <VCol cols="12">
              <AppTextField
                v-model="form.help_text"
                label="Help text"
                placeholder="Shown under the field on a task"
                :error-messages="form.errors.get('help_text')"
              />
            </VCol>
            <VCol cols="12">
              <VSwitch
                v-model="form.is_active"
                :label="form.is_active ? 'Active: shown on tasks' : 'Inactive: only tasks that already have a value show it'"
                hide-details="auto"
              />
            </VCol>
          </VRow>
        </VCardText>
        <VDivider />
        <VCardActions class="justify-end px-6 py-4">
          <VBtn variant="outlined" @click="fieldStore.closeDialog()">Cancel</VBtn>
          <VBtn type="submit" variant="elevated" :disabled="form.busy">{{ form.id ? "Update" : "Create" }}</VBtn>
        </VCardActions>
      </VForm>
    </VCard>
  </VDialog>
</template>

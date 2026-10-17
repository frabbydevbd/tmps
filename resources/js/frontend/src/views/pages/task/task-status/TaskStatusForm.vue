<script setup>
import {
  TASK_STATUS_CATEGORIES,
  useTaskStatusStore,
} from "@/store/features/task/TaskStatus.js";
import { computed } from "vue";

const taskStatusStore = useTaskStatusStore();
const form = computed(() => taskStatusStore.form);
const SWATCHES = [
  "#808390", "#7367F0", "#00BAD1", "#28C76F", "#FF9F43", "#FF4C51", "#E83E8C", "#0D6EFD",
];

const nextStatusOptions = computed(() =>
  taskStatusStore.getActiveTaskStatuses.filter(
    (status) => status.id !== form.value.id,
  ),
);
</script>

<template>
  <v-dialog
    v-model="taskStatusStore.dialog"
    persistent
    :width="$vuetify.display.smAndDown ? 'auto' : 640"
  >
    <DialogCloseBtn @click="taskStatusStore.closeDialog()" />
    <v-card :title="form.id ? 'Edit status' : 'New status'">
      <v-form
        @submit.prevent="
          form.id ? taskStatusStore.update() : taskStatusStore.store()
        "
      >
        <v-card-text>
          <VAlert
            v-if="form.errors.has('error')"
            type="error"
            variant="tonal"
            class="mb-4"
          >
            {{ form.errors.get("error") }}
          </VAlert>
          <v-row>
            <v-col cols="12" md="6">
              <AppTextField
                v-model="form.name"
                label="Name"
                placeholder="Enter name"
                :error-messages="form.errors.get('name')"
              />
            </v-col>
            <v-col cols="12" md="6">
              <AppSelect
                v-model="form.category"
                label="Category"
                :items="TASK_STATUS_CATEGORIES"
                :error-messages="form.errors.get('category')"
              />
            </v-col>
            <v-col cols="12" md="6">
              <div class="v-label text-body-2 mb-1">Color</div>
              <div class="d-flex flex-wrap align-center gap-2">
                <button
                  v-for="swatch in SWATCHES"
                  :key="swatch"
                  type="button"
                  class="swatch"
                  :class="{ 'swatch--active': form.color?.toLowerCase() === swatch.toLowerCase() }"
                  :style="{ background: swatch }"
                  :aria-label="`Use color ${swatch}`"
                  @click="form.color = swatch"
                />
                <label class="swatch swatch--custom" title="Custom color">
                  <input v-model="form.color" type="color">
                  <VIcon icon="tabler-palette" size="16" />
                </label>
              </div>
              <div v-if="form.errors.get('color')" class="text-error text-caption mt-1">
                {{ form.errors.get("color") }}
              </div>
            </v-col>
            <v-col cols="12" md="6">
              <AppAutocomplete
                v-model="form.next_status_ids"
                label="Allowed next statuses"
                placeholder="Any active status"
                :items="nextStatusOptions"
                item-title="name"
                item-value="id"
                multiple
                chips
                closable-chips
                :error-messages="form.errors.get('next_status_ids')"
              />
            </v-col>
            <v-col cols="12">
              <AppTextarea
                v-model="form.description"
                label="Description"
                placeholder="When should a task be in this status?"
                rows="2"
                auto-grow
                :error-messages="form.errors.get('description')"
              />
            </v-col>
            <v-col cols="12" class="d-flex flex-wrap gap-x-8">
              <VSwitch
                v-model="form.is_default"
                label="Default for new tasks"
                hide-details="auto"
                :error-messages="form.errors.get('is_default')"
              />
              <VSwitch
                v-model="form.is_active"
                :label="form.is_active ? 'Active' : 'Inactive'"
                hide-details="auto"
                :error-messages="form.errors.get('is_active')"
              />
            </v-col>
          </v-row>
        </v-card-text>
        <VDivider />
        <v-card-actions class="justify-end px-6 py-4">
          <v-btn variant="outlined" @click="taskStatusStore.closeDialog()">
            Cancel
          </v-btn>
          <v-btn type="submit" variant="elevated" :disabled="form.busy">
            {{ form.id ? "Update" : "Create" }}
          </v-btn>
        </v-card-actions>
      </v-form>
    </v-card>
  </v-dialog>
</template>

<style scoped>
.swatch {
  position: relative;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  border: 2px solid transparent;
  border-radius: 50%;
  block-size: 28px;
  cursor: pointer;
  inline-size: 28px;
  outline: none;
}

.swatch--active {
  box-shadow: 0 0 0 2px rgb(var(--v-theme-surface)), 0 0 0 4px rgb(var(--v-theme-primary));
}

.swatch--custom {
  border: 1px dashed rgba(var(--v-border-color), 0.5);
}

.swatch--custom input {
  position: absolute;
  inset: 0;
  cursor: pointer;
  opacity: 0;
}
</style>

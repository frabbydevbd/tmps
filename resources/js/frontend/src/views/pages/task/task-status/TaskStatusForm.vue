<script setup>
import {
  TASK_STATUS_CATEGORIES,
  useTaskStatusStore,
} from "@/store/features/task/TaskStatus.js";
import { computed } from "vue";

const taskStatusStore = useTaskStatusStore();
const form = computed(() => taskStatusStore.form);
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
    <v-card :title="form.id ? 'Update Task Status' : 'Create Task Status'">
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
              <AppTextField
                v-model="form.color"
                label="Color"
                type="color"
                :error-messages="form.errors.get('color')"
              />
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
                rows="2"
                :error-messages="form.errors.get('description')"
              />
            </v-col>
            <v-col cols="12" sm="6" class="d-flex gap-6">
              <VSwitch
                v-model="form.is_default"
                label="Default for new tasks"
                :error-messages="form.errors.get('is_default')"
              />
              <VSwitch
                v-model="form.is_active"
                :label="form.is_active ? 'Active' : 'Inactive'"
                :error-messages="form.errors.get('is_active')"
              />
            </v-col>
            <v-col cols="12" sm="6" class="text-right">
              <v-btn
                variant="outlined"
                class="me-2"
                @click="taskStatusStore.closeDialog()"
              >
                Cancel
              </v-btn>
              <v-btn type="submit" :disabled="form.busy">
                {{ form.id ? "Update" : "Create" }}
              </v-btn>
            </v-col>
          </v-row>
        </v-card-text>
      </v-form>
    </v-card>
  </v-dialog>
</template>

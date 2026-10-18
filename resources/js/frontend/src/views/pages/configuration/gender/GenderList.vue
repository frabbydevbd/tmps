<script setup>
import { useGenderStore } from "@/store/features/configuration/Gender.js";
import { usePermissionStore } from "@/store/Permission.js";
import { onMounted } from "vue";
import { VueDraggableNext } from "vue-draggable-next";
import GenderForm from "./GenderForm.vue";

const draggable = VueDraggableNext;

const permission = usePermissionStore();
const genderPermission = computed(() => permission.getPermission.gender);

const genderStore = useGenderStore();
const genders = computed(() => genderStore.getAllGender);

const getGenders = () => {
  genderStore.get();
};

const getGender = (id) => {
  genderStore.edit(id);
};

const destroyGender = (id) => {
  genderStore.destroy(id);
};

const rearrange = () => {
  genderStore.rearrange();
};

onMounted(() => getGenders());
</script>

<template>
  <div>
  <PageHeader title="Genders" subtitle="Gender options used on employee records. Drag to reorder.">
    <GenderForm v-if="genderPermission?.create || genderPermission?.edit" />
  </PageHeader>
  <v-card class="pb-4">
    <div class="pt-5" />

    <div class="w-full text-center mb-2" v-if="genderStore.isLoading">
      <VProgressCircular :size="40" color="primary" indeterminate />
    </div>

    <draggable
      v-else
      @end="rearrange"
      v-model="genders.data"
      style="padding: 0px 20px"
    >
      <template v-if="genders?.data?.length">
        <div v-for="(gender, index) in genders.data" :key="index">
          <v-card
            class="mb-3 px-4 py-4 gender-card border"
            flat
            variant="tonal"
          >
            <div class="d-flex align-center justify-space-between flex-wrap">
              <div class="d-flex align-center flex-wrap gap-3">
                <VIcon icon="tabler-grip-horizontal" />
                <div>
                  <h3 class="font-weight-bold">
                    {{ gender.name }}
                    &nbsp;
                    <VChip
                      size="small"
                      :color="gender.is_active ? 'success' : 'error'"
                    >
                      {{ gender.is_active ? "Active" : "Inactive" }}
                    </VChip>
                  </h3>
                  <p v-if="gender.description" class="mb-0 text-medium-emphasis">
                    {{ gender.description }}
                  </p>
                </div>
              </div>
              <div
                class="btns-group"
                v-if="genderPermission?.edit || genderPermission?.delete"
              >
                <IconBtn
                  @click="getGender(gender.id)"
                  v-if="genderPermission?.edit"
                >
                  <VIcon icon="tabler-edit" />
                </IconBtn>
                <IconBtn
                  @click="destroyGender(gender.id)"
                  v-if="genderPermission?.delete"
                >
                  <VIcon icon="tabler-trash" />
                </IconBtn>
              </div>
            </div>
          </v-card>
        </div>
      </template>
      <template v-else>
        <v-card class="text-center px-2 py-2">
          <h4 style="color: #d9ba81">No Data Available!</h4>
        </v-card>
      </template>
    </draggable>
  </v-card>
  </div>
</template>

<style scoped>
.gender-card {
  cursor: move;
}
</style>

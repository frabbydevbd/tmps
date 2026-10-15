<script setup>
import { useEmployeeStore } from "@/store/features/employee/Employee";

const employeeStore = useEmployeeStore();
const employee = computed(() => employeeStore.getSelectedEmployee);
</script>

<template>
  <VCard>
    <!-- :src="profileHeaderData.coverImg" -->
    <!-- <VImg min-height="125" max-height="250" cover /> -->

    <div
      class="bg-primary d-flex justify-center justify-sm-end"
      style="min-height: 190px; max-height: 250px"
    >
      <!-- <div class="px-2 py-2 mx-5 my-5 rounded" style="width: 150px;">
      </div> -->
    </div>

    <VCardText
      class="d-flex align-bottom flex-sm-row flex-column justify-center gap-x-5"
    >
      <div class="d-flex h-0">
        <VAvatar
          rounded
          size="160"
          class="user-profile-avatar mx-auto"
          :image="employee.image"
          color="primary"
        />
      </div>

      <div class="user-profile-info w-100 mt-16 pt-6 pt-sm-0 mt-sm-0">
        <h5 class="text-h5 text-center text-sm-start font-weight-medium mb-3">
          {{ employee.name }}
        </h5>

        <div
          class="d-flex align-center justify-center justify-sm-space-between flex-wrap gap-4"
        >
          <div
            class="d-flex flex-wrap justify-center justify-sm-start flex-grow-1 gap-4"
          >
            <span class="d-flex" v-if="employee.designation">
              <VIcon size="20" icon="tabler-color-swatch" class="me-1" />
              <span class="text-body-1"> {{ employee.designation.name }} </span>
            </span>

            <span class="d-flex" v-if="employee.code">
              <VIcon size="20" icon="tabler-hash" class="me-1" />
              <span class="text-body-1"> {{ employee.code }} </span>
            </span>

            <span class="d-flex" v-if="employee.date_of_birth">
              <VIcon size="20" icon="tabler-calendar" class="me-1" />
              <span class="text-body-1">
                {{
                  getFormatDate(employee.date_of_birth, { includeTime: false })
                }}
              </span>
            </span>
          </div>

          <VBtn prepend-icon="tabler-check"> Connected </VBtn>
        </div>
      </div>
    </VCardText>
  </VCard>
</template>

<style lang="scss">
.user-profile-avatar {
  border: 5px solid rgb(var(--v-theme-surface));
  background-color: rgb(var(--v-theme-surface)) !important;
  inset-block-start: -5.5rem;

  .v-img__img {
    border-radius: 0.125rem;
  }
}
</style>

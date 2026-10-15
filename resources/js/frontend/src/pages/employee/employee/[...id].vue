<script setup>
import { useCommonStore } from "@/store/Common";
import { useEmployeeStore } from "@/store/features/employee/Employee";
import EmployeeDetails from "@/views/pages/employee/employee/EmployeeDetails.vue";
import { useRoute } from "vue-router";
const route = useRoute();

const commonStore = useCommonStore();
const employeeStore = useEmployeeStore();

const getEmployee = () => {
  employeeStore.show(route.params.id).then((data) => {
    document.title = `HRM - ${data.name ?? ""}`;
  });
};

const getCommonData = () => {
  commonStore.fetchActiveGenders();
};

onMounted(() => {
  getEmployee();
  getCommonData();
});
</script>

<template>
  <div>
    <EmployeeDetails />
  </div>
</template>

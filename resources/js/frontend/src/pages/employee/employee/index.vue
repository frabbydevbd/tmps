<script setup>
import { usePermissionStore } from "@/store/Permission.js";
import EmployeeForm from "@/views/pages/employee/employee/EmployeeForm.vue";
import EmployeeList from "@/views/pages/employee/employee/EmployeeList.vue";

const permission = usePermissionStore();
const employeePermission = computed(() => permission.getPermission.employee);

definePage({
  meta: {
    requiresAuth: true,
    title: "HRM - Employee Management",
  },
});
</script>

<template>
  <div>
    <EmployeeList v-if="employeePermission?.access" />
    <EmployeeForm v-if="employeePermission?.create" />
  </div>
</template>

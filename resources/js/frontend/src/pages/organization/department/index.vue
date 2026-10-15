<script setup>
import { onMounted } from "vue";
import { usePermissionStore } from "@/store/Permission.js";
import DepartmentForm from "@/views/pages/organization/department/DepartmentForm.vue";
import DepartmentList from "@/views/pages/organization/department/DepartmentList.vue";

const permission = usePermissionStore();
const departmentPermission = computed(() => permission.getPermission.department);

definePage({
  meta: {
    requiresAuth: true,
    title: "HRM - Department Management",
  },
});
</script>

<template>
  <DepartmentList v-if="departmentPermission?.access" />
  <DepartmentForm v-if="departmentPermission?.create || departmentPermission?.edit" />
</template>

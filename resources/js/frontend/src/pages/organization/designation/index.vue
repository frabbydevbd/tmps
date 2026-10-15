<script setup>
import { onMounted } from "vue";
import { usePermissionStore } from "@/store/Permission.js";
import DesignationForm from "@/views/pages/organization/designation/DesignationForm.vue";
import DesignationList from "@/views/pages/organization/designation/DesignationList.vue";

const permission = usePermissionStore();
const designationPermission = computed(
  () => permission.getPermission.designation,
);

definePage({
  meta: {
    requiresAuth: true,
    title: "HRM - Designation Management",
  },
});
</script>

<template>
  <DesignationList v-if="designationPermission?.access" />
  <DesignationForm v-if="designationPermission?.create || designationPermission?.edit" />
</template>

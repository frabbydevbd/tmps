<script setup>
import { onMounted } from "vue";
import { usePermissionStore } from "@/store/Permission.js";
import CompanyForm from "@/views/pages/organization/company/CompanyForm.vue";
import CompanyList from "@/views/pages/organization/company/CompanyList.vue";

const permission = usePermissionStore();
const companyPermission = computed(() => permission.getPermission.company);

definePage({
  meta: {
    requiresAuth: true,
    title: "HRM - Company Management",
  },
});
</script>

<template>
  <CompanyList v-if="companyPermission?.access" />
  <CompanyForm v-if="companyPermission?.create || companyPermission?.edit" />
</template>

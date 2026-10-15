<script setup>
import { onMounted } from "vue";
import { usePermissionStore } from "@/store/Permission.js";
import BranchForm from "@/views/pages/organization/branch/BranchForm.vue";
import BranchList from "@/views/pages/organization/branch/BranchList.vue";

const permission = usePermissionStore();
const branchPermission = computed(() => permission.getPermission.branch);

definePage({
  meta: {
    requiresAuth: true,
    title: "HRM - Branch Management",
  },
});
</script>

<template>
  <BranchList v-if="branchPermission?.access" />
  <BranchForm v-if="branchPermission?.create || branchPermission?.edit" />
</template>

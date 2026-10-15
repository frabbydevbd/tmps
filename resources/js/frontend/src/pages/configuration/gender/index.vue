<script setup>
import { usePermissionStore } from "@/store/Permission.js";
import GenderList from "@/views/pages/configuration/gender/GenderList.vue";

const permission = usePermissionStore();
const genderPermission = computed(() => permission.getPermission.gender);

definePage({
  meta: {
    requiresAuth: true,
    title: "HRM - Gender Management",
  },
});
</script>

<template>
  <GenderList v-if="genderPermission?.access" />
</template>

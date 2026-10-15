<script setup>
import { onMounted } from "vue";
import { usePermissionStore } from "@/store/Permission.js";
import TeamForm from "@/views/pages/organization/team/TeamForm.vue";
import TeamList from "@/views/pages/organization/team/TeamList.vue";

const permission = usePermissionStore();
const teamPermission = computed(() => permission.getPermission.team);

definePage({
  meta: {
    requiresAuth: true,
    title: "HRM - Team Management",
  },
});
</script>

<template>
  <TeamList v-if="teamPermission?.access" />
  <TeamForm v-if="teamPermission?.create || teamPermission?.edit" />
</template>

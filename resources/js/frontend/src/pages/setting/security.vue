<script setup>
import SecurityView from "@/views/pages/setting/security/SecurityView.vue";

definePage({
  meta: {
    requiresAuth: true,
    title: "HRM - Security Management",
  },
});
</script>

<template>
  <SecurityView />
</template>

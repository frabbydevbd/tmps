<script setup>
import "flatpickr/dist/plugins/monthSelect/style.css";

definePage({
  meta: {
    requiresAuth: true,
    title: "CRM - Dashboard",
  },
});
</script>

<template>
  <div>
    <VCard title="Welcome to CBG HRM">
      <VCardText>
        <VAlert
          type="info"
          text="This is a demo version of the CBG HRM system. Please use it for testing purposes only."
        />
      </VCardText>
    </VCard>
  </div>
</template>

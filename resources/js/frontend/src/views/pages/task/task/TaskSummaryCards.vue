<script setup>
import { useDisplay } from "vuetify";

const props = defineProps({
  summary: { type: Object, default: null },
  active: { type: String, default: null },
});

const emit = defineEmits(["select"]);

const { xs } = useDisplay();

const cards = [
  { key: "open", title: "Open", icon: "tabler-list-check", color: "primary", hint: "Not done or cancelled" },
  { key: "in_progress", title: "In progress", icon: "tabler-progress", color: "info", hint: "In progress or review" },
  { key: "overdue", title: "Overdue", icon: "tabler-alarm", color: "error", hint: "Open and past due" },
  { key: "due_this_week", title: "Due this week", icon: "tabler-calendar-due", color: "warning", hint: "Open, due in 7 days" },
  { key: "completed_this_week", title: "Done this week", icon: "tabler-circle-check", color: "success", hint: "Completed in 7 days" },
];
</script>

<template>
  <VRow class="mb-2" :class="{ 'summary-strip': xs }">
    <VCol
      v-for="card in cards"
      :key="card.key"
      :cols="xs ? 'auto' : 6"
      sm="4"
      md
    >
      <VCard
        class="summary-card h-100"
        :class="{ 'summary-card--active': props.active === card.key }"
        :style="props.active === card.key ? `border-color: rgb(var(--v-theme-${card.color}))` : ''"
        @click="emit('select', props.active === card.key ? null : card.key)"
      >
        <VCardText class="d-flex align-center gap-3" :class="{ 'pa-3': xs }">
          <VAvatar :color="card.color" variant="tonal" rounded :size="xs ? 36 : 42">
            <VIcon :icon="card.icon" size="24" />
          </VAvatar>
          <div class="min-w-0">
            <div class="text-h5 font-weight-medium">
              <VProgressCircular
                v-if="props.summary === null"
                size="18"
                width="2"
                indeterminate
              />
              <template v-else>{{ props.summary[card.key] }}</template>
            </div>
            <div class="text-body-2 text-no-wrap">{{ card.title }}</div>
          </div>
        </VCardText>
        <VTooltip activator="parent" location="bottom">
          {{ card.hint }} · click to filter
        </VTooltip>
      </VCard>
    </VCol>
  </VRow>
</template>

<style scoped>
.summary-card {
  border: 1px solid transparent;
  cursor: pointer;
  transition: border-color 0.15s ease, transform 0.15s ease;
}

.summary-card:hover {
  transform: translateY(-2px);
}

.summary-strip {
  flex-wrap: nowrap;
  overflow-x: auto;
  scrollbar-width: none;
}

.summary-strip > * {
  flex: 0 0 auto;
}

.summary-card--active {
  border-width: 1px;
}
</style>

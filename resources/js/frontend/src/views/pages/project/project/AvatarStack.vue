<script setup>
import { avatarColor, initials } from "@/views/pages/task/task/taskDisplay.js";

// Overlapping initials for a project's people, with "+n" for the rest.
const props = defineProps({
  people: { type: Array, default: () => [] },
  max: { type: Number, default: 3 },
  size: { type: [Number, String], default: 24 },
});

const shown = computed(() => props.people.slice(0, props.max));
const rest = computed(() => props.people.length - shown.value.length);
</script>

<template>
  <div class="avatar-stack">
    <VAvatar
      v-for="person in shown"
      :key="person.id"
      :color="avatarColor(person.id)"
      :size="props.size"
      class="avatar-stack__item"
    >
      <span class="avatar-stack__initials">{{ initials(person.name) }}</span>
      <VTooltip activator="parent" location="top">{{ person.name }}</VTooltip>
    </VAvatar>
    <VAvatar v-if="rest > 0" :size="props.size" color="secondary" variant="tonal" class="avatar-stack__item">
      <span class="avatar-stack__initials">+{{ rest }}</span>
    </VAvatar>
  </div>
</template>

<style scoped>
.avatar-stack {
  display: flex;
}

.avatar-stack__item {
  border: 2px solid rgb(var(--v-theme-surface));
}

.avatar-stack__item + .avatar-stack__item {
  margin-inline-start: -7px;
}

.avatar-stack__initials {
  font-size: 9.5px;
  font-weight: 600;
}
</style>

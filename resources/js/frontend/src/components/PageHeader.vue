<script setup>
// Page title and summary above the page's cards, with actions on the right.
const props = defineProps({
  title: { type: String, required: true },
  subtitle: { type: String, default: null },
});
</script>

<template>
  <div class="page-header">
    <div class="min-w-0">
      <h1 class="page-header__title text-high-emphasis">{{ props.title }}</h1>
      <p v-if="props.subtitle || $slots.subtitle" class="page-header__subtitle">
        <slot name="subtitle">{{ props.subtitle }}</slot>
      </p>
    </div>
    <div v-if="$slots.default" class="page-header__actions">
      <slot />
    </div>
  </div>
</template>

<script setup>
import { formatDateTime } from "@/views/pages/task/task/taskDisplay.js";

/**
 * A plain-language summary of the project, written by fixed templates from
 * its own data. Marked as generated so it is never mistaken for a note.
 */
const props = defineProps({
  projectId: { type: Number, required: true },
});

const summary = ref(null);
const isLoading = ref(false);
const isOpen = ref(true);

const load = async () => {
  isLoading.value = true;
  try {
    summary.value = (await $api(`/project/project/${props.projectId}/summary`)).data;
  } catch {
    summary.value = null;
  } finally {
    isLoading.value = false;
  }
};
watch(() => props.projectId, load, { immediate: true });

const copy = async () => {
  try {
    await navigator.clipboard.writeText(summary.value.text);
    succesAlert("Summary copied.");
  } catch {
    errorAlert("Could not copy the summary.");
  }
};
</script>

<template>
  <VCard class="summary-card">
    <VCardItem class="py-3">
      <template #prepend>
        <VAvatar color="primary" variant="tonal" rounded size="32"><VIcon icon="tabler-file-description" size="18" /></VAvatar>
      </template>
      <VCardTitle class="text-h6">Summary</VCardTitle>
      <VCardSubtitle>Generated from project data · rules v{{ summary?.rules_version ?? 1 }}<template v-if="summary"> · {{ formatDateTime(summary.generated_at) }}</template></VCardSubtitle>
      <template #append>
        <IconBtn size="small" aria-label="Refresh summary" :loading="isLoading" @click="load"><VIcon icon="tabler-refresh" size="18" /></IconBtn>
        <IconBtn size="small" aria-label="Copy summary" :disabled="!summary" @click="copy">
          <VIcon icon="tabler-copy" size="18" />
          <VTooltip activator="parent">Copy as text</VTooltip>
        </IconBtn>
        <IconBtn size="small" :aria-label="isOpen ? 'Collapse summary' : 'Expand summary'" :aria-expanded="isOpen" @click="isOpen = !isOpen">
          <VIcon :icon="isOpen ? 'tabler-chevron-up' : 'tabler-chevron-down'" size="18" />
        </IconBtn>
      </template>
    </VCardItem>
    <VDivider />
    <VCardText v-if="!summary" class="py-4"><VSkeletonLoader type="paragraph" /></VCardText>
    <VCardText v-else>
      <p class="summary-headline">{{ summary.headline }}</p>
      <VExpandTransition>
        <div v-if="isOpen" class="summary-sections">
          <div v-for="section in summary.sections" :key="section.title" class="summary-section">
            <div class="summary-section__title"><VIcon :icon="section.icon" size="15" /> {{ section.title }}</div>
            <ul>
              <li v-for="line in section.lines" :key="line">{{ line }}</li>
            </ul>
          </div>
        </div>
      </VExpandTransition>
    </VCardText>
  </VCard>
</template>

<style scoped>
.summary-headline {
  font-size: 15px;
  font-weight: 500;
  margin-block-end: 12px;
}

.summary-sections {
  display: grid;
  gap: 14px 24px;
  grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
}

.summary-section__title {
  display: flex;
  align-items: center;
  color: var(--wm-muted);
  font-size: 11px;
  font-weight: 600;
  gap: 6px;
  letter-spacing: 0.07em;
  margin-block-end: 4px;
  text-transform: uppercase;
}

.summary-section ul {
  font-size: 13px;
  line-height: 1.55;
  padding-inline-start: 18px;
}
</style>

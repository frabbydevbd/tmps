<script setup>
import { useIntegrationStore } from "@/store/features/setting/integration";
import { usePermissionStore } from "@/store/Permission.js";
import IntegrationPanel from "@/views/pages/setting/integration/IntegrationPanel.vue";
import { INTEGRATION_STATUS } from "@/views/pages/setting/integration/integrationStatus.js";
import Swal from "sweetalert2";
import { onMounted } from "vue";

const store = useIntegrationStore();
const permission = usePermissionStore();
const route = useRoute();
const router = useRouter();

const canEdit = computed(() => Boolean(permission.getPermission.integration?.edit));

const configuredCount = computed(
  () => store.integrations.filter((integration) => integration.status === "configured").length,
);

const confirmDiscard = async () => {
  if (!store.isDirty) return true;
  const result = await Swal.fire({
    title: "Discard unsaved changes?",
    text: `Your changes to ${store.selected?.label} haven't been saved.`,
    icon: "warning",
    showCancelButton: true,
    confirmButtonText: "Discard changes",
    cancelButtonText: "Keep editing",
    confirmButtonColor: "#d33",
  });

  return result.isConfirmed;
};

const openIntegration = async (key) => {
  if (key === store.selectedKey || !(await confirmDiscard())) return;
  store.select(key);
  router.replace({ query: { ...route.query, service: key } });
};

const subtitleFor = (integration) => {
  if (integration.status === "incomplete")
    return `${integration.missing.length} required ${integration.missing.length === 1 ? "field" : "fields"} missing`;

  return INTEGRATION_STATUS[integration.status].short;
};

onMounted(async () => {
  store.selectedKey = route.query.service ?? null;
  await store.fetch();
  if (!store.selected) store.select(store.integrations[0]?.key);
});

onBeforeRouteLeave(() => confirmDiscard());
</script>

<template>
  <div>
    <PageHeader
      title="Integrations"
      subtitle="Credentials for the services this portal connects to. Change them here instead of editing the server's .env file."
    >
      <VChip v-if="store.integrations.length" variant="tonal" color="success" prepend-icon="tabler-plug-connected" label>
        {{ configuredCount }} of {{ store.integrations.length }} configured
      </VChip>
    </PageHeader>

    <VRow>
      <VCol cols="12" md="4" lg="3">
        <VCard>
          <VCardText class="pb-2 integration-list__title">Services</VCardText>
          <VSkeletonLoader v-if="store.isLoading && !store.integrations.length" type="list-item-avatar-two-line@5" />
          <VList v-else class="integration-list" density="comfortable" nav>
            <VListItem
              v-for="integration in store.integrations"
              :key="integration.key"
              :active="integration.key === store.selectedKey"
              color="primary"
              rounded="lg"
              @click="openIntegration(integration.key)"
            >
              <template #prepend>
                <VAvatar size="34" rounded="lg" variant="tonal" :color="INTEGRATION_STATUS[integration.status].color">
                  <VIcon :icon="integration.icon" size="19" />
                </VAvatar>
              </template>
              <VListItemTitle class="font-weight-semibold">{{ integration.label }}</VListItemTitle>
              <VListItemSubtitle class="integration-list__subtitle">
                <VIcon
                  :icon="INTEGRATION_STATUS[integration.status].icon"
                  :color="INTEGRATION_STATUS[integration.status].color"
                  size="13"
                />
                {{ subtitleFor(integration) }}
              </VListItemSubtitle>
            </VListItem>
          </VList>
        </VCard>

        <VCard class="mt-4 integration-help" variant="flat">
          <VCardText class="d-flex gap-3">
            <VIcon icon="tabler-info-circle" size="18" class="text-medium-emphasis mt-1" />
            <div class="text-body-2 text-medium-emphasis">
              A value saved here wins over <code>.env</code>. Clear it, or choose
              <b>Use .env</b>, to go back to the server's value. Changes apply right away,
              queued jobs included.
            </div>
          </VCardText>
        </VCard>
      </VCol>

      <VCol cols="12" md="8" lg="9">
        <VSkeletonLoader v-if="store.isLoading && !store.selected" type="article, actions" class="rounded-lg" />
        <IntegrationPanel v-else :can-edit="canEdit" />
      </VCol>
    </VRow>
  </div>
</template>

<style scoped>
.integration-list__title {
  color: var(--wm-muted);
  font-size: 11.5px;
  font-weight: 600;
  letter-spacing: 0.04em;
  text-transform: uppercase;
}

.integration-list :deep(.v-list-item) {
  margin-block-end: 2px;
  padding-block: 8px;
}

.integration-list__subtitle {
  display: flex;
  align-items: center;
  font-size: 12px;
  gap: 4px;
  opacity: 1;
}

.integration-help {
  border: 1px dashed var(--wm-line);
  background: var(--wm-subtle);
}

.integration-help code {
  font-family: var(--font-mono);
  font-size: 12px;
}
</style>

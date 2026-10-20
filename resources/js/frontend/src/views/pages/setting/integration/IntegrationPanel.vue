<script setup>
import { useAuthStore } from "@/store/Auth";
import { useIntegrationStore } from "@/store/features/setting/integration";
import { timeAgo } from "@/views/pages/task/task/taskDisplay.js";
import IntegrationField from "@/views/pages/setting/integration/IntegrationField.vue";
import { INTEGRATION_STATUS } from "@/views/pages/setting/integration/integrationStatus.js";

const props = defineProps({
  canEdit: { type: Boolean, default: false },
});

const store = useIntegrationStore();
const authStore = useAuthStore();
const integration = computed(() => store.selected);
const status = computed(() => INTEGRATION_STATUS[integration.value?.status]);

// Mail and Google can test against a chosen address; the others need none.
const TEST_RECIPIENT = {
  mail: {
    title: "Send a test email",
    label: "Send it to",
    action: "Send test email",
    defaultValue: () => authStore.getUser?.email ?? "",
  },
  google_meet: {
    title: "Test Google Calendar access",
    label: "Sign in as this Workspace user",
    action: "Test connection",
    defaultValue: () =>
      store.draft.calendar_user || authStore.getUser?.email || "",
  },
};

const testRecipient = computed(() => TEST_RECIPIENT[integration.value?.key] ?? null);
const isTestDialogOpen = ref(false);
const testEmail = ref("");

const startTest = () => {
  if (testRecipient.value) {
    testEmail.value = testRecipient.value.defaultValue();
    isTestDialogOpen.value = true;

    return;
  }
  store.test();
};

const runTest = () => {
  isTestDialogOpen.value = false;
  store.test(testEmail.value || null);
};

const lastSaved = computed(() => {
  if (!integration.value?.updated_at) return null;
  const by = integration.value.updated_by?.name;

  return `Last saved ${timeAgo(integration.value.updated_at)}${by ? ` by ${by}` : ""}`;
});

const isWideField = (field) => ["textarea", "boolean"].includes(field.type);

const canTest = computed(() => ["configured", "off"].includes(integration.value?.status));
const testBlockedReason = computed(() => {
  if (store.isDirty) return "Save your changes first. The test uses the saved settings.";
  if (!canTest.value) return "Fill in the required fields and save them first.";

  return null;
});
</script>

<template>
  <VCard v-if="integration" class="integration-panel">
    <VCardText class="integration-panel__header">
      <VAvatar size="44" rounded="lg" variant="tonal" :color="status.color">
        <VIcon :icon="integration.icon" size="24" />
      </VAvatar>
      <div class="min-w-0 flex-grow-1">
        <div class="d-flex align-center flex-wrap gap-2">
          <h2 class="text-h5 font-weight-semibold text-high-emphasis">{{ integration.label }}</h2>
          <VChip size="small" variant="tonal" :color="status.color" :prepend-icon="status.icon" label>
            {{ status.label }}
          </VChip>
        </div>
        <p class="text-body-2 text-medium-emphasis mb-0 mt-1">{{ integration.description }}</p>
        <p class="integration-panel__meta">
          <VIcon icon="tabler-history" size="14" />
          {{ lastSaved ?? "Nothing saved here yet. Values come from .env." }}
        </p>
      </div>
    </VCardText>

    <VCardText
      v-if="integration.missing.length || integration.notice || store.testResult || !props.canEdit"
      class="pt-0 d-flex flex-column gap-3"
    >
      <VAlert
        v-if="!props.canEdit"
        type="info"
        variant="tonal"
        density="compact"
        icon="tabler-eye"
      >
        You can see these settings, but your role can't change or test them.
      </VAlert>
      <VAlert
        v-if="integration.notice"
        type="info"
        variant="tonal"
        density="compact"
        icon="tabler-power"
      >
        {{ integration.notice }}
      </VAlert>
      <VAlert
        v-if="integration.missing.length"
        type="warning"
        variant="tonal"
        density="compact"
        icon="tabler-alert-triangle"
      >
        {{ integration.status === "not_configured" ? "Not set up yet." : "Almost there." }}
        Fill in <b>{{ integration.missing.join(", ") }}</b> to turn it on.
      </VAlert>
      <VAlert
        v-if="store.testResult"
        :type="store.testResult.ok ? 'success' : 'error'"
        variant="tonal"
        density="compact"
        :icon="store.testResult.ok ? 'tabler-plug-connected' : 'tabler-plug-connected-x'"
        closable
        @click:close="store.testResult = null"
      >
        <div class="font-weight-semibold">
          {{ store.testResult.ok ? "Connection works" : "Connection failed" }}
        </div>
        <div class="text-body-2">{{ store.testResult.message }}</div>
      </VAlert>
    </VCardText>

    <VDivider />

    <VForm @submit.prevent="store.save()">
      <VCardText class="integration-panel__fields">
        <VRow>
          <VCol
            v-for="field in integration.fields"
            :key="`${integration.key}-${field.key}`"
            cols="12"
            :md="isWideField(field) ? 12 : 6"
          >
            <IntegrationField :field="field" :readonly="!props.canEdit" />
          </VCol>
        </VRow>
      </VCardText>

      <template v-if="props.canEdit">
        <VDivider />
        <VCardText class="integration-panel__footer">
          <span class="integration-panel__note">
            <VIcon icon="tabler-shield-lock" size="16" />
            Saved values are encrypted and take priority over .env.
          </span>
          <div class="integration-panel__actions">
          <VBtn
            v-if="store.isDirty"
            variant="text"
            color="secondary"
            :disabled="store.isSaving"
            @click="store.resetDraft()"
          >
            Discard
          </VBtn>
          <span v-if="integration.testable" class="d-inline-block">
            <VBtn
              variant="tonal"
              color="secondary"
              prepend-icon="tabler-plug-connected"
              :loading="store.isTesting"
              :disabled="Boolean(testBlockedReason) || store.isSaving"
              @click="startTest"
            >
              Test connection
            </VBtn>
            <VTooltip v-if="testBlockedReason" activator="parent" location="top">
              {{ testBlockedReason }}
            </VTooltip>
          </span>
          <VBtn
            type="submit"
            prepend-icon="tabler-device-floppy"
            :loading="store.isSaving"
            :disabled="!store.isDirty"
          >
            Save changes
          </VBtn>
          </div>
        </VCardText>
      </template>
    </VForm>

    <VDialog v-model="isTestDialogOpen" max-width="420">
      <VCard v-if="testRecipient">
        <VCardItem>
          <VCardTitle>{{ testRecipient.title }}</VCardTitle>
        </VCardItem>
        <VForm @submit.prevent="runTest">
          <VCardText>
            <AppTextField
              v-model="testEmail"
              :label="testRecipient.label"
              type="email"
              autofocus
              prepend-inner-icon="tabler-at"
            />
          </VCardText>
          <VCardActions class="justify-end px-6 pb-5">
            <VBtn variant="text" color="secondary" @click="isTestDialogOpen = false">Cancel</VBtn>
            <VBtn type="submit" variant="flat" :disabled="!testEmail">{{ testRecipient.action }}</VBtn>
          </VCardActions>
        </VForm>
      </VCard>
    </VDialog>
  </VCard>
</template>

<style scoped>
.integration-panel__header {
  display: flex;
  align-items: flex-start;
  gap: 16px;
}

.integration-panel__meta {
  display: flex;
  align-items: center;
  margin: 8px 0 0;
  color: var(--wm-muted);
  font-size: 12px;
  gap: 5px;
}

.integration-panel__fields {
  padding-block: 20px 12px;
}

.integration-panel__footer {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  background: var(--wm-subtle);
  gap: 10px;
}

.integration-panel__actions {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  margin-inline-start: auto;
  gap: 8px;
}

.integration-panel__note {
  display: inline-flex;
  align-items: center;
  color: var(--wm-muted);
  font-size: 12px;
  gap: 6px;
}
</style>

<script setup>
import { useIntegrationStore } from "@/store/features/setting/integration";

// One integration field: the input for its type plus where its value comes from.
const props = defineProps({
  field: { type: Object, required: true },
  readonly: { type: Boolean, default: false },
});

const store = useIntegrationStore();
const isRevealed = ref(false);

const model = computed({
  get: () => store.draft[props.field.key],
  set: (value) => {
    store.draft[props.field.key] = value ?? (props.field.type === "boolean" ? false : "");
    store.keepSavedValue(props.field.key);
  },
});

const isReverting = computed(() => store.clear.includes(props.field.key));
const isChanged = computed(() => store.draft[props.field.key] !== store.original[props.field.key]);
const errorMessages = computed(() => store.errors[props.field.key] ?? []);

const badge = computed(() => {
  if (isReverting.value)
    return props.field.env_set
      ? { text: "Uses .env after saving", color: "warning", icon: "tabler-arrow-back-up" }
      : { text: "Cleared after saving", color: "warning", icon: "tabler-eraser" };
  if (isChanged.value) return { text: "Unsaved", color: "warning", icon: "tabler-pencil" };

  return {
    settings: { text: "Saved here", color: "primary", icon: "tabler-database" },
    env: { text: "From .env", color: "info", icon: "tabler-file-code" },
    none: { text: "Not set", color: "secondary", icon: "tabler-circle-dashed" },
  }[props.field.source];
});

const canUseEnv = computed(
  () => !props.readonly && props.field.source === "settings" && !isReverting.value,
);

const secretPlaceholder = computed(() => {
  if (!props.field.is_set) return props.field.placeholder ?? "Not set";
  const where = props.field.source === "settings" ? "Saved" : "Set in .env";

  return `${where} · ${props.field.hint} · type to replace`;
});

const inputType = computed(() => {
  if (props.field.secret && !isRevealed.value) return "password";

  return { email: "email", url: "url", number: "number" }[props.field.type] ?? "text";
});

const selectItems = computed(() => props.field.options);
const hasValue = computed(() => model.value !== "" && model.value !== null && model.value !== undefined);
const resetLabel = computed(() => (props.field.env_set ? "Use .env" : "Clear"));
const resetTooltip = computed(() =>
  props.field.env_set
    ? "Remove the value saved here and use the .env value instead"
    : "Remove the value saved here. There is no .env value, so the field will be empty.",
);
</script>

<template>
  <div class="integration-field">
    <div class="integration-field__head" :class="{ 'integration-field__head--switch': props.field.type === 'boolean' }">
      <VSwitch
        v-if="props.field.type === 'boolean'"
        :id="`integration-${props.field.key}`"
        v-model="model"
        :label="props.field.label"
        :disabled="props.readonly"
        color="primary"
        inset
        density="compact"
        hide-details
      />
      <label
        v-else
        :for="`integration-${props.field.key}`"
        class="integration-field__label"
      >
        {{ props.field.label }}
        <VIcon v-if="props.field.secret" icon="tabler-lock" size="13" class="text-medium-emphasis" />
      </label>
      <VSpacer />
      <VChip size="x-small" variant="tonal" :color="badge.color" :prepend-icon="badge.icon" label>
        {{ badge.text }}
      </VChip>
      <VBtn
        v-if="canUseEnv"
        size="x-small"
        variant="text"
        color="secondary"
        class="px-1"
        @click="store.useEnvValue(props.field.key)"
      >
        {{ resetLabel }}
        <VTooltip activator="parent" location="top">{{ resetTooltip }}</VTooltip>
      </VBtn>
      <VBtn
        v-else-if="isReverting"
        size="x-small"
        variant="text"
        color="secondary"
        class="px-1"
        @click="store.keepSavedValue(props.field.key)"
      >
        Undo
      </VBtn>
    </div>

    <p v-if="props.field.type === 'boolean' && errorMessages.length" class="integration-field__error">
      {{ errorMessages[0] }}
    </p>

    <VSelect
      v-if="props.field.type === 'select'"
      :id="`integration-${props.field.key}`"
      v-model="model"
      :items="selectItems"
      :disabled="props.readonly"
      :error-messages="errorMessages"
      placeholder="Not set"
      :clearable="hasValue && !props.readonly"
      :menu-props="{ contentClass: ['app-inner-list', 'app-select__content', 'v-select__content'] }"
    />

    <VTextarea
      v-else-if="props.field.type === 'textarea'"
      :id="`integration-${props.field.key}`"
      v-model="model"
      :placeholder="props.field.secret ? secretPlaceholder : props.field.placeholder"
      :disabled="props.readonly"
      :error-messages="errorMessages"
      rows="4"
      auto-grow
      persistent-placeholder
      class="integration-field__mono"
      spellcheck="false"
    />

    <VTextField
      v-else-if="props.field.type !== 'boolean'"
      :id="`integration-${props.field.key}`"
      v-model="model"
      :type="inputType"
      :placeholder="props.field.secret ? secretPlaceholder : props.field.placeholder"
      :disabled="props.readonly"
      :error-messages="errorMessages"
      :append-inner-icon="props.field.secret ? (isRevealed ? 'tabler-eye-off' : 'tabler-eye') : undefined"
      autocomplete="off"
      spellcheck="false"
      @click:append-inner="isRevealed = !isRevealed"
    />

    <p v-if="props.field.help" class="integration-field__help">{{ props.field.help }}</p>
  </div>
</template>

<style scoped>
.integration-field__head {
  display: flex;
  align-items: center;
  gap: 4px;
  margin-block-end: 6px;
  min-block-size: 22px;
}

.integration-field__head > :deep(.v-chip),
.integration-field__head > :deep(.v-btn) {
  flex-shrink: 0;
}

.integration-field__head--switch {
  margin-block-end: 0;
  min-block-size: 36px;
}

.integration-field__error {
  margin: 2px 0 0;
  color: rgb(var(--v-theme-error));
  font-size: 12px;
}

.integration-field__label {
  display: inline-flex;
  align-items: center;
  color: rgba(var(--v-theme-on-surface), 0.87);
  font-size: 13px;
  font-weight: 600;
  gap: 4px;
}

.integration-field__help {
  margin: 4px 0 0;
  color: var(--wm-muted);
  font-size: 12px;
  line-height: 1.45;
}

.integration-field__mono :deep(textarea) {
  font-family: var(--font-mono);
  font-size: 12px;
  line-height: 1.5;
}
</style>

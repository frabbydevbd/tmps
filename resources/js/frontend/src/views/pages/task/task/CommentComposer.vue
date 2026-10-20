<script setup>
import { avatarColor, initials } from "@/views/pages/task/task/taskDisplay.js";

/**
 * Comment box with @mentions. People are shown as "@Name" while typing and
 * sent as <@employee id> tokens, so renaming someone never breaks a comment.
 */
const props = defineProps({
  // Saves the comment; the box clears when the returned promise resolves.
  submit: { type: Function, required: true },
  initialBody: { type: String, default: "" },
  initialMentions: { type: Array, default: () => [] },
  placeholder: { type: String, default: "Add a comment… Type @ to mention someone" },
  submitLabel: { type: String, default: "Comment" },
  autofocus: { type: Boolean, default: false },
  cancellable: { type: Boolean, default: false },
  rows: { type: [Number, String], default: 2 },
});
const emit = defineEmits(["cancel"]);

const TOKEN = /<@(\d+)>/g;

// Names chosen in this box, so "@Name" can be turned back into a token.
const chosen = ref(new Map(props.initialMentions.map((person) => [person.name, person.id])));
const toDisplay = (body) =>
  (body ?? "").replace(TOKEN, (match, id) => {
    const person = props.initialMentions.find((item) => item.id === Number(id));

    return person ? `@${person.name}` : "@someone";
  });

const text = ref(toDisplay(props.initialBody));
const isSaving = ref(false);
const textarea = ref(null);

const toTokens = (value) => {
  let body = value;
  [...chosen.value.entries()]
    .sort(([a], [b]) => b.length - a.length)
    .forEach(([name, id]) => {
      const escaped = name.replace(/[.*+?^${}()|[\]\\]/g, "\\$&");
      body = body.replace(new RegExp(`@${escaped}(?![\\p{L}\\p{N}])`, "gu"), `<@${id}>`);
    });

  return body.trim();
};

// Suggestions -------------------------------------------------------------

const suggestions = ref([]);
const activeIndex = ref(0);
const mentionQuery = ref(null);
let searchTimer = null;

const element = () => textarea.value?.$el?.querySelector("textarea");

const mentionAtCaret = () => {
  const field = element();
  if (!field) return null;
  const before = text.value.slice(0, field.selectionStart);
  const match = before.match(/(^|\s)@([\p{L}\p{N}._-]{0,30})$/u);

  return match ? { query: match[2], start: before.length - match[2].length - 1 } : null;
};

const closeSuggestions = () => {
  mentionQuery.value = null;
  suggestions.value = [];
};

const updateSuggestions = () => {
  const mention = mentionAtCaret();
  if (!mention) {
    closeSuggestions();

    return;
  }
  mentionQuery.value = mention;
  clearTimeout(searchTimer);
  searchTimer = setTimeout(async () => {
    try {
      const response = await $api("/task/assignable-employees", { query: { search_data: mention.query } });
      if (mentionQuery.value?.start !== mention.start) return;
      suggestions.value = (response.data ?? []).slice(0, 6);
      activeIndex.value = 0;
    } catch {
      suggestions.value = [];
    }
  }, 180);
};

const pick = async (person) => {
  const mention = mentionQuery.value;
  if (!mention) return;
  const field = element();
  const caret = field?.selectionStart ?? text.value.length;
  const insert = `@${person.name} `;
  text.value = text.value.slice(0, mention.start) + insert + text.value.slice(caret);
  chosen.value.set(person.name, person.id);
  closeSuggestions();
  await nextTick();
  const position = mention.start + insert.length;
  field?.focus();
  field?.setSelectionRange(position, position);
};

const onKeydown = (event) => {
  if (suggestions.value.length) {
    if (event.key === "ArrowDown" || event.key === "ArrowUp") {
      event.preventDefault();
      const step = event.key === "ArrowDown" ? 1 : -1;
      activeIndex.value = (activeIndex.value + step + suggestions.value.length) % suggestions.value.length;

      return;
    }
    if (event.key === "Enter" || event.key === "Tab") {
      event.preventDefault();
      pick(suggestions.value[activeIndex.value]);

      return;
    }
    if (event.key === "Escape") {
      event.stopPropagation();
      closeSuggestions();

      return;
    }
  }
  if (event.key === "Enter" && (event.metaKey || event.ctrlKey)) {
    event.preventDefault();
    save();
  } else if (event.key === "Escape" && props.cancellable) {
    emit("cancel");
  }
};

const canSave = computed(() => text.value.trim().length > 0 && !isSaving.value);

const save = async () => {
  if (!canSave.value) return;
  isSaving.value = true;
  try {
    await props.submit(toTokens(text.value));
    text.value = "";
    chosen.value = new Map();
    closeSuggestions();
  } catch {
    // The store already showed the error; keep the text so nothing is lost.
  } finally {
    isSaving.value = false;
  }
};

onMounted(() => {
  if (props.autofocus) nextTick(() => element()?.focus());
});
onBeforeUnmount(() => clearTimeout(searchTimer));
</script>

<template>
  <div class="comment-composer">
    <VTextarea
      ref="textarea"
      v-model="text"
      :placeholder="props.placeholder"
      persistent-placeholder
      :rows="props.rows"
      auto-grow
      max-rows="12"
      density="compact"
      variant="outlined"
      hide-details
      @update:model-value="updateSuggestions"
      @click="updateSuggestions"
      @keydown="onKeydown"
      @blur="closeSuggestions"
    />
    <VCard v-if="suggestions.length" class="mention-menu" elevation="6">
      <VList density="compact" class="py-1">
        <VListItem
          v-for="(person, index) in suggestions"
          :key="person.id"
          :active="index === activeIndex"
          @mousedown.prevent="pick(person)"
        >
          <template #prepend>
            <VAvatar :color="avatarColor(person.id)" variant="tonal" size="24" class="me-2">
              <span class="mention-initials">{{ initials(person.name) }}</span>
            </VAvatar>
          </template>
          <VListItemTitle class="text-body-2">{{ person.name }}</VListItemTitle>
          <VListItemSubtitle class="text-caption">
            {{ [person.department?.name, person.company?.name].filter(Boolean).join(" · ") || person.code }}
          </VListItemSubtitle>
        </VListItem>
      </VList>
    </VCard>
    <div class="d-flex align-center gap-2 mt-2">
      <span class="text-caption text-disabled">
        <kbd>@</kbd> mention · <kbd>Ctrl</kbd>+<kbd>Enter</kbd> to send
      </span>
      <VSpacer />
      <VBtn v-if="props.cancellable" variant="text" size="small" color="secondary" @click="emit('cancel')">Cancel</VBtn>
      <VBtn size="small" :disabled="!canSave" :loading="isSaving" @click="save">{{ props.submitLabel }}</VBtn>
    </div>
  </div>
</template>

<style scoped>
.comment-composer {
  position: relative;
}

.mention-menu {
  position: absolute;
  z-index: 20;
  inset-block-start: calc(100% - 36px);
  inset-inline-start: 0;
  min-inline-size: 260px;
}

.mention-initials {
  font-size: 10px;
  font-weight: 600;
}

kbd {
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  border-radius: 3px;
  font-family: var(--font-mono);
  font-size: 10px;
  padding-inline: 3px;
}
</style>

<script setup>
import { PerfectScrollbar } from "vue3-perfect-scrollbar";
import { useMagicKeys } from "@vueuse/core";
import { computed, ref, watch } from "vue";
import { useRouter } from "vue-router";
import navigation from "@/navigation/horizontal";

const props = defineProps({
  isDialogVisible: {
    type: Boolean,
    required: true,
  },
});

const emit = defineEmits(["update:isDialogVisible", "search"]);
const filteredResults = ref([]);

const router = useRouter();

const { ctrl_s, meta_s } = useMagicKeys({
  passive: false,
  onEventFired(e) {
    if (e.ctrlKey && e.key === "s" && e.type === "keydown") e.preventDefault();
  },
});

const refSearchInput = ref();
const searchQueryLocal = ref("");

watch([ctrl_s, meta_s], () => {
  emit("update:isDialogVisible", true);
});

const flattenNavigation = (items, category = "Pages") => {
  return items.flatMap((item) => {
    if (item.to) {
      return [
        {
          title: item.title,
          to: item.to,
          icon: item.icon?.icon || "tabler-circle",
          category: category,
        },
      ];
    }

    if (item.children) {
      return flattenNavigation(item.children, item.title || category);
    }

    return [];
  });
};

const allModules = computed(() => {
  return flattenNavigation(navigation);
});

const getMenu = () => {
  if (!searchQueryLocal.value) {
    filteredResults.value = [];
    return;
  }

  const query = searchQueryLocal.value.toLowerCase().trim();
  filteredResults.value = allModules.value
    .filter(
      (module) =>
        module.title.toLowerCase().includes(query) ||
        module.category.toLowerCase().includes(query),
    )
    .slice(0, 10)
    .reduce((acc, module) => {
      if (!acc[module.category]) {
        acc[module.category] = [];
      }
      acc[module.category].push(module);
      return acc;
    }, {});
};

const handleModuleClick = (module) => {
  if (module.to) {
    router.push(module.to);
    clearSearchAndCloseDialog();
  }
};

const clearSearchAndCloseDialog = () => {
  searchQueryLocal.value = "";
  emit("update:isDialogVisible", false);
};

const dialogModelValueUpdate = (val) => {
  searchQueryLocal.value = "";
  emit("update:isDialogVisible", val);
};

onMounted(() => {
  searchQueryLocal.value = "";
  emit("search", searchQueryLocal.value);
});

watch(
  () => props.isDialogVisible,
  (val) => {
    searchQueryLocal.value = "";
    if (val) {
      nextTick(() => {
        filteredResults.value = [];
        refSearchInput.value?.focus();
      });
    }
  },
);

watch(
  () => searchQueryLocal.value,
  (val) => {
    getMenu();
  },
);
</script>

<template>
  <VDialog
    max-width="600"
    :model-value="props.isDialogVisible"
    :height="$vuetify.display.smAndUp ? '531' : '100%'"
    :fullscreen="$vuetify.display.width < 600"
    class="app-bar-search-dialog"
    @update:model-value="dialogModelValueUpdate"
    @keyup.esc="clearSearchAndCloseDialog"
  >
    <VCard height="100%" width="100%" class="position-relative">
      <VCardText class="px-4" style="padding-block: 1rem 1.2rem">
        <v-form>
          <VTextField
            ref="refSearchInput"
            v-model="searchQueryLocal"
            autofocus
            density="compact"
            variant="plain"
            class="app-bar-search-input"
            @keyup.esc="clearSearchAndCloseDialog"
            @update:model-value="$emit('search', searchQueryLocal)"
          >
            <template #prepend-inner>
              <div class="d-flex align-center text-high-emphasis me-1">
                <VIcon size="24" icon="tabler-search" />
              </div>
            </template>

            <template #append-inner>
              <div class="d-flex align-start">
                <div
                  class="text-base text-disabled cursor-pointer me-3"
                  @click="clearSearchAndCloseDialog"
                >
                  [esc]
                </div>

                <VIcon
                  icon="tabler-x"
                  size="24"
                  @click="clearSearchAndCloseDialog"
                />
              </div>
            </template>
          </VTextField>
        </v-form>
      </VCardText>

      <VDivider />

      <PerfectScrollbar
        :options="{ wheelPropagation: false, suppressScrollX: true }"
        class="h-100"
      >
        <VList
          v-if="Object.keys(filteredResults).length > 0"
          class="app-bar-search-list rounded-0"
        >
          <template
            v-for="(modules, category) in filteredResults"
            :key="category"
          >
            <VListSubheader class="text-xs">{{ category }}</VListSubheader>

            <VListItem
              v-for="(module, index) in modules"
              :key="module.title + index"
              link
              tabindex="0"
              @click="handleModuleClick(module)"
            >
              <template #prepend>
                <VIcon :icon="module.icon" size="20" class="me-2" />
              </template>

              <VListItemTitle class="text-sm font-weight-medium">
                {{ module.title }}
              </VListItemTitle>

              <template #append>
                <div class="enter-icon">
                  <VIcon icon="tabler-corner-down-left" size="20" />
                </div>
              </template>
            </VListItem>
          </template>
        </VList>

        <div
          v-else-if="searchQueryLocal && searchQueryLocal.trim()?.length >= 6"
          class="text-center text-body-1 mt-4"
        >
          <div class="h-100">
            <slot name="noData">
              <VCardText class="h-100">
                <div
                  class="app-bar-search-suggestions d-flex flex-column align-center justify-center text-high-emphasis h-100"
                >
                  <VIcon size="75" icon="tabler-file-x" />
                  <div
                    class="d-flex align-center flex-wrap justify-center gap-2 text-h6 my-3"
                  >
                    <span>No Result For </span>
                    <span>"{{ searchQueryLocal }}"</span>
                  </div>
                  <slot name="noDataSuggestion" />
                </div>
              </VCardText>
            </slot>
          </div>
        </div>

        <div v-else class="text-center text-body-1 mt-4">
          Start typing to search leads & modules...
        </div>
      </PerfectScrollbar>
    </VCard>
  </VDialog>
</template>

<style lang="scss">
.app-bar-search-suggestions {
  .app-bar-search-suggestion {
    &:hover {
      color: rgb(var(--v-theme-primary));
    }
  }
}

.app-bar-search-dialog {
  .app-bar-search-input {
    .v-field__input {
      padding-block-start: 0.2rem;
    }
  }

  .app-bar-search-list {
    .v-list-item,
    .v-list-subheader {
      font-size: 0.75rem;
      padding-inline: 1rem;
    }

    .v-list-item {
      border-radius: 6px;
      margin-block-end: 0.125rem;
      margin-inline: 0.5rem;

      .v-list-item__append {
        .enter-icon {
          visibility: hidden;
        }
      }

      &:hover,
      &:active,
      &:focus {
        .v-list-item__append {
          .enter-icon {
            visibility: visible;
          }
        }
      }
    }

    .v-list-subheader {
      line-height: 1;
      min-block-size: auto;
      padding-block: 16px 8px;
      padding-inline-start: 1rem;
      text-transform: uppercase;
    }
  }
}

@supports selector(:focus-visible) {
  .app-bar-search-dialog {
    .v-list-item:focus-visible::after {
      content: none;
    }
  }
}
</style>

<style lang="scss" scoped>
.card-list {
  --v-card-list-gap: 16px;
}
</style>

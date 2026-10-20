<script setup>
import Shepherd from "shepherd.js";
import { withQuery } from "ufo";

defineOptions({
  // 👉 Is App Search Bar Visible
  inheritAttrs: false,
});

const isAppSearchBarVisible = ref(false);

const closeSearchBar = () => {
  isAppSearchBarVisible.value = false;
};

const LazyAppBarSearch = defineAsyncComponent(() =>
  import("@core/components/AppBarSearch.vue")
);

// 👉 Keyboard shortcut handler
const handleKeydown = (e) => {
  const isMac = navigator.platform.toUpperCase().includes("MAC");

  if (
    (isMac && e.metaKey && e.key.toLowerCase() === "k") ||
    (!isMac && e.ctrlKey && e.key.toLowerCase() === "k")
  ) {
    e.preventDefault();

    // close active tour if any
    Shepherd.activeTour?.cancel();

    isAppSearchBarVisible.value = true;
  }
};

onMounted(() => {
  window.addEventListener("keydown", handleKeydown);
});

onBeforeUnmount(() => {
  window.removeEventListener("keydown", handleKeydown);
});
</script>

<template>
  <button
    type="button"
    class="topbar-search"
    v-bind="$attrs"
    aria-label="Search"
    @click="Shepherd.activeTour?.cancel(); isAppSearchBarVisible = !isAppSearchBarVisible"
  >
    <VIcon icon="tabler-search" size="15" />
    <span class="topbar-search__text">Search pages…</span>
    <kbd>&#8984;K</kbd>
  </button>

  <!-- 👉 App Bar Search -->
  <LazyAppBarSearch v-model:isDialogVisible="isAppSearchBarVisible">
  </LazyAppBarSearch>
</template>

<style lang="scss">
@use "@styles/variables/vuetify.scss";

.meta-key {
  border: thin solid rgba(var(--v-border-color), var(--v-border-opacity));
  border-radius: 6px;
  block-size: 1.5625rem;
  font-size: 0.8125rem;
  line-height: 1.3125rem;
  padding-block: 0.125rem;
  padding-inline: 0.25rem;
}

.app-bar-search-dialog {
  .custom-letter-spacing {
    letter-spacing: 0.8px;
  }

  .card-list {
    --v-card-list-gap: 8px;
  }
}
</style>

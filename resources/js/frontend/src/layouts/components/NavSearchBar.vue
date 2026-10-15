<script setup>
import Shepherd from "shepherd.js";
import { withQuery } from "ufo";
import { useConfigStore } from "@core/stores/config";

defineOptions({
  // 👉 Is App Search Bar Visible
  inheritAttrs: false,
});

const configStore = useConfigStore();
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
  <div
    class="d-flex align-center cursor-pointer"
    v-bind="$attrs"
    style="user-select: none"
    @click="isAppSearchBarVisible = !isAppSearchBarVisible"
  >
    <!-- 👉 Search Trigger button -->
    <!-- close active tour while opening search bar using icon -->
    <IconBtn @click="Shepherd.activeTour?.cancel()">
      <VIcon icon="tabler-search" />
    </IconBtn>

    <span
      v-if="configStore.appContentLayoutNav === 'vertical'"
      class="d-none d-md-flex align-center text-disabled ms-2"
      @click="Shepherd.activeTour?.cancel()"
    >
      <span class="me-2">Search</span>
      <span class="meta-key">&#8984;K</span>
    </span>
  </div>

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

<script setup>
import { usePermissionStore } from "@/store/Permission.js";
import { TASK_LAYOUTS, useTaskStore } from "@/store/features/task/Task.js";

// Saved views: filters, layout, grouping and table columns under a name.
// Own views can be shared with a team, department or company; views shared
// with the user can be applied or copied, not changed.
const props = defineProps({
  // Icon-only button unless a view is applied.
  compact: { type: Boolean, default: false },
});

const taskStore = useTaskStore();
const permission = usePermissionStore();
const canShare = computed(() => !!permission.getPermission.task?.shareView);
const isOpen = ref(false);

const myViews = computed(() => taskStore.savedViews.filter((view) => view.is_mine));
const sharedViews = computed(() => taskStore.savedViews.filter((view) => !view.is_mine));
const layoutIcon = (layout) => TASK_LAYOUTS.find((item) => item.value === layout)?.icon ?? "tabler-list";
const AUDIENCE_ICONS = { team: "tabler-users-group", department: "tabler-sitemap", company: "tabler-building" };
const AUDIENCE_TITLES = { team: "Team", department: "Department", company: "Company" };

// One dialog saves a new view or changes who an existing one is shared with.
const dialog = reactive({ open: false, view: null, name: "", audience: "private", errors: {}, busy: false });
const audienceItems = computed(() => [
  { value: "private", title: "Only me", icon: "tabler-lock" },
  ...taskStore.shareAudiences.map((option) => ({
    value: `${option.audience}:${option.id}`,
    title: option.name,
    subtitle: AUDIENCE_TITLES[option.audience],
    icon: AUDIENCE_ICONS[option.audience],
  })),
]);
const sharingOf = (value) => {
  if (value === "private") return { audience: null, audience_id: null };
  const [audience, id] = value.split(":");

  return { audience, audience_id: Number(id) };
};

const openDialog = ({ view = null, name = "" } = {}) => {
  isOpen.value = false;
  Object.assign(dialog, {
    open: true,
    view,
    name: view?.name ?? name,
    audience: view?.audience ? `${view.audience.type}:${view.audience.id}` : "private",
    errors: {},
    busy: false,
  });
  if (canShare.value && !taskStore.shareAudiences.length) taskStore.fetchShareAudiences().catch(() => {});
};

const submit = async () => {
  if (!dialog.view && !dialog.name.trim()) {
    dialog.errors = { name: "Please enter a name." };

    return;
  }
  dialog.busy = true;
  try {
    const sharing = canShare.value ? sharingOf(dialog.audience) : {};
    if (dialog.view) await taskStore.shareView(dialog.view, sharing);
    else await taskStore.saveView(dialog.name.trim(), sharing);
    dialog.open = false;
  } catch (error) {
    dialog.errors = { name: error.data?.errors?.name?.[0], audience: error.data?.errors?.audience_id?.[0] };
  } finally {
    dialog.busy = false;
  }
};

const apply = (view) => {
  isOpen.value = false;
  taskStore.applyView(view);
};

// A shared view is copied by applying it and saving the result as the user's own.
const copy = (view) => {
  taskStore.applyView(view);
  taskStore.activeViewId = null;
  openDialog({ name: `${view.name} (copy)`.slice(0, 60) });
};

onMounted(() => taskStore.fetchSavedViews());
</script>

<template>
  <VMenu v-model="isOpen" location="bottom start" :close-on-content-click="false">
    <template #activator="{ props: menuProps }">
      <button v-bind="menuProps" type="button" class="facet-btn views-btn" :class="{ 'is-active': taskStore.activeView }" aria-label="Saved views">
        <VIcon :icon="taskStore.activeView && !taskStore.activeView.is_mine ? 'tabler-users' : 'tabler-bookmarks'" size="14" />
        <span v-if="taskStore.activeView" class="facet-btn__value text-truncate">{{ taskStore.activeView.name }}</span>
        <span v-else-if="!props.compact" class="facet-btn__value">Views</span>
        <VIcon v-if="!props.compact || taskStore.activeView" icon="tabler-chevron-down" size="14" class="text-disabled" />
      </button>
    </template>

    <VCard width="320">
      <VList density="compact" class="py-1 views-list">
        <VListSubheader>My views</VListSubheader>
        <VListItem
          v-for="view in myViews"
          :key="view.id"
          :active="taskStore.activeViewId === view.id"
          color="primary"
          @click="apply(view)"
        >
          <template #prepend>
            <VIcon :icon="layoutIcon(view.layout)" size="18" class="me-2" />
          </template>
          <VListItemTitle>{{ view.name }}</VListItemTitle>
          <VListItemSubtitle v-if="view.audience" class="d-flex align-center gap-1">
            <VIcon :icon="AUDIENCE_ICONS[view.audience.type]" size="12" /> Shared with {{ view.audience.name }}
          </VListItemSubtitle>
          <template #append>
            <IconBtn v-if="canShare" size="x-small" :aria-label="`Share ${view.name}`" @click.stop="openDialog({ view })">
              <VIcon :icon="view.audience ? 'tabler-users' : 'tabler-share'" size="16" :color="view.audience ? 'primary' : undefined" />
              <VTooltip activator="parent">{{ view.audience ? "Change sharing" : "Share" }}</VTooltip>
            </IconBtn>
            <IconBtn size="x-small" :aria-label="`Delete ${view.name}`" @click.stop="taskStore.deleteView(view)">
              <VIcon icon="tabler-trash" size="16" />
            </IconBtn>
          </template>
        </VListItem>
        <div v-if="!myViews.length" class="text-body-2 text-disabled px-4 pb-2">
          Save filters, layout and columns you use often.
        </div>

        <template v-if="sharedViews.length">
          <VListSubheader>Shared with me</VListSubheader>
          <VListItem
            v-for="view in sharedViews"
            :key="view.id"
            :active="taskStore.activeViewId === view.id"
            color="primary"
            @click="apply(view)"
          >
            <template #prepend>
              <VIcon :icon="layoutIcon(view.layout)" size="18" class="me-2" />
            </template>
            <VListItemTitle>{{ view.name }}</VListItemTitle>
            <VListItemSubtitle>{{ view.owner?.name }} · {{ view.audience?.name }}</VListItemSubtitle>
            <template #append>
              <IconBtn size="x-small" :aria-label="`Copy ${view.name} to my views`" @click.stop="copy(view)">
                <VIcon icon="tabler-copy" size="16" />
                <VTooltip activator="parent">Save a copy to change it</VTooltip>
              </IconBtn>
            </template>
          </VListItem>
        </template>
      </VList>
      <VDivider />
      <VList density="compact" class="py-1">
        <VListItem
          v-if="taskStore.activeView?.is_mine"
          prepend-icon="tabler-device-floppy"
          :title="`Update “${taskStore.activeView.name}”`"
          :subtitle="taskStore.activeView.audience ? `Everyone it is shared with sees the change` : 'Save the current filters into this view'"
          @click="isOpen = false; taskStore.updateView(taskStore.activeView).catch(() => {})"
        />
        <VListItem prepend-icon="tabler-plus" title="Save current view…" @click="openDialog()" />
      </VList>
    </VCard>
  </VMenu>

  <VDialog v-model="dialog.open" max-width="440">
    <VCard :title="dialog.view ? `Share “${dialog.view.name}”` : 'Save view'">
      <VForm @submit.prevent="submit">
        <VCardText class="d-flex flex-column gap-4">
          <AppTextField
            v-if="!dialog.view"
            v-model="dialog.name"
            label="Name"
            placeholder="e.g. Engineering overdue"
            maxlength="60"
            autofocus
            :error-messages="dialog.errors.name"
          />
          <template v-if="canShare">
            <AppSelect
              v-model="dialog.audience"
              label="Who can use it"
              :items="audienceItems"
              item-title="title"
              item-value="value"
              :error-messages="dialog.errors.audience"
            >
              <template #item="{ props: itemProps, item }">
                <VListItem v-bind="itemProps" :prepend-icon="item.raw.icon" :subtitle="item.raw.subtitle" />
              </template>
            </AppSelect>
            <p class="text-caption text-medium-emphasis mb-0">
              People it is shared with can apply and copy the view, but only you can change it. Each person still sees only the tasks they have access to.
            </p>
          </template>
        </VCardText>
        <VCardActions class="px-6 pb-5">
          <VSpacer />
          <VBtn variant="text" @click="dialog.open = false">Cancel</VBtn>
          <VBtn type="submit" variant="flat" :loading="dialog.busy">{{ dialog.view ? "Save sharing" : "Save view" }}</VBtn>
        </VCardActions>
      </VForm>
    </VCard>
  </VDialog>
</template>

<style scoped>
.views-btn {
  max-inline-size: 13rem;
}

.views-list {
  overflow-y: auto;
  max-block-size: 60vh;
}
</style>

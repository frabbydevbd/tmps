<script setup>
import { useNotificationStore } from "@/store/Notification.js";
import { avatarColor, formatDate, formatDateTime, initials, timeAgo } from "@/views/pages/task/task/taskDisplay.js";

const store = useNotificationStore();
const router = useRouter();
const isOpen = ref(false);
const isSettingsOpen = ref(false);

/** What happened, read after the actor's name. */
const describe = (item) => {
  const details = item.details ?? {};
  switch (item.kind) {
    case "assigned":
      return details.role === "reviewer" ? "made you the reviewer of" : "assigned you";
    case "member_added":
      return "added you as a supporting member on";
    case "mentioned":
      return details.is_reply ? "mentioned you in a reply on" : "mentioned you on";
    case "commented":
      return details.is_reply ? "replied on" : "commented on";
    case "review_requested":
      return "asked you to review";
    case "reviewed":
      return details.event === "review_approved" ? "approved" : "asked for changes on";
    case "status_changed":
      return details.to ? `moved to ${details.to}:` : "changed the status of";
    case "due_soon":
      return "Due tomorrow:";
    case "overdue":
      return `Overdue since ${formatDate(details.due_date)}:`;
    case "action_overdue":
      return `Your action item is ${details.days_overdue} day${details.days_overdue === 1 ? "" : "s"} overdue:`;
    case "action_escalated":
      return `${details.owner ?? "An"}'s action item is ${details.days_overdue} days overdue:`;
    case "meeting_request":
      return details.retimed ? "moved the time of a meeting request; please answer again:" : "asked you to a meeting:";
    case "request_answered":
      return (item.actor ? "" : `${details.by ?? "Someone"} `)
        + ({ accepted: "accepted your meeting request:", tentative: "said maybe to your meeting request:", declined: "declined your meeting request:" }[details.response] ?? "answered your meeting request:");
    case "request_all_answered":
      return `Everyone answered (${details.counts?.accepted ?? 0} accepted) — ready to confirm:`;
    case "meeting_confirmed":
      return details.auto ? "accepted, so the meeting is confirmed:" : "confirmed the meeting:";
    case "request_closed":
      return "Meeting request closed:";
    case "request_unconfirmed":
      return "Starts within a day and is not confirmed yet:";
    default:
      return "updated";
  }
};

const ICONS = {
  assigned: ["tabler-user-check", "primary"],
  member_added: ["tabler-user-plus", "info"],
  mentioned: ["tabler-at", "primary"],
  commented: ["tabler-message", "info"],
  review_requested: ["tabler-checkup-list", "warning"],
  reviewed: ["tabler-rosette-discount-check", "success"],
  status_changed: ["tabler-arrows-exchange", "secondary"],
  due_soon: ["tabler-calendar-due", "warning"],
  overdue: ["tabler-alarm", "error"],
  action_overdue: ["tabler-alarm", "error"],
  action_escalated: ["tabler-alert-triangle", "error"],
  meeting_request: ["tabler-mail-question", "primary"],
  request_answered: ["tabler-message-check", "info"],
  request_all_answered: ["tabler-checklist", "success"],
  meeting_confirmed: ["tabler-calendar-check", "success"],
  request_closed: ["tabler-calendar-x", "secondary"],
  request_unconfirmed: ["tabler-hourglass", "warning"],
};
const iconOf = (item) => ICONS[item.kind] ?? ["tabler-bell", "secondary"];
const isSystem = (item) => !item.actor;

const open = async (item) => {
  await store.markRead(item);
  if (!item.is_accessible) return;
  if (item.meeting?.id) {
    isOpen.value = false;
    router.push({ name: "meeting-meeting-id", params: { id: item.meeting.id } });

    return;
  }
  if (!item.task?.id) return;
  isOpen.value = false;
  router.push({ name: "task-task-id", params: { id: item.task.id } });
};

const setFilter = (value) => {
  store.filter = value;
  store.fetch();
};

watch(isOpen, (value) => {
  if (value) store.fetch();
});

const openSettings = async () => {
  isOpen.value = false;
  isSettingsOpen.value = true;
  await store.fetchPreferences();
};

onMounted(() => store.startPolling());
onBeforeUnmount(() => store.stopPolling());
</script>

<template>
  <VMenu v-model="isOpen" location="bottom end" :close-on-content-click="false" offset="10">
    <template #activator="{ props: menuProps }">
      <IconBtn v-bind="menuProps" size="small" class="me-1" aria-label="Notifications">
        <VBadge :model-value="store.unreadCount > 0" :content="store.unreadCount > 99 ? '99+' : store.unreadCount" color="error" offset-x="2" offset-y="2">
          <VIcon icon="tabler-bell" size="22" />
        </VBadge>
      </IconBtn>
    </template>

    <VCard width="400" max-width="calc(100vw - 24px)" class="notification-panel">
      <div class="d-flex align-center gap-2 px-4 pt-3 pb-2">
        <h6 class="text-h6">Notifications</h6>
        <VSpacer />
        <VBtn v-if="store.unreadCount" variant="text" size="small" @click="store.markAllRead()">Mark all read</VBtn>
        <IconBtn size="small" aria-label="Notification settings" @click="openSettings">
          <VIcon icon="tabler-settings" size="18" />
        </IconBtn>
      </div>
      <VTabs :model-value="store.filter" density="compact" class="px-2 panel-tabs" @update:model-value="setFilter">
        <VTab value="all">All</VTab>
        <VTab value="unread">
          Unread
          <span v-if="store.unreadCount" class="tab-count">{{ store.unreadCount }}</span>
        </VTab>
      </VTabs>

      <div class="notification-list">
        <div v-if="store.isLoading && !store.items.length" class="pa-4">
          <VSkeletonLoader type="list-item-avatar-two-line@3" />
        </div>
        <div v-else-if="!store.items.length" class="text-center pa-8">
          <VIcon icon="tabler-bell-check" size="32" class="text-disabled mb-2" />
          <div class="text-body-2 text-medium-emphasis">
            {{ store.filter === "unread" ? "You're all caught up." : "No notifications yet." }}
          </div>
        </div>

        <button
          v-for="item in store.items"
          :key="item.id"
          type="button"
          class="notification-item"
          :class="{ 'is-unread': !item.read_at, 'is-hidden': !item.is_accessible }"
          @click="open(item)"
        >
          <VAvatar v-if="isSystem(item)" :color="iconOf(item)[1]" variant="tonal" size="34">
            <VIcon :icon="iconOf(item)[0]" size="18" />
          </VAvatar>
          <div v-else class="avatar-wrap">
            <VAvatar :color="avatarColor(item.actor.id)" variant="tonal" size="34">
              <span class="avatar-initials">{{ initials(item.actor.name) }}</span>
            </VAvatar>
            <span class="kind-badge" :class="`bg-${iconOf(item)[1]}`">
              <VIcon :icon="iconOf(item)[0]" size="11" />
            </span>
          </div>

          <div class="notification-body min-w-0 flex-grow-1 text-start">
            <template v-if="item.is_accessible">
              <div class="text-body-2 notification-text">
                <span v-if="item.actor" class="font-weight-medium text-high-emphasis">{{ item.actor.name }}</span>
                {{ describe(item) }}
                <span class="font-mono task-code">{{ item.task?.code ?? item.meeting?.code }}</span>
              </div>
              <div class="text-body-2 text-medium-emphasis text-truncate">{{ item.action_item?.title ?? item.task?.title ?? item.meeting?.title }}</div>
              <div v-if="item.action_item" class="text-caption text-medium-emphasis text-truncate">
                From {{ item.meeting.title }}<template v-if="item.details?.deferrals"> · deferred {{ item.details.deferrals }}×</template>
              </div>
              <div v-if="item.details?.reason" class="text-caption text-medium-emphasis text-truncate">“{{ item.details.reason }}”</div>
            </template>
            <div v-else class="text-body-2 text-disabled">{{ item.meeting ? "A meeting you can no longer open" : "A task you can no longer open" }}</div>
            <div class="text-caption text-disabled">
              {{ timeAgo(item.created_at) }}
              <VTooltip activator="parent">{{ formatDateTime(item.created_at) }}</VTooltip>
            </div>
          </div>
          <span v-if="!item.read_at" class="unread-dot" aria-label="Unread" />
        </button>

        <div v-if="store.hasMore" class="text-center py-2">
          <VBtn variant="text" size="small" @click="store.loadMore()">Show older</VBtn>
        </div>
      </div>
    </VCard>
  </VMenu>

  <VDialog v-model="isSettingsOpen" :width="$vuetify.display.smAndDown ? 'auto' : 460">
    <DialogCloseBtn @click="isSettingsOpen = false" />
    <VCard title="Notification settings" subtitle="Changes save right away.">
      <VCardText class="pt-2">
        <div v-for="preference in store.preferences" :key="preference.kind" class="d-flex align-center py-1">
          <span class="text-body-1 flex-grow-1">{{ preference.label }}</span>
          <VSwitch
            :model-value="preference.enabled"
            density="compact"
            hide-details
            inset
            @update:model-value="store.savePreference(preference.kind, $event)"
          />
        </div>
        <VSkeletonLoader v-if="!store.preferences.length" type="list-item@4" />
      </VCardText>
    </VCard>
  </VDialog>
</template>

<style scoped>
.panel-tabs {
  border-block-end: 1px solid rgba(var(--v-border-color), 0.08);
}

.tab-count {
  border-radius: 10px;
  background: rgba(var(--v-theme-error), 0.12);
  color: rgb(var(--v-theme-error));
  font-family: var(--font-mono);
  font-size: 10.5px;
  margin-inline-start: 6px;
  padding-inline: 6px;
}

.notification-list {
  max-block-size: min(460px, 70vh);
  overflow-y: auto;
}

.notification-item {
  position: relative;
  display: flex;
  align-items: flex-start;
  border: 0;
  border-block-end: 1px solid rgba(var(--v-border-color), 0.06);
  background: none;
  gap: 12px;
  inline-size: 100%;
  padding-block: 10px;
  padding-inline: 16px 28px;
}

.notification-item:hover {
  background: rgba(var(--v-theme-on-surface), 0.03);
}

.notification-item.is-unread {
  background: rgba(var(--v-theme-primary), 0.04);
}

.notification-item.is-hidden {
  cursor: default;
}

.notification-text {
  line-height: 1.35;
}

/* Long titles and reasons are cut with an ellipsis instead of widening the panel. */
.notification-body {
  overflow: hidden;
}

.task-code {
  color: rgb(var(--v-theme-primary));
  font-size: 12px;
}

.avatar-wrap {
  position: relative;
  flex: 0 0 auto;
}

.avatar-initials {
  font-size: 11px;
  font-weight: 600;
}

.kind-badge {
  position: absolute;
  display: flex;
  align-items: center;
  justify-content: center;
  border: 2px solid rgb(var(--v-theme-surface));
  border-radius: 50%;
  block-size: 18px;
  color: #fff;
  inline-size: 18px;
  inset-block-end: -4px;
  inset-inline-end: -4px;
}

.unread-dot {
  position: absolute;
  border-radius: 50%;
  background: rgb(var(--v-theme-primary));
  block-size: 8px;
  inline-size: 8px;
  inset-block-start: 16px;
  inset-inline-end: 12px;
}
</style>

<script setup>
import { usePermissionStore } from "@/store/Permission.js";
import { useTaskCommentStore } from "@/store/features/task/TaskComment.js";
import CommentComposer from "@/views/pages/task/task/CommentComposer.vue";
import { avatarColor, formatDateTime, initials, timeAgo } from "@/views/pages/task/task/taskDisplay.js";

const props = defineProps({
  task: { type: Object, required: true },
  // Drawer use: smaller avatars and tighter spacing.
  compact: { type: Boolean, default: false },
});

const commentStore = useTaskCommentStore();
const permission = usePermissionStore();
const canComment = computed(() => !!permission.getPermission.task?.access && !props.task.archived_at);

const replyingTo = ref(null);
const editingId = ref(null);

/**
 * Body pieces for safe rendering: plain text, mentions and links. Nothing is
 * rendered as HTML.
 */
const PIECES = /<@(\d+)>|(https?:\/\/[^\s<]+[^\s<.,;:!?)\]'"])/g;
const bodyParts = (comment) => {
  const parts = [];
  const body = comment.body ?? "";
  let last = 0;
  for (const match of body.matchAll(PIECES)) {
    if (match.index > last) parts.push({ type: "text", value: body.slice(last, match.index) });
    if (match[1]) {
      const person = (comment.mentions ?? []).find((item) => item.id === Number(match[1]));
      parts.push({ type: "mention", value: `@${person?.name ?? "someone"}` });
    } else {
      parts.push({ type: "link", value: match[2] });
    }
    last = match.index + match[0].length;
  }
  if (last < body.length) parts.push({ type: "text", value: body.slice(last) });

  return parts;
};

const reply = (thread) => (body) =>
  commentStore.add(body, thread.id).then(() => {
    replyingTo.value = null;
  });
const saveEdit = (comment) => (body) =>
  commentStore.update(comment, body).then(() => {
    editingId.value = null;
  });

const load = () => commentStore.fetch(props.task.id);
onMounted(load);
watch(() => props.task.id, load);
</script>

<template>
  <div class="task-comments" :class="{ 'is-compact': props.compact }">
    <CommentComposer v-if="canComment" :submit="(body) => commentStore.add(body)" class="mb-4" />
    <VAlert v-else-if="props.task.archived_at" type="info" variant="tonal" density="compact" class="mb-4">
      Restore this task to add comments.
    </VAlert>

    <div v-if="commentStore.isLoading && !commentStore.comments.length" class="d-flex flex-column gap-3">
      <VSkeletonLoader v-for="n in 2" :key="n" type="list-item-avatar-two-line" />
    </div>

    <div v-else-if="!commentStore.comments.length" class="empty text-center py-6">
      <VIcon icon="tabler-messages" size="28" class="text-disabled mb-2" />
      <div class="text-body-2 text-medium-emphasis">No comments yet. Ask a question or share an update.</div>
    </div>

    <div v-for="thread in commentStore.comments" :key="thread.id" class="thread">
      <template v-for="comment in [thread, ...(thread.replies ?? [])]" :key="comment.id">
        <div class="comment" :class="{ 'is-reply': comment.parent_id }">
          <VAvatar :color="avatarColor(comment.user?.id)" variant="tonal" :size="props.compact || comment.parent_id ? 26 : 30">
            <span class="avatar-initials">{{ initials(comment.user?.name ?? "?") }}</span>
          </VAvatar>
          <div class="comment__main min-w-0">
            <div class="d-flex align-center flex-wrap gap-x-2">
              <span class="text-body-2 font-weight-medium text-high-emphasis">{{ comment.user?.name ?? "Former user" }}</span>
              <span class="text-caption text-disabled">
                {{ timeAgo(comment.created_at) }}
                <VTooltip activator="parent">{{ formatDateTime(comment.created_at) }}</VTooltip>
              </span>
              <span v-if="comment.edited_at && !comment.is_deleted" class="text-caption text-disabled">
                · edited
                <VTooltip activator="parent">Edited {{ formatDateTime(comment.edited_at) }}</VTooltip>
              </span>
              <VSpacer />
              <VMenu v-if="comment.abilities?.edit || comment.abilities?.delete" location="bottom end">
                <template #activator="{ props: menuProps }">
                  <VBtn v-bind="menuProps" icon variant="text" size="x-small" class="comment__menu" aria-label="Comment actions">
                    <VIcon icon="tabler-dots" size="16" />
                  </VBtn>
                </template>
                <VList density="compact">
                  <VListItem v-if="comment.abilities.edit" prepend-icon="tabler-edit" title="Edit" @click="editingId = comment.id" />
                  <VListItem v-if="comment.abilities.delete" prepend-icon="tabler-trash" title="Delete" class="text-error" @click="commentStore.remove(comment)" />
                </VList>
              </VMenu>
            </div>

            <CommentComposer
              v-if="editingId === comment.id"
              :submit="saveEdit(comment)"
              :initial-body="comment.body"
              :initial-mentions="comment.mentions"
              submit-label="Save"
              autofocus
              cancellable
              class="mt-1"
              @cancel="editingId = null"
            />
            <div v-else-if="comment.is_deleted" class="text-body-2 text-disabled font-italic">This comment was deleted.</div>
            <div v-else class="comment__body text-body-2">
              <template v-for="(part, index) in bodyParts(comment)" :key="index">
                <span v-if="part.type === 'mention'" class="mention">{{ part.value }}</span>
                <a v-else-if="part.type === 'link'" :href="part.value" target="_blank" rel="noopener noreferrer nofollow">{{ part.value }}</a>
                <template v-else>{{ part.value }}</template>
              </template>
            </div>

            <button
              v-if="canComment && !comment.parent_id && !thread.is_deleted && replyingTo !== thread.id && editingId !== comment.id"
              type="button"
              class="reply-link text-caption"
              @click="replyingTo = thread.id"
            >
              Reply<template v-if="thread.replies?.length"> · {{ thread.replies.length }} repl{{ thread.replies.length === 1 ? "y" : "ies" }}</template>
            </button>
          </div>
        </div>
      </template>
      <div v-if="replyingTo === thread.id" class="reply-box">
        <CommentComposer
          :submit="reply(thread)"
          :placeholder="`Reply to ${thread.user?.name ?? 'this comment'}…`"
          submit-label="Reply"
          rows="1"
          autofocus
          cancellable
          @cancel="replyingTo = null"
        />
      </div>
    </div>

    <VBtn v-if="commentStore.hasMore" variant="text" size="small" prepend-icon="tabler-chevron-down" @click="commentStore.loadMore()">
      Show older comments
    </VBtn>
  </div>
</template>

<style scoped>
.thread {
  border-block-end: 1px solid rgba(var(--v-border-color), 0.07);
  padding-block: 10px;
}

.thread:last-of-type {
  border-block-end: 0;
}

.comment {
  display: flex;
  align-items: flex-start;
  gap: 10px;
  padding-block: 4px;
}

.comment.is-reply,
.reply-box {
  border-inline-start: 2px solid rgba(var(--v-theme-primary), 0.18);
  margin-inline-start: 14px;
  padding-inline-start: 16px;
}

.reply-box {
  padding-block: 6px 2px;
}

.comment__main {
  flex: 1 1 auto;
}

.comment__body {
  color: rgba(var(--v-theme-on-surface), 0.87);
  overflow-wrap: anywhere;
  white-space: pre-wrap;
}

.comment__menu {
  opacity: 0.6;
}

.comment:hover .comment__menu {
  opacity: 1;
}

.mention {
  border-radius: 4px;
  background: rgba(var(--v-theme-primary), 0.1);
  color: rgb(var(--v-theme-primary));
  font-weight: 500;
  padding-inline: 3px;
  white-space: nowrap;
}

.reply-link {
  border: 0;
  background: none;
  color: rgba(var(--v-theme-on-surface), 0.55);
  font-weight: 500;
  margin-block-start: 2px;
  padding: 0;
}

.reply-link:hover {
  color: rgb(var(--v-theme-primary));
}

.avatar-initials {
  font-size: 10px;
  font-weight: 600;
}
</style>

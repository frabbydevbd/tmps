import { defineStore } from "pinia";
import Swal from "sweetalert2";
import { useTaskStore } from "@/store/features/task/Task.js";

const firstError = (error, fallback) =>
  Object.values(error.data?.errors ?? {})[0]?.[0] ?? error.data?.message ?? fallback;

/**
 * Tell the author about mentioned people who cannot open the task: they were
 * not notified, because a mention never shares the task with them.
 */
const warnAboutHiddenMentions = (comment) => {
  const missed = (comment.mentions ?? []).filter((mention) => mention.can_access === false);
  if (!missed.length) return;
  const names = missed.map((mention) => mention.name).join(", ");
  errorAlert(`${names} cannot see this task, so ${missed.length === 1 ? "they were" : "they were all"} not notified. A mention does not share the task; add them as a follower if they should see it.`, "Mention not delivered");
};

// Comments of the task open on the detail page or in the drawer.
export const useTaskCommentStore = defineStore("TaskCommentStore", {
  state: () => ({
    taskId: null,
    comments: [],
    meta: null,
    isLoading: false,
  }),

  getters: {
    hasMore: (state) => !!state.meta && state.meta.current_page < state.meta.last_page,
  },

  actions: {
    async fetch(taskId) {
      if (this.taskId !== taskId) {
        this.comments = [];
        this.meta = null;
      }
      this.taskId = taskId;
      this.isLoading = true;
      try {
        const response = await $api(`/task/task/${taskId}/comments`, { query: { paginate: 20 } });
        if (this.taskId !== taskId) return;
        this.comments = response.data;
        this.meta = response.meta;
      } finally {
        this.isLoading = false;
      }
    },

    async loadMore() {
      if (!this.hasMore) return;
      const taskId = this.taskId;
      const response = await $api(`/task/task/${taskId}/comments`, {
        query: { paginate: 20, page: this.meta.current_page + 1 },
      });
      if (this.taskId !== taskId) return;
      const known = new Set(this.comments.map((comment) => comment.id));
      this.comments = [...this.comments, ...response.data.filter((comment) => !known.has(comment.id))];
      this.meta = response.meta;
    },

    async add(body, parentId = null) {
      try {
        const response = await $api(`/task/task/${this.taskId}/comments`, {
          method: "POST",
          body: { body, parent_id: parentId },
        });
        const comment = response.data;
        if (parentId) {
          const thread = this.comments.find((item) => item.id === comment.parent_id);
          if (thread) thread.replies = [...(thread.replies ?? []), comment];
        } else {
          this.comments = [{ ...comment, replies: [] }, ...this.comments];
          if (this.meta) this.meta.total += 1;
        }
        this.afterChange(1);
        warnAboutHiddenMentions(comment);

        return comment;
      } catch (error) {
        errorAlert(firstError(error, "Could not add the comment."));
        throw error;
      }
    },

    async update(comment, body) {
      try {
        const response = await $api(`/task/task/${this.taskId}/comments/${comment.id}`, { method: "PUT", body: { body } });
        this.replace({ ...response.data, replies: comment.replies });
        warnAboutHiddenMentions(response.data);

        return response.data;
      } catch (error) {
        errorAlert(firstError(error, "Could not save the comment."));
        throw error;
      }
    },

    async remove(comment) {
      const result = await Swal.fire({
        title: "Delete this comment?",
        text: comment.replies?.length ? "Its replies stay in the thread." : "This cannot be undone.",
        icon: "warning",
        showCancelButton: true,
        confirmButtonText: "<span style='color: #ffffff'>Delete</span>",
        cancelButtonText: "<span style='color: #ffffff'>Cancel</span>",
        confirmButtonColor: "#d33",
        cancelButtonColor: "#3085d6",
      });
      if (!result.isConfirmed) return;

      try {
        await $api(`/task/task/${this.taskId}/comments/${comment.id}`, { method: "DELETE" });
        this.dropDeleted(comment);
        this.afterChange(-1);
      } catch (error) {
        errorAlert(firstError(error, "Could not delete the comment."));
      }
    },

    /**
     * Same rule as the server: deleted replies disappear, and a deleted
     * comment stays only while its thread still has replies.
     */
    dropDeleted(comment) {
      if (comment.parent_id) {
        const thread = this.comments.find((item) => item.id === comment.parent_id);
        if (!thread) return;
        thread.replies = thread.replies.filter((reply) => reply.id !== comment.id);
        if (thread.is_deleted && !thread.replies.length) this.comments = this.comments.filter((item) => item.id !== thread.id);

        return;
      }
      this.comments = comment.replies?.length
        ? this.comments.map((item) =>
            item.id === comment.id ? { ...item, body: null, is_deleted: true, abilities: { edit: false, delete: false } } : item,
          )
        : this.comments.filter((item) => item.id !== comment.id);
    },

    replace(updated) {
      if (!updated.parent_id) {
        this.comments = this.comments.map((item) => (item.id === updated.id ? { ...updated, replies: item.replies } : item));

        return;
      }
      const thread = this.comments.find((item) => item.id === updated.parent_id);
      if (thread) thread.replies = thread.replies.map((reply) => (reply.id === updated.id ? updated : reply));
    },

    /** Keep the task's comment count and history in step. */
    afterChange(delta) {
      const taskStore = useTaskStore();
      if (taskStore.task?.id === this.taskId) {
        taskStore.task.comments_count = Math.max((taskStore.task.comments_count ?? 0) + delta, 0);
        taskStore.fetchActivities(this.taskId);
      }
    },
  },
});

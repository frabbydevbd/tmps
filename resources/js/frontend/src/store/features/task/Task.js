import ApiCrud from "@/@core/utils/api/ApiCrud";
import { defineStore } from "pinia";
import Swal from "sweetalert2";

const api = new ApiCrud({
  page: 1,
  paginate: 25,
  search_data: "",
  company_id: null,
  branch_id: null,
  department_id: null,
  team_id: null,
  project_id: null,
  unassigned: null,
  tree_roots: null,
  involvement: null,
  task_status_id: null,
  priority: null,
  category: null,
  tag: null,
  blocked: null,
  due_from: null,
  due_to: null,
  completed_from: null,
  overdue: null,
  archived: null,
  root_only: null,
  sort_by: null,
  sort_direction: null,
});

export const TASK_PRIORITIES = [
  { value: 1, title: "Low", color: "secondary" },
  { value: 2, title: "Medium", color: "info" },
  { value: 3, title: "High", color: "warning" },
  { value: 4, title: "Urgent", color: "error" },
];

export const priorityColor = (value) =>
  TASK_PRIORITIES.find((priority) => priority.value === value)?.color ??
  "secondary";

const CLOSED_CATEGORIES = ["done", "cancelled"];

const emptyForm = {
  id: null,
  title: null,
  description: null,
  acceptance_criteria: null,
  company_id: null,
  parent_id: null,
  project_id: null,
  priority: 2,
  assignee_id: null,
  reviewer_id: null,
  member_ids: [],
  follower_ids: [],
  tags: [],
  start_date: null,
  due_date: null,
  estimate_minutes: null,
  lock_version: 0,
  checklist: [],
  subtasks: [],
  template_id: null,
  request_id: null,
};

const newRequestId = () =>
  globalThis.crypto?.randomUUID?.() ?? `${Date.now()}-${Math.random().toString(16).slice(2)}`;

const toForm = (task) => ({
  id: task.id,
  title: task.title,
  description: task.description ?? null,
  acceptance_criteria: task.acceptance_criteria ?? null,
  parent_id: task.parent_id,
  project_id: task.project_id ?? null,
  priority: task.priority?.value ?? 2,
  assignee_id: task.assignee_id,
  reviewer_id: task.reviewer_id ?? null,
  member_ids: (task.members ?? []).map((member) => member.id),
  follower_ids: (task.followers ?? []).map((follower) => follower.id),
  tags: (task.tags ?? []).map((tag) => tag.name),
  start_date: task.start_date,
  due_date: task.due_date,
  estimate_minutes: task.estimate_minutes ?? null,
  lock_version: task.lock_version,
});

const askReason = async (title, required, label = "Reason") => {
  const result = await Swal.fire({
    title,
    input: "textarea",
    inputPlaceholder: `${label} (${required ? "required" : "optional"})`,
    showCancelButton: true,
    confirmButtonText: "<span style='color: #ffffff'>Confirm</span>",
    cancelButtonText: "<span style='color: #ffffff'>Cancel</span>",
    confirmButtonColor: "#3085d6",
    cancelButtonColor: "#d33",
    inputValidator: (value) =>
      required && !value?.trim() ? `Please enter a ${label.toLowerCase()}.` : undefined,
  });

  return result.isConfirmed ? { reason: result.value?.trim() || null } : null;
};

const request = async (url, options = {}) => {
  try {
    return await $api(url, options);
  } catch (error) {
    errorAlert(error.data?.message || "An error occurred.");
    throw error;
  }
};

export const useTaskStore = defineStore("TaskStore", {
  state: () => ({
    tasks: {},
    task: null,
    activities: { data: [], meta: null },
    assignableEmployees: [],
    knownEmployees: [],
    parentOptions: [],
    tagOptions: [],
    templateOptions: [],
    createContext: null,
    // Set while a project's task list is shown: new top-level tasks join that project.
    contextProjectId: null,
    projectOptions: [],
    isQuickCreateOpen: false,
    quickCreateParent: null,
    draftTemplateName: null,
    draftTemplateCompany: null,
    selectedIds: [],
    // Tree view: subtasks loaded per expanded parent id.
    children: {},
    expandedIds: [],
    isDialogVisible: false,
    isLoading: false,
    isTaskLoading: false,
    search: api.search,
    form: api.form({ ...emptyForm }),
  }),

  getters: {
    dialog: (state) => state.isDialogVisible,
    getTasks: (state) => state.tasks,
    isTreeView: (state) => {
      const narrowing = [
        "search_data", "task_status_id", "priority", "category", "overdue", "due_from", "due_to",
        "completed_from", "tag", "blocked", "unassigned", "involvement", "branch_id", "department_id", "team_id",
      ];

      return !narrowing.some((key) => {
        const value = state.search[key];

        return Array.isArray(value) ? value.length : value !== null && value !== undefined && value !== "";
      });
    },
    employeeOptions: (state) => {
      const options = new Map();
      [...state.knownEmployees, ...state.assignableEmployees].forEach(
        (employee) => options.set(employee.id, employee),
      );

      return [...options.values()];
    },
  },

  actions: {
    async get(isMethod) {
      this.isLoading = true;
      // Show the task tree only when nothing narrows the list; filters show a flat result.
      this.search.tree_roots = this.isTreeView ? 1 : null;
      api
        .all("/task/task", this.tasks, isMethod)
        .then(({ data }) => {
          this.tasks = data;
          // Keep expanded parts of the tree in sync with the reloaded roots.
          this.expandedIds.forEach((id) => this.fetchChildren(id));
        })
        .finally(() => {
          this.isLoading = false;
        });
    },

    resetFilters() {
      api.reset();
    },

    async fetchTask(id) {
      this.isTaskLoading = true;
      try {
        const { data } = await api.show(`/task/task/${id}`, {
          errorHide: true,
        });
        this.task = data.data;
      } catch (error) {
        this.task = null;
        throw error;
      } finally {
        this.isTaskLoading = false;
      }
    },

    async fetchActivities(id, page = 1) {
      const { data } = await api.show(
        `/task/task/${id}/activities?page=${page}&paginate=15`,
      );
      this.activities = {
        data: page === 1 ? data.data : [...this.activities.data, ...data.data],
        meta: data.meta,
      };
    },

    async fetchAssignableEmployees(companyId, searchText = "") {
      if (!companyId) {
        this.assignableEmployees = [];
        return;
      }
      const { data } = await api.get("/task/assignable-employees", {
        company_id: companyId,
        search_data: searchText,
      });
      this.assignableEmployees = data.data;
    },

    async fetchParentOptions(companyId, searchText = "") {
      if (!companyId) {
        this.parentOptions = [];
        return;
      }
      const { data } = await api.get("/task/active/tasks", {
        company_id: companyId,
        exclude_id: this.form.id,
        search_data: searchText,
      });
      this.parentOptions = data.data;
    },

    async fetchTagOptions(companyId, searchText = "") {
      const { data } = await api.get("/task/active/tags", {
        company_id: companyId,
        search_data: searchText,
      });
      this.tagOptions = data.data;
    },

    // Checklist ------------------------------------------------------------
    async addChecklistItem(task, title) {
      await request(`/task/task/${task.id}/checklist`, {
        method: "POST",
        body: { title },
      });
      await this.refreshTask();
    },

    async updateChecklistItem(task, item, changes) {
      await request(`/task/task/${task.id}/checklist/${item.id}`, {
        method: "PUT",
        body: changes,
      });
      await this.refreshTask();
    },

    async removeChecklistItem(task, item) {
      await request(`/task/task/${task.id}/checklist/${item.id}`, {
        method: "DELETE",
      });
      await this.refreshTask();
    },

    async reorderChecklist(task, itemIds) {
      await request(`/task/task/${task.id}/checklist/reorder`, {
        method: "POST",
        body: { item_ids: itemIds },
      });
      await this.refreshTask();
    },

    // Quick create & inline edits --------------------------------------------
    async fetchCreateContext() {
      if (this.createContext) return this.createContext;
      const { data } = await api.show("/task/create-context");
      this.createContext = data.data;

      return this.createContext;
    },

    openQuickCreate(parent = null) {
      this.quickCreateParent = parent;
      this.isQuickCreateOpen = true;
    },

    /**
     * Create from the quick form; subtasks go through the parent so that
     * whoever manages the parent may add them.
     */
    async quickCreate(payload, parent = null) {
      const response = await $api(parent ? `/task/task/${parent.id}/subtasks` : "/task/task", {
        method: "POST",
        body: {
          ...(parent || !this.contextProjectId ? {} : { project_id: this.contextProjectId }),
          ...payload,
          request_id: newRequestId(),
        },
      });
      if (this.tasks?.data) this.get();
      if (parent && this.task?.id === parent.id) this.refreshTask();

      return response.data;
    },

    /**
     * Save one or a few fields of the open task. A conflict reloads the task
     * so the user sees the latest version instead of overwriting it.
     */
    async patchTask(task, changes) {
      try {
        const response = await $api(`/task/task/${task.id}`, {
          method: "PATCH",
          body: { ...changes, lock_version: task.lock_version },
        });
        this.task = response.data;
        this.fetchActivities(task.id);

        return response.data;
      } catch (error) {
        if (error.status === 409) {
          errorAlert("Someone else changed this task. The latest version is shown now.", "Task updated elsewhere");
          await this.refreshTask();
        } else {
          const firstError = Object.values(error.data?.errors ?? {})[0]?.[0];
          errorAlert(firstError ?? error.data?.message ?? "Could not save the change.");
        }
        throw error;
      }
    },

    // List rows -----------------------------------------------------------------
    async toggleChildren(task) {
      if (this.expandedIds.includes(task.id)) {
        this.expandedIds = this.expandedIds.filter((id) => id !== task.id);

        return;
      }
      this.expandedIds = [...this.expandedIds, task.id];
      await this.fetchChildren(task.id);
    },

    async fetchChildren(parentId) {
      const { data } = await api.get("/task/task", {
        parent_id: parentId,
        archived: this.search.archived,
        paginate: 100,
        sort_by: "id",
        sort_direction: "asc",
      });
      this.children = { ...this.children, [parentId]: data.data };
    },

    /** Put a fresh copy of a task wherever it is shown in the list. */
    replaceRow(task) {
      const swap = (rows) => rows?.map((row) => (row.id === task.id ? { ...row, ...task } : row));
      if (this.tasks?.data) this.tasks = { ...this.tasks, data: swap(this.tasks.data) };
      Object.keys(this.children).forEach((parentId) => {
        this.children[parentId] = swap(this.children[parentId]);
      });
    },

    /** Inline edit from the list; a conflict reloads the list. */
    async patchRow(task, changes) {
      try {
        const response = await $api(`/task/task/${task.id}`, {
          method: "PATCH",
          body: { ...changes, lock_version: task.lock_version },
        });
        this.replaceRow(response.data);
      } catch (error) {
        const firstError = Object.values(error.data?.errors ?? {})[0]?.[0];
        errorAlert(error.status === 409 ? "Someone else changed this task. The list was refreshed." : firstError ?? error.data?.message ?? "Could not save the change.");
        if (error.status === 409) this.get();
      }
    },

    async quickAdd(title, assigneeId) {
      const task = await this.quickCreate({ title, assignee_id: assigneeId });
      succesAlert(`${task.code} created.`);

      return task;
    },

    // Recurrence -------------------------------------------------------------
    async previewRecurrence(task, rule) {
      const response = await $api(`/task/task/${task.id}/recurrence/preview`, {
        method: "POST",
        body: rule,
      });

      return response.data;
    },

    async saveRecurrence(task, rule) {
      const response = await request(`/task/task/${task.id}/recurrence`, {
        method: "PUT",
        body: rule,
      });
      succesAlert(response.message);
      this.task = response.data;
      this.fetchActivities(task.id);
    },

    async stopRecurrence(task) {
      const result = await Swal.fire({
        title: "Stop repeating?",
        text: "No new occurrences will be created. Existing ones are kept.",
        icon: "warning",
        showCancelButton: true,
        confirmButtonText: "<span style='color: #ffffff'>Stop</span>",
        cancelButtonText: "<span style='color: #ffffff'>Cancel</span>",
        confirmButtonColor: "#d33",
        cancelButtonColor: "#3085d6",
      });
      if (!result.isConfirmed) return;

      const response = await request(`/task/task/${task.id}/recurrence`, {
        method: "DELETE",
      });
      succesAlert(response.message);
      this.task = response.data;
      this.fetchActivities(task.id);
    },

    // Dependencies -----------------------------------------------------------
    async addBlocker(task, dependsOnId) {
      const response = await request(`/task/task/${task.id}/dependencies`, {
        method: "POST",
        body: { depends_on_id: dependsOnId },
      });
      succesAlert(response.message);
      this.task = response.data;
      this.fetchActivities(task.id);
    },

    async removeBlocker(task, blocker) {
      const response = await request(
        `/task/task/${task.id}/dependencies/${blocker.id}`,
        { method: "DELETE" },
      );
      this.task = response.data;
      this.fetchActivities(task.id);
    },

    create(defaults = {}) {
      this.form.reset();
      Object.assign(this.form, { project_id: this.contextProjectId }, defaults, { request_id: newRequestId() });
      this.knownEmployees = [];
      this.draftTemplateName = null;
      this.draftTemplateCompany = null;
      this.isDialogVisible = true;
    },

    /** Open projects the user can see; the task's current project stays listed. */
    async fetchProjectOptions(searchText = "", current = null) {
      const { data } = await api.get("/project/active/projects", { search_data: searchText });
      const options = data.data ?? [];
      this.projectOptions = current && !options.some((project) => project.id === current.id) ? [current, ...options] : options;
    },

    async fetchTemplateOptions(companyId) {
      const { data } = await api.get("/task/active/task-templates", {
        company_id: companyId,
      });
      this.templateOptions = data.data;
    },

    /**
     * Open an editable draft from a template. A company template files the
     * task under its company; a shared one follows the assignee or creator.
     */
    async createFromTemplate(template) {
      const { data } = await api.get(`/task/task-template/${template.id}/draft`);
      const { template_name: templateName, ...draft } = data.data;
      this.create(draft);
      this.draftTemplateName = templateName;
      this.draftTemplateCompany = template.company ?? null;
    },

    async duplicate(task, options) {
      const response = await request(`/task/task/${task.id}/duplicate`, {
        method: "POST",
        body: { ...options, request_id: newRequestId() },
      });
      succesAlert(response.message);
      this.get();

      return response.data;
    },

    async saveAsTemplate(task) {
      const result = await Swal.fire({
        title: "Save as template",
        input: "text",
        inputValue: task.title,
        inputLabel: "Template name",
        showCancelButton: true,
        confirmButtonText: "<span style='color: #ffffff'>Save</span>",
        cancelButtonText: "<span style='color: #ffffff'>Cancel</span>",
        confirmButtonColor: "#3085d6",
        cancelButtonColor: "#d33",
        inputValidator: (value) => (!value?.trim() ? "Please enter a name." : undefined),
      });
      if (!result.isConfirmed) return;

      const response = await request(`/task/task/${task.id}/save-as-template`, {
        method: "POST",
        body: { name: result.value.trim() },
      });
      succesAlert(`${response.message} It now appears under "New task → From template".`);
    },

    async bulk(payload) {
      const response = await request("/task/bulk", {
        method: "POST",
        body: { task_ids: this.selectedIds, ...payload },
      });
      this.get();

      return response;
    },

    async edit(id) {
      const { data } = await api.show(`/task/task/${id}`);
      const task = data.data;
      this.draftTemplateName = null;
      this.form.reset();
      this.form.fill(toForm(task));
      this.knownEmployees = [
        task.assignee,
        ...(task.members ?? []),
        ...(task.followers ?? []),
      ].filter(Boolean);
      this.parentOptions = task.parent ? [task.parent] : [];
      this.isDialogVisible = true;
    },

    async store() {
      this.form
        .post("/task/task", { showMessage: true })
        .then(({ data }) => this.afterSave(data.data))
        .catch(() => {});
    },

    async update() {
      this.form
        .put(`/task/task/${this.form.id}`, { showMessage: true })
        .then(({ data }) => this.afterSave(data.data))
        .catch(() => {});
    },

    afterSave(task) {
      this.closeDialog();
      this.get();
      if (this.task && [task.id, task.parent_id].includes(this.task.id)) {
        this.refreshTask();
      }
    },

    async refreshTask() {
      if (!this.task) return;
      await this.fetchTask(this.task.id);
      await this.fetchActivities(this.task.id);
    },

    async transition(task, status) {
      const isReopening =
        CLOSED_CATEGORIES.includes(task.status?.category) &&
        !CLOSED_CATEGORIES.includes(status.category);
      const needsReason = status.category === "cancelled" || isReopening;

      let body = { task_status_id: status.id };
      if (needsReason) {
        const answer = await askReason(
          isReopening ? "Why reopen this task?" : "Why cancel this task?",
          true,
        );
        if (!answer) return;
        body = { ...body, ...answer };
      }

      const response = await request(`/task/task/${task.id}/transition`, {
        method: "POST",
        body,
      });
      succesAlert(response.message);
      if (this.task?.id === task.id) {
        this.task = response.data;
        this.fetchActivities(task.id);
      }
      this.replaceRow(response.data);
    },

    /** The reviewer approves (note optional) or sends the task back (note required). */
    async review(task, outcome) {
      const approving = outcome === "approved";
      const answer = await askReason(approving ? `Approve ${task.code}?` : "What needs to change?", !approving, "Note");
      if (!answer) return;

      const response = await request(`/task/task/${task.id}/review`, {
        method: "POST",
        body: { outcome, note: answer.reason },
      });
      succesAlert(response.message);
      if (this.task?.id === task.id) {
        this.task = response.data;
        this.fetchActivities(task.id);
      }
      this.replaceRow(response.data);
    },

    async archive(task) {
      const answer = await askReason(`Archive ${task.code}?`, false);
      if (!answer) return;

      const response = await request(`/task/task/${task.id}`, {
        method: "DELETE",
        body: answer,
      });
      succesAlert(response.message);
      this.afterStateChange(response.data);
    },

    async restore(task) {
      const response = await request(`/task/task/${task.id}/restore`, {
        method: "POST",
      });
      succesAlert(response.message);
      this.afterStateChange(response.data);
    },

    async toggleFollow(task) {
      const following = task.abilities?.following;
      const response = await request(`/task/task/${task.id}/follow`, {
        method: following ? "DELETE" : "POST",
      });
      this.task = response.data;
      this.fetchActivities(task.id);
    },

    afterStateChange(task) {
      if (this.task?.id === task.id) {
        this.task = task;
        this.fetchActivities(task.id);
      }
      this.get();
    },

    closeDialog() {
      this.isDialogVisible = false;
      this.form.reset();
      this.form.errors.clear();
    },
  },
});

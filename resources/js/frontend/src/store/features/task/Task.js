import { DEFAULT_TABLE_COLUMNS, TABLE_COLUMNS } from "@/views/pages/task/task/taskTableColumns.js";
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
  milestone_id: null,
  assignee_id: null,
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
  group_by: null,
});

export const TASK_LAYOUTS = [
  { value: "list", title: "List", icon: "tabler-list-details" },
  { value: "table", title: "Table", icon: "tabler-table" },
  { value: "board", title: "Board", icon: "tabler-layout-kanban" },
  { value: "timeline", title: "Timeline", icon: "tabler-timeline" },
  { value: "calendar", title: "Calendar", icon: "tabler-calendar-month" },
];

export const TASK_GROUPINGS = [
  { value: null, title: "No grouping" },
  { value: "status", title: "Status" },
  { value: "priority", title: "Priority" },
  { value: "assignee", title: "Assignee" },
  { value: "project", title: "Project" },
];

// Filters a saved view may keep (TaskSavedView::FILTER_KEYS). Others, such as
// the dates a typed request like "due today" sets, stay out of saved views.
const VIEW_FILTER_KEYS = [
  "search_data", "involvement", "task_status_id", "priority", "tag", "project_id", "milestone_id", "company_id", "branch_id",
  "department_id", "team_id", "unassigned", "blocked", "overdue", "archived", "sort_by", "sort_direction",
];

// Search keys that are paging or layout plumbing rather than filters.
const NON_FILTER_KEYS = ["page", "paginate", "tree_roots", "group_by", "root_only"];

const LAYOUT_STORAGE_KEY = "task.layout";
const storedLayout = () => {
  try {
    const value = localStorage.getItem(LAYOUT_STORAGE_KEY);

    return TASK_LAYOUTS.some((layout) => layout.value === value) ? value : "list";
  } catch {
    return "list";
  }
};

const COLUMNS_STORAGE_KEY = "task.table.columns";
const storedColumns = () => {
  try {
    const value = JSON.parse(localStorage.getItem(COLUMNS_STORAGE_KEY));

    return Array.isArray(value) ? value.filter((key) => TABLE_COLUMNS.some((column) => column.key === key)) : DEFAULT_TABLE_COLUMNS;
  } catch {
    return DEFAULT_TABLE_COLUMNS;
  }
};

const toIsoDate = (date) =>
  `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, "0")}-${String(date.getDate()).padStart(2, "0")}`;

/** Monday of the week containing the date. */
const startOfWeek = (date) => {
  const start = new Date(date.getFullYear(), date.getMonth(), date.getDate());
  start.setDate(start.getDate() - ((start.getDay() + 6) % 7));

  return start;
};

// Calendar weeks start on Saturday, as in config/workload.php.
const CALENDAR_WEEK_STARTS_ON = 6;

/** The 6-week grid that shows a month: first and last day, inclusive. */
export const calendarGrid = (month) => {
  const [year, monthIndex] = month.split("-").map(Number);
  const first = new Date(year, monthIndex - 1, 1);
  const start = new Date(year, monthIndex - 1, 1 - ((first.getDay() - CALENDAR_WEEK_STARTS_ON + 7) % 7));
  const end = new Date(start.getFullYear(), start.getMonth(), start.getDate() + 41);

  return { from: toIsoDate(start), to: toIsoDate(end) };
};

export const TIMELINE_ZOOMS = {
  weeks: { title: "Weeks", days: 28, step: 7 },
  months: { title: "Months", days: 182, step: 28 },
};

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
  story_points: null,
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
  story_points: task.story_points ?? null,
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
    milestoneOptions: [],
    isQuickCreateOpen: false,
    quickCreateParent: null,
    draftTemplateName: null,
    draftTemplateCompany: null,
    selectedIds: [],
    layout: storedLayout(),
    board: { columns: [], transitions: {} },
    loadingColumnIds: [],
    timeline: { tasks: [], dependencies: [], undated_count: 0, truncated: false },
    timelineZoom: "weeks",
    // Weeks zoom opens on last week so recent work stays in view.
    timelineStart: (() => {
      const start = startOfWeek(new Date());
      start.setDate(start.getDate() - 7);

      return toIsoDate(start);
    })(),
    calendar: { tasks: [], undated_count: 0, truncated: false },
    calendarMonth: toIsoDate(new Date(new Date().getFullYear(), new Date().getMonth(), 1)),
    tableColumns: storedColumns(),
    savedViews: [],
    activeViewId: null,
    shareAudiences: [],
    // A typed request turned into filters ("my overdue tasks"), and the keys it set.
    interpretation: null,
    interpretedKeys: [],
    plainQuery: null,
    drawerTaskId: null,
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
        "completed_from", "tag", "blocked", "unassigned", "involvement", "assignee_id", "branch_id", "department_id", "team_id",
        "group_by",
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
    filterParams: (state) =>
      Object.fromEntries(
        Object.entries(state.search).filter(
          ([key, value]) => !NON_FILTER_KEYS.includes(key) && value !== null && value !== undefined && value !== "",
        ),
      ),
    timelineRange: (state) => {
      const [year, month, day] = state.timelineStart.split("-").map(Number);
      const end = new Date(year, month - 1, day);
      end.setDate(end.getDate() + TIMELINE_ZOOMS[state.timelineZoom].days - 1);

      return { from: state.timelineStart, to: toIsoDate(end) };
    },
    activeView: (state) => state.savedViews.find((view) => view.id === state.activeViewId) ?? null,
  },

  actions: {
    async get(isMethod) {
      this.isLoading = true;
      // Show the task tree only when nothing narrows the list; filters show a flat result.
      // The table is flat: subtasks are rows of their own, not a tree.
      this.search.tree_roots = this.isTreeView && this.layout !== "table" ? 1 : null;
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

    /** Reload whatever the current layout shows. */
    load() {
      if (this.layout === "board") return this.fetchBoard();
      if (this.layout === "timeline") return this.fetchTimeline();
      if (this.layout === "calendar") return this.fetchCalendar();

      return this.get();
    },

    setLayout(layout) {
      this.layout = layout;
      try {
        localStorage.setItem(LAYOUT_STORAGE_KEY, layout);
      } catch {
        // Private windows may block storage; the layout still applies for this visit.
      }
    },

    // Board -----------------------------------------------------------------
    async fetchBoard() {
      this.isLoading = true;
      try {
        const { data } = await api.get("/task/board", this.filterParams);
        this.board = data.data;
      } finally {
        this.isLoading = false;
      }
    },

    async loadMoreColumn(column) {
      if (this.loadingColumnIds.includes(column.status.id)) return;
      this.loadingColumnIds = [...this.loadingColumnIds, column.status.id];
      try {
        const { data } = await api.get("/task/board", {
          ...this.filterParams,
          column_status_id: column.status.id,
          offset: column.tasks.length,
        });
        const more = data.data.columns[0];
        if (more) {
          column.tasks = [...column.tasks, ...more.tasks.filter((task) => !column.tasks.some((card) => card.id === task.id))];
          column.total = more.total;
        }
      } finally {
        this.loadingColumnIds = this.loadingColumnIds.filter((id) => id !== column.status.id);
      }
    },

    canMoveTo(task, status) {
      if (!task || task.task_status_id === status.id) return false;
      // A reviewed task is completed by its reviewer's approval, not by a drag.
      if (task.reviewer_id && status.category === "done") return false;

      return (this.board.transitions?.[task.task_status_id] ?? []).includes(status.id);
    },

    /**
     * Drag a card to another column. The card moves at once; if the move is
     * cancelled or refused, the board reloads to show the real state.
     */
    async moveCard(task, status) {
      const from = this.board.columns.find((column) => column.status.id === task.task_status_id);
      const to = this.board.columns.find((column) => column.status.id === status.id);
      if (!from || !to || !this.canMoveTo(task, status)) return;

      from.tasks = from.tasks.filter((card) => card.id !== task.id);
      from.total -= 1;
      to.tasks = [{ ...task, task_status_id: status.id, status }, ...to.tasks];
      to.total += 1;

      const moved = await this.transition(task, status).catch(() => null);
      if (!moved) this.fetchBoard();
    },

    /** Add a card straight into a column. */
    async addToColumn(column, title) {
      const task = await this.quickCreate({ title });
      if (task.task_status_id !== column.status.id && this.canMoveTo(task, column.status)) {
        await $api(`/task/task/${task.id}/transition`, { method: "POST", body: { task_status_id: column.status.id } });
      }
      succesAlert(`${task.code} created.`);
      this.fetchBoard();
    },

    // Timeline --------------------------------------------------------------
    async fetchTimeline() {
      this.isLoading = true;
      try {
        const { data } = await api.get("/task/timeline", { ...this.filterParams, ...this.timelineRange });
        this.timeline = data.data;
      } finally {
        this.isLoading = false;
      }
    },

    shiftTimeline(direction) {
      const [year, month, day] = this.timelineStart.split("-").map(Number);
      const start = new Date(year, month - 1, day + direction * TIMELINE_ZOOMS[this.timelineZoom].step);
      this.timelineStart = toIsoDate(startOfWeek(start));
      this.fetchTimeline();
    },

    timelineToday() {
      const start = startOfWeek(new Date());
      start.setDate(start.getDate() - (this.timelineZoom === "weeks" ? 7 : 28));
      this.timelineStart = toIsoDate(start);
      this.fetchTimeline();
    },

    setTimelineZoom(zoom) {
      this.timelineZoom = zoom;
      this.timelineToday();
    },

    /** Move or resize a bar: saves the new dates and keeps the bar in place. */
    async rescheduleTask(task, dates) {
      try {
        const response = await $api(`/task/task/${task.id}`, {
          method: "PATCH",
          body: { ...dates, lock_version: task.lock_version },
        });
        this.syncTask(response.data);
      } catch (error) {
        const firstError = Object.values(error.data?.errors ?? {})[0]?.[0];
        errorAlert(error.status === 409 ? "Someone else changed this task. The timeline was refreshed." : firstError ?? error.data?.message ?? "Could not change the dates.");
        this.fetchTimeline();
      }
    },

    // Calendar --------------------------------------------------------------
    async fetchCalendar() {
      this.isLoading = true;
      try {
        // The timeline query returns every task whose dates touch the grid.
        const { data } = await api.get("/task/timeline", { ...this.filterParams, ...calendarGrid(this.calendarMonth) });
        this.calendar = data.data;
      } finally {
        this.isLoading = false;
      }
    },

    shiftCalendar(direction) {
      const [year, month] = this.calendarMonth.split("-").map(Number);
      this.calendarMonth = toIsoDate(new Date(year, month - 1 + direction, 1));
      this.fetchCalendar();
    },

    calendarToday() {
      this.calendarMonth = toIsoDate(new Date(new Date().getFullYear(), new Date().getMonth(), 1));
      this.fetchCalendar();
    },

    /**
     * Drop a task on another day: the due date moves there and a start date
     * moves with it, so the task keeps its length.
     */
    async moveOnCalendar(task, date) {
      const current = task.due_date ?? task.start_date;
      if (!current || current === date) return;
      const shift = (value) => {
        if (!value) return value;
        const [year, month, day] = value.split("-").map(Number);
        const days = Math.round((new Date(`${date}T00:00:00`) - new Date(`${current}T00:00:00`)) / 86400000);

        return toIsoDate(new Date(year, month - 1, day + days));
      };
      const dates = task.due_date ? { due_date: date, start_date: shift(task.start_date) } : { start_date: date };
      this.calendar = { ...this.calendar, tasks: this.calendar.tasks.map((row) => (row.id === task.id ? { ...row, ...dates } : row)) };
      try {
        const response = await $api(`/task/task/${task.id}`, { method: "PATCH", body: { ...dates, lock_version: task.lock_version } });
        this.syncTask(response.data);
      } catch (error) {
        const firstError = Object.values(error.data?.errors ?? {})[0]?.[0];
        errorAlert(error.status === 409 ? "Someone else changed this task. The calendar was refreshed." : firstError ?? error.data?.message ?? "Could not change the dates.");
        this.fetchCalendar();
      }
    },

    // Table -----------------------------------------------------------------
    setTableColumns(columns) {
      this.tableColumns = TABLE_COLUMNS.map((column) => column.key).filter((key) => columns.includes(key));
      try {
        localStorage.setItem(COLUMNS_STORAGE_KEY, JSON.stringify(this.tableColumns));
      } catch {
        // Private windows may block storage; the columns still apply for this visit.
      }
    },

    // Saved views -------------------------------------------------------------
    async fetchSavedViews() {
      const { data } = await api.show("/task/saved-view");
      this.savedViews = data.data;
    },

    viewPayload(name) {
      const { project_id: projectId, ...filters } = Object.fromEntries(
        Object.entries(this.filterParams).filter(([key, value]) => VIEW_FILTER_KEYS.includes(key) && !(key === "priority" && Array.isArray(value))),
      );

      return {
        name,
        layout: this.layout,
        group_by: this.search.group_by,
        columns: this.layout === "table" ? this.tableColumns : null,
        // Inside a project the project is fixed by the page, not by the view.
        filters: this.contextProjectId ? filters : { ...filters, ...(projectId ? { project_id: projectId } : {}) },
      };
    },

    async saveView(name, sharing = {}) {
      const response = await request("/task/saved-view", { method: "POST", body: { ...this.viewPayload(name), ...sharing } });
      succesAlert(response.message);
      await this.fetchSavedViews();
      this.activeViewId = response.data.id;
    },

    async updateView(view) {
      const response = await request(`/task/saved-view/${view.id}`, { method: "PUT", body: this.viewPayload(view.name) });
      succesAlert(response.message);
      await this.fetchSavedViews();
    },

    /** Who the user may share views with (empty without the sharing permission). */
    async fetchShareAudiences() {
      const response = await $api("/task/saved-view/audiences");
      this.shareAudiences = response.data;
    },

    /** Change only who a view is shared with; its filters stay as saved. */
    async shareView(view, sharing) {
      const response = await request(`/task/saved-view/${view.id}`, {
        method: "PUT",
        body: { name: view.name, layout: view.layout, group_by: view.group_by, filters: view.filters, columns: view.columns, ...sharing },
      });
      succesAlert(sharing.audience ? `Shared with ${this.shareAudiences.find((option) => option.audience === sharing.audience && option.id === sharing.audience_id)?.name ?? "the group"}.` : "The view is private again.");
      await this.fetchSavedViews();
    },

    async deleteView(view) {
      const result = await Swal.fire({
        title: `Delete "${view.name}"?`,
        text: "Only the saved view is removed. No tasks change.",
        icon: "warning",
        showCancelButton: true,
        confirmButtonText: "<span style='color: #ffffff'>Delete</span>",
        cancelButtonText: "<span style='color: #ffffff'>Cancel</span>",
        confirmButtonColor: "#d33",
        cancelButtonColor: "#3085d6",
      });
      if (!result.isConfirmed) return;

      await request(`/task/saved-view/${view.id}`, { method: "DELETE" });
      if (this.activeViewId === view.id) this.activeViewId = null;
      await this.fetchSavedViews();
    },

    // Typed requests ---------------------------------------------------------
    /** Use the filters a typed request was understood as; words left over stay a text search. */
    applyInterpretation(result) {
      this.clearInterpretation();
      const { search_data: keyword, priority, ...filters } = result.filters;
      // A single priority keeps the Priority facet readable.
      const priorityValue = Array.isArray(priority) && priority.length === 1 ? priority[0] : priority;
      Object.assign(this.search, filters, priority ? { priority: priorityValue } : {}, { search_data: keyword ?? "", page: 1 });
      this.interpretedKeys = [...Object.keys(filters), ...(priority ? ["priority"] : [])];
      this.interpretation = result;
      this.plainQuery = null;
    },

    clearInterpretation() {
      this.interpretedKeys.forEach((key) => {
        this.search[key] = null;
      });
      this.interpretedKeys = [];
      this.interpretation = null;
    },

    /** Search the typed words literally instead of as filters. */
    searchAsPlainText() {
      const query = this.interpretation?.query ?? "";
      this.clearInterpretation();
      this.plainQuery = query;
      this.search.search_data = query;
    },

    /** Replace the current filters, layout and grouping with a saved view's. */
    applyView(view) {
      this.interpretation = null;
      this.interpretedKeys = [];
      Object.keys(this.search).forEach((key) => {
        if (!["page", "paginate"].includes(key)) this.search[key] = null;
      });
      this.search.search_data = "";
      Object.assign(this.search, view.filters, { page: 1, group_by: view.group_by });
      if (this.contextProjectId) this.search.project_id = this.contextProjectId;
      if (view.columns?.length) this.setTableColumns(view.columns);
      this.setLayout(view.layout);
      this.activeViewId = view.id;
    },

    // Drawer ------------------------------------------------------------------
    openDrawer(taskId) {
      this.drawerTaskId = taskId;
    },

    closeDrawer() {
      this.drawerTaskId = null;
    },

    /** Put a fresh copy of a task wherever the open layout shows it. */
    syncTask(task) {
      this.replaceRow(task);
      const columns = this.board.columns ?? [];
      const from = columns.find((column) => column.tasks.some((card) => card.id === task.id));
      if (from) {
        const card = { ...from.tasks.find((item) => item.id === task.id), ...task };
        const to = columns.find((column) => column.status.id === card.task_status_id);
        if (to && to !== from) {
          // Changed status elsewhere (e.g. in the drawer): move the card to match.
          from.tasks = from.tasks.filter((item) => item.id !== task.id);
          from.total -= 1;
          to.tasks = [card, ...to.tasks];
          to.total += 1;
        } else {
          from.tasks = from.tasks.map((item) => (item.id === task.id ? card : item));
        }
      }
      if (this.calendar.tasks?.length) {
        this.calendar = {
          ...this.calendar,
          tasks: this.calendar.tasks.map((row) => (row.id === task.id ? { ...row, ...task } : row)),
        };
      }
      if (this.timeline.tasks?.length) {
        this.timeline = {
          ...this.timeline,
          tasks: this.timeline.tasks.map((row) => (row.id === task.id ? { ...row, ...task } : row)),
        };
      }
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
      if (this.layout === "list" && this.tasks?.data) this.get();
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
        this.syncTask(response.data);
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
        this.syncTask(response.data);
      } catch (error) {
        const firstError = Object.values(error.data?.errors ?? {})[0]?.[0];
        errorAlert(error.status === 409 ? "Someone else changed this task. The list was refreshed." : firstError ?? error.data?.message ?? "Could not save the change.");
        if (error.status === 409) this.load();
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

    /** Set or clear one custom field value and show the saved state. */
    async saveCustomField(task, fieldId, value) {
      try {
        const response = await $api(`/task/task/${task.id}/custom-fields`, {
          method: "PUT",
          body: { values: { [fieldId]: value } },
        });
        if (this.task?.id === task.id) {
          this.task.custom_fields = response.data;
          this.fetchActivities(task.id);
        }

        return response.data;
      } catch (error) {
        errorAlert(Object.values(error.data?.errors ?? {})[0]?.[0] ?? error.data?.message ?? "Could not save the field.");
        throw error;
      }
    },

    /** Open milestones of a project, keeping the task's current one listed. */
    async fetchMilestoneOptions(projectId, current = null) {
      if (!projectId) {
        this.milestoneOptions = [];

        return;
      }
      const { data } = await api.get("/project/active/milestones", { project_id: projectId });
      const options = data.data ?? [];
      this.milestoneOptions =
        current && !options.some((milestone) => milestone.id === current.id) ? [{ ...current, project_id: projectId }, ...options] : options;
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
      this.load();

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
      this.load();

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
      this.load();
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
        if (!answer) return null;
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
      this.syncTask(response.data);

      return response.data;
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
      this.syncTask(response.data);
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
      this.load();
    },

    closeDialog() {
      this.isDialogVisible = false;
      this.form.reset();
      this.form.errors.clear();
    },
  },
});

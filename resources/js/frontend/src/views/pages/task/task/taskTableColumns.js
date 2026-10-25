/**
 * Columns the table layout can show, in display order. Keys match
 * TaskSavedView::TABLE_COLUMNS; `sort` is the list API's sort_by value.
 * Key and Summary are always shown.
 */
export const TABLE_COLUMNS = [
  { key: "status", title: "Status", sort: null },
  { key: "priority", title: "Priority", sort: "priority" },
  { key: "assignee", title: "Assignee", sort: null },
  { key: "reviewer", title: "Reviewer", sort: null },
  { key: "project", title: "Project", sort: null },
  { key: "milestone", title: "Milestone", sort: null },
  { key: "tags", title: "Tags", sort: null },
  { key: "department", title: "Department", sort: null },
  { key: "start_date", title: "Start", sort: "start_date" },
  { key: "due_date", title: "Due", sort: "due_date" },
  { key: "estimate", title: "Estimate", sort: "estimate_minutes", align: "end" },
  { key: "logged", title: "Logged", sort: null, align: "end" },
  { key: "story_points", title: "Points", sort: "story_points", align: "end" },
  { key: "progress", title: "Progress", sort: null },
  { key: "created_at", title: "Created", sort: "created_at" },
  { key: "updated_at", title: "Updated", sort: "updated_at" },
  { key: "completed_at", title: "Completed", sort: "completed_at" },
];

// Fits a 1280px screen without scrolling; more columns scroll inside the card.
export const DEFAULT_TABLE_COLUMNS = ["status", "priority", "assignee", "due_date", "estimate", "logged"];

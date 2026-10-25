import { formatDate, formatEstimate } from "@/views/pages/task/task/taskDisplay.js";

/** How each task activity event is labelled in activity feeds. */
const EVENTS = {
  created: { label: "created the task", icon: "tabler-plus", color: "primary" },
  updated: { label: "updated the task", icon: "tabler-edit", color: "info" },
  status_changed: { label: "changed the status", icon: "tabler-arrows-exchange", color: "primary" },
  completed: { label: "completed the task", icon: "tabler-circle-check", color: "success" },
  cancelled: { label: "cancelled the task", icon: "tabler-circle-x", color: "error" },
  reopened: { label: "reopened the task", icon: "tabler-rotate", color: "warning" },
  review_approved: { label: "approved the task", icon: "tabler-rosette-discount-check", color: "success" },
  review_changes_requested: { label: "asked for changes", icon: "tabler-arrow-back-up", color: "warning" },
  archived: { label: "archived the task", icon: "tabler-archive", color: "secondary" },
  restored: { label: "restored the task", icon: "tabler-restore", color: "success" },
  member_added: { label: "added supporting members", icon: "tabler-user-plus", color: "info" },
  member_removed: { label: "removed supporting members", icon: "tabler-user-minus", color: "secondary" },
  follower_added: { label: "started following", icon: "tabler-bell", color: "info" },
  follower_removed: { label: "stopped following", icon: "tabler-bell-off", color: "secondary" },
  checklist_item_added: { label: "added a checklist item", icon: "tabler-list-check", color: "info" },
  checklist_item_completed: { label: "ticked off a checklist item", icon: "tabler-checkbox", color: "success" },
  checklist_item_reopened: { label: "unticked a checklist item", icon: "tabler-square", color: "warning" },
  checklist_item_renamed: { label: "renamed a checklist item", icon: "tabler-pencil", color: "info" },
  checklist_item_removed: { label: "removed a checklist item", icon: "tabler-list-details", color: "secondary" },
  tags_changed: { label: "changed the tags", icon: "tabler-tags", color: "info" },
  dependency_added: { label: "added a blocker", icon: "tabler-lock", color: "warning" },
  dependency_removed: { label: "removed a blocker", icon: "tabler-lock-open", color: "success" },
  duplicated: { label: "duplicated the task", icon: "tabler-copy", color: "info" },
  recurrence_set: { label: "made the task repeat", icon: "tabler-repeat", color: "primary" },
  recurrence_updated: { label: "changed the repeat settings", icon: "tabler-repeat", color: "info" },
  recurrence_stopped: { label: "stopped the repeat", icon: "tabler-repeat-off", color: "secondary" },
  time_logged: { label: "logged time", icon: "tabler-clock-plus", color: "primary" },
  time_updated: { label: "corrected logged time", icon: "tabler-clock-edit", color: "info" },
  time_removed: { label: "removed logged time", icon: "tabler-clock-minus", color: "secondary" },
  comment_added: { label: "commented", icon: "tabler-message", color: "primary" },
  comment_replied: { label: "replied to a comment", icon: "tabler-message-reply", color: "primary" },
  comment_edited: { label: "edited a comment", icon: "tabler-message-2", color: "info" },
  comment_deleted: { label: "deleted a comment", icon: "tabler-message-off", color: "secondary" },
  attachment_added: { label: "attached a file", icon: "tabler-paperclip", color: "primary" },
  attachment_removed: { label: "removed a file", icon: "tabler-file-off", color: "secondary" },
  custom_field_changed: { label: "changed a field", icon: "tabler-forms", color: "info" },
};
export const eventOf = (activity) =>
  EVENTS[activity.event] ?? { label: activity.event, icon: "tabler-point", color: "secondary" };

const FIELD_LABELS = {
  title: "Title",
  description: "Description",
  acceptance_criteria: "Acceptance criteria",
  priority: "Priority",
  start_date: "Start date",
  due_date: "Due date",
  estimate_minutes: "Estimate",
  story_points: "Story points",
  branch_id: "Branch",
  department_id: "Department",
  team_id: "Team",
  parent_id: "Parent task",
  project_id: "Project",
  milestone_id: "Milestone",
  assignee_id: "Assignee",
  reviewer_id: "Reviewer",
  task_status_id: "Status",
  employees: "People",
  checklist_item: "Item",
  tags: "Tags",
  depends_on: "Task",
  rule: "Repeat",
  copy: "Copy",
  minutes: "Time",
  work_date: "Work date",
  comment: "Comment",
  attachment: "File",
};
const SINGLE_VALUE_FIELDS = ["employees", "checklist_item", "depends_on", "rule", "copy", "minutes", "work_date", "comment", "attachment"];
const PRIORITY_LABELS = { 1: "Low", 2: "Medium", 3: "High", 4: "Urgent" };

const describeValue = (field, value) => {
  if (value === null || value === undefined || value === "") return "none";
  if (Array.isArray(value)) {
    return value.length ? value.map((item) => item?.name ?? item).join(", ") : "none";
  }
  if (typeof value === "object") return value.name ?? "—";
  if (field === "priority") return PRIORITY_LABELS[value] ?? value;
  if (field === "estimate_minutes" || field === "minutes") return formatEstimate(value);
  if (field.endsWith("date")) return formatDate(value);
  const text = String(value);

  return text.length > 80 ? `${text.slice(0, 80)}…` : text;
};

export const describeChanges = (changes) => {
  // Custom field changes carry the field's name with the values.
  if (changes?.custom_field) {
    const { name, from, to } = changes.custom_field;

    return [`${name}: ${from ?? "none"} → ${to ?? "none"}`];
  }

  return Object.entries(changes ?? {})
    // A deleted comment's text is gone, so its entry has nothing to show.
    .filter(([field, change]) => FIELD_LABELS[field] && !(field === "comment" && !(change.to ?? change.from)?.name))
    .map(([field, change]) => {
      if (SINGLE_VALUE_FIELDS.includes(field) && !(change.from && change.to)) {
        return describeValue(field, change.to ?? change.from);
      }

      return `${FIELD_LABELS[field]}: ${describeValue(field, change.from)} → ${describeValue(field, change.to)}`;
    });
};

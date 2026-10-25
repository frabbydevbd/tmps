import { dueHint, formatDate } from "@/views/pages/task/task/taskDisplay.js";

const CLOSED = ["completed", "cancelled"];

export const isClosedProject = (project) => CLOSED.includes(project?.status?.value);

// Tinted code badge colour per project, stable across visits.
const BADGE_COLORS = ["#5B4BE0", "#C2703A", "#2E7D8B", "#8B4A9C", "#2F7D52", "#3E6FB0", "#B0453E", "#6B6F2E"];
export const badgeStyle = (project) => {
  const color = BADGE_COLORS[(project?.id ?? 0) % BADGE_COLORS.length];

  return { background: `${color}1A`, color };
};

// "PRJ-00012" → "012" for the square badge.
export const badgeText = (project) => project?.code?.slice(-3) ?? "—";

export const shortDate = (value) =>
  value ? new Date(`${value}T00:00:00`).toLocaleDateString(undefined, { day: "numeric", month: "short", year: "numeric" }) : null;

export const endHint = (project) =>
  dueHint({ due_date: project?.planned_end_date, status: { category: isClosedProject(project) ? "done" : "open" } });

export const daysUntil = (value) => {
  if (!value) return null;
  const today = new Date();
  today.setHours(0, 0, 0, 0);

  return Math.round((new Date(`${value}T00:00:00`) - today) / 86400000);
};

const HEALTH_COLORS = { on_track: "success", at_risk: "warning", off_track: "error" };

/**
 * Project health as the server worked it out (rules in config/projects.php),
 * with the reasons that produced it. Closed and archived projects have none.
 */
export const projectHealth = (project) => {
  const health = project?.health;
  if (!health) return null;

  return {
    level: health.level,
    label: health.label,
    color: HEALTH_COLORS[health.level] ?? "secondary",
    reasons: (health.reasons ?? []).map((reason) => reason.message),
    details: health.reasons ?? [],
  };
};

// Activity ------------------------------------------------------------------

const EVENTS = {
  created: { label: "created the project", icon: "tabler-plus", color: "primary", kind: "changes" },
  updated: { label: "updated the project", icon: "tabler-edit", color: "info", kind: "changes" },
  status_changed: { label: "changed the status", icon: "tabler-arrows-exchange", color: "primary", kind: "status" },
  completed: { label: "completed the project", icon: "tabler-circle-check", color: "success", kind: "status" },
  cancelled: { label: "cancelled the project", icon: "tabler-circle-x", color: "error", kind: "status" },
  reopened: { label: "reopened the project", icon: "tabler-rotate", color: "warning", kind: "status" },
  archived: { label: "archived the project", icon: "tabler-archive", color: "secondary", kind: "archive" },
  restored: { label: "restored the project", icon: "tabler-restore", color: "success", kind: "archive" },
  member_added: { label: "added members", icon: "tabler-user-plus", color: "info", kind: "people" },
  member_removed: { label: "removed members", icon: "tabler-user-minus", color: "warning", kind: "people" },
  milestone_added: { label: "added a milestone", icon: "tabler-flag-plus", color: "primary", kind: "milestones" },
  milestone_updated: { label: "changed a milestone", icon: "tabler-flag", color: "info", kind: "milestones" },
  milestone_completed: { label: "completed a milestone", icon: "tabler-flag-check", color: "success", kind: "milestones" },
  milestone_reopened: { label: "reopened a milestone", icon: "tabler-flag", color: "warning", kind: "milestones" },
  milestone_removed: { label: "removed a milestone", icon: "tabler-flag-minus", color: "secondary", kind: "milestones" },
  deliverable_added: { label: "added a deliverable", icon: "tabler-package", color: "primary", kind: "milestones" },
  deliverable_updated: { label: "changed a deliverable", icon: "tabler-package", color: "info", kind: "milestones" },
  deliverable_status_changed: { label: "moved a deliverable", icon: "tabler-package-export", color: "primary", kind: "milestones" },
  deliverable_removed: { label: "removed a deliverable", icon: "tabler-package-off", color: "secondary", kind: "milestones" },
  budget_changed: { label: "changed the budget", icon: "tabler-coin", color: "info", kind: "changes" },
  cost_added: { label: "recorded a cost", icon: "tabler-receipt", color: "primary", kind: "changes" },
  cost_updated: { label: "corrected a cost", icon: "tabler-receipt", color: "info", kind: "changes" },
  cost_removed: { label: "removed a cost", icon: "tabler-receipt-off", color: "secondary", kind: "changes" },
  dependency_added: { label: "added a dependency", icon: "tabler-link-plus", color: "warning", kind: "changes" },
  dependency_removed: { label: "removed a dependency", icon: "tabler-link-minus", color: "success", kind: "changes" },
  duplicated: { label: "duplicated the project", icon: "tabler-copy", color: "info", kind: "changes" },
  saved_as_template: { label: "saved the project as a template", icon: "tabler-template", color: "info", kind: "changes" },
};

export const ACTIVITY_KINDS = [
  { value: null, title: "All" },
  { value: "status", title: "Status" },
  { value: "changes", title: "Changes" },
  { value: "people", title: "People" },
  { value: "milestones", title: "Plan" },
  { value: "archive", title: "Archive" },
];

export const eventOf = (activity) =>
  EVENTS[activity.event] ?? { label: activity.event, icon: "tabler-point", color: "secondary", kind: "changes" };

const FIELD_LABELS = {
  name: "Name",
  description: "Description",
  manager_id: "Manager",
  planned_start_date: "Planned start",
  planned_end_date: "Planned end",
  status: "Status",
  employees: "People",
  milestone: "Milestone",
  deliverable: "Deliverable",
  budget: "Budget",
  depends_on: "Waits on",
  copy: "Copy",
  template: "Template",
  cost: "Cost",
  owner_id: "Owner",
  milestone_id: "Milestone",
  due_date: "Target date",
  tasks_unlinked: "Tasks unlinked",
};

const describeValue = (field, value) => {
  if (value === null || value === undefined || value === "") return "none";
  if (Array.isArray(value)) return value.map((item) => item?.name ?? item).join(", ");
  if (typeof value === "object") return value.name ?? "—";
  if (field.endsWith("date")) return formatDate(value);
  const text = String(value);

  return text.length > 80 ? `${text.slice(0, 80)}…` : text;
};

export const describeChanges = (changes) =>
  Object.entries(changes ?? {})
    .filter(([field]) => FIELD_LABELS[field])
    .map(([field, change]) =>
      ["employees", "milestone", "deliverable", "cost", "depends_on", "copy", "template"].includes(field) && !(change.from && change.to)
        ? `${field === "employees" ? "" : `${FIELD_LABELS[field]}: `}${describeValue(field, change.to ?? change.from)}`
        : `${FIELD_LABELS[field]}: ${describeValue(field, change.from)} → ${describeValue(field, change.to)}`,
    );

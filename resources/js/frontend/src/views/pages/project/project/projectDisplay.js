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

/**
 * Project health from rules anyone can check, with the reasons that produced it:
 * - Off track: open and past its planned end.
 * - At risk: overdue or blocked tasks, an open milestone past its target date,
 *   or ending within 14 days with less than 70% done.
 * - On track: none of the above.
 * Closed and archived projects have no health.
 */
export const projectHealth = (project) => {
  if (!project || isClosedProject(project) || project.archived_at) return null;

  const stats = project.task_stats ?? {};
  const days = daysUntil(project.planned_end_date);
  const reasons = [];
  let level = "on_track";

  if (days !== null && days < 0) {
    level = "off_track";
    reasons.push(`Past its planned end (${formatDate(project.planned_end_date)})`);
  }
  if (stats.overdue) reasons.push(`${stats.overdue} overdue task${stats.overdue === 1 ? "" : "s"}`);
  if (stats.blocked) reasons.push(`${stats.blocked} blocked task${stats.blocked === 1 ? "" : "s"}`);
  const lateMilestones = project.milestone_stats?.overdue ?? 0;
  if (lateMilestones) reasons.push(`${lateMilestones} milestone${lateMilestones === 1 ? "" : "s"} past the target date`);
  if (days !== null && days >= 0 && days <= 14 && (stats.percent ?? 0) < 70) {
    reasons.push(`Ends in ${days} day${days === 1 ? "" : "s"} with ${stats.percent ?? 0}% done`);
  }
  if (level === "on_track" && reasons.length) level = "at_risk";

  return {
    on_track: { level, label: "On track", color: "success", reasons: reasons.length ? reasons : ["No overdue or blocked tasks and the schedule holds"] },
    at_risk: { level, label: "At risk", color: "warning", reasons },
    off_track: { level, label: "Off track", color: "error", reasons },
  }[level];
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
};

export const ACTIVITY_KINDS = [
  { value: null, title: "All" },
  { value: "status", title: "Status" },
  { value: "changes", title: "Changes" },
  { value: "people", title: "People" },
  { value: "milestones", title: "Milestones" },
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
      ["employees", "milestone"].includes(field)
        ? `${field === "milestone" ? "Milestone: " : ""}${describeValue(field, change.to ?? change.from)}`
        : `${FIELD_LABELS[field]}: ${describeValue(field, change.from)} → ${describeValue(field, change.to)}`,
    );

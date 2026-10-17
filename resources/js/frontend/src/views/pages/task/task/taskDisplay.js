const DAY = 24 * 60 * 60 * 1000;

const parseDate = (value) => {
  if (!value) return null;
  const [year, month, day] = String(value).slice(0, 10).split("-").map(Number);

  return new Date(year, month - 1, day);
};

export const formatDate = (value) => {
  const date = parseDate(value);

  return date
    ? date.toLocaleDateString(undefined, {
        day: "numeric",
        month: "short",
        year: "numeric",
      })
    : "—";
};

export const formatDateTime = (value) =>
  value
    ? new Date(value).toLocaleString(undefined, {
        day: "numeric",
        month: "short",
        year: "numeric",
        hour: "numeric",
        minute: "2-digit",
      })
    : "—";

export const timeAgo = (value) => {
  if (!value) return "";
  const seconds = Math.round((Date.now() - new Date(value).getTime()) / 1000);
  const units = [
    ["year", 31536000],
    ["month", 2592000],
    ["week", 604800],
    ["day", 86400],
    ["hour", 3600],
    ["minute", 60],
  ];
  const formatter = new Intl.RelativeTimeFormat(undefined, { numeric: "auto" });
  for (const [unit, size] of units) {
    if (Math.abs(seconds) >= size) {
      return formatter.format(-Math.round(seconds / size), unit);
    }
  }

  return "just now";
};

/**
 * Due-date hint relative to today, e.g. "Due tomorrow" or "3 days overdue".
 * Closed tasks get no hint.
 */
export const dueHint = (task) => {
  const due = parseDate(task?.due_date);
  if (!due || ["done", "cancelled"].includes(task.status?.category)) {
    return null;
  }
  const today = new Date();
  today.setHours(0, 0, 0, 0);
  const days = Math.round((due - today) / DAY);

  if (days < 0) {
    return {
      text: `${-days} day${days === -1 ? "" : "s"} overdue`,
      color: "error",
    };
  }
  if (days === 0) return { text: "Due today", color: "warning" };
  if (days === 1) return { text: "Due tomorrow", color: "warning" };
  if (days <= 7) return { text: `Due in ${days} days`, color: "info" };

  return null;
};

export const initials = (name) =>
  (name ?? "?")
    .split(" ")
    .filter(Boolean)
    .slice(0, 2)
    .map((part) => part[0].toUpperCase())
    .join("");

const AVATAR_COLORS = ["primary", "success", "info", "warning", "error", "secondary"];

export const avatarColor = (id) => AVATAR_COLORS[(id ?? 0) % AVATAR_COLORS.length];

export const formatEstimate = (minutes) => {
  if (!minutes) return "—";
  const hours = Math.floor(minutes / 60);
  const rest = minutes % 60;
  if (!hours) return `${rest}m`;

  return rest ? `${hours}h ${rest}m` : `${hours}h`;
};

export const subtaskProgress = (task) => {
  const total = task?.subtasks_count ?? 0;
  if (!total) return null;
  const closed = total - (task.open_subtasks_count ?? 0);

  return { closed, total, percent: Math.round((closed / total) * 100) };
};

export const TIMESHEET_STATES = {
  draft: { title: "Draft", color: "secondary", icon: "tabler-pencil" },
  submitted: { title: "Submitted", color: "info", icon: "tabler-send" },
  approved: { title: "Approved", color: "success", icon: "tabler-circle-check" },
  rejected: { title: "Sent back", color: "warning", icon: "tabler-arrow-back-up" },
};

export const timesheetState = (value) => TIMESHEET_STATES[value] ?? TIMESHEET_STATES.draft;

const asDate = (value) => new Date(`${String(value).slice(0, 10)}T00:00:00`);

export const weekRange = (start, end = null) => {
  const from = asDate(start);
  const to = end ? asDate(end) : new Date(from.getFullYear(), from.getMonth(), from.getDate() + 6);
  const left = from.toLocaleDateString(undefined, { day: "numeric", month: "short" });
  const right = to.toLocaleDateString(undefined, from.getMonth() === to.getMonth() ? { day: "numeric" } : { day: "numeric", month: "short" });

  return `${left} – ${right}, ${to.getFullYear()}`;
};

export const dayLabel = (value) => asDate(value).toLocaleDateString(undefined, { weekday: "short", day: "numeric", month: "short" });

export const HISTORY_EVENTS = {
  submitted: { label: "submitted the week", icon: "tabler-send", color: "info" },
  withdrawn: { label: "took the week back", icon: "tabler-arrow-back", color: "secondary" },
  approved: { label: "approved", icon: "tabler-circle-check", color: "success" },
  rejected: { label: "sent it back", icon: "tabler-arrow-back-up", color: "warning" },
  reopened: { label: "reopened it for corrections", icon: "tabler-lock-open", color: "primary" },
};

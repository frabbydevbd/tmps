// Meetings are stored in UTC with the timezone they were planned in. Lists
// show them in the viewer's timezone; forms edit them in the meeting's own.

export const browserTimezone = Intl.DateTimeFormat().resolvedOptions().timeZone || "UTC";

export const TIMEZONES = (() => {
  try {
    return Intl.supportedValuesOf("timeZone");
  } catch {
    return [browserTimezone, "UTC"];
  }
})();

export const MEETING_TYPES = [
  { value: "meeting", title: "Meeting", color: "secondary", icon: "tabler-users" },
  { value: "ceremony", title: "Ceremony", color: "primary", icon: "tabler-repeat" },
  { value: "one_on_one", title: "1:1", color: "success", icon: "tabler-user-check" },
  { value: "review", title: "Review", color: "info", icon: "tabler-presentation" },
  { value: "workshop", title: "Workshop", color: "warning", icon: "tabler-bulb" },
  { value: "all_hands", title: "All-hands", color: "error", icon: "tabler-speakerphone" },
  { value: "external", title: "External", color: "secondary", icon: "tabler-world" },
];
export const meetingType = (value) => MEETING_TYPES.find((type) => type.value === value) ?? MEETING_TYPES[0];

export const VISIBILITIES = [
  { value: "participants", title: "Participants and meeting admins", subtitle: "The usual choice for team meetings", icon: "tabler-users" },
  { value: "public", title: "Everyone in the company", subtitle: "Anyone with meeting access can find it", icon: "tabler-world" },
  { value: "confidential", title: "Participants only", subtitle: "Hidden from admins; others see you as busy", icon: "tabler-lock" },
];

export const RSVP = {
  accepted: { title: "Going", icon: "tabler-circle-check", color: "success" },
  tentative: { title: "Maybe", icon: "tabler-help-circle", color: "warning" },
  declined: { title: "Not going", icon: "tabler-circle-x", color: "error" },
  invited: { title: "No answer yet", icon: "tabler-clock", color: "secondary" },
};

export const ATTENDANCE = [
  { value: "attended", title: "Attended", color: "success" },
  { value: "apologies", title: "Apologies", color: "warning" },
  { value: "no_show", title: "No-show", color: "error" },
];

const WEEKDAYS = { 1: "Mon", 2: "Tue", 3: "Wed", 4: "Thu", 5: "Fri", 6: "Sat", 7: "Sun" };
export const WEEKDAY_OPTIONS = Object.entries(WEEKDAYS).map(([value, title]) => ({ value: Number(value), title }));

const pad = (value) => String(value).padStart(2, "0");

/** Calendar parts of a moment in a timezone. */
export const zonedParts = (iso, timezone = browserTimezone) => {
  const parts = Object.fromEntries(
    new Intl.DateTimeFormat("en-GB", {
      timeZone: timezone,
      year: "numeric",
      month: "2-digit",
      day: "2-digit",
      hour: "2-digit",
      minute: "2-digit",
      hourCycle: "h23",
    })
      .formatToParts(new Date(iso))
      .map((part) => [part.type, part.value]),
  );

  return { date: `${parts.year}-${parts.month}-${parts.day}`, time: `${parts.hour}:${parts.minute}` };
};

/** The UTC moment of a wall-clock date and time in a timezone, as ISO. */
export const zonedToUtc = (date, time, timezone) => {
  const [year, month, day] = date.split("-").map(Number);
  const [hour, minute] = time.split(":").map(Number);
  const guess = Date.UTC(year, month - 1, day, hour, minute);
  const seen = zonedParts(new Date(guess).toISOString(), timezone);
  const [sy, sm, sd] = seen.date.split("-").map(Number);
  const [sh, smin] = seen.time.split(":").map(Number);
  const offset = Date.UTC(sy, sm - 1, sd, sh, smin) - guess;

  return new Date(guess - offset).toISOString();
};

export const localDate = (iso, timezone) => zonedParts(iso, timezone).date;
export const localTime = (iso, timezone) => zonedParts(iso, timezone).time;

export const timeRange = (meeting, timezone = browserTimezone) =>
  `${localTime(meeting.starts_at, timezone)}–${localTime(meeting.ends_at, timezone)}`;

export const durationLabel = (minutes) => {
  if (!minutes) return "";
  const hours = Math.floor(minutes / 60);
  const rest = minutes % 60;

  return [hours ? `${hours}h` : null, rest ? `${rest}m` : null].filter(Boolean).join(" ");
};

const dateFromKey = (key) => {
  const [year, month, day] = key.split("-").map(Number);

  return new Date(year, month - 1, day);
};

export const todayKey = () => {
  const now = new Date();

  return `${now.getFullYear()}-${pad(now.getMonth() + 1)}-${pad(now.getDate())}`;
};

export const addDays = (key, days) => {
  const date = dateFromKey(key);
  date.setDate(date.getDate() + days);

  return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;
};

/** Monday of the week that holds the date key. */
export const weekStart = (key) => {
  const date = dateFromKey(key);
  const offset = (date.getDay() + 6) % 7;

  return addDays(key, -offset);
};

export const dayLabel = (key) => {
  const today = todayKey();
  if (key === today) return "Today";
  if (key === addDays(today, 1)) return "Tomorrow";
  if (key === addDays(today, -1)) return "Yesterday";

  return dateFromKey(key).toLocaleDateString(undefined, { weekday: "short", day: "numeric", month: "short" });
};

export const longDate = (key) =>
  dateFromKey(key).toLocaleDateString(undefined, { weekday: "long", day: "numeric", month: "long", year: "numeric" });

export const shortDate = (key) => dateFromKey(key).toLocaleDateString(undefined, { day: "numeric", month: "short" });

/** A local date key (viewer's timezone) as the UTC "Y-m-d H:i:s" the API filters on. */
export const utcBoundary = (key) => dateFromKey(key).toISOString().slice(0, 19).replace("T", " ");

export const describeRecurrence = (series) => {
  if (!series) return null;
  const unit = { daily: "day", weekly: "week", monthly: "month" }[series.frequency];
  let text = series.interval > 1 ? `Every ${series.interval} ${unit}s` : { daily: "Daily", weekly: "Weekly", monthly: "Monthly" }[series.frequency];
  if (series.frequency === "weekly" && series.weekdays?.length) text += ` on ${series.weekdays.map((day) => WEEKDAYS[day]).join(", ")}`;
  if (series.end_type === "until" && series.end_date) text += ` until ${shortDate(series.end_date)}`;
  if (series.end_type === "count") text += `, ${series.max_occurrences} times`;

  return text;
};

/** "4 of 6 going · 1 maybe" */
export const responseSummary = (meeting) => {
  const counts = meeting.rsvp_counts ?? {};
  const total = meeting.participants?.length ?? 0;
  const parts = [`${counts.accepted ?? 0} of ${total} going`];
  if (counts.tentative) parts.push(`${counts.tentative} maybe`);
  if (counts.declined) parts.push(`${counts.declined} declined`);

  return parts.join(" · ");
};

export const isPast = (meeting) => new Date(meeting.ends_at) < new Date();
export const isLive = (meeting) => new Date(meeting.starts_at) <= new Date() && new Date(meeting.ends_at) > new Date();

// Requests --------------------------------------------------------------------

/** Answers in a fixed order and color, for progress bars and legends. */
export const REQUEST_ANSWERS = [
  { key: "accepted", title: "Accepted", color: "success" },
  { key: "tentative", title: "Maybe", color: "warning" },
  { key: "declined", title: "Declined", color: "error" },
  { key: "waiting", title: "Not answered", color: "secondary" },
];

/** "2 of 3 accepted · 1 not answered" */
export const requestProgressText = (request) => {
  if (!request?.counts) return "";
  const { accepted, tentative, declined, waiting } = request.counts;

  return [
    `${accepted} of ${request.total} accepted`,
    tentative ? `${tentative} maybe` : null,
    declined ? `${declined} declined` : null,
    waiting ? `${waiting} not answered` : null,
  ].filter(Boolean).join(" · ");
};

// History ---------------------------------------------------------------------

const EVENTS = {
  created: { label: "scheduled the meeting", icon: "tabler-calendar-plus", color: "primary" },
  requested: { label: "sent the meeting request", icon: "tabler-send", color: "primary" },
  confirmed: { label: "confirmed the meeting", icon: "tabler-calendar-check", color: "success" },
  request_withdrawn: { label: "withdrew the request", icon: "tabler-calendar-x", color: "error" },
  request_declined: { label: "declined, so the request closed", icon: "tabler-calendar-x", color: "error" },
  request_expired: { label: "closed the request (not confirmed in time)", icon: "tabler-clock-x", color: "secondary" },
  updated: { label: "updated the meeting", icon: "tabler-edit", color: "info" },
  rescheduled: { label: "rescheduled the meeting", icon: "tabler-calendar-time", color: "warning" },
  series_updated: { label: "changed the series", icon: "tabler-repeat", color: "info" },
  cancelled: { label: "cancelled the meeting", icon: "tabler-calendar-x", color: "error" },
  responded: { label: "replied", icon: "tabler-message-check", color: "success" },
  attendance: { label: "recorded attendance", icon: "tabler-user-check", color: "success" },
  agenda_updated: { label: "updated the agenda", icon: "tabler-list-numbers", color: "info" },
  action_added: { label: "added an action item", icon: "tabler-checkbox", color: "primary" },
  action_removed: { label: "removed an action item", icon: "tabler-trash", color: "secondary" },
  action_converted: { label: "turned an action item into a task", icon: "tabler-arrow-right-circle", color: "success" },
  action_deferred: { label: "deferred an action item", icon: "tabler-calendar-time", color: "warning" },
  action_carried: { label: "carried an action item forward", icon: "tabler-arrow-forward-up", color: "warning" },
  prep_item_added: { label: "added a preparation step", icon: "tabler-list-check", color: "primary" },
  prep_item_done: { label: "finished a preparation step", icon: "tabler-checkbox", color: "success" },
  prep_item_reopened: { label: "reopened a preparation step", icon: "tabler-square", color: "warning" },
  prep_item_removed: { label: "removed a preparation step", icon: "tabler-list-details", color: "secondary" },
  minutes_saved: { label: "saved the minutes", icon: "tabler-notes", color: "info" },
  minutes_submitted: { label: "sent the minutes for approval", icon: "tabler-send", color: "warning" },
  minutes_approved: { label: "approved the minutes", icon: "tabler-rosette-discount-check", color: "success" },
  minutes_returned: { label: "sent the minutes back", icon: "tabler-arrow-back-up", color: "warning" },
  minutes_revised: { label: "started a revision of the minutes", icon: "tabler-pencil", color: "info" },
  decision_added: { label: "recorded a decision", icon: "tabler-gavel", color: "primary" },
  decision_updated: { label: "changed a decision", icon: "tabler-gavel", color: "info" },
  decision_status_changed: { label: "updated a decision's progress", icon: "tabler-progress-check", color: "success" },
  decision_removed: { label: "removed a decision", icon: "tabler-gavel", color: "secondary" },
  risk_added: { label: "raised a risk or issue", icon: "tabler-alert-triangle", color: "warning" },
  risk_updated: { label: "changed a risk or issue", icon: "tabler-alert-triangle", color: "info" },
  risk_status_changed: { label: "updated a risk or issue", icon: "tabler-shield-check", color: "success" },
  risk_removed: { label: "removed a risk or issue", icon: "tabler-alert-triangle", color: "secondary" },
};

export const DECISION_STATUSES = [
  { value: "agreed", title: "Agreed", color: "primary", icon: "tabler-gavel" },
  { value: "in_progress", title: "Being carried out", color: "info", icon: "tabler-progress" },
  { value: "implemented", title: "Implemented", color: "success", icon: "tabler-circle-check" },
  { value: "reversed", title: "Reversed", color: "error", icon: "tabler-arrow-back-up" },
];
export const decisionStatus = (value) => DECISION_STATUSES.find((item) => item.value === value) ?? DECISION_STATUSES[0];

export const RISK_KINDS = [
  { value: "risk", title: "Risk", icon: "tabler-alert-triangle" },
  { value: "issue", title: "Issue", icon: "tabler-bug" },
  { value: "blocker", title: "Blocker", icon: "tabler-hand-stop" },
  { value: "question", title: "Open question", icon: "tabler-help-circle" },
];
export const RISK_SEVERITIES = [
  { value: "low", title: "Low", color: "secondary" },
  { value: "medium", title: "Medium", color: "warning" },
  { value: "high", title: "High", color: "error" },
];
export const RISK_STATUSES = [
  { value: "open", title: "Open", color: "warning" },
  { value: "mitigating", title: "Being handled", color: "info" },
  { value: "resolved", title: "Resolved", color: "success" },
];
export const MINUTES_STATUSES = {
  draft: { color: "secondary", icon: "tabler-pencil" },
  in_review: { color: "warning", icon: "tabler-eye-check" },
  approved: { color: "success", icon: "tabler-rosette-discount-check" },
};
export const eventOf = (activity) => EVENTS[activity.event] ?? { label: activity.event, icon: "tabler-point", color: "secondary" };

const FIELD_LABELS = {
  title: "Title",
  type: "Type",
  purpose: "Purpose",
  objectives: "Objectives",
  pre_reading: "Pre-reading",
  notes: "Notes",
  organizer_id: "Organizer",
  chair_id: "Chair",
  project_id: "Project",
  location: "Location",
  online_url: "Online link",
  visibility: "Visibility",
  starts_at: "Starts",
  ends_at: "Ends",
  timezone: "Timezone",
};

const describeValue = (field, value) => {
  if (value === null || value === undefined || value === "") return "none";
  if (typeof value === "object") return value.name ?? "—";
  if (field === "starts_at" || field === "ends_at") {
    const parts = zonedParts(value);

    return `${shortDate(parts.date)} ${parts.time}`;
  }
  const text = String(value);

  return text.length > 60 ? `${text.slice(0, 60)}…` : text;
};

export const describeChanges = (activity) => {
  const changes = activity.changes ?? {};
  const lines = [];
  Object.entries(changes).forEach(([field, change]) => {
    if (FIELD_LABELS[field]) lines.push(`${FIELD_LABELS[field]}: ${describeValue(field, change.from)} → ${describeValue(field, change.to)}`);
  });
  if (changes.rsvp) lines.push(`${changes.rsvp.employee?.name ?? "Someone"}: ${RSVP[changes.rsvp.to]?.title ?? changes.rsvp.to}`);
  if (changes.recurrence?.to) lines.push(changes.recurrence.to);
  if (changes.scope?.to && changes.scope.to !== "this") lines.push(changes.scope.to === "following" ? "This and following meetings" : "All upcoming meetings");
  if (changes.participants) {
    if (changes.participants.added?.length) lines.push(`Invited ${changes.participants.added.map((person) => person.name).join(", ")}`);
    if (changes.participants.removed?.length) lines.push(`Removed ${changes.participants.removed.map((person) => person.name).join(", ")}`);
  }
  if (changes.attendance) {
    lines.push(changes.attendance.map((entry) => `${entry.name}: ${ATTENDANCE.find((item) => item.value === entry.to)?.title ?? "not set"}`).join(", "));
  }
  if (changes.version?.to) lines.push(`Agenda version ${changes.version.to}`);
  if (changes.prep_item) lines.push(changes.prep_item.to ?? changes.prep_item.from);
  if (changes.minutes) lines.push(changes.minutes.to ?? changes.minutes.from);
  for (const key of ["decision", "risk"]) {
    if (changes[key]) lines.push(changes[key].status ? `${changes[key].to}: ${changes[key].status.from} → ${changes[key].status.to}` : (changes[key].to ?? changes[key].from));
  }
  if (changes.action_item) {
    const item = changes.action_item;
    lines.push(item.task ? `${item.to} → ${item.task.code}` : item.from_meeting ? `${item.to} (from ${item.from_meeting})` : (item.to ?? item.from));
  }
  if (changes.agenda) lines.push(`${changes.agenda.to.length} item${changes.agenda.to.length === 1 ? "" : "s"}`);

  return lines;
};

const hours = (minutes) => {
  const value = Math.round(((minutes ?? 0) / 60) * 10) / 10;

  return `${Number.isInteger(value) ? value : value.toFixed(1)}h`;
};

/**
 * Picker badge for one person's availability in a proposed slot: a meeting at
 * that time first, then how much of the day their tasks already take.
 */
export const availabilityBadge = (row, timezone = browserTimezone) => {
  if (!row) return null;
  const tasks = row.tasks ?? {};
  const taskLine = tasks.count
    ? `${hours(tasks.assigned_minutes)} of ${hours(tasks.capacity_minutes)} booked by ${tasks.count} task${tasks.count === 1 ? "" : "s"}`
    : "No tasks planned that day";
  const extras = [
    tasks.due_count ? `${tasks.due_count} due that day` : null,
    tasks.overdue_count ? `${tasks.overdue_count} overdue` : null,
  ].filter(Boolean);
  const detail = [taskLine, ...extras].join(" · ");

  switch (row.status) {
    case "in_meeting": {
      const meeting = row.meetings?.[0];
      const when = meeting ? `${localTime(meeting.starts_at, timezone)}–${localTime(meeting.ends_at, timezone)}` : "";

      return {
        label: "In a meeting",
        color: "error",
        icon: "tabler-calendar-x",
        detail: `${meeting?.title ?? "Busy"} ${when}${row.meetings.length > 1 ? ` (+${row.meetings.length - 1} more)` : ""}. ${detail}`,
      };
    }
    case "off":
      return { label: "Day off", color: "secondary", icon: "tabler-moon", detail: "Not a working day in their schedule." };
    case "over":
      return { label: `Booked ${tasks.load_percent ?? 100}%`, color: "error", icon: "tabler-flame", detail };
    case "busy":
      return { label: `Busy ${tasks.load_percent}%`, color: "warning", icon: "tabler-hourglass", detail };
    default:
      return { label: "Free", color: "success", icon: "tabler-circle-check", detail };
  }
};

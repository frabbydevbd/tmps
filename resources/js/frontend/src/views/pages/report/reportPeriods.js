import { addDays, toDateString } from "@/store/features/workload/Workload.js";

// Weeks start on Saturday, as in config/workload.php.
const WEEK_STARTS_ON = 6;

const weekStart = (date) => {
  const day = new Date(`${date}T00:00:00`).getDay();

  return addDays(date, -((day - WEEK_STARTS_ON + 7) % 7));
};

const monthStart = (date, offset = 0) => {
  const value = new Date(`${date}T00:00:00`);

  return toDateString(new Date(value.getFullYear(), value.getMonth() + offset, 1));
};

export const PERIODS = [
  { value: "this_week", title: "This week" },
  { value: "last_week", title: "Last week" },
  { value: "this_month", title: "This month" },
  { value: "last_month", title: "Last month" },
  { value: "last_30", title: "Last 30 days" },
  { value: "this_quarter", title: "This quarter" },
  { value: "custom", title: "Custom range" },
];

/**
 * {from, to} for a preset, both inclusive. Current periods end today unless
 * `toPeriodEnd` asks for the whole week, month or quarter (reports that also
 * count what is still to come).
 */
export const periodRange = (preset, today = toDateString(new Date()), { toPeriodEnd = false } = {}) => {
  const end = (last) => (toPeriodEnd ? last : today);
  switch (preset) {
    case "this_week":
      return { from: weekStart(today), to: end(addDays(weekStart(today), 6)) };
    case "last_week": {
      const from = addDays(weekStart(today), -7);

      return { from, to: addDays(from, 6) };
    }
    case "last_month":
      return { from: monthStart(today, -1), to: addDays(monthStart(today), -1) };
    case "last_30":
      return { from: addDays(today, -29), to: today };
    case "this_quarter": {
      const value = new Date(`${today}T00:00:00`);

      const quarter = Math.floor(value.getMonth() / 3) * 3;

      return { from: toDateString(new Date(value.getFullYear(), quarter, 1)), to: end(toDateString(new Date(value.getFullYear(), quarter + 3, 0))) };
    }
    default:
      return { from: monthStart(today), to: end(addDays(monthStart(today, 1), -1)) };
  }
};

export const rangeLabel = ({ from, to }) => {
  const format = (value, withYear) =>
    new Date(`${value}T00:00:00`).toLocaleDateString(undefined, { day: "numeric", month: "short", ...(withYear ? { year: "numeric" } : {}) });

  return `${format(from, false)} – ${format(to, true)}`;
};

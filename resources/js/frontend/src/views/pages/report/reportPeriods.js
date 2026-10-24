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

/** {from, to} for a preset, both inclusive and never after today. */
export const periodRange = (preset, today = toDateString(new Date())) => {
  switch (preset) {
    case "this_week":
      return { from: weekStart(today), to: today };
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

      return { from: toDateString(new Date(value.getFullYear(), Math.floor(value.getMonth() / 3) * 3, 1)), to: today };
    }
    default:
      return { from: monthStart(today), to: today };
  }
};

export const rangeLabel = ({ from, to }) => {
  const format = (value, withYear) =>
    new Date(`${value}T00:00:00`).toLocaleDateString(undefined, { day: "numeric", month: "short", ...(withYear ? { year: "numeric" } : {}) });

  return `${format(from, false)} – ${format(to, true)}`;
};

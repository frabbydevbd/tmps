# Dates, Time & Numbers

## Date-Only Strings Are Local Days

`new Date("2026-10-17")` is midnight **UTC**, which is the previous day in the Americas. Parse date-only values as local:

```js
const asDate = (value) => new Date(`${String(value).slice(0, 10)}T00:00:00`);
```

Send dates to the API as `YYYY-MM-DD` built from local parts (a shared `toDateString(date)`), never `toISOString().slice(0, 10)` (UTC).

## Send the Time Zone When the Server Buckets by Day

"Which day did this happen" depends on the user's zone. Pass it:

```js
export const browserTimezone = Intl.DateTimeFormat().resolvedOptions().timeZone;
await $api("/time-tracking/timer/stop", { method: "POST", body: { timezone: browserTimezone } });
```

## Week and Period Math in One Helper

Week start (Saturday, Monday, ...) comes from the backend's config — mirror it in one constant with a comment pointing to the source. Build presets (This week, Last month, This quarter, Last 30 days, Custom) in one module that returns `{ from, to }` inclusive and never after today.

## The Server Owns Elapsed Time

For timers and countdowns, don't compute from the device clock (it can be wrong). Keep the server's seconds and add only the time since the response arrived:

```js
seconds: (state) => state.timer.seconds + (state.timer.is_running ? (state.now - state.receivedAt) / 1000 : 0),
```

`now` is updated by a 1-second interval that runs only while the timer is running.

## Format Through Shared Helpers

- Dates: `toLocaleDateString(undefined, { day: "numeric", month: "short" })` — the user's locale, not a hard-coded pattern.
- Ranges: show the year once and the month once when it's shared: "Oct 17 – 23, 2026".
- Durations: one `formatHours(minutes)` ("1.5h") and one `formatEstimate(minutes)` ("1h 30m"); `formatClock(seconds)` for running timers ("1:05:09"). Reuse them; don't inline `/ 60`.
- Relative time ("3 hours ago") for recent events, absolute date-time in history lists.

## Numbers in Tabular Contexts

Monospace or `font-variant-numeric: tabular-nums` for columns of hours, money and timers so digits line up and don't jitter while counting.

## Percentages With a Basis

Always say what a percentage is of ("66% of logged", "of completed with a due date"). Show `—` when the denominator is zero, never `NaN%` or `0%`.

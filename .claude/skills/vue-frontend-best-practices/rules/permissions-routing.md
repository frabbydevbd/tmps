# Permissions, Routing & Navigation

## The Backend Decides; the UI Reflects

Hide or disable what the user can't do, but never rely on that for security. Every endpoint enforces permissions server-side.

## Gate Every Page

```vue
<script setup>
const permission = usePermissionStore();
const timesheetPermission = computed(() => permission.getPermission.timesheet);
definePage({ meta: { requiresAuth: true, title: "Timesheet Approvals" } });
</script>
<template>
  <TimesheetApprovals v-if="timesheetPermission?.access" />
</template>
```

## Register New Permissions in Both Places

If the permission store maps slugs to a hard-coded object, a new module needs:

1. an entry in the **initial state** (all `false`), and
2. an entry in the **mapping** from slugs.

Missing either one silently hides the feature.

```js
// initial state
timesheet: { access: false, all: false },
timeLock: { access: false },
report: { access: false },

// mapping
if (permission.slug === "timesheet.approve") permissions.timesheet.access = true;
if (permission.slug === "all.timesheet.access") {
  permissions.timesheet.access = true;
  permissions.timesheet.all = true;
}
if (permission.slug === "timesheet.lock") permissions.timeLock.access = true;
if (permission.slug === "report.access") permissions.report.access = true;
```

When two slugs both unlock a page, map both to the same UI flag (as above) instead of checking two flags everywhere.

## Navigation Items

```js
{ title: "Timesheet Approvals", icon: { icon: "tabler-clock-check" }, to: { name: "time-tracking-approvals" }, permission: "timesheet" },
```

- Route names follow the file path (`pages/time-tracking/approvals/index.vue` → `time-tracking-approvals`). Check the generated route types if unsure.
- A section **heading** lists every child's permission (`permission: ["project", "task", "timesheet", "report"]`), or the heading disappears or shows with no children.
- Settings-like pages go under the existing Settings group.

## Per-Record Abilities Come From the Server

Prefer flags the API computes (`abilities.approve`, `abilities.reopen`, `can_submit`, `can_withdraw`) over re-deriving "is supervisor of this department and not the owner" in the browser. The client copy of a rule always drifts.

## URL State for Shareable Views

Tabs and main filters that someone may link to live in the query string:

```js
const report = computed({
  get: () => (REPORTS.some((item) => item.value === route.query.report) ? route.query.report : "time"),
  set: (value) => router.replace({ query: { ...route.query, report: value === "time" ? undefined : value } }),
});
```

Validate the value; omit the default from the URL; use `replace`, not `push`, for filter changes.

## Opening Records From Anywhere

If quick-look drawers are mounted per page, a global element (top-bar widget) should navigate to the full page instead of opening a drawer that isn't there. A page that lists records and opens a drawer must render the drawer component itself.

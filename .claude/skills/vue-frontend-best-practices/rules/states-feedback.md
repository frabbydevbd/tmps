# Loading, Empty, Error & Feedback States

## Four States for Every Async View

| State | Show |
|---|---|
| First load | skeleton in the shape of the content (`VSkeletonLoader type="card, table"`) |
| Refetch (filter/page change) | keep old content + thin progress bar (`VProgressLinear height="2"`) or a small spinner in the filter bar |
| Empty | icon + one sentence of why + the next action when there is one |
| Error | inline message for page data; toast for failed actions |

Never a blank area, never a spinner that replaces content the user was reading.

```vue
<VSkeletonLoader v-if="!data" type="card, table" />
<template v-else>...</template>
```

## Empty States Explain

Incorrect: `No data.`

Correct:
```vue
<div class="text-center pa-10">
  <VAvatar color="success" variant="tonal" size="52" class="mb-3"><VIcon icon="tabler-mood-check" size="26" /></VAvatar>
  <div class="text-body-1 font-weight-medium">You are all caught up</div>
  <div class="text-body-2 text-medium-emphasis">Weeks appear when people you approve submit them.</div>
</div>
```

Different filters deserve different words ("No time logged on this day." vs "No time logged this week.").

## Disabled and Locked Need a Reason

A greyed-out button without explanation looks broken. Add a tooltip, a caption next to it, or an inline status line (lock icon + "Time up to 16 Oct is locked").

## Status Strips for Workflows

Records with a workflow (draft → submitted → approved) get a strip at the top of the screen: status chip, one sentence of what it means now, and the one or two actions available (Submit week / Take back). Tint the strip lightly by state (`rgba(var(--v-theme-warning), 0.06)` for "sent back").

## Toasts

- After a user action: success toast with the server's message.
- After a background refresh, autosave of a field, or a silent action (`quiet: true`): no toast.
- Errors: the server's message; fall back to a specific sentence ("The timer could not be updated."), not "Error".

## Show History Where Decisions Happen

Approval-type screens list who did what, when, with notes ("Rahim Uddin approved — Oct 24, 10:41 AM"). People trust a decision they can trace.

## Stale Data Across Tabs

Global indicators (running timer, unread count) refresh on window `focus` so a change made in another tab shows up without polling.

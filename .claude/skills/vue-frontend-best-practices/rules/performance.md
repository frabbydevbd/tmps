# Performance

## Fetch Less

- Paginate on the server; never load all rows to paginate in the browser.
- Load a tab's data when the tab opens; reload only loaded parts after a change (`this.tasks ? this.fetchTasks() : null`).
- Debounce search inputs (400–500 ms); cancel or ignore stale responses (request id).
- Option lists (projects, people) load once per screen with server-side search for large sets.

## Don't Poll When an Event Will Do

Refresh on window `focus` or after the user's own action instead of a background interval. Intervals that drive a visible clock run only while needed and are cleared on unmount.

## Watchers

- Watch specific getters (`() => timer.timer?.is_running`) rather than whole objects.
- `deep: true` only on small objects (a filter object), never on lists of records.
- `immediate: true` instead of duplicating the call in `onMounted`.

## Rendering

- Stable `:key`s; avoid recreating large arrays in templates (compute once).
- Lazy-import heavy dialogs/drawers or pages (route-level code splitting is automatic with file routes).
- Keep bars and simple charts in CSS; add a chart library only when a chart truly needs it.

## Bundle

Import only what you use from large libraries; prefer the project's existing dependencies over adding new ones (ask before adding a dependency).

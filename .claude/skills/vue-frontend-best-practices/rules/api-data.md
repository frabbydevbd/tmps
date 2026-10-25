# API & Data Fetching

## One Client

Use the project's client (`$api`, `useApi`, axios instance) which already sets base URL, `Authorization: Bearer <token>`, JSON headers and 401 handling. Never call `fetch` with a hand-built URL in a component.

## Queries via the Client, Empty Filters Dropped

Incorrect:
```js
await $api(`/reports/time?from=${from}&project_id=${projectId}`); // "project_id=null"
```

Correct:
```js
await $api("/reports/time", {
  query: { from, to, project_id: projectId ?? undefined, "status[]": status || undefined },
});
```

`undefined` drops the key; arrays use the backend's convention (`status[]` for Laravel).

## Know the Response Shapes

Many APIs have two shapes — list endpoints `{ data, links, meta }` and action endpoints `{ status, message, data }`. Read `response.data` accordingly and use `response.message` for the toast instead of inventing text.

## Ignore Out-of-Order Responses

Filters change faster than responses arrive. Only the latest request may write state:

```js
let requestId = 0;
const load = async () => {
  const id = ++requestId;
  isLoading.value = true;
  try {
    const response = await $api(`/reports/${report.value}`, { query: query.value });
    if (id === requestId) data.value = response.data;
  } finally {
    if (id === requestId) isLoading.value = false;
  }
};
watch([report, query], load, { immediate: true, deep: true });
```

## Debounce Typing, Not Clicks

```js
const reload = debounce(() => { search.page = 1; load(); }, 500);
watch(() => [search.search_data, search.status], reload);
```

Reset to page 1 whenever a filter changes.

## Map Status Codes to UI

| Status | Meaning | UI |
|---|---|---|
| 422 | validation | show `errors[field][0]` on that field; if no visible field, alert the first message |
| 401 | session gone | client/guard redirects to login (don't handle per call) |
| 403 | not allowed | hide the action next time; alert the message |
| 404 | not found / no access | page-level "not found" state, not a toast loop |
| 409 | conflict (already running, edited by someone else) | explain and offer the next step (switch, reload) |
| 5xx | server | generic alert; keep user input |

A 422 on an action without a form (delete, approve) must still be shown — many form helpers stay silent on 422:

```js
} catch (error) {
  if (error.status === 422) errorAlert(error.data?.errors?.work_date?.[0] ?? error.data?.message);
}
```

## Pre-empt Known Conflicts

If the API returns 409 for "a timer is already running on another task", ask first and resolve it, rather than letting the user hit the error:

```js
if (this.timer && this.timer.task?.id !== task.id) {
  const result = await Swal.fire({ title: "Switch the timer?", showCancelButton: true, confirmButtonText: "Log and switch" });
  if (!result.isConfirmed) return;
  await this.stop({ quiet: true });
}
```

## Silent Requests for Optional Data

Background or optional calls (a personal summary for a user without an employee record) pass the client's "don't alert" option (`errorHide: true`) and render a calm inline message instead of a popup.

## Authenticated Downloads

A protected export cannot be opened with `window.open` (no bearer header). Fetch a blob and save it:

```js
const blob = await $api(`/reports/${report}/export`, { query, responseType: "blob" });
const link = document.createElement("a");
link.href = URL.createObjectURL(blob);
link.download = `report-${report}-${query.from}-to-${query.to}.csv`;
link.click();
URL.revokeObjectURL(link.href);
```

## Never Trust Client-Side Filtering for Access

Lists come pre-filtered by the server's access rules. Don't fetch everything and hide rows in the browser — it leaks data and breaks pagination totals.

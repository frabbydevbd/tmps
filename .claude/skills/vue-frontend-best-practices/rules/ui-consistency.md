# Page Anatomy & UI Consistency

## Don't Redesign

Implement inside the existing look:

- Colors only from theme tokens: `rgb(var(--v-theme-primary))`, `rgba(var(--v-theme-on-surface), 0.06)`, project variables like `var(--wm-muted)`, `var(--wm-line)`, `var(--font-mono)`.
- Reuse global classes the app already defines (segmented tabs, KPI strip, filter bar, code chips) before writing scoped CSS.
- Same radii, shadows, spacing (Vuetify `ma-*`/`pa-*`/`gap-*`) and typography classes (`text-body-2`, `text-caption`, `text-medium-emphasis`) as siblings.
- Icons from the icon set already in use (e.g. `tabler-*`), same sizes as siblings (14–20 in rows, 22 in the top bar).

## Standard Page Anatomy

```vue
<PageHeader title="Timesheet approvals" :subtitle="hint">
  <!-- page-level actions / view switch -->
</PageHeader>

<VCard class="mb-3">
  <VCardText class="filter-bar">
    <div class="d-flex flex-wrap align-center gap-2">
      <AppTextField v-model="search.search_data" class="filter-search" density="compact" prepend-inner-icon="tabler-search" placeholder="Search" />
      <FacetMenu v-model="search.status" label="Status" all-label="Any" :items="statusItems" />
    </div>
  </VCardText>
</VCard>

<VCard>
  <VProgressLinear v-if="isLoading" indeterminate height="2" />
  <VTable v-if="rows.length">...</VTable>
  <EmptyState v-else-if="!isLoading" />
  <TablePagination v-if="meta && rows.length" ... />
</VCard>
```

- Subtitle carries live context ("1 week waiting for your decision", "Oct 1 – Oct 24, 2026 · only work you are allowed to see").
- Filters stay on **one line** at desktop width; use compact facet buttons, not a stack of full-width selects.

## Choose the Right Container

| Need | Use |
|---|---|
| List of records | `VTable` with a clickable row + explicit action button |
| Create / edit | dialog (`max-width` 460–760) |
| Quick look without leaving the list | right drawer |
| Headline numbers | stat tiles row |
| Few views of one dataset | segmented tabs in the header (URL-backed) |

## Status Display

Status is a tonal chip with **icon + label**, colors from one map per feature:

```js
export const TIMESHEET_STATES = {
  draft: { title: "Draft", color: "secondary", icon: "tabler-pencil" },
  submitted: { title: "Submitted", color: "info", icon: "tabler-send" },
  approved: { title: "Approved", color: "success", icon: "tabler-circle-check" },
  rejected: { title: "Sent back", color: "warning", icon: "tabler-arrow-back-up" },
};
```

`success / warning / error / info` keep their meaning across the app — don't use `error` red as "series 3".

## Identity in Rows

Person = avatar initials (tonal, color from id) + name + secondary line (department/code). Record = monospace code chip + title. Keep the same pattern everywhere so lists scan alike.

## Copy

- Sentence case for titles and buttons ("Submit week", "Stop & log").
- Say the consequence near the action: "Approving locks these entries." / "Reopening lets Karim correct the week; the approval stays in the history."
- Use the server's message for toasts after actions.
- Numbers with units and a basis: "39h", "66% of logged", "of 48h capacity".

## Top Bar Additions

Global widgets (running timer, quick create) are compact pills/buttons that fit the bar's height, never wrap, and show details in a menu.

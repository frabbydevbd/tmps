---
name: vue-frontend-best-practices
description: "Apply this skill whenever writing, reviewing, or refactoring frontend code in a Vue 3 single-page app (Vuetify, Pinia, Vue Router, Vite; Vuexy or any other admin template, or none). This includes creating or changing pages, views, components, dialogs, forms, Pinia stores, API calls, permission checks, navigation items, list/filter/table screens, charts and stat tiles, and loading/empty/error states. Triggers for layout and responsiveness problems, horizontal scroll, inconsistent UI, form validation errors, race conditions in data fetching, permission gating, date/time-zone bugs, accessibility, and frontend performance. Also use for frontend code reviews and when adding a new module end to end. Keeps output consistent with the existing design instead of restyling it."
license: MIT
metadata:
  author: tmps
---

# Vue Frontend Best Practices

Rules for building admin/business SPAs on Vue 3 + Vuetify + Pinia, prioritized by impact. Each rule says what to do and why. The goal is predictable, high-quality output that **looks like the rest of the app** — never a redesign.

## Consistency First (read before every change)

The best pattern is the one the project already uses. Before writing anything:

1. Find the closest existing module (a list page, a form dialog, a store) and copy its shape: folder, file names, imports, helpers, CSS classes, wording.
2. Reuse the project's own building blocks (page header, filter facet, table pagination, text field wrappers, alert helpers, HTTP client, form class, permission store). Do not introduce a second way to do the same thing.
3. Match local style even when a linter would prefer otherwise (semicolons, quotes, import extensions, comment density). Inconsistency is worse than a suboptimal pattern.
4. These rules are defaults for when no pattern exists yet — not overrides.

## Design Is Fixed

You are implementing inside an existing design system, not choosing one.

- Use existing theme tokens (`rgb(var(--v-theme-primary))`, project CSS variables) and existing global classes. No new hex colors, fonts, shadows, radii, or spacing scales.
- Use component props (`variant`, `size`, `density`, `color`) before custom CSS.
- New screens must be indistinguishable in look from sibling screens. If something genuinely needs a new visual element, build it from existing tokens and keep it small.

## Quick Reference

### 1. Architecture & Module Structure → `rules/architecture.md`
- Thin route page (permission gate + `definePage` meta) → view component(s) → feature store → API
- One folder per feature, mirrored across `pages/`, `views/pages/`, `store/features/`
- Display helpers (labels, colors, formatters) in a `<feature>Display.js` next to the views
- Adapting when the template (Vuexy) is absent: map wrappers to plain Vuetify, keep the layering

### 2. Components → `rules/components.md`
- `<script setup>`, explicit `defineProps`/`defineEmits`, `v-model:<name>` for two-way props
- Split at ~250–300 lines or when a part has its own state; keep templates free of business logic
- `computed` for derived values, never mutate props, stable `:key`s
- Clean up timers, listeners and intervals in `onBeforeUnmount`

### 3. State with Pinia → `rules/state-pinia.md`
- One store per feature; actions own API calls; components call actions
- After a mutation, refresh everything the change can affect (and only that)
- Don't duplicate server data across stores; derive with getters
- Cross-store refresh via lazy import to avoid circular imports

### 4. API & Data Fetching → `rules/api-data.md`
- One HTTP client with auth header and base URL; never raw `fetch` in components
- Build queries with the client's `query` option; drop empty filters
- Guard against out-of-order responses (request id) and debounce search input
- Map status codes: 422 → field errors, 403/404 → page state, 409 → explain and offer the next step
- File downloads via blob with auth, not `window.open` on a protected URL

### 5. Forms & Validation → `rules/forms-validation.md`
- Use the project's form object (busy state + server errors per field); show errors on the field
- Convert units at the boundary (hours ↔ minutes, local ↔ UTC) and map errors back to the visible field
- Disable submit while busy or invalid; confirm destructive actions; require a reason where the API does
- Dialog forms reset on open, close on success, keep input on failure

### 6. Permissions, Routing & Navigation → `rules/permissions-routing.md`
- Backend is the source of truth; the UI only hides what the user cannot do
- Every page: `definePage({ meta: { requiresAuth, title } })` and `v-if="permission.access"`
- New permission slugs must be added to the permission store's initial state **and** mapping
- Nav items carry a `permission` key; section headings list every child's permission
- Prefer server-sent `abilities` for per-record actions over re-deriving rules client-side

### 7. Page Anatomy & UI Consistency → `rules/ui-consistency.md`
- Page = header (title, subtitle, actions) → one-line filter bar → content cards
- Status = chip with icon + label (never color alone); reserved colors keep their meaning
- Tables for lists; cards for summaries; dialogs for create/edit; drawers for quick look
- Write copy in plain words, sentence case, and say what happens ("Approving locks these entries.")

### 8. Layout & Responsiveness → `rules/layout-responsive.md`
- No page-level horizontal scroll at 1280px or 390px; check `scrollWidth`
- `min-inline-size: 0` + ellipsis for long text in flex rows; `white-space: nowrap` + `flex-shrink: 0` for pills
- Grids with `repeat(auto-fit, minmax(Npx, 1fr))`; hide low-value columns on small screens
- Logical properties (`inline-size`, `padding-inline`) to match existing CSS

### 9. Loading, Empty, Error & Feedback States → `rules/states-feedback.md`
- Every async view has loading, empty, error and success states
- Skeleton for first load, thin progress bar for refetch; never blank screens
- Empty states say why and offer the next action; locked/disabled states say why
- Success toast for user actions; no toast for background refreshes

### 10. Dates, Time & Numbers → `rules/dates-numbers.md`
- Parse date-only strings as local (`${date}T00:00:00`); send `YYYY-MM-DD`
- Send the browser time zone when the server buckets by day
- The server owns elapsed time (timers); the client only adds seconds since the last response
- Format with `toLocaleDateString`/`Intl`; centralize hour/duration formatters

### 11. Charts, Stat Tiles & Data Display → `rules/data-display.md`
- Numbers in stat tiles with a hint line that states the basis
- Simple CSS bars from theme tokens; legend for ≥2 series; tooltip per mark; 2px gaps
- Show how numbers are calculated (definitions from the API) next to reports

### 12. Accessibility → `rules/accessibility.md`
- Real `<button>`s, `aria-label` on icon-only buttons, `role="tablist"`/`aria-selected` on segmented tabs
- Keyboard: anything clickable is focusable and works with Enter
- Respect `prefers-reduced-motion`; never color alone

### 13. Security → `rules/security.md`
- No `v-html` with user data; escape anything interpolated into SweetAlert/HTML strings
- No secrets in `VITE_*` env; tokens only through the auth store
- Validate redirect targets (`?to=`) as internal paths

### 14. Performance → `rules/performance.md`
- Debounce search (400–500 ms); paginate server-side; avoid deep watchers on large objects
- Load only the visible tab; refetch only what changed
- Lazy-load heavy views/dialogs; don't poll when an event (focus, action) will do

### 15. Code Style & Naming → `rules/style.md`
- PascalCase components named `<Feature><Role>.vue` (`TimesheetReviewDialog.vue`); camelCase helpers
- Descriptive names (`canEditEntry`, `lockReason`), early returns, small functions
- Comments explain *why*, at the density of sibling files

### 16. Verification → `rules/verification.md`
- Lint the touched files, run the production build
- Look at the result: screenshot at 1280px and 390px, check console errors and horizontal scroll
- Click through the real flow (create → change → delete, approve → reopen) against seeded demo data

## How to Apply

1. Identify what you are touching and pick the sections (new list page → §1, §4, §6, §7, §8, §9; form dialog → §2, §5, §9; report → §4, §10, §11).
2. Open the sibling files and follow their patterns first (Consistency First).
3. Read the matching rule files (use a sub-agent if many apply).
4. Finish with §16 — never call UI work done without looking at it.

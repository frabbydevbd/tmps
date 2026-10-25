# Architecture & Module Structure

## Layer Every Feature the Same Way

```
src/
  pages/<domain>/<feature>/index.vue        # route: permission gate + definePage meta only
  pages/<domain>/<feature>/[id].vue         # detail route, same idea
  views/pages/<domain>/<feature>/
    <Feature>List.vue                       # list screen (filters, table, pagination)
    <Feature>Form.vue                       # create/edit dialog
    <Feature>Detail.vue / <Feature>Drawer.vue
    <feature>Display.js                     # labels, colors, icons, formatters
  store/features/<domain>/<Feature>.js      # Pinia store: state + API actions
  navigation/vertical/index.js              # nav item with permission key
  store/Permission.js                       # permission slugs → UI flags
```

Why: anyone (human or AI) can find and extend a feature by analogy. A new module is "copy the closest sibling, rename, adjust" — not a new invention.

## Pages Are Thin

Incorrect:
```vue
<!-- pages/report/index.vue -->
<script setup>
const rows = ref([]);
onMounted(async () => { rows.value = (await $api("/reports/time")).data; });
</script>
<template><VTable>...</VTable></template>
```

Correct:
```vue
<script setup>
import { usePermissionStore } from "@/store/Permission.js";
import Reports from "@/views/pages/report/Reports.vue";

const permission = usePermissionStore();
const reportPermission = computed(() => permission.getPermission.report);

definePage({ meta: { requiresAuth: true, title: "Reports" } });
</script>

<template>
  <Reports v-if="reportPermission?.access" />
</template>
```

## Where Things Go

| Kind of code | Place |
|---|---|
| HTTP calls, cross-screen state | feature store action |
| Screen-only state (open dialog id, local filters of a one-off page) | the view's `ref`/`reactive` |
| Pure formatting / label / color maps | `<feature>Display.js` |
| Reused across features (date math, hours formatting) | existing shared util — search before adding |
| A widget used by several features | `components/` (auto-registered if the project does that) |

Search before creating a helper: `grep -rn "export const formatHours" src`. Two formatters for the same thing will drift.

## Small Focused Views

A report page with three tabs is a shell (`Reports.vue`: tabs, filters, export) plus one component per tab (`ReportTime.vue`, `ReportTasks.vue`, ...). Shared pieces (stat tiles) become a tiny component in the same folder.

## Auto-Imports

Many Vite templates auto-import Vue APIs, Pinia, router, VueUse and project utils (`$api`, alert helpers, `debounce`). Check `vite.config.js` (`unplugin-auto-import` `imports`/`dirs`) before adding imports, and follow what siblings do — if siblings import `computed` explicitly, do the same.

## Adapting When the Template (Vuexy) Is Absent

Keep the layering and naming; swap the wrappers:

| Vuexy / project wrapper | Plain equivalent |
|---|---|
| `AppTextField`, `AppTextarea`, `AppAutocomplete` | `v-text-field`, `v-textarea`, `v-autocomplete` with the project's default `density`/`variant` |
| `AppDateTimePicker` (flatpickr) | the project's date input, or `v-text-field type="date"` |
| `IconBtn` | `v-btn icon variant="text" size="small"` |
| `$api` (ofetch) | one shared client module (`src/utils/api.js`) — create once, reuse everywhere |
| `succesAlert` / `errorAlert` | one toast/snackbar helper — create once, reuse |
| file-based routes + `definePage` | route records with `meta: { requiresAuth, title, permission }` |

Create each replacement once, in one place, then use it everywhere — the point is one way of doing each thing.

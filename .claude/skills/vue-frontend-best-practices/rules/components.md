# Components

## `<script setup>` With Explicit Contracts

```vue
<script setup>
const props = defineProps({
  task: { type: Object, required: true },
  size: { type: String, default: "default" },
});
const emit = defineEmits(["update:sheetId", "changed"]);
</script>
```

- Declare every prop with a type; give optional ones defaults.
- Name emits; use `v-model:<name>` for two-way props (`v-model:sheet-id="reviewId"` ↔ `update:sheetId`).
- Read props through `props.x` in templates when siblings do; be consistent.

## Never Mutate Props

Incorrect:
```js
props.task.status = "done";
```

Correct: emit, or call the store action that owns the record:
```js
await taskStore.patchTask(props.task, { status_id: done.id });
```

## Dialog Open State as a Computed v-model

```js
const isOpen = computed({
  get: () => !!props.sheetId,
  set: (value) => {
    if (!value) emit("update:sheetId", null);
  },
});
```

One source of truth (the parent's id) — no extra boolean that can disagree with it.

## Derived Values Are `computed`

Incorrect:
```vue
<span>{{ entries.filter((e) => e.is_billable).reduce((s, e) => s + e.minutes, 0) / 60 }}h</span>
```

Correct:
```js
const billableMinutes = computed(() => entries.value.filter((entry) => entry.is_billable).reduce((sum, entry) => sum + entry.minutes, 0));
```
```vue
<span>{{ formatHours(billableMinutes) }}</span>
```

Templates show values and call actions; they don't compute business rules.

## Name the Rule, Then Use It

```js
const canLogOn = (date) => timePermission.value?.create && date <= today && !store.lockReason(date);
const canEditEntry = (entry) => timePermission.value?.edit && !store.lockReason(entry.work_date);
```
```vue
<IconBtn v-if="canLogOn(day.date)" ... />
```

A named predicate is readable, reused in every place that needs it, and changes in one spot.

## Keys

`v-for` always has a stable, unique `:key` from the data (`entry.id`, `row.key`, `status.status`). Never the index when items can be added, removed or reordered.

## Split Large Components

Split at ~250–300 lines, or when a section has its own state (a review dialog, a tab, a timer button). Put the child next to the parent and import it explicitly.

## Clean Up Side Effects

```js
let interval = null;
watch(() => timer.timer?.is_running, (running) => {
  clearInterval(interval);
  interval = running ? setInterval(() => timer.tick(), 1000) : null;
});
onMounted(() => window.addEventListener("focus", onFocus));
onBeforeUnmount(() => {
  clearInterval(interval);
  window.removeEventListener("focus", onFocus);
});
```

Every `setInterval`, `addEventListener`, observer or subscription has a matching cleanup.

## Reusable Widgets Take Data, Not Stores

A stat-tile row takes `stats: [{ title, value, hint, tone }]`. A report tab takes `data`. Only screen-level components talk to stores — widgets stay reusable and easy to reason about.

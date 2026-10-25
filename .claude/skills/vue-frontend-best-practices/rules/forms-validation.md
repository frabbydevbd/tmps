# Forms & Validation

## Use the Project's Form Object

If the project has a form class (Laravel-style `Form` with `busy`, `errors.get(field)`, `submit(method, url, config)`, `reset()`, `fill()`), use it for every form. Don't hand-roll `loading`/`errors` refs in one dialog and use the class in the next.

```vue
<AppTextField
  v-model="form.hours"
  label="Hours"
  :error-messages="form.errors.get('minutes')"
/>
<VBtn type="submit" :loading="form.busy" :disabled="!form.task_id || minutes <= 0">Save</VBtn>
```

Without such a class, create one small composable (`useForm`) once and use it everywhere.

## Server Validation Is the Truth

Client checks are for convenience (disable Save while empty). The server's 422 errors are what the user must see, on the field they belong to.

## Convert Units at the Boundary

The form edits what people think in; the API takes what it stores. Convert in the action, and show the server's error for the stored field on the visible field:

```js
/** Minutes from a duration typed as hours ("1.5") or hours and minutes ("1:30"). */
export const parseHours = (value) => { /* ... */ };

const body = { ...fields, minutes: parseHours(this.form.hours) };
// template: :error-messages="form.errors.get('minutes')" on the Hours field
```

Same for dates (local date ↔ `YYYY-MM-DD`), money (display ↔ cents) and time zones.

## Dialog Forms

- Reset and fill on open (`form.reset(); form.fill({...defaults, ...record})`).
- Close only on success; keep the input on failure.
- Focus the first field (`autofocus`).
- Submit on Enter via `<VForm @submit.prevent="save">` with a `type="submit"` button.
- Primary action on the right, `Cancel` as a text button before it.
- Buttons inside `VCardActions` default to a text look in Vuetify — set `variant="flat"` on the primary action explicitly.

## Destructive and Irreversible Actions

- Confirm with the project's confirm dialog (SweetAlert, `ConfirmDialog`), naming what will happen: "`48:39` will not be logged."
- When the API requires a reason (reject, reopen), show an inline textarea, validate non-empty before sending, and show the server's message if it still fails.

```js
if (["reject", "reopen"].includes(action) && !note.value.trim()) {
  noteError.value = action === "reject" ? "Say what needs fixing." : "Say why the week is reopened.";
  return;
}
```

## Constrain Inputs to What the Server Accepts

Mirror known server limits so users can't pick invalid values: `maxDate: today` for logged work, `minDate: lockedUntil + 1` for locked periods, `maxlength`/`counter` matching `max:` rules. The server still validates; this only saves round trips.

## Quick Picks for Common Values

Chips for frequent values (0.5h, 1h, 2h, 4h; This week / Last month) speed up entry. Highlight the chip that matches the current value.

## Editing Disabled? Say Why

When a record can't be edited (locked period, submitted week, archived), make it non-interactive (no `role="button"`, no click handler) and show the reason nearby (lock icon + "Time up to 16 Oct is locked").

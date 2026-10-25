# Code Style & Naming

## Match the File Next Door

Semicolons, quotes, import extensions (`.js` or not), trailing commas, explicit vs auto-imported APIs, comment density — copy the sibling files. If the linter disagrees with the established style, follow the established style and mention it; don't reformat unrelated code.

## Naming

| Thing | Convention | Example |
|---|---|---|
| Page route file | kebab-case folder + `index.vue` / `[id].vue` | `pages/time-tracking/approvals/index.vue` |
| View component | PascalCase `<Feature><Role>.vue` | `TimesheetReviewDialog.vue`, `ReportTime.vue` |
| Store file / hook | PascalCase file, `use<Feature>Store` | `Timer.js`, `useTimerStore` |
| Display helpers | camelCase file | `timesheetDisplay.js` |
| Booleans | `is`/`has`/`can` prefix | `isBusy`, `canEditEntry`, `hasTime` |
| Constants maps | UPPER_SNAKE | `TIMESHEET_STATES`, `PERIODS` |
| Event handlers | verb | `openSubmit`, `exportCsv`, `shift(direction)` |

## Functions

- Small, single purpose, early returns.
- Name business rules (`lockReason(date)`) and reuse them.
- No magic numbers: name them (`WEEK_STARTS_ON = 6`) with a comment pointing to their source of truth.

## Comments

Explain *why* or a non-obvious constraint, one line, at the top of a component or above a tricky function:

```js
// The server counts the time; the client only adds the seconds since the last response.
```

Don't narrate what the code says.

## Imports Order

Follow siblings; typically stores, then helpers, then components, each with the project alias (`@/`).

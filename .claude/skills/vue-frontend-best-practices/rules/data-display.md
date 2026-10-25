# Charts, Stat Tiles & Data Display

## Is It a Chart?

| Data job | Form |
|---|---|
| One headline number | stat tile (title, value, hint with basis) |
| Compare a few items | horizontal bars in a table row |
| Parts of a whole (statuses) | one stacked bar + legend with counts |
| Over/under a target | diverging bar from a center line |
| Change over time | column chart by day/week |

Most admin reports need tiles + a table with inline bars — not a chart library.

## Stat Tiles

```js
const stats = computed(() => [
  { title: "Logged", value: formatHours(totals.value.minutes), hint: `${totals.value.entries} entries` },
  { title: "Billable", value: formatHours(totals.value.billable_minutes), hint: `${totals.value.billable_percent}% of logged` },
]);
```

Uppercase small title, large value, muted hint. A `tone` (`error`, `warning`) only when the number is a problem (overdue > 0).

## Bars From Theme Tokens

```css
.report-bar { display: flex; block-size: 10px; gap: 2px; }
.report-bar__part { border-radius: 2px; min-inline-size: 3px; }
.report-bar__part.is-billable { background: rgb(var(--v-theme-primary)); }
.report-bar__part.is-internal { background: rgba(var(--v-theme-primary), 0.35); }
```

- Scale to the largest row in view; 2px gap between segments; a minimum width so tiny values are visible.
- One hue for one measure; a lighter step of the same hue for its complement.
- Entity colors that come from data (task status colors) are used as given.
- Status colors keep their meaning (warning = over estimate) and come with an icon or label.

## Legend, Tooltip, Text

- ≥ 2 series → a legend (swatch + label) in the card header. One series → no legend; the title names it.
- Every bar has a tooltip with the exact numbers, and an `aria-label` / `role="img"` summary.
- Labels and values use text colors, never the series color.

## Show the Definitions

Reports are trusted when their rules are visible. Render the API's `definitions` (scope, formula, date basis, exclusions) in a collapsible "How these numbers are calculated" panel under the report.

## Export Matches the Screen

The export button downloads the same rows, filters and access scope as the view, with a filename that includes the report and period.

# Layout & Responsiveness

## No Page-Level Horizontal Scroll

At 1280px desktop and 390px phone, `document.documentElement.scrollWidth <= window.innerWidth`. Wide tables may scroll **inside** their card on phones; the page itself never does.

## Long Text in Flex Rows

A flex child won't shrink below its content unless told:

```css
.row__text {
  display: flex;
  flex: 1;
  flex-direction: column;
  min-inline-size: 0;           /* allows shrinking */
}
.row__title {
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}
```

Table cells with titles: `max-inline-size` + ellipsis, full text in a tooltip or the detail view.

## Things That Must Not Wrap

Pills, timers, codes and numbers wrap into ugly two-line shapes when space runs out:

```css
.timer-pill {
  flex-shrink: 0;
  white-space: nowrap;
}
```

Hide secondary parts on small screens (`d-none d-sm-inline`) instead of letting them wrap.

## Grids That Adapt

```css
.report-stats {
  display: grid;
  gap: 12px;
  grid-template-columns: repeat(auto-fit, minmax(140px, 1fr));
}
```

Pick `minmax` so the expected number of tiles fits on one row at 1280px (content width ≈ 950px with the side nav): 6 tiles need ≤ 150px minimum. For card grids, `minmax(420px, 1fr)` with a single-column override under 600px.

## Tables on Small Screens

Hide low-value columns with display classes (`d-none d-md-table-cell`) and keep the identifying column + main number. Give bar/visual columns a percentage width (`inline-size: 34%`).

## Use the Project's CSS Idiom

If existing CSS uses logical properties (`inline-size`, `block-size`, `padding-inline`, `margin-block-start`, `inset-inline-start`), use them too — they also make RTL work. Keep styles `scoped` unless the class is intentionally shared by sibling components in the same feature.

## Measure, Don't Guess

After layout work, check at both widths (see `verification.md`) and look at the screenshot. Overflow and wrapping bugs are invisible in code review.

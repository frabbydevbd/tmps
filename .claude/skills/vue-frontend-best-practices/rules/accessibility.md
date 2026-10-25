# Accessibility

## Real Controls

Clickable things are `<button type="button">`, links are `<a>`/`RouterLink`. A clickable `div` needs `role="button"`, `tabindex="0"` and an Enter handler — and should lose all three when it isn't clickable:

```vue
<div
  class="sheet-entry"
  :class="{ 'is-editable': canEditEntry(entry) }"
  :role="canEditEntry(entry) ? 'button' : undefined"
  :tabindex="canEditEntry(entry) ? 0 : undefined"
  @click="canEditEntry(entry) && open(entry)"
  @keydown.enter="canEditEntry(entry) && open(entry)"
>
```

## Icon-Only Buttons Have Names

```vue
<IconBtn aria-label="Previous week" @click="shift(-1)"><VIcon icon="tabler-chevron-left" /></IconBtn>
```

Add a `VTooltip` for sighted users when the icon isn't obvious.

## Segmented Tabs

```vue
<div class="segmented" role="tablist" aria-label="Reports">
  <button v-for="item in REPORTS" :key="item.value" type="button" role="tab" :aria-selected="report === item.value" ...>
```

## Expand/Collapse

Toggle buttons carry `:aria-expanded`.

## Never Color Alone

Status, over/under and overdue always pair color with an icon or text. Charts have a legend and text values.

## Motion

Pulsing dots, animated counters and transitions respect reduced motion:

```css
@media (prefers-reduced-motion: reduce) {
  .timer-pill__dot { animation: none; }
}
```

## Focus

Dialogs focus their first field (`autofocus`); closing returns to the page. Visible focus styles (`:focus-visible`) on custom clickable rows.

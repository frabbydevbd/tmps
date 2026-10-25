# Verification

UI work isn't done until it has been looked at.

## 1. Static Checks

- Lint the files you touched (`npx eslint <files>`); fix real problems, keep project style.
- Production build (`npm run build`) — catches missing imports and template errors that dev mode tolerates.

## 2. Look at It

Screenshot each new or changed screen:

- **1280×900** (common laptop) and **390×844** (phone).
- Check `document.documentElement.scrollWidth <= window.innerWidth` (no page-level horizontal scroll).
- Read the browser console for errors and Vue warnings.
- Compare with a sibling screen: same header, spacing, buttons, chips, empty state.

A headless Chrome script (CDP: set auth cookies, navigate, wait, optionally run a click script, capture PNG, report scroll width and console errors) makes this repeatable.

## 3. Walk the Real Flow

With seeded demo data, do what a user does — and confirm the data changed, not just the UI:

- create → edit → delete
- submit → take back → submit → approve → reopen
- start timer → pause → resume → stop (entry appears, totals update, widget disappears)
- locked/forbidden paths show the reason instead of failing silently

## 4. Check Every Role

Log in as each demo role (member, manager, admin): nav items, page gates and action buttons appear only where they should.

## 5. Safe Environment

Verify against a throwaway backend/database (separate port, separate DB) — never against someone's running dev servers or shared data. Stop what you started when done.

## Done Means

Lint + build pass, screenshots reviewed at both widths with no overflow, flows work end to end for each role, and nothing unrelated changed in the diff.

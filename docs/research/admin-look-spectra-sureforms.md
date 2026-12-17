# The Spectra / SureForms admin look: what we measured

Captured 14 Dec 2026 for the card "Backend styling 1". The Cloudways site needs a
login we do not have, so the free plugins were installed on a local test site
instead: Spectra Blocks, SureForms 2.14.5 and SureRank 1.11.3, all approved.
Screens: `spectra-blocks` (AI Features, Settings), `sureforms_menu`, `sureforms_entries`,
`sureforms_form_settings` (General Settings, Google Maps) and `surerank#/general`.
Values below are the computed styles in the browser.

SureRank's page showed only its loading placeholders on the test site (its data
requests are slow on the one-at-a-time test server), so its cards, inputs and tables
were not measured. Its frame (white header, side menu, 12px cards) matches the other two.

## What the three share

Spectra, SureForms and SureRank are built on the same component kit, so they agree.

| Part | Value |
|---|---|
| Page background | `#F9FAFB` |
| Card | white, 12px radius, 1px `#E5E7EB` border or `0 1px 2px rgb(0 0 0 / .05)` |
| Inner card | `#F9FAFB`, 8px radius, 1px `#E5E7EB`, 28px padding |
| Heading ink | `#111827` (we keep BlueWorx ink `#0A0C29`) |
| Body text | `#4B5563`; secondary text `#9CA3AF` (we use `#6B7280`, which passes contrast) |
| Font | Figtree: 14/500 labels and tabs, 14/600 buttons, 16 nav rows, 20/600 card titles, 24/600 section titles (we keep Sora and Inter) |
| Sub header | white, 64px (Spectra) or 56px (SureForms), `shadow-sm`, tabs 14/500 `#4B5563`, active tab in ink with a 2px accent underline |
| Side menu | 240px, rows `8px 10px`, 6px radius, 16px text `#4B5563`, active row on a pale accent wash |
| Button | 40px tall, 10px padding, 6px radius, 14/600; secondary is `#F9FAFB` with a 1px `#E5E7EB` line and `shadow-sm`; disabled is `#F3F4F6` with `#D1D5DB` text |
| Toggle | 44 × 24 (Spectra) or 40 × 20 (SureForms) pill, white thumb, off `#E5E7EB` with a 1px `#BDC1C7` edge, on is the accent |
| Badge | 12/500, 2px 4px padding, `#F9FAFB`, 1px `#E5E7EB`, pill (Spectra) or 4px radius (SureForms) |
| Empty state | white card holding an inset panel with a 1px line; illustration on an accent wash, 24px title, 16px text, bullets, one button |
| Accent | Spectra `#6005FF`, SureForms `#D54407`, SureRank indigo |

## What we changed, and what we kept

Changed in `styles.css` (design system 1.4.1), by token or in the same class, so no class
name moved:

- greys: canvas and sunken `#F9FAFB`, hover `#F3F4F6` (new `--bw-hover`), line `#E5E7EB`,
  strong line `#D1D5DB`, muted text `#4B5563`, faint text `#6B7280`
- body type 13 → 14px; page title 28 → 24px; field labels, badges, tabs, table headers and
  stat labels are sentence case instead of 11px uppercase (eyebrows stay uppercase)
- control height 34 → 40px (small 28 → 32, large 40 → 48), control corner 8 → 6px,
  buttons 14/600, shadow-sm on inputs and secondary buttons
- toggle 40 × 22 → 44 × 24
- tabs become a 56px sub header with a 2px accent underline; side menu 220 → 240px,
  flat, active row on the accent wash
- cards, menus and modals take Tailwind-style shadows with a black base
- empty state: solid line instead of dashed

Kept on purpose: BlueWorx indigo and ink, Sora and Inter, WordPress's own status colours,
disabled as 50% opacity, the page header with its eyebrow, the fixed save bar.

Not done here: WordPress's own menu and bar (host chrome, not ours), the theme's screens,
and Figma. Those are their own cards.

## Side by side

In `admin-look-spectra-sureforms/`: Spectra and SureForms on the left, the design
system's sample screens on the right.

- `pair-01-settings.png`: Spectra Settings against the sample Settings screen
- `pair-02-overview.png`: Spectra AI Features against the sample Overview
- `pair-03-settings-toggles-and-list.png`: SureForms General Settings against the sample Members list
- `pair-04-empty-toggles.png`: SureForms empty Entries against an empty state, toggles and buttons

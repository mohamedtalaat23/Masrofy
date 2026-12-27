# Masrofy interface specification

## What the student needs to know

Lead with the amount available after the reserve, then the remainder of today's original guide. Keep total spending today and the moving daily average subordinate. A student who spends part of today's allowance needs to see the remainder before deciding on another purchase. Show any overrun in words and numbers. Keep the original, eligible spend, estimates and number of remaining days in the explanation. All values come from the existing money rules and Cairo calendar.

The five destinations are Overview, Transactions, Plan, Goals and Reports. The daily decision belongs on Overview. A permanent side rail and dense month statement would favor reconciliation at the cost of the student's first phone screen. Use statement columns in Transactions and Reports, where comparison is the task. Notifications and settings sit next to language and appearance.

The dark blue Egyptian banknote with an engraved pyramid, sun and river identifies spendable money. Use that treatment once. Keep the larger Nile scene on account entry, one wordmark, one task heading and a clear path to the demo. Use blue for actions, green for income and a warm accent for days remaining. Never use color alone for a financial judgment.

## Layout and spacing

Use native CSS Grid for regions and Flexbox for controls and rows. Keep the existing local fonts, icon assets and Bootstrap utilities. Component styling lives in `public/assets/site.css`, language-specific adjustments in `language.css` and report components in `charts.css`. The static tour in `docs/` ships its own local assets and lighter navigation.

* Use a 4px rhythm. Tokens `--s1` through `--s6` and `--s8` give 4, 8, 12, 16, 20, 24, 32px. Use 40 and 48px for larger separations. Allow optical adjustments for hairlines, type, icons, chart marks and focus.
* Pair labels with fields at 4px, related controls at 8–12px, forms at 16px, related regions at 20px and page sections at 24–32px. `--gutter` is external, `--gap` separates regions and `--pad` is the inset.
* Cap the main workspace at 1120px, 1200px from 1360 and 1280px from 1680. Cap forms and tools at 1040px, sign-in fields at 376px and recovery at 472px. Preserve usable line lengths on wide monitors.
* Two main regions use 3fr and 2fr, peers use equal columns and the month totals share a single three-column row. Keep grouped surfaces flat. Inset a supporting task, summary or warning only when it has a different function.

| Available CSS width | Layout behavior |
| --- | --- |
| 1120 and up | 32px outer gutter, 20px gap and inset. 72px minimum header with five links, icons and account utilities. |
| 951–1119 | 24px gutter, 16px gap and inset. 1.25fr and 1fr for main and supporting regions. Omit optional navigation icons before crowding the links. |
| 950 and below | Keep the member utilities above content and dock the destinations below it. Allow for the safe area and focus clearance. Place filters above results. In a short landscape window from 600px wide, reduce the dock to a 44px minimum and put icons beside labels. |
| 850 and below | Stack account entry and turn comparison columns into labeled pairs. |
| 759 and below | 20px gutter. Stack workspace panes and charts. Place the balance, quick actions and daily guide ahead of monthly totals. Split advanced filters in two. |
| 599 and below | 16px gutter, 12px region gap, touch-sized fields. Compact dates and purchase rows. Stack month figures when long amounts require it. |
| 389 and below | 12px gutter and inset. Keep the mark, release the wordmark space, and let the advanced ranges take the whole row. |

Let top utilities and desktop links wrap for enlarged text. The phone dock can scroll locally at enlarged sizes. The read-only tour keeps its navigation in flow below the brand on narrow windows. Keep wide data regions locally scrollable and keyboard accessible. Never hide page overflow to conceal a broken layout.

## Type, language and money

Use local Plus Jakarta Sans with Arial and sans-serif fallbacks. Sizes are rem-based relative to a default 16px root. Limit large totals with container units. Do not abbreviate or round stored figures for display convenience.

| Role | Typical CSS pixels and leading | Weight |
| --- | --- | --- |
| Available funds | Up to 44 at 1.2, 38 on phones, reduced for wide figures | 750 |
| Daily remainder | Up to 32 at 1.2, 26 on phones | 750 |
| Page title | 30 at 1.24, compact 24 | 750 |
| Month / money field | 20 / 22 | 750 / 700 |
| Section title | 17 at 1.5, balance labels 15 | 750 / 700 |
| Body and fields | 14 at 1.45, 16 for touch fields | 500 |
| Control, label and supporting text | 13–14 at 1.45–1.54, compact 12 for secondary details | 500–700 |

* Egyptian Arabic uses Tahoma then Arial with normal tracking, 1.6 body leading and 1.4 for titles. Use regular body and bold headings. Give Arabic labels room to grow. Use natural language for search counts.
* Resolve theme and reading direction before layout. Keep locale direction on containers, isolate names and notes with automatic direction and preserve personal labels verbatim. Mirror directional arrows, leading edges, artwork and reading order. Leave numerical input, signed numeric runs and the time axis LTR. Align trailing amounts consistently. Use tabular figures and explicit currency and period units.
* Give the page one task heading, use h2 for sections and h3 for charts. Use the same localized terms for visible labels, control names, feedback and chart figures. Do not translate arbitrary user content as a date, month or standard category.

## Palette and surfaces

Use semantic properties from the theme block. The dark theme uses `data-bs-theme="dark"`. Values below are hex.

| Token | Light | Dark |
| --- | --- | --- |
| `--bg`, `--surface` | #fff | #101727 |
| `--inset`, `--field` | #f3f5fa, #fff | #1b263c, #141f33 |
| `--ink`, `--grey` | #17243d, #53617a | #f3f6ff, #b4c3dc |
| `--line`, `--control-border` | #dce2ec, #7b869a | #34425c, #8799b5 |
| `--action`, `--hover`, `--on-action` | #254f9e, #153775, white | #a8c9ff, #d0e3ff, #10274d |
| `--button`, `--button-hover`, `--button-text` | #1f3f80, #122d62, white | #b2ccff, #d1e2ff, #11264a |
| `--focus` | #2456ce | #abcbff |
| `--income`, `--mint` | #09684d, #e0f4ed | #71e2b8, #143d37 |
| `--expense`, `--peach` | #a83c25, #ffede5 | #ffa487, #492f28 |
| `--danger`, `--danger-bg` | #ac233d, #fff0f3 | #ffa3b1, #442633 |
| `--savings`, `--lilac` | #6043ac, #f0edff | #c1afff, #353051 |
| `--info`, `--sky` | #2355a4, #e8efff | #a2caff, #203854 |
| `--amber`, `--sand` | #885000, #fff3d6 | #ffd588, #403320 |
| `--note`, `--sun` | #192e54, #ffcb84 | #223c65, #ffcb84 |
| `--track` | #e8edf5 | #334254 |
| `--c1` through `--c6` | #2765b6, #7660be, #ba5331, #00826e, #ad3975, #64748e | #79baff, #b8a2ff, #ff956e, #4fd5b7, #fb8fc1, #afc3d8 |

Keep one uninterrupted canvas. Separate rows with a 1px rule. Use a distinct field boundary and 3–4px leading rules for alerts. Use 8px corners on controls, 12px on insets and 16px on the banknote and dialog. Fully round only inherently circular elements, small counters, progress ends and switches. Keep shadows off normal surfaces. The native dialog uses a 20px vertical offset with 80px blur over a dim backdrop. Keep printed reports light, with repeated headers and no fixed controls.

## Components and behavior

* Use one filled primary commit action per form. Use an outlined secondary option, a plain icon button with an accessible name for utilities, and separated labeled danger actions. Target a 44px control height with 8px by 16px padding. Compact utilities can be 40px wide. Standard icons are 16–18px, category glyphs sit in 36px boxes and goal detail glyphs in 44px boxes. The active destination has weight, a rule and `aria-current`.
* Give each input a persistent label. Use native dates and selects, 44px minimum height and 8px by 12px padding. Key amount fields are at least 52px high. Keep hints beside the related control. A failed category selection needs explicit replacement. Keep valid input after server errors and link errors to the field. Confirm destructive decisions, including skipping a due occurrence. Warn before language reload would discard edits. Do not persist private drafts in browser storage.
* The wide ledger has a filter column, then icon, description, category, date and signed amount with edit target. Use 8px row padding and 12px gaps on desktop. Compact the date and use 6px vertical padding on small screens. Names can wrap. Never offset text under the icon. Search and basic filters remain visible. Collapse optional ranges on small screens, indicate active constraints, keep reset accessible, and report invalid ranges before applying them.
* Keep report details in a labeled scroll region with 12px cell padding and sticky amounts at the trailing edge where space permits. Let the table expand in print. Use ranked bars and exact amounts for a quick overview, a labeled ring and time series for deeper analysis. Category and series colors follow the existing icon mapping and semantic palette. Keep signs, percentages, exact values and period labels in text. Distinguish missing plans, true zero, positive amounts and overrun. Never inflate zero bars. Support focus, pointer and keyboard inspection, visible figures and a cue when more dates are offscreen. A category change should preserve unrelated disclosures.
* Use hover tint, a short pressed brightness change, a non-interactive cursor for disabled actions and explicit pressed state for chart controls. Transition colors in 160ms. Let the dialog enter over 200ms with an 8px shift. Both use cubic-bezier(.2,0,0,1). Skip animation under reduced motion. Avoid animating money. Show progress only on slow submissions and clear it on return or interruption. Never change submitted values to indicate progress.
* Follow [WCAG 2.2 AA](https://www.w3.org/TR/WCAG22/). Check normal text at 4.5 to 1, large text, meaningful marks and controls at 3 to 1, and targets of at least 24 CSS pixels subject to the criterion's exceptions. Use a 3px focus outline with 3px clearance, inset where clipping is possible. Keep focused controls visible above the dock. Provide skip navigation, predictable order, modal containment, Escape, focus return, linked error alerts and live success feedback. Test keyboard-only use, text enlargement, narrow reflow, forced colors and reduced motion in both languages.

## Design references

[Apple HIG principles](https://developer.apple.com/design/human-interface-guidelines/design-principles/) and [layout](https://developer.apple.com/design/human-interface-guidelines/layout) guide task priority and adaptation. [Fluent 2](https://fluent2.microsoft.design/layout) informed spacing, [Material 3](https://m3.material.io/foundations/layout/grids-spacing/density) informed density, [Ant Design](https://5x.ant.design/docs/spec/alignment/) informed column alignment and [Atlassian](https://atlassian.design/foundations/design-tokens/) informed semantic tokens. [Carbon](https://www.carbondesignsystem.com/building-blocks/data-visualization/chart-anatomy) informed scale labels, legends and value inspection.

[Monzo](https://monzo.com/help/budgeting-overdrafts-savings/trends-spending-and-balance-web) and [Copilot Money](https://help.copilot.money/en/articles/6045480-dashboard-tab-overview) informed the distinction between remaining money and spending detail. [Revolut](https://help.revolut.com/en-PL/help/accounts/budget-and-analytics/how-can-i-see-my-spending-and-income-analytics/) and [Monarch](https://help.monarch.com/hc/en-us/articles/20504904768020-Cash-Flow) informed the relationship between period totals and category breakdowns. [YNAB](https://support.ynab.com/how-to-use-targets-rk5kkI9ks) informed the emphasis on explicit goals. Masrofy keeps its own daily guide, reserve, savings and history semantics.

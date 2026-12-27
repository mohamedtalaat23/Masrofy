# Masrofy interface specification

## Decisions and sources

* [Apple HIG layout](https://developer.apple.com/design/human-interface-guidelines/layout) and [accessibility](https://developer.apple.com/design/human-interface-guidelines/accessibility) guide reading order. Start at the leading edge with available funds, keep recording a purchase within reach, and disclose secondary explanations on demand. Use familiar controls, visible focus, text equivalents for color and data, and layouts that grow with the content.
* [Fluent 2 layout](https://fluent2.microsoft.design/layout) and [typography](https://fluent2.microsoft.design/typography) inform the four-pixel rhythm and baseline-aligned type roles. [Atlassian tokens](https://atlassian.design/foundations/tokens/) inform a single semantic palette that changes with theme.
* [Google’s Material 3 window size guidance](https://developer.android.com/develop/ui/compose/layouts/adaptive/use-window-size-classes) informs the shift between single and paired panes according to available width. [Ant alignment](https://ant.design/docs/spec/alignment/) informs stable numeric columns. [Carbon chart anatomy](https://carbondesignsystem.com/data-visualization/chart-anatomy/) informs legends, scale labels, detail on focus, and the equivalent data tables.
* Keep the mint M mark, local Plus Jakarta Sans, Egyptian landscape and Egyptian Arabic. Use a mint banknote with an engraved pyramid and river motif for available funds. Reserve the full sunset landscape for account entry. Use emerald for links and income, ink for numbers, coral for spending and violet for goals. Never infer success from the direction of a financial change alone.

## Dimensions

Spacing uses 4, 8, 12, 16, 20, 24, 32, 40 and 48 CSS pixels. Group controls at 8–12, sections at 16–20, and use 16–24 inside panels. Hairlines, icon sizes and focus rings are optical exceptions. Desktop content is capped at 1120 with a 3:2 main and supporting pane and a 20 gutter. Use thirds for the grouped month summary and equal columns for peers. A fixed ink navigation rail uses 208px on wide screens and 112px with stacked icons and text from 951 to 1359. Below 951 put account utilities above content and dock five destinations at the bottom. Keep focused fields clear of the dock. Below 760 stack panes in reading order. Below 600 use 16 outer gutters, 12 gaps, wrapping actions, touch inputs and compact ledger rows. Keep horizontal scrolling local to data regions. Preserve the standalone paper report.

| Role | Size / leading in px | Weight |
| --- | --- | --- |
| Available | 48 / 56, fluid for long figures | 750 |
| Daily or form total | 28 / 36 | 750 |
| Page | Georgia 36 / 44, compact 28 / 36, Tahoma for Arabic | 400, Arabic 700 |
| Monthly figure | 20 / 28 | 750 |
| Section | 17 / 26 | 750 |
| Body and fields | 14 / 20, touch fields 16 / 24 | 500 |
| Labels and controls | 13–14 / 20 | 650–700 |
| Supporting | 12–13 / 16–20 | 500–600 |

Use rem text sizes and tabular figures. Preserve signed amounts, precision, currency and the Cairo calendar. Mirror the reading order, directional arrows, leading labels and trailing numbers with logical CSS. Keep numeric input and chronological plots LTR. Use Tahoma or Arial with roomier Arabic line heights, no tracking, and isolate free text from localized UI.

## Color and elevation

| Purpose | Light | Dark |
| --- | --- | --- |
| Canvas | #ffffff | #10141f |
| Surface | #ffffff | #10141f |
| Inset | #f3f5f8 | #1b2232 |
| Ink | #161f35 | #f2f6fc |
| Secondary | #536078 | #b3c3d0 |
| Divider | #dce2ea | #31394c |
| Input border | #788795 | #839ba9 |
| Navigation rail | #171e33 | #090e19 |
| Primary button | #17223b | #99efd1 |
| Links and income | #006b52 | #63e0b6 |
| Focus | #2658c6 | #9ac3ff |
| Danger | #b42338 | #ff9fa9 |
| Expense | #b5482f | #ffa487 |
| Savings | #6550bd | #c1afff |

Use a continuous work surface, one-pixel rules between rows, inset color for supporting panes and shadow only for floating controls. The primary actions are ink in light mode and mint in dark mode. Keep the ledger and current month visible alongside desktop filters. Use a single column with collapsible filters on small screens. Reserve a deeper shadow and scrim for dialogs. Use 8px field corners, rounded action buttons, 12px inset corners and 20px corners on the banknote and dialog. Group related rows with dividers. The highlighted balance is the only high-emphasis surface on a member page. Preserve 4.5:1 body contrast and 3:1 for large text, control boundaries and meaningful marks.

## Interactions

* Keep 44px main controls, native date and select behavior, a persistent label and a 3px focus ring with clearance. Compact secondary actions can use 36–40px with a 44px touch target on small screens. Use tint on hover, a distinct pressed state and a disabled cursor when unavailable. A selected destination has a mint highlight. On phones the balance precedes purchase controls, the three monthly figures, and the daily guide. On wider screens put actions in the header and show the guide next to the balance.
* Use a skip link, logical tab order, native dialog with Escape and returned focus, and error links to specific fields. Keep irreversible actions separate. Signal pending form navigation without disabling submitted values. Clear pending state on page restore. Success uses a live status, validation uses an alert, and empty results explain how to proceed.
* Filter as the user types, keep all active filters discoverable, announce the match count, and restore focus after clearing. Separate current and historical records explicitly.
* Use precise text beside each progress or proportion mark. Treat missing data, a real zero and overspending differently. Provide names and amounts without a hover requirement. Never add speculative values to fill an empty chart.
* Use 160ms ease-out feedback and 200ms dialog entrance with cubic-bezier(.2,0,0,1). Respect reduced motion. Do not animate money or delay a budget update.

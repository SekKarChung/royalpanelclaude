# Theme builder â€” Edit panel redesign (friendly sidebar)

Date: 18 October 2026. Scope: the right-hand **Edit panel** (the â€œselected itemâ€
sidebar) of `/admin/appearance/themes/Perfect/builder`, its inspector rendering
(`assets/js/builder/friendly-inspector.js`), styles (`assets/css/admin/builder.css`)
and the panel header markup (`core/temp/admin/appearance/themes-builder.php`).
The section library, canvas and APIs are unchanged by this round.

Goal: an owner with no programming knowledge must be able to understand **what
they have selected**, find the **everyday changes** (words, colour, size,
spacing, visibility) without scrolling through CSS jargon, and still reach every
existing advanced control. Nothing was removed: every control, id and data
attribute that the save/validation pipeline and the end-to-end suite rely on is
still present.

## What was wrong before

Observed on the isolated clone with the previous build:

- The panel title was the raw HTML tag â€” â€œEdit: H1â€, â€œEdit: Pâ€, â€œEdit: Imgâ€.
- Breadcrumbs filled the panel with anonymous layout wrappers â€”
  `Welcome banner â€º Div â€º Div â€º H1`.
- A custom section opened on a technical **Size** group and showed
  `Font Size (px)`, `Font Weight (text thickness)`, `Line Height`,
  `Corner Radius (roundness)`, `Box Shadow`, `Units`, `Max Width`, `px`/`rem`
  selects â€” roughly **100â€“120 controls** in one panel.
- â€œQuick fixesâ€ existed but was buried under a cryptic section link; the
  important everyday actions were not visible at the top.
- The section editor (selecting a page section band) opened with raw fields:
  `Background image`, `Image URL`, `Parallax effect`, `Overlay color`,
  `Overlay` slider â€” no plain-language presets and no visible next step.
- The empty state explained selection in one sentence but gave no workflow.
- Visibility used three loose checkboxes.

## The redesigned panel

### 1. Identity header (â€œwhat am I editing?â€)

Every selection now starts with a compact identity card:

- friendly type icon + name â€” **Heading, Paragraph, Text, Link, Button,
  Picture, List, Quote, Divider, Video, Section, Card, Layout row, Column, Icon**;
- a one-line quote of the content the owner is editing (`â€œYour social media,
  one simple panelâ€`) or the theme node label;
- a location line â€” `Inside Welcome banner`, `Part of the page layout` or
  `On this page`;
- a badge: **Your element / Your section / Theme element / Repeated theme
  element**;
- a **Done** button that clears the selection and returns the panel to its
  empty state (one click, no keyboard needed).

The window title in the panel header follows the same vocabulary:
`Edit heading`, `Edit picture`, `Edit section`, and an updated description that
explains changes are private until save/go-live.

### 2. Friendly breadcrumbs

The hierarchy trail now skips anonymous `Div` wrappers and uses the same
vocabulary as the identity header, capped to three meaningful crumbs
(`Inside Welcome banner â€º Heading`). Clicking a parent crumb still selects it
(the existing `select-crumb` behaviour is untouched).

### 3. One-tap fixes promoted

The quick fixes block is now a first-class card directly under the identity
header, labelled **â€œOne-tap fixes â€” Try these firstâ€**, with full-width 38px
rows and icons (`Make the text larger`, `Centre the text`, `Make the text bold`,
`Stack the columns on top of each other` where relevant).

### 4. Task-based tabs

Tab labels are now task names with icons: **Words** (or **Picture** for images),
**Style**, **Devices** (aria-label â€œShow or hide on devicesâ€). All three tab
keys (`content`, `design`, `showhide`) are unchanged, and the existing rule that
a custom element shows exactly three tabs still holds.

The **Style** tab now lands on the two everyday groups â€” **Spacing** and
**Text style** â€” instead of a technical group. Selecting a **section** lands on
**Section background** instead.

### 5. Group cards with live summaries and plain-language labels

Every design group is now a rounded card with an icon, title, help â€œ?â€ and a
**live value summary** so owners can read the current setting without opening
the group:

| Group | Summary example |
| --- | --- |
| Size and width | `Auto`, `Full width`, `Narrow column`, `Custom size` |
| Spacing | `16px inside`, `Default gap` |
| Text style | `Large Â· Centred` |
| Background | `Transparent`, `#0a0a0a` |
| Corners and outline | `14px rounded` |
| Shadow and depth | `Flat`, `soft` |
| Show on devices | `All devices` / `Hidden somewhere` |

Labels were rewritten for non-technical owners while keeping the same controls
and actions: *Text weight (text thickness)*, *Exact font size (px)*,
*Align text*, *Text colour*, *Line spacing*, *Space inside (padding - inside
breathing room)*, *Space outside (margin - outside spacing)*, *Background colour*,
*Quick background styles* (Normal card / Gradient / Outline only / Brand edge),
*Corner roundness*, *Outline style / thickness / colour*,
*Fine-tune roundness*, *Shadow strength*, *Shadow*. The old phrases that the
UX contract tests require remain present in the hint copy.

### 6. Content tab

- A short intro explains what the tab is for.
- Text editing keeps the â€œHeadline ideasâ€ helper and gains a tip:
  *â€œYou can also double-click this text on the page.â€*
- Pictures show a **preview of the current picture** above the URL field, then
  Upload / My uploads and the description guidance.

### 7. Devices tab

Three device cards â€” Desktop / Tablet / Phone â€” each with an icon, a plain
sentence (â€œLaptops and large screensâ€), a large checkbox inside the label,
selected state highlighted with an accent edge, and a note explaining that
hidden items stay safe in the draft with a dashed outline while editing.
The underlying `visible-desktop|tablet|mobile` actions are unchanged.

### 8. Section editor (page section band)

Selecting a page section now shows:

- the same identity header, badge **â€œYour sectionâ€**;
- a note: *â€œThese choices change this whole section, not just one item.â€*;
- **Quick section styles** â€” one-tap presets **Plain / Card / Brand tint /
  Picture** that write the existing section-style patch (card uses the site
  surface colour, brand tint uses the main brand colour from the Brand drawer);
- **Section background** opened by default, with renamed fields:
  *What sits behind* (A plain colour / A picture), *Background colour*,
  *Picture address*, *Which part shows*, *Picture fit*, *Repeat the picture*,
  *Slow scrolling effect*, *Dark layer colour*, *Dark layer strength*;
- **Section layout and spacing** with the existing Compact / Regular / Spacious
  presets and renamed switches: *Use the full page width*,
  *Fill the whole screen*, *Space above*, *Space below*;
- **Reset this section's style** at the bottom.

### 9. Empty state

The â€œnothing selectedâ€ panel is now a guided start: pointer artwork, kicker,
headline, a three-step list (Click something â†’ change words/style â†’ save then go
live), the existing â€œChoose a ready-made page / Set your site styleâ€ actions and
the by-goal section starters. The old panel description is replaced with
*â€œPick something on the page and its friendly edit tools appear here.â€*

## Files changed

| File | Change |
| --- | --- |
| `assets/js/builder/friendly-inspector.js` | friendly type vocabulary, identity header, friendly breadcrumbs, tab labels/icons, group summaries and renamed labels, task-first group opening, content tips and picture preview, device cards, section quick styles and renamed section fields, new â€œDoneâ€ action, guided empty state, friendly panel title/description updates |
| `assets/css/admin/builder.css` | Inspector v8 block: identity card, tab pills, group cards + summary chips, one-tap fixes, device cards, picture preview, section quick styles, empty-state steps, light-chrome overrides, narrow-width adjustments |
| `core/temp/admin/appearance/themes-builder.php` | panel header (â€œEdit panelâ€, friendly default title/description, `#inspectorDescription`), clearer selection help |
| `public/assets/...` + `*.min.js` | regenerated by `npm run build:builder` (canonical mirror law) |

## Verification

All checks run on the isolated clone (DB `royalpanel_design_test`, port 8010)
for visual work and the dedicated FixtureTest app (port 8011) for mutation
tests; the live app on :8005 was only opened read-only.

- **Functional probe (Playwright, isolated clone)**: section quick styles
  Card â†’ brand surface (`#0a0a0a`), Brand tint â†’ brand colour (`#d4ff00`),
  Plain â†’ cleared; text-size preset writes `font-size`; spacing preset writes
  padding; device toggle adds `bld-hide-desktop`; Done clears the selection and
  shows the empty state; light editor chrome renders; **0 console/page errors**.
- **Inspector-related end-to-end suite**: 38/38 passed
  (`builder-redesign`, `builder-usability`, `builder-editor`,
  `builder-navigation`) â€” includes â€œexactly three tabsâ€, design-tab spacing
  presets visible, accessible names on every inspector control, font-size
  slider aria-label, content editing/focus/IME/save races and the first-owner
  journey dependencies.
- **Full authenticated builder suite**: after the final build, **92/92 passed (9.4 min)** on the dedicated fixture app (builder-dynamic-blocks, editor, endpoints integration, library viewport, publish review, shared audience, state races, usability V2 and the first-owner publish journey). The final two micro-adjustments (section selections landing on Section background, hiding the redundant section shortcut on a section root) were then re-verified with the 38/38 inspector-related specs above plus the JS suite and the functional probe.
- **JS/lint suites**: `npm run test:builder:js` PASS (includes the Round B and
  Round C UX contracts that assert the inspector phrases, classes and help
  text), `npx eslint assets/js/builder/*.js --max-warnings=0` clean.
- **Screenshots** (local evidence, not committed):
  `artifacts/inspector-v8/` â€” empty state, heading content/style/devices,
  picture, card, base theme node, section editor with quick styles, light
  chrome, 1024px layout; `artifacts/inspector-recon*/` hold the before images.

## Known limitations

- The panel is a fixed-width sidebar (320 px desktop, 280 px mid, 240 px
  narrow). Long content snippets are clamped to keep the identity card compact;
  the full value remains visible in the Text field.
- The Style tab keeps every existing control for advanced owners, including the
  pro-only px/rem fields; in Simple mode they are hidden as before
  (`body.bld-mode-simple .fi-pro-only`).
- Cross-browser and real-device/IME acceptance for the new sidebar are manual
  checks; automated coverage is Chromium (the editor's supported browser
  target).

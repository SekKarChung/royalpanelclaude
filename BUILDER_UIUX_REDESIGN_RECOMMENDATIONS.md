# Theme Builder — UI/UX Redesign Recommendations
*For SMM panel owners with little or no programming knowledge*

![Proposed layout concept](C:/Users/karch/.gemini/antigravity/brain/ddee3aa3-97ce-4861-94ea-122a04178c56/builder_redesign_mockup_1791480376041.jpg)

> The mockup is a **concept**, not a pixel-exact spec. It illustrates the target layout: icon rail → drawer → live canvas → plain-language edit panel.

---

## 1. Diagnosis: why the current builder is hard for beginners

Based on the current implementation (`themes-builder.php`, `friendly-inspector.js`, `editor-app.js`):

| # | Problem today | Effect on a non-technical user |
|---|---|---|
| 1 | Developer vocabulary leaks into the UI: *Section, Component, Advanced mode, Layers, Advanced-tab styles* | User doesn't know what they are editing or what is safe to touch |
| 2 | Block library has ~40 blocks, "Basic" vs "Advanced/Developer" tabs, and silently hides blocks per page | Choice overload; "why can't I find X on this page?" |
| 3 | Inspector exposes CSS concepts: padding sliders, px/%/rem units, border, box-shadow, visibility classes | Requires web-design knowledge |
| 4 | Draft → Publish + autosave + Version History + Revert + Restore is never explained visually | Fear of "did I break my live site?" |
| 5 | Many overlapping modals/drawers (Help, Welcome, Import HTML, History, Colour drawer, Style editor) | Disorienting; user loses place |
| 6 | Locked elements ("Theme elements cannot be deleted") explained only by a toast | Feels like a bug, not a rule |
| 7 | Technical errors (CSRF, migration, schema, "cannot store N rules") | Dead ends with no next step |
| 8 | Shortcut-first interactions (Ctrl+K palette, Alt+↑/↓) | Invisible to beginners |
| 9 | "Paste HTML" and "Custom HTML" exposed to everyone | Risk of broken pages |

---

## 2. Design principles

1. **Say it like a human.** No code words in Simple mode. Every label answers "what will happen on my website?"
2. **Click it, change it.** Direct manipulation on the preview beats hunting in panels.
3. **Guided by default, powerful on demand.** **Simple** mode (default) and **Pro** mode (opt-in).
4. **Can't break it.** Everything undoable; drafts never touch the live site; guardrails prevent invalid states instead of warning afterwards.
5. **Always show the result.** Live preview, real device sizes, review before going live.
6. **One thing at a time.** One drawer open, one task per panel, no stacked modals.
7. **Reassure constantly.** Visible save state, checklist progress, friendly confirmations.

---

## 3. Information architecture (new mental model)

| Today | New name (Simple mode) | Meaning |
|---|---|---|
| Page selector | **Pages** | Which page of my website? |
| Section / bld-section | **Area** | A big horizontal strip of the page |
| Block library | **Add → Ready-made sections** | Pre-designed parts to drop in |
| Inspector | **Edit panel** | Context-aware, text-first |
| Colour drawer | **Brand & Colours** | Colours, font, logo for the whole site |
| Version History | **Restore points** | Previously published versions |
| Draft / Publish | **Private preview / Go live** | Safe vs public |
| Advanced mode | **Pro tools** | Page outline, custom HTML, fine-tune values, import |

**Primary navigation = left icon rail, 5 destinations:** `Pages · Add · Brand · Outline (Pro) · Help` — icons always with text labels.

---

## 4. Screen layout

```
┌──────────────────────────────────────────────────────────────────────────────┐
│ ← Back  [Page ▾]   🖥 📱 📲        ✓ Draft saved   ↶ ↷  [Save draft] [Go live] │
├──┬──────────────┬───────────────────────────────────────┬────────────────────┤
│R │  Drawer      │            LIVE CANVAS                 │   Edit panel       │
│A │  Add /       │  (floating toolbar on selection)       │   (contextual)     │
│I │  Pages /     │                                        │                    │
│L │  Brand       │  breadcrumb: Page › Area › Item        │                    │
└──┴──────────────┴───────────────────────────────────────┴────────────────────┘
                                         Getting-started checklist (floating)
```

### 4.1 Top bar (reduce from 12+ controls to 6 groups)
- **Left:** Back, Page dropdown with friendly names and status dots (● live / ● draft).
- **Centre:** Device switch (Desktop / Tablet / Phone), pixel width on hover.
- **Right:** Save-state chip, Undo/Redo, **Save draft** (secondary), **Go live** (primary, the only gold button).
- Move into a **⋯ More** menu: Export, Import (Pro), Preview in new tab, Grid overlay, Dark canvas, Keyboard shortcuts, Simple/Pro switch.

### 4.2 Left rail and drawer
- One drawer open at a time; clicking the active icon collapses it. Default: **Add**.
- Width 320 px, collapsible, remembered per admin.

### 4.3 Canvas
- **Hover** = soft outline + name chip ("Hero banner").
- **Select** = strong outline + **floating toolbar**: ↑ move up, ↓ move down, duplicate, hide, delete, edit.
- **"+" insertion lines** between areas ("Add section here") so drag is never the only way.
- **Empty page**: illustrated empty state *"This page is empty — add your first section"* with 3 template buttons.
- **Breadcrumb** at the bottom: `Page › Hero banner › Button`; every crumb is clickable to select the parent.
- Hidden-on-this-device items shown as a dashed ghost outline so they stay selectable (see §11).

### 4.4 Edit panel
Title always names the selection in plain words: **"Edit: Button"**, **"Edit: Picture"**, **"Edit: Hero banner"**.

---

## 5. "Add" experience (replaces the block library)

1. **Visual thumbnail gallery**, not text lists. Each card: preview image, name, one-line purpose ("Shows your best-selling services").
2. **Categories by goal**, not technical type:
   - *Get attention* — hero banners, announcements
   - *Sell services* — pricing, service list, order form
   - *Build trust* — reviews, stats, FAQ
   - *Help customers* — support, API key card, contact
   - *Basics* — text, heading, picture, button, spacer, divider
3. **Click to add** (inserts below the selection or at the page bottom) **and** drag-and-drop. The new section scrolls into view with a brief highlight.
4. **No silent hiding.** Footer note: *"12 more sections work on other pages"* with a link.
5. **Smart search with synonyms** ("price" → pricing, "star" → reviews, "questions" → FAQ).
6. **Developer blocks** (custom HTML, API widgets) only in Pro.
7. **Ready-made pages** promoted at the top: *"Start from a ready-made page"* with Replace/Append choice and an undo toast.

---

## 6. Edit panel redesign (largest win)

### 6.1 Replace CSS controls with plain-language controls

| Today | New control |
|---|---|
| Padding top/bottom/left/right sliders | **Spacing:** `Compact · Comfortable · Spacious` |
| Width mode + units | **Width:** `Fit content · Full width · Narrow` |
| Border width/colour/radius | **Corners:** `Square · Soft · Round`; **Outline** on/off |
| Box-shadow | **Depth:** `Flat · Soft · Raised` |
| Visibility classes | **Show on:** Desktop / Tablet / Phone toggle switches |
| Background type/size/repeat/parallax | **Background:** colour swatches · picture upload · "dark overlay" slider · "stays fixed" toggle |
| Font size px / weight / line-height | **Text size:** `Small · Normal · Large · Extra large`; **Bold**; **Align** icons |
| URL field | **Link to:** `One of my pages · Another website · Phone · Email` |

Exact values (px, rem, hex) appear only in **Pro → Fine tune**.

### 6.2 Panel structure
- Max **3 tabs**: `Content` (default) · `Design` · `Show/Hide`.
- Content tab shows only what an owner writes: headline, text, button label, link, picture.
- Accordion groups, first open by default; state remembered.
- Grey helper text under non-obvious fields (e.g. *"Fixed backgrounds don't work on iPhones."*).
- Live preview while typing, without losing field focus.
- **Reset** per group ("Reset spacing") instead of one global reset.

### 6.3 Pickers
- **Picture picker:** Upload · My uploads · Web address; drag-and-drop; auto-compression; prompt for **alt text** ("Describe this picture for visitors who can't see it").
- **Colour picker:** row 1 brand palette, row 2 recent, row 3 custom; **contrast warning** ("Text may be hard to read on this background").
- **Link picker:** validates on blur — ✓ "Link looks good" / ⚠ "Start with https://".

---

## 7. Brand & Colours (global styling)

1. **Logo** and favicon upload.
2. **Colour presets** (6–8: Gold Dark, Ocean, Midnight, Emerald …) + Custom; live preview across the whole canvas.
3. **Five named colours** — Main, Accent, Background, Cards, Text — instead of seven CSS variables.
4. **Font pairing:** 4 curated options (Modern, Elegant, Friendly, Bold).
5. **Button style:** Square / Rounded / Pill, applied everywhere.
6. **Previewing banner:** *"Previewing — not saved yet"* with Apply / Cancel (keeps today's transactional behaviour).
7. **Readability check:** *"All text colours are easy to read ✓"*.

---

## 8. Onboarding and guidance

1. **Welcome (3 steps, skippable)** with spotlight on the real UI: *Pick a page → Click anything to edit → Go live when ready.*
2. **Getting-started checklist** (floating, collapsible, persistent):
   ☐ Change your headline · ☐ Add a section · ☐ Change your colours · ☐ Preview on phone · ☐ Save draft · ☐ Go live
3. **Contextual tips** shown once each (e.g. first selection: *"Use the toolbar to move, hide or delete this."*).
4. **Help drawer** (not modal): searchable answers, 20–30 s clips, contact support, *Show getting started again*.
5. **Example placeholders** (*"e.g. Boost your Instagram today"*).
6. **Pro gate:** first switch to Pro explains what changes.

---

## 9. Safety and trust

| Feature | Behaviour |
|---|---|
| Save-state chip | `● Unsaved changes` / `Saving…` / `✓ Draft saved 2 min ago` / `● Live` |
| Autosave | Quiet "Saved" confirmation instead of a countdown |
| **Go live review** | Live vs your changes side by side, pages affected, desktop/phone tabs, button *"Yes, go live"* |
| **Restore points** | Timeline with date, author, thumbnail and *Restore*; preview before replacing |
| Discard | *"Go back to the live version of this page"* |
| Locked areas | 🔒 badge + tooltip: *"Managed by your theme. You can edit its text and colours but not remove it."* |
| Undo toast | On every destructive action |
| Leave guard | *Save & leave · Leave without saving · Stay* |
| Conflicts | *"Someone updated this page. View their changes or keep yours."* |

---

## 10. Plain-language microcopy

| Current | Recommended |
|---|---|
| "CSRF token invalid" | "Your session expired. Click **Refresh** to keep working — your changes are safe." |
| "Database migration version 7 must be applied…" | "Setup is incomplete. Ask your developer to finish the update, or contact support." + *Technical info ▸* |
| "Some Advanced-tab styles use selectors the theme cannot store" | Hide in Simple mode |
| "Blocks must be dropped inside an editable section." | "Drop it inside a highlighted area of the page." (highlight valid targets) |
| "This block is not available on the selected page." | "This section isn't designed for the Login page. Try it on Home or Dashboard." |
| "Page content is still loading." | "Hang on — loading your page…" |
| "Theme elements cannot be deleted." | "This part is built into your theme. You can hide it on some devices or edit its text." |

All errors follow **What happened → Why → What to do**, with a primary action.

---

## 11. Responsive (device) preview

- Frames: Desktop (full), Tablet (768), Phone (375) with a rotate toggle.
- Banner when something is hidden on the current device: *"2 items are hidden on phone."*
- **Ghost outline** for hidden items (dashed, 30 % opacity), still selectable.
- Quick fixes: *Stack columns*, *Make text larger*.
- Per-device options phrased as **"Only on phone"** toggles.

---

## 12. Page outline (formerly Layers) — Pro

Friendly names (*Hero banner → Headline, Button*), visible drop line while dragging, lock/hide icons, double-click rename, collapsed by default, hidden in Simple mode.

---

## 13. Accessibility

- WCAG 2.2 AA contrast for builder chrome; in-product contrast checker for user content.
- 44×44 px minimum targets, visible focus rings, full keyboard operation.
- *Bigger text* setting; honour `prefers-reduced-motion`.
- `aria-live` announcements for add/move/delete.
- Reading level grade 6–8; all strings in a dictionary for translation.
- Status never conveyed by colour alone.

---

## 14. Visual design system

| Token | Recommendation |
|---|---|
| Theme | Dark chrome matching the panel brand, plus a Light option |
| Primary | `#FFD700` — **one** gold button visible per screen (*Go live*) |
| Neutrals | 8-step grey scale; borders `rgba(255,255,255,.08)` |
| Radius | 10 px cards, 8 px inputs, 999 px pills |
| Type | Inter; 14 px body, 12 px helper, 16 px panel titles |
| Spacing | 4 px grid (4/8/12/16/24/32) |
| Icons | One family, always with labels in primary navigation |
| Motion | 150–200 ms ease-out; skeleton loaders instead of spinners |
| States | Hover, focus, active, disabled, loading, error defined for every control |

---

## 15. Simple vs Pro mode

| Capability | Simple (default) | Pro |
|---|---|---|
| Add ready-made sections | ✅ | ✅ |
| Edit text, pictures, links | ✅ | ✅ |
| Spacing / corners / depth presets | ✅ | ✅ + exact values |
| Brand & colours | ✅ presets | ✅ all variables |
| Page outline | ❌ | ✅ |
| Custom HTML / import | ❌ | ✅ (with warning) |
| Developer blocks | ❌ | ✅ |
| Raw selectors / advanced styles | ❌ | ✅ |
| Shortcut palette | Hint only | ✅ |

---

## 16. Key flows (target ≤ 3 actions)

1. **Change the homepage headline:** click headline → type → autosave.
2. **Add a pricing section:** Add → *Sell services* → *Pricing cards*.
3. **Change brand colour:** Brand → preset → Apply.
4. **Hide a banner on phones:** select → *Show/Hide* → switch off *Phone*.
5. **Publish safely:** Go live → review → *Yes, go live*.
6. **Undo a mistake:** Undo icon or toast *Undo*.

---

## 17. Additional feature ideas

1. **Page makeover wizard** — 4 questions (niche, style, colours, services) → starting layout.
2. **AI writing helper** — "Write a headline for my Instagram likes service"; shorten/rewrite buttons.
3. **Niche starter templates** (Instagram, YouTube, general SMM).
4. **My blocks** — save a customised area and reuse it.
5. **Phone preview link / QR code** for the private draft.
6. **Pre-publish checklist** — missing alt text, low contrast, empty links, tiny text on phone.
7. **Nudges** — *"Your Services page has no call-to-action button."*
8. **Micro-video tutorials** in the Help drawer.

---

## 18. Implementation roadmap

| Phase | Scope | Effort | Risk |
|---|---|---|---|
| 0 | Ship Builder V6 bug fixes (canvas keyboard, visibility CSS, deferred blocks) | S | Low |
| 1 | Language and clarity: rename concepts, rewrite errors/tooltips, explain locked items | S | Low |
| 2 | Top bar, save-state chip, ⋯ More menu, Go live review | M | Low |
| 3 | Edit panel v2: tabs, preset controls, link and picture pickers | L | Medium |
| 4 | Add gallery v2: thumbnails, goal categories, "+" insertion lines, smart search | L | Medium |
| 5 | Brand drawer: presets, logo, fonts, button style, contrast checker | M | Medium |
| 6 | Onboarding: spotlight welcome, checklist, help drawer | M | Low |
| 7 | Simple/Pro modes and feature gating | M | Medium |
| 8 | Polish: accessibility, motion, ghost outlines, templates, AI helper | L | Medium |

**Engineering notes**
- Keep GrapesJS core; this is a **presentation-layer redesign** over `friendly-inspector.js`, `editor-app.js`, `builder.css` and `themes-builder.php`.
- Add a copy dictionary (`assets/js/builder/i18n-en.js`) so wording changes need no logic edits.
- Add preset maps (spacing → px, corners → radius, depth → shadow) so friendly controls write the same stored CSS — **no schema migration needed**.
- Update `editor_ux_contract_test.js` per phase; add a Playwright smoke suite for the six flows in §16.
- Mirror every `assets/` change to `public/assets/` (Asset Mirror Law).

---

## 19. Success metrics

| Metric | Target |
|---|---|
| Time to first successful edit (new admin) | < 60 s |
| Time to publish first change | < 5 min |
| Builder-related support tickets | −50 % in 90 days |
| Sessions using Pro mode | < 20 % |
| Task success (5 non-technical testers × 6 flows) | ≥ 90 % unaided |
| Accessibility audit | 0 critical WCAG AA failures |

**Validation:** run a 5-person usability test with panel owners on the current builder for a baseline, then repeat after Phases 3, 4 and 6.

---

## 20. Quick wins (ship this week)

1. Rewrite error toasts and tooltips in plain language (§10).
2. Persistent save-state chip; rename Publish → **Go live** with a review step.
3. Move top-bar extras into **⋯ More**.
4. Replace padding sliders with **Compact / Comfortable / Spacious**.
5. Floating toolbar on selected items (move, duplicate, hide, delete).
6. Ghost outline for items hidden on the current device.
7. Getting-started checklist.
8. Hide Advanced/Developer blocks and Custom HTML behind a **Pro tools** switch.

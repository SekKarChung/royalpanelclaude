# Theme Builder — Complete UI/UX Redesign Recommendations
*For SMM panel owners and staff who have little or no programming knowledge*

Written 9 November 2026. Scope: `/admin/appearance/themes/Perfect/builder`. This is a **design recommendation**, not an implementation plan. It tells you what the new experience should be and why. A separate plan can be written for any phase you approve.

How to read this: §1–2 are the verdict and the big ideas. §3–5 define who it is for and the new structure. §6 is the screen-by-screen design (with wireframes). §7–13 are the rules that make it feel consistent (language, visuals, accessibility, safety). §14–16 are SMM-specific ideas, Pro mode and smart help. §17–19 are measurement, roadmap and risks. The appendices contain a control-relocation table, a copy deck and a usability test script.

---

## 1. Verdict in one page

**What you already have is strong underneath, but the surface is still a developer tool in a friendly costume.** Earlier rounds added plain-language labels, Simple/Pro mode, a command palette, a welcome tour, a checklist, Makeover templates, a Go-live review and restore points. Those are good features. The remaining problem is not missing features; it is *how many things compete for attention at once*:

| Evidence in the current builder | Effect on a beginner |
| --- | --- |
| ~35 controls live in the top bar and its "More" menu (undo, redo, save, publish, device, grid, dark canvas, bigger text, export, import HTML, history, revert, brand, phone preview, new-tab preview, command palette, help, mode, theme, …) | They cannot tell which 3 matter |
| One page dropdown with ~28 entries (dashboard, neworder, massorder, orders, services, addfunds, tickets, viewticket, api, child-panels, transferfunds, blogpost, login, signup, resetpassword, verify, header, footer, 404, …) | Names are internal slugs to the user; no sense of "which page do customers see first?" |
| Brand drawer = 7 raw colour pickers (primary, secondary, accent, surface, background, text, border) | A beginner cannot predict what "surface" or "border" changes |
| 11+ separate modals/drawers (welcome, command, import, history, go-live, first-live, replace, makeover, my-block, phone preview, shortcuts, brand drawer…) | They lose their place; every task opens a new layer |
| "Save draft" **and** autosave **and** "Go live" **and** "Revert" **and** versions | The safe/unsafe boundary is unclear: "Will customers see this?" |
| Logo/favicon upload goes live immediately while colours wait for Go live | Two different rules for the same drawer |
| Locked "theme parts" are explained after the fact by a toast | Feels like the builder is broken |
| Technical failures ("session expired", "checksum", HTTP 500) | A dead end with no next step |

**The redesign in five moves**

1. **Start from goals, not from an editor.** A new *Studio Home* answers "what do you want to do?" before showing a canvas.
2. **Three places, not thirty controls.** *Pages*, *Add*, *Look* (plus *Publish*). Everything else is secondary or moves to Pro.
3. **Edit the page itself.** Click text to type, click a picture to replace it, click a section to move it. The side panel only shows 4–6 plain controls.
4. **Make "private draft" vs "live" impossible to confuse.** One colour-coded banner, one Publish button, one review screen, one Undo-publish.
5. **Speak SMM, not CSS.** "Show my 6 most popular services", "Make the Order button bigger", "Roomy spacing" — never padding, px, hex, z-index.

Target outcome: a person who has never seen the builder can **change their logo, pick a colour look, edit the homepage headline and publish in under 10 minutes without help** (§17).

---

## 2. Design principles (use these to settle every future argument)

1. **One primary action per screen.** The eye should land on one button (Publish, Add section, Apply look).
2. **Show, don't describe.** Every choice is a thumbnail or live preview. No choice that needs a paragraph.
3. **Direct manipulation first.** The canvas is the interface; panels are for details.
4. **Safe by construction.** Prevent bad states (unreadable text, hidden Order button) instead of warning after the fact. Every action is undoable. Drafts never touch the live site.
5. **Progressive disclosure.** Simple shows ≤ 6 controls for the selected item. "More options" reveals the next layer; Pro is a separate switch. Never show Pro controls to Simple users, not even greyed out.
6. **Plain words, owner's words.** Test every label with: *"Would a panel owner say this to a friend?"*
7. **Reassure constantly, interrupt rarely.** Save state is always visible; confirmations happen only for things that cannot be undone.
8. **Fewer layers.** One drawer and one dialog at a time. No modal opens another modal.
9. **Work on any device.** The builder must be usable on a tablet; checking the phone view must be one tap.
10. **Be honest about limits.** If something is locked by the theme, say so *before* the click, and say what **can** be changed.

---

## 3. People and jobs to be done

**Personas (design for #1; Pro features serve #3)**

| # | Persona | Skills | Fear | What success looks like |
| --- | --- | --- | --- | --- |
| 1 | **Aisha**, new panel owner | Uses Instagram and WhatsApp daily; has never used a site builder | "I'll break my live site" | Her panel looks professional and trustworthy on day 1 |
| 2 | **Marco**, reseller running 2–3 panels | Comfortable with Canva/Wix; knows what a logo and brand colour are | Wasting hours per panel | Reuses a look across panels, edits in minutes |
| 3 | **Dev**, freelancer/support staff | Knows HTML/CSS | The tool blocks him | Pro tools when needed; exports work |

**Top jobs (in frequency order) — each must be ≤ 3 steps from Studio Home**

1. Change my logo and brand colours.
2. Change the headline/text on the home or dashboard page.
3. Show my best services / prices attractively.
4. Add an announcement (discount, maintenance, new service).
5. Check how it looks on a phone.
6. Make the New Order / Add Funds pages feel trustworthy (badges, FAQ, support links).
7. Undo a mistake / go back to yesterday's design.
8. Edit login/sign-up page text and look.
9. Edit footer (links, contact, payment icons).
10. Let a colleague help without giving them everything.

---

## 4. The new mental model and vocabulary

Explain the whole product with one sentence the user can repeat:

> **"Your website has a Look, some Pages, and a Publish button. Everything you change stays private until you press Publish."**

| Today's term | New term (Simple) | Notes |
| --- | --- | --- |
| Theme Builder | **Website Designer** (nav: *Design*) | "Builder" implies construction work |
| Page selector (slugs) | **Pages** — grouped, with friendly names | "New order" → *Place an order*, "massorder" → *Bulk orders* |
| Section / component / node | **Area** (big strip) and **Item** (text, picture, button…) | Never say "section", "node", "component" |
| Block library | **Add** | Ready-made areas, by goal |
| Inspector / traits / styles | **Edit panel** with *Words · Look · Show/Hide* | No "traits", no "selectors" |
| Brand drawer / 7 colours | **Look** (Style kit) | 3 questions, not 7 pickers |
| Draft | **Private changes** (not visible to customers) | |
| Publish / Go live | **Publish to my website** (button text: *Publish*) | Keep "Go live" as a friendly alias in tooltips |
| Version history | **Restore points** / *History* | |
| Revert | **Discard my changes** | Lives in History |
| Layers | **Page outline** — Pro only | |
| Custom HTML / Import HTML | **Pro tools** | Hidden in Simple |

---

## 5. New information architecture and navigation

### 5.1 Four destinations, always visible, always labelled

```
┌────────────────────────────────────────────────────────────────────────┐
│  🏠 Home      📄 Pages      ➕ Add      🎨 Look       ?  Help          │  ← left rail, icon + text
└────────────────────────────────────────────────────────────────────────┘
        Publish (top right) is always visible — it is an action, not a destination.
        Pro tools, Settings and Profile live under the avatar/gear menu.
```

* **Home** – Studio Home (goal-first dashboard, §6.1)
* **Pages** – grouped page picker and page settings (§6.3)
* **Add** – ready-made areas by goal (§6.6)
* **Look** – style kit: colours, fonts, buttons, logo (§6.7)
* **Help** – searchable help, short clips, "Show me" tours, contact support

Rules:
* Rail icons never rely on tooltips only: icon **and** text label, minimum 44 × 44 px touch target.
* Only one rail drawer open at a time. Clicking the active item collapses it. Width 320–360 px, remembered per admin.
* The right-hand **Edit panel** appears only when something is selected; otherwise the canvas gets the full width.
* Everything the old top bar held that is not Undo/Redo/Device/Preview/Publish moves out (see Appendix A).

### 5.2 Screen map

```
Design (entry)
 ├─ Studio Home ── first-run wizard (only once)
 ├─ Pages ──────── Page editor (canvas + Edit panel)
 │                   ├─ Add drawer
 │                   ├─ Edit panel (Words · Look · Show/Hide)
 │                   ├─ Preview (phone / tablet / desktop / view-as)
 │                   └─ Publish review → Success
 ├─ Look ───────── Style kit (palette · fonts · buttons · logo)
 ├─ History ────── Restore points (timeline with thumbnails)
 └─ Pro tools ──── Page outline · Custom HTML · Fine-tune · Export/Import (opt-in)
```

---

## 6. Screens

### 6.1 Studio Home — "What would you like to do?"

Purpose: remove the blank-editor shock. Shown on entry to Design, and after the first-run wizard.

```
┌──────────────────────────────────────────────────────────────────────────┐
│ Website Designer                                       🔔  ?  (A) Aisha ▾│
├──────────────────────────────────────────────────────────────────────────┤
│  Your website is LIVE  ●   Last published 2 days ago        [ View site ] │
│  You have 2 private changes waiting.                  [ Review & publish ]│
│                                                                          │
│  Recommended next step                                                   │
│  ┌────────────────────────────────────────────────────────────────────┐  │
│  │ 🎯 Add your best-selling services to the home page      [ Do it ] │  │
│  └────────────────────────────────────────────────────────────────────┘  │
│                                                                          │
│  What would you like to do?                                              │
│  ┌──────────────┐ ┌──────────────┐ ┌──────────────┐ ┌──────────────┐     │
│  │ 🎨 Change my │ │ ✏️ Edit a    │ │ 📣 Add an    │ │ 📱 See it on │     │
│  │ colours &    │ │ page         │ │ announcement │ │ my phone     │     │
│  │ logo         │ │              │ │              │ │              │     │
│  └──────────────┘ └──────────────┘ └──────────────┘ └──────────────┘     │
│  ┌──────────────┐ ┌──────────────┐ ┌──────────────┐ ┌──────────────┐     │
│  │ 🧩 Start from│ │ 🕘 Go back to│ │ ❓ Get help  │ │ ⚙ Pro tools  │     │
│  │ a ready-made │ │ an earlier   │ │              │ │ (optional)   │     │
│  │ page         │ │ version      │ │              │ │              │     │
│  └──────────────┘ └──────────────┘ └──────────────┘ └──────────────┘     │
│                                                                          │
│  Pages people edit most:  [Dashboard] [New order] [Services] [Login]     │
│  Setup progress ▓▓▓▓▓░░░░░ 3 of 6   ▸ Logo ✓  Colours ✓  Headline ✓ …    │
└──────────────────────────────────────────────────────────────────────────┘
```

Behaviour:
* The **status strip** is the single source of truth for "is my site changed?" (live / private changes / nothing published yet).
* **Recommended next step** is one card chosen by rules (no logo → "Add your logo"; no changes in 14 days → "Review your announcement"; etc.).
* Cards open the relevant flow directly: *Change my colours & logo* opens Look; *Edit a page* opens the grouped page picker; *Start from a ready-made page* opens the template gallery.
* Setup progress replaces the floating checklist; completed items collapse. It can be dismissed permanently.
* "Pro tools" appears only after Pro mode is switched on.

### 6.2 First-run wizard (once, ≤ 2 minutes, skippable at every step)

1. **"What's your panel called?"** – name + logo upload (crop square/wide, preview in header, browser tab, phone home-screen icon).
2. **"Pick a look you like"** – 8–12 full-screen preview cards (light and dark ones; "Bold gold", "Calm blue", "Clean white", "Neon", …). Click = live preview of *your* logo and name. Hover shows a 3-second auto-scroll of the home page.
3. **"Choose your starting pages"** – default pre-selected; Aisha only confirms. (Advanced users can pick "Start empty".)
4. **Done screen:** "Here is your site (private preview). Want to publish now?" Buttons: *Look around first* / *Publish now*.

Everything chosen in the wizard is a normal private change and can be undone from History.

### 6.3 Pages — grouped, visual, with status

Replace the 28-item dropdown with a **page picker** (drawer or full dialog from the page chip in the top bar).

```
┌─ Pages ───────────────────────────────────────────  🔍 Search pages ─┐
│ ★ Most used                                                          │
│  ┌────────┐ ┌────────┐ ┌────────┐ ┌────────┐                         │
│  │ thumb  │ │ thumb  │ │ thumb  │ │ thumb  │                         │
│  │Dashboard│ │Place an│ │Services│ │ Login  │                         │
│  │ ● live │ │ order  │ │ ◐ edits│ │ ● live │                         │
│  └────────┘ └────────┘ └────────┘ └────────┘                         │
│ Customer area            Sign-in pages        Shared parts           │
│  Dashboard ● live         Login ● live         Header (top) ● live    │
│  Place an order ◐         Sign up               Footer (bottom)       │
│  Bulk orders              Reset password        Content pages         │
│  My orders                Verify account        Blog post · Updates   │
│  Services & prices ◐      Help & support        Page not found (404)  │
│  Add funds · Tickets · API key · Child panels · Transfer funds · …   │
└──────────────────────────────────────────────────────────────────────┘
 ● live  ◐ private changes  ○ never published
```

Rules:
* Friendly names + one-line purpose on hover ("Where customers see their balance and orders").
* Status dots use shape **and** colour (a11y).
* "Header" and "Footer" are explained as "appears on every page", with a **View as: Visitor / Member** switch inside, not a separate hidden dropdown.
* Custom pages (e.g. *Updates*) appear under "Your pages" with a "+ New page" card.

### 6.4 The editor shell

```
┌──────────────────────────────────────────────────────────────────────────────┐
│ ← Exit  [ Dashboard ▾ ]     🖥 ▢ 📱  View as: Visitor ▾     ✓ Saved  ↶ ↷  👁 ▾  [ Publish ② ] │
│ ▒▒ You are editing PRIVATE changes — customers don't see these until you publish ▒▒ │
├────┬───────────────┬──────────────────────────────────────────┬──────────────┤
│Home│ ADD           │                                          │ EDIT: Heading│
│Page│ ┌──┐┌──┐┌──┐  │        LIVE PAGE (editable)              │ Words        │
│Add │ │  ││  ││  │  │  ┌─────────────────────────────────┐     │ [Welcome…  ] │
│Look│ └──┘└──┘└──┘  │  │ Hero banner  ·  [↑][↓][⧉][👁][🗑] │     │ Look         │
│ ?  │ Get attention │  │  Welcome to Royal SMM            │     │  Size S M L  │
│    │ Sell services │  │  [ Order now ]                   │     │  Align ◀ ▣ ▶ │
│    │ Build trust   │  └─────────────────────────────────┘     │  Colour ● ● ●│
│    │ …             │   ＋ Add an area here                     │ Show/Hide    │
│    │               │  ┌─────────────────────────────────┐     │  🖥 ✓ ▢ ✓ 📱✓│
│    │               │  │ Popular services …              │     │ More options…│
├────┴───────────────┴──────────────────────────────────────────┴──────────────┤
│ Page › Hero banner › Heading                                  Zoom 100% ▾    │
└──────────────────────────────────────────────────────────────────────────────┘
```

**Top bar = exactly these controls (nothing else visible):**
`Exit` · `Page chip` · `Device switch` · `View as` (only where the page differs) · `Save state chip` · `Undo / Redo` · `Preview ▾` · `Publish (n)`.

* **Publish** is the only gold/primary button. The number is the count of pages + Look changes waiting.
* **Autosave** is on and invisible; "Save draft" is removed from Simple (it is still available in Pro and via Ctrl/Cmd+S).
* **Preview ▾** offers: *This page on my phone (QR)*, *Open in a new tab*, *Compare with live site*.
* **Draft banner** (full-width thin strip under the top bar): amber "Editing private changes". It turns green "Live" only on Home/History screens. It changes the browser tab title (✏ prefix) so users never confuse tabs.
* The Edit panel is **hidden until selection**. Pressing Esc deselects.

**Canvas behaviour**
* Hover: soft outline + name chip ("Hero banner").
* Click: strong outline + **floating toolbar**: move up, move down, duplicate, hide on some devices, delete, edit. Labels on hover and for screen readers.
* Between areas, a thin **"＋ Add an area here"** line appears on hover and always on touch.
* **Double-click text** = type in place. A tiny bar appears: Bold · Italic · Link · Colour (brand swatches only).
* **Drag handle** (⋮⋮) on areas; keyboard alternative: focus area, press ↑/↓ with the "Move" mode button (announced aloud).
* **Locked parts** (theme-owned): show a small 🔒 chip on hover with a one-sentence popover: *"This is part of your theme. You can change its words, picture and colours, but it can't be removed."* The Delete button simply isn't shown (no failure toast).
* **Empty page**: illustrated empty state, 3 buttons: *Add my first area*, *Use a ready-made page*, *Watch a 30-second tour*.
* **Zoom/fit**: "Fit to screen" default; the device switch changes real viewport widths (375 / 768 / 1280), with landscape as a toggle on the device chip.

### 6.5 Edit panel — 4 to 6 controls, three groups, no CSS words

Title always names the selection in human words: **"Edit: Heading"**, **"Edit: Order button"**, **"Edit: Picture"**.

| Group | Controls (Simple) | Replaces |
| --- | --- | --- |
| **Words** | Text box (or rich text for paragraphs), Link (with page picker: "Open → Place an order"), Button label | Content/trait fields |
| **Look** | **Size** (Small · Medium · Large · Extra large), **Align** (3 icons), **Colour** (brand swatches + "Custom…" in More), **Style** (Plain · Outlined · Filled for buttons), **Spacing** (Tight · Normal · Roomy), **Picture** (Replace, Crop, Alt text field) | font-size, text-align, color hex, padding, margin, border, shadow |
| **Show/Hide** | Three device toggles (Desktop · Tablet · Phone) with icons and labels, "Only for: Visitors / Members" where relevant | Hidden-class tricks |
| **More options…** | Opens the next layer (custom colour, exact spacing, animation) – still plain language | Advanced tab |

Principles:
* **One-tap fixes** ("Make it bigger", "Centre it", "Make it bold") remain as chips at the top; they are already liked by users and are the fastest route.
* **Live summary on collapsed groups**: *Look — Large, centred, gold*.
* **No units, no hex by default.** Colour = swatches from the Look kit ("Main", "Accent", "Text", "Background", "White", "Black"). A "Custom colour" picker exists but warns when contrast is poor.
* **Picture picker** = grid of previously uploaded images + upload + drag from computer, with automatic compression and a plain size hint ("Best size 1200 × 600"). Alt text prompt: *"Describe this picture for people who can't see it."*
* **Undo toast** for any delete/replace.

### 6.6 Add — ready-made areas by goal

* Visual gallery; **card = thumbnail + name + one-line purpose + "Works on this page" badge**.
* Tabs are goals, not types: *Get attention · Sell services · Build trust · Help customers · Basics*. First tab for the current page is "Recommended for this page" (e.g., on New Order: order tips, FAQ, trust badges).
* **Hover = ghost preview** inserted where it will land; **click = add** below the selected area (or at the bottom); the new area scrolls into view and pulses once.
* **Drag and drop** is optional, not required.
* **Search with synonyms** ("price" → Pricing; "star" → Reviews; "questions" → FAQ; "discount" → Announcement).
* **No silent hiding.** Footer: *"9 more areas work on other pages — Show them"* linking to the right page.
* **Developer blocks** (Custom HTML, raw API widgets) appear only in Pro.
* **Ready-made pages**: top row "Start from a ready-made page" with *Replace this page* vs *Add below* choices and a one-tap Undo.

### 6.7 Look — the style kit (replaces the 7-colour drawer)

Three questions instead of seven pickers:

```
┌─ Look ────────────────────────────────────────────────────┐
│ 1  Pick a colour look                                      │
│    ┌────┐┌────┐┌────┐┌────┐┌────┐┌────┐  (light + dark)   │
│    │Gold││Blue││Rose││Mint││Mono││Neon│                    │
│    └────┘└────┘└────┘└────┘└────┘└────┘                    │
│ 2  Make it yours                                           │
│    Main colour  ● [#……]   Accent ●   Background  ◯Light ◯Dark │
│    ✓ Text is easy to read    ⚠ Buttons: text is hard to read │
│                                  [ Fix it for me ]          │
│ 3  Fonts and buttons                                       │
│    Fonts  [Modern] [Elegant] [Friendly] [Classic]          │
│    Buttons  ▢ Square   ▢ Rounded   ◯ Pill                  │
│ Logo & icon                                                │
│    [ logo preview in header/phone/tab ]  Replace · Remove   │
│                                                            │
│ Preview: updates the page behind live       [ Apply ]      │
└────────────────────────────────────────────────────────────┘
```

* The system derives the remaining colour roles (surface, border, text on primary…) from the choices and **checks WCAG contrast automatically**, offering "Fix it for me".
* Light **and** dark presets (today all eight presets are dark).
* A **before/after toggle** ("Hold to compare") for the whole site.
* **Logo and favicon become private changes too** and publish with everything else. The current "applies immediately" behaviour is the only exception to the draft rule; remove the exception so the mental model has no footnotes.
* *Pro* adds: all raw tokens, import/export of a Look file, per-section overrides.

### 6.8 Publish — one button, one review, one undo

**Publish flow** (single dialog, three steps shown as a stepper):

1. **What will change** – plain-language list grouped by page: *Dashboard: 2 text changes, 1 new area · Look: new colours*. Each row expands to show the changed item; each has *Show me* (jumps to it) and *Leave out* (unchecks that page for now).
2. **Check** – automatic checks with green ticks or fix buttons: text readable; pictures have descriptions; no empty links; no area looks broken on phone; "Order" button not hidden; page loads (render test). Failing checks show **one** clear fix action.
3. **Compare & confirm** – Before/After tabs (or side-by-side on wide screens), device switch, **Publish now** button. Optional later: *Schedule for…*.

**Success screen:** "Your changes are live ✓ — **View my website** · **Undo this publish** (available for 30 days) · **Share a preview link**".

**Errors in publish** must never end with a code. Example: *"We couldn't publish 'Dashboard' because the draft was changed in another window. [Reload latest] [Keep mine and review]"* with the exact page named.

### 6.9 History — restore points as a timeline

* Vertical timeline with **thumbnail**, "Published by Aisha · 3 Nov, 14:22", short auto-summary ("Changed headline and colours").
* Actions: *Preview*, *Restore as private changes* (never straight to live). A "Restore" produces an Undo toast and appears as a private change.
* Includes Look history (colours/fonts), which does not exist as a visual feature today.
* "Discard my private changes" lives here (red link with confirm and 10-second undo).

### 6.10 Using the designer on tablet/phone

* Rail collapses to a **bottom tab bar** (Home · Pages · Add · Look · Help).
* Edit panel becomes a **bottom sheet** (peek 30%, full 85%); Add becomes a full-height sheet.
* Top bar compresses to: Exit · Page · Undo · Publish. Device switch hides because the device *is* the preview; "Preview on desktop width" remains.
* Touch targets ≥ 44 px, drag handles ≥ 40 px, long-press = pick up area.

### 6.11 Empty, loading, offline, error states (the "invisible UX")

| State | What the user sees | Next step offered |
| --- | --- | --- |
| Page loading | Skeleton of the page, not a spinner; "Loading Dashboard…" | Cancel returns to Pages |
| Autosave failed | Chip turns amber: "Not saved yet — we'll keep trying. Your changes are safe here." | Retry now · Copy my changes |
| Offline | Banner "You're offline. You can keep editing; we'll save when you're back." | — |
| Session expired | Dialog "For safety you were signed out. Your changes are still here." | Sign in (opens in a small window; returns to the same spot) |
| Edited elsewhere | "Alex changed this page while you were editing." | See what changed · Reload latest · Keep mine |
| Server error (5xx) | "Something on our side went wrong (code 500). Your edits are safe." | Try again · Send details to support (one click) |
| Locked item | 🔒 chip + popover (see §6.4) | "What can I change?" |
| Nothing changed to publish | "Everything you see is already live." | View site |

---

## 7. Interaction rules

* **Undo/redo** covers every operation including Look changes and page replacement. Keep a visible Undo toast (8 s) for destructive actions instead of "Are you sure?" dialogs.
* **Autosave** every few seconds after the last edit and on blur; **never** while an IME composition or a drag is active.
* **No stacked modals.** If a flow needs a second dialog, make it a step inside the first.
* **Keyboard shortcuts** are a bonus: show them in tooltips ("Undo  Ctrl+Z") and a cheat sheet under Help, but never required.
* **Command palette (Ctrl/Cmd+K)** stays as a Pro/accelerator; in Simple, replace it with a **visible "Search / Do something…" box** in Help that offers the same actions as sentences ("Change my logo").
* **Selection is sticky and explained:** breadcrumb "Page › Area › Item" always visible; clicking a crumb selects the parent.
* **Hover affordances** never hide essential actions on touch devices.
* **Progress and feedback within 100 ms** for any click; loading placeholders for anything > 400 ms.

---

## 8. Language and microcopy

**Tone:** warm, short, active. Second person ("your website"). Past tense for results ("Saved"), imperative for buttons ("Publish"). Contractions are fine. No exclamation marks except celebrating a first publish.

**Never show (Simple):** section, component, node, selector, class, CSS, HTML, DOM, checksum, schema, CSRF, token, migration, slug, JSON, px/rem/%, hex (unless the user chooses Custom).

| Situation | Don't say | Say |
| --- | --- | --- |
| Conflict | "Checksum mismatch" | "This page was changed somewhere else. Reload to see the newest version." |
| Auth | "CSRF token invalid" | "For your safety you were signed out. Your changes are still here." |
| Delete locked item | "Theme elements cannot be deleted" | "This is part of your theme, so it can't be removed. You can hide it on phones or change its words." |
| Publish | "Go live" | "Publish to my website" |
| Draft | "Draft saved" | "Saved — only you can see this" |
| Revert | "Revert to published" | "Discard my changes and go back to what's live" |
| Brand | "Surface / Border" | "Card colour" / "Line colour" (Pro only) |
| Error | "RESPONSE_NOT_JSON" | "The server didn't answer properly. Try again; if it keeps happening, tell support." |

Add every string to `i18n-en.js` first so the app can be translated (Arabic, Spanish, Hindi, Indonesian, Portuguese are likely panel-owner languages) and test **right-to-left** layouts.

---

## 9. Visual design system

**Direction:** calm, bright, spacious — a *design tool for owners*, not a code editor. The current default is a dark UI; recommend **Light by default** with Dark and "Match my computer" options. The canvas always shows the real theme, so the chrome should recede.

| Token | Recommendation |
| --- | --- |
| Colour roles | `--ui-bg`, `--ui-panel`, `--ui-border`, `--ui-text`, `--ui-text-muted`, `--ui-primary` (one fixed, neutral accent for the designer's own chrome so it never clashes with the colours the owner is editing), `--ui-success`, `--ui-warning` (draft amber), `--ui-danger`, `--ui-focus` |
| Contrast | AA minimum: 4.5:1 text, 3:1 UI. Use the existing `contrast_check.js` token test as a gate |
| Type | System UI stack; 14 px body, 16 px inputs (avoids mobile zoom), 20–24 px headings; line height 1.45; "Bigger text" setting scales to 125% |
| Spacing | 4-pt grid; panel padding 16; card gap 12; sections 24 |
| Radius | 8 px controls, 12 px cards, 16 px dialogs |
| Elevation | 3 levels only (panel, popover, dialog) |
| Icons | One icon family, 20 px, always paired with a text label in navigation and primary actions |
| Motion | 150–200 ms ease-out; respect `prefers-reduced-motion` (no pulse/scroll animation) |
| Density | One comfortable density; "Compact" only in Pro |
| Primary button | Exactly one per screen (Publish, Apply, Add) |
| State language | Draft = amber (with ✏ icon); Live = green (with ● icon); Error = red (with ⚠ icon) — never colour alone |

---

## 10. Accessibility (WCAG 2.2 AA)

* Full **keyboard path** for every action; visible focus ring ≥ 2 px, 3:1 contrast; no keyboard trap in canvas (Esc leaves the iframe).
* **Screen reader**: landmarks (`nav`, `main`, `aside`); live region for save/publish announcements; dialogs with focus trap and return focus; floating toolbar buttons have names; drag has keyboard alternative.
* **Target size** ≥ 24 px (WCAG) — aim for 44 px on touch.
* **Colour independence**: status uses shape and text.
* **Reduced motion**, **zoom to 200%** without horizontal scroll in the chrome, **text spacing** overrides survive.
* **Contrast guardrail** in the Look kit and on any colour pick (a design-time protection for the end customers too).
* Accessibility checks included in the Publish "Check" step: missing alt text, link text "click here", very small text, low contrast, tiny tap targets on phone.

---

## 11. Onboarding and learning

1. **First run:** wizard (§6.2) only once; skippable.
2. **First edit:** one coach-mark: "Click any text to change it." Max **one** hint at a time, never during typing, never re-shown after dismiss.
3. **First publish:** friendly success with confetti-free celebration and "View my website".
4. **Help**: searchable articles, 20–40 second looping clips ("Change your logo"), "Show me" buttons that spotlight the exact control.
5. **Starter kits** (SMM-specific): *Minimal & trustworthy*, *Bold sales page*, *Dark gaming*, *Premium agency*, *Reseller panel*. Each is a Look + page set + sample copy, applied with preview/undo.
6. **Checklist (6 items)** on Home only: Logo → Look → Home headline → Services shown → Phone check → Publish.
7. **Contextual empty states** teach by doing ("This page has no announcement yet. [Add one]").

---

## 12. Safety and trust

* **Always-visible draft banner** and tab title prefix.
* **Protected essentials:** the Order/Add-funds buttons, price, login form can be restyled but **not removed or hidden on all devices**; the UI explains why.
* **Guardrails over warnings:** minimum font size on phones (12 px), maximum image weight, auto-contrast text colours, cap on stacked effects.
* **Publish checks** (automatic) and **Undo publish** for 30 days.
* **Permissions:** a *Designer* role that can edit but not publish; Publish requires *Owner/Admin*. Activity log: who published what and when.
* **Preview links** that can be revoked; show remaining minutes; allow copy and "stop sharing".
* **Data honesty in preview:** sample data is clearly labelled "Sample data — customers will see their own". Allow "Preview with real services" toggle.
* **Pro HTML** is sandboxed/sanitised, explained plainly ("Advanced: scripts and forms are removed for safety").

---

## 13. Simple vs Pro (two products in one shell)

| | **Simple (default)** | **Pro (opt-in)** |
| --- | --- | --- |
| Rail | Home · Pages · Add · Look · Help | + Outline · Assets · Code |
| Edit panel | Words · Look · Show/Hide (+ More options) | + Fine-tune (exact spacing, borders, shadows, per-device overrides) |
| Add | Goal-based gallery | + Custom HTML, API widgets, saved sections |
| Brand | 3 questions | All 7+ tokens, import/export |
| Top bar | Exit · Page · Device · Save chip · Undo/Redo · Preview · Publish | + Save draft, Revert, Export, Import, Grid, Command palette |
| Switch | Avatar menu → "Switch to Pro tools" with a one-line explanation | Same menu to return; remembers per admin |

Rules: never show a disabled Pro control in Simple; Pro never changes what Simple users see on a page; switching is instant and non-destructive.

---

## 14. SMM-specific features that make the designer *feel* made for panel owners

1. **Service showcase picker:** "Choose which services to feature" with a searchable checklist, ordering by drag, and a display style (table / cards / by category). Shows real services in preview.
2. **Pricing display options:** "Show price per 1,000", currency preview, "Starting from" badge, discount badge.
3. **Order form tuning:** hide optional fields, rename labels ("Link" → "Profile or post link"), add helper text per service type, show/hide "Average time" and "Refill".
4. **Trust kit:** payment-method logos, "Live orders today" counter (real data), guarantee/refill promise, support response time, review/testimonial cards, Telegram/WhatsApp contact buttons.
5. **Announcements:** schedule start/end, show on dashboard/order/all pages, dismissible, one-click templates ("Maintenance", "New service", "Discount").
6. **View as:** Visitor · New customer (no orders) · Customer with orders · Low balance · Admin. Same page, different sample state, so owners see what customers see.
7. **Multi-language preview:** switch the preview language and spot overflow in translated buttons.
8. **Mobile-first checks:** most SMM customers are on phones — default device in the editor should be **Phone** for customer pages (Desktop for admin-facing demos), and phone problems surface in Publish checks.
9. **Competitor-proof basics:** logo contrast on dark backgrounds, favicon on browser tabs/phones, social share image (Open Graph) preview.
10. **Reusable looks for resellers:** export/import a Look + selected areas as a file for another panel.

---

## 15. Smart assistance (optional, transparent, never blocking)

* **Next-best-action card** (Home) driven by simple rules, not AI.
* **Design suggestions** in the Edit panel: "Your button text is hard to read — [Fix]", "This picture is large and may load slowly — [Optimise]", "This heading is long — shorten?".
* **Optional AI copy helper** (off by default, clearly labelled, no customer data sent): rewrite headline, translate, shorten, tone options (friendly/professional). Always shows result as a suggestion with Undo.
* **Auto-fix** buttons only change one thing and report what changed.
* **Search anything** (Help): "make my buttons round", "change logo" → jumps to the control.

---

## 16. Technical fit — what the redesign can and cannot change

The builder edits **layouts of theme-owned sections** (slots, "before/after" additions, per-element overrides), validated by schema 7, rendered with sample data in the editor, and published per page. The UX must reflect this reality honestly:

* **What users can do:** change words/pictures/colours of theme parts, add ready-made areas before/after theme parts, hide per device, reorder added areas, restyle via the Look kit.
* **What they cannot do:** delete core theme parts, reorder theme-owned parts, inject scripts. The new UI shows this through badges and popovers (§6.4) rather than errors.
* **Suggested structural enablers (UX-driven, not feature-driven):**
  * Split the 13,000-line `editor-app.js` by feature (shell, requests/state, publish, Look, preview tools, page picker) before large UI changes; the redesign touches all of them.
  * Move all user-facing strings to `i18n-en.js` and keep `themes-builder.php` markup free of copy.
  * Introduce a small **design-token stylesheet** for the chrome so Light/Dark/High-contrast are one switch.
  * Keep GrapesJS strictly as the canvas engine; hide its native panels entirely and drive it through your own components.
  * Add a lightweight **event layer** (§17) so UX decisions are driven by facts, not opinion.
  * Server: a "changes summary" endpoint (what changed per page in plain language) to power the Publish review and History timeline.

---

## 17. Measuring success (define before building)

**North-star:** *time from opening Design to first successful publish by a non-technical owner.*

| Metric | Target |
| --- | --- |
| First publish, new user, unaided | ≤ 10 min (median), ≥ 85 % complete |
| Task success on the 8 core tasks (Appendix C) | ≥ 90 % unaided |
| Errors per session (failed save, conflict, locked-item click) | ↓ 60 % vs today |
| "Where is …?" help-search queries | ↓ 50 % |
| Usability score (SUS) | ≥ 80 |
| Publish regret (restore within 24 h) | tracked; investigate if > 5 % |
| Phone-view check before publish | ≥ 70 % of publishes |
| Support tickets mentioning the builder | ↓ 50 % in 90 days |

**Instrument these events (no personal or customer data):** wizard step reached/skipped, page opened, area added (type), text edited (count only), Look changed, Check failed/fixed, Publish started/finished/cancelled, Undo-publish used, error shown (code), Help search term, Simple↔Pro switch, time-to-first-publish.

**Research cadence:** moderated test with 5–8 non-technical owners per milestone (Appendix C); remote unmoderated click test for navigation; fortnightly review of error and search data; keep a "papercuts" backlog.

---

## 18. Roadmap (suggested sequencing)

Each phase ships independently and keeps the old builder usable until the phase is accepted.

| Phase | Duration (rough) | Deliverables | Risk |
| --- | --- | --- | --- |
| **0. Foundations** | 1–2 weeks | Research with 5 owners on today's builder (baseline times); copy audit; design tokens; instrumentation; split `editor-app.js` into modules | Low |
| **1. Quick wins** | 2 weeks | Reduce top bar to 8 controls (Appendix A); grouped page picker; amber Draft banner; plain error messages; locked-item popovers; logo/favicon become private changes | Low |
| **2. Look + Publish** | 3–4 weeks | 3-question Look kit with auto-contrast and light presets; Publish review (what changed + checks + compare + undo-publish); History timeline with thumbnails | Medium (server summary endpoint) |
| **3. Editor shell** | 4–6 weeks | New rail, Add gallery with ghost preview, Edit panel (Words · Look · Show/Hide), inline text editing, mobile/tablet layout | Medium–High (GrapesJS integration) |
| **4. Home and onboarding** | 3 weeks | Studio Home, first-run wizard, starter kits, checklist, contextual help, search-anything | Low |
| **5. SMM extras** | 3–4 weeks | Service showcase picker, View-as states, trust kit, announcement scheduler, phone-first defaults | Medium (data hooks) |
| **6. Pro split and polish** | 2–3 weeks | Pro shell, roles/permissions, activity log, accessibility audit, localisation and RTL pass | Medium |

Always keep a **feature flag** (`?designer=new`) per phase so owners can opt in and you can roll back instantly.

---

## 19. Risks, trade-offs and what *not* to do

* **Don't remove power; relocate it.** Pro users must find everything within two clicks of the avatar menu.
* **Don't add more tours.** Reduce the need for them; the existing welcome tour + spotlight + checklist should be consolidated into the wizard and Home.
* **Don't expose raw colour/CSS "just in case".** It reintroduces overload. Provide "Custom…" under More options.
* **Don't auto-publish.** Even a "Quick publish" must show the list of what will change.
* **Avoid AI-first.** Rules-based suggestions are predictable and cheaper; AI is an optional layer.
* **Avoid dark-pattern guidance** (nagging, pop-ups on every load).
* **Watch for template sameness:** many panels using the same starter kit look identical; offer colour/font/layout variations and a "Make it unique" tip.
* **Performance:** thumbnails and ghost previews must be lightweight (pre-rendered images, lazy loaded) to keep the editor fast on mid-range laptops.
* **Trade-off:** inline editing + floating toolbar reduces panel use but requires careful focus/IME handling; invest in tests.

---

## Appendix A — Where every existing control goes

| Today (id) | Today's place | New place (Simple) | Pro? |
| --- | --- | --- | --- |
| `tbBack` | Top bar | **Exit** (top-left) | — |
| `tbPageSelect` / `tbPageState` | Top bar dropdown | **Page chip → grouped Pages picker** | — |
| `tbPreviewAudience` | Header/footer only dropdown | **View as** (any page that differs) | — |
| `tbPreviewMode` (device) | Top bar | **Device switch** (kept) | — |
| `tbRotateDevice` | Top bar | Device chip → landscape toggle | — |
| `tbStatus` / `tbTimestamp` | Top bar | **Save state chip** | — |
| `tbUndo` / `tbRedo` | Top bar | Kept | — |
| `tbSave` | Top bar | Removed (autosave); Ctrl/Cmd+S still works | Visible in Pro |
| `tbPublish` + count | Top bar | **Publish (n)** | — |
| `tbPreviewTab`, `tbPhonePreview` | More | **Preview ▾** | — |
| `tbHistory`, `tbRevert` | More | **History** (Home card + avatar menu) | — |
| `tbColorScheme` | More + rail | **Look** (rail) | — |
| `tbMakeoverMenu` | Library | Add → *Ready-made pages* and wizard *Pick a look* | — |
| `tbToggleBlocks`, `tbToggleInspector` | Top bar | Rail toggle / auto-hide Edit panel | — |
| `tbCommandPalette` | Top bar | Help → *Search anything*; Ctrl/Cmd+K | Pro default |
| `tbModeToggle` / `tbModeLabel` | Top bar | Avatar menu → *Pro tools* | — |
| `tbThemeToggle` | Top bar | Settings → *Appearance (Light/Dark/System)* | — |
| `tbBiggerText` | More | Settings → *Text size* | — |
| `tbGridOverlay`, `tbDarkCanvas` | More | Settings → *Canvas helpers* | Pro |
| `tbHelp` | More | **Help** (rail) | — |
| `tbSaveMyBlock` | More | Edit panel ⋯ → *Save as my area* | Pro |
| `tbExport`, `tbImportHtml` | More | Pro tools → Backup/Import | Pro |
| Layers panel | Inspector | **Page outline** | Pro |
| Style selectors/CSS | Inspector | **Fine-tune** | Pro |

## Appendix B — Copy deck (starter set)

| Place | Text |
| --- | --- |
| Draft banner | "You're editing private changes. Customers can't see them until you publish." |
| Save chip | "Saved · only you can see this" / "Saving…" / "Couldn't save — retrying" |
| Publish tooltip | "Publish 3 changes to your website" |
| Publish success | "Your changes are live. [View my website] [Undo this publish]" |
| Locked item | "Part of your theme. You can change its words and colours, but it can't be removed." |
| Add card hover | "Shows your most popular services" |
| Empty page | "This page is empty. Add your first area to get started." |
| Look: contrast warning | "Some text on buttons is hard to read. [Fix it for me]" |
| Phone check tip | "Most customers visit on a phone. Check how it looks before you publish." |
| Conflict | "Alex changed this page while you were editing. [See changes] [Reload latest] [Keep mine]" |
| Offline | "You're offline. Keep editing — we'll save when you're back." |
| History restore | "Restored as private changes. Review them, then publish when you're ready." |
| Discard | "Discard your private changes? You'll go back to what's live. [Discard] [Keep editing]" (with 10 s Undo) |

## Appendix C — Usability test script (5–8 non-technical participants)

Context: panel owner, has never used the designer, tests on laptop and phone.

| # | Task (read aloud, no hints) | Success = | Time cap |
| --- | --- | --- | --- |
| 1 | "Make the website match your brand: upload your logo and choose a colour you like." | Logo and colour visible in preview | 4 min |
| 2 | "Change the big headline on the dashboard to 'Welcome to <your name>'." | Text changed | 2 min |
| 3 | "Add something that shows your best services." | A services area added | 3 min |
| 4 | "See how it looks on a phone." | Phone preview opened | 1 min |
| 5 | "Show a discount announcement to customers." | Announcement area added and edited | 3 min |
| 6 | "Hide the picture on phones only." | Phone toggle off for that item | 2 min |
| 7 | "Make it live for customers." | Publish completed with review | 2 min |
| 8 | "Oops — go back to how it looked this morning." | Restore point used correctly | 3 min |

Record: success, time, errors, hesitation points, quotes, satisfaction (1–7), and "what would you expect to find under …" card-sort for navigation labels. Run the same script on the current builder first to get the baseline.

## Appendix D — Quick wins you can ship before the full redesign

1. Collapse the top bar to Exit · Page · Device · Save chip · Undo/Redo · Preview · Publish.
2. Group the 28-page dropdown (optgroups) and use friendly names.
3. Replace the 7 colour pickers with: Main colour, Accent, Background (Light/Dark) and derive the rest.
4. Treat logo/favicon as private changes.
5. Show the amber "Editing private changes" strip and prefix the tab title.
6. Remove Delete (and show a 🔒 popover) for locked theme parts instead of failing with a toast.
7. Recognise all 409 conflict codes and give "Reload latest" (fixed in the latest code round).
8. Turn technical errors into the sentences in §8.
9. Default Look presets: add 4 light ones.
10. One hint at a time: merge welcome tour, spotlight and checklist into one onboarding.

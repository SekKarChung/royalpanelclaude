# Theme Builder - Round 3: Visual and Functional Friendliness

Scope: `/admin/appearance/themes/Perfect/builder` after Rounds A and B.
Method: code and CSS review only (measured with scripts). I have not opened the builder in a browser, so every visual point below is a measured fact from the files or a recommendation, not something I saw on screen.

## 1. What I measured

| Measurement | Result | Why it matters |
|---|---|---|
| `--bld-fg-faint` (#4f566b) on panel (#141925) | contrast about **2.4 : 1** | WCAG AA needs 4.5 : 1 for text. Anything using this colour is hard to read. |
| `--bld-fg-mute` (#7c8499) on panel | about 4.7 : 1 | Passes, but only just. |
| CSS declarations with `font-size` 9 to 11 px | **122** | Beginners and anyone over 40 struggle with this. Labels like "Show hide", counts, eyebrows and helper text are all in this range. |
| Inline `style="..."` in `themes-builder.php` | **62** | They bypass the stylesheet, so light theme, big text and spacing changes miss them. |
| `!important` in `builder.css` | **72** | Signals fights between rules. Each new tweak gets harder. |
| Corner radius tokens | 6 px and 4 px | Feels technical and tight. Friendly tools use 10 to 14 px. |
| `prefers-reduced-motion` rules | 3 | Spotlight, toasts and modals animate. Check all of them respect it. |
| Script weight | `editor-app.js` 380 KB, `smm-blocks.js` 204 KB, `friendly-inspector.js` 120 KB | About 700 KB to parse before the editor is usable. A blank screen with no feedback feels broken. |
| Theme | Dark by default; "Light editor theme" is hidden in the ... menu | Most non-technical users expect a light, paper-like editor. |
| Onboarding memory | 7 `localStorage` keys, no way to reset them | Once a tip is dismissed it never returns, even if the user needs it. |

## 2. Visual improvements

### V1. Fix text contrast (highest value, smallest effort)
- Raise `--bld-fg-faint` to at least `#8a93a8` (about 5 : 1 on the panel) and `--bld-fg-mute` to `#9aa3b8`.
- Use `faint` only for decoration (dividers, disabled icons), never for words.
- Add a rule: any text token must reach 4.5 : 1. A one-time script can check the token pairs.

### V2. One type scale, nothing under 12 px
Replace the 122 small sizes with 4 tokens:

| Token | Size | Use |
|---|---|---|
| `--bld-text-xs` | 12 px | Badges, counts, helper text |
| `--bld-text-sm` | 13 px | Labels, menu descriptions |
| `--bld-text-md` | 14 px | Body, buttons, inputs |
| `--bld-text-lg` | 16 to 18 px | Panel titles, modal titles |

The existing "Bigger editor text" switch then scales one `html` value instead of patching selectors.

### V3. Friendlier shape and spacing
- Radius: 10 px for cards and inputs, 999 px for pills, 14 px for modals.
- Spacing scale of 4, 8, 12, 16, 24 px. Today panels mix 6, 10, 11, 14 px gaps.
- Minimum click target 36 x 36 px for icon buttons (44 px on touch).

### V4. Light theme by default, dark as a choice
- First visit: follow the operating system (`prefers-color-scheme`), fall back to light.
- Move the theme switch from the ... menu to a visible sun/moon icon beside the Simple/Pro pill.
- Test every status colour (saved green, unsaved amber, live cyan) on both backgrounds.

### V5. Status you can understand at a glance
Today the top bar shows a dot, a label, an autosave timer and a page-state pill. Simplify to **one** status chip with three states and plain words:
- "All changes saved" (green)
- "Saving..." (grey, spinner)
- "Not live yet - 3 changes" (amber, clicking it opens Go live)
This replaces the separate `tbStatus`, `tbPageState` and the counter badge for Simple mode.

### V6. Move inline styles into classes
Targets: `tbPreviewAudience`, `.last-save`, `tbTimestamp`, the whole makeover template picker (`bldMakeoverTemplate`), and about 55 others. Rule for the executor: no `style="` attribute may remain except those set by JS at runtime.

### V7. Calmer panels with clear hierarchy
- One accent colour (blue) for primary actions only. Amber and cyan stay as status colours.
- Group edit-panel controls in cards with a 16 px title and a one-line description under it ("Spacing - how much room is around this").
- Replace the grey `Pro` tags with a lock icon plus the words "Pro tool" on hover/focus only.

### V8. Empty states with a picture and one action
Where a panel can be empty (no selection, no saved sections, no restore points, search with no result) show an icon, one sentence and one button. Example for no selection: "Click anything on the page to change it" with a mini cursor illustration.

### V9. Loading feel
Show a skeleton editor (grey top bar, rail and canvas blocks) immediately from server-rendered HTML, with the text "Opening your page...". Remove it when GrapesJS fires its load event. Also add `defer` to the vendor and builder scripts if not already present.

## 3. Functional improvements

### F1. Make Undo visible and trustworthy
- After every destructive action (delete section, apply makeover, restore point, go back to live version) show a toast with an **Undo** button for 8 seconds.
- Show "Undone: Deleted Hero section" so the user knows what changed.

### F2. Inline help where the confusion happens
- Add a "?" icon beside each edit-panel group title that opens a 2-sentence explanation plus a 10-second looping image.
- Add "Show tips again" in the Help drawer. It clears the 7 `royalpanel.builder.*` and `rp_bld_*` keys.

### F3. Safer saving language
- Replace "Save draft" with "Save" and add the tooltip "Saves privately. Visitors do not see this until you Go live."
- Autosave failures must become a persistent banner with a Retry button, not a toast that disappears (a lost connection is the biggest risk for beginners).

### F4. Search that finds things beginners say
Extend Ctrl+K search with plain-language synonyms: "colour" finds Brand, "words" finds Text, "photo" finds Image, "menu" finds Header, "phone" finds Preview on phone. Keep a 20-entry synonym map in `i18n-en.js`.

### F5. Section library as a visual gallery
`section-library.js` exists. Make sure the Add panel shows thumbnails, not names, and a category filter strip ("Hero", "Pricing", "FAQ", "Footer"). Add "Replace this section with..." on a selected section so beginners swap rather than delete and re-add.

### F6. Page progress, not a checklist
Convert the "Getting started" checklist into a small progress ring on the Pages rail button: "3 of 5 done". Click opens the list. This removes a permanent floating panel from the canvas area.

### F7. Guided first publish
On the first ever Go live, show a 3-step confirmation: look at the preview, check the phone view, press publish. After success show "Your page is live" with **View my site** and **Copy link** buttons.

### F8. Mobile and small-screen editing
The builder blocks screens under 900 px. Provide a read-only "Review on this device" mode instead of a block message: it opens the Round B draft preview link, so a phone is useful for checking, not blocked.

### F9. Keyboard and screen-reader basics
- Every modal returns focus to the button that opened it (check all 10+ modals).
- Provide `aria-live="polite"` announcements for save, publish and undo.
- A visible "Skip to canvas" link at the top.
- Verify tab order: rail, top bar, canvas, edit panel.

### F10. Performance budget
- Target: editor interactive in under 3 seconds on a mid-range laptop.
- Split `editor-app.js` into feature files (publish, brand, preview, tour) loaded with `defer`, and minify for production. The builder has no build step today, so start with a simple `terser` command in `package.json` (`npm run build:builder`) that writes `.min.js` and let the template load `.min.js` when it exists.

## 4. Suggested order (Round C)

| Priority | Item | Effort | Impact |
|---|---|---|---|
| 1 | V1 contrast, V2 type scale, V3 radius and spacing | S to M | High - every screen improves at once |
| 2 | F3 persistent autosave-failure banner, F1 Undo toasts | S | High - prevents lost work and fear |
| 3 | V4 light default plus visible theme switch | S | High for beginners |
| 4 | V5 single status chip, V6 inline styles to classes | M | Medium |
| 5 | F4 synonym search, F2 inline help and "Show tips again" | M | Medium |
| 6 | V8 empty states, F6 progress ring, F7 first-publish flow | M | Medium |
| 7 | F5 section gallery, F8 review-on-phone mode | M | Medium |
| 8 | V9 skeleton and F10 performance split | L | Medium, grows with file size |
| 9 | F9 accessibility pass | M | Required if you serve public or agency clients |

## 5. Risks to keep in mind
- Changing type sizes will shift layouts in the inspector. Check at 1280 px and 1920 px wide.
- Raising contrast on dark mode can look "washed out". Compare screenshots before and after.
- Moving inline styles may break rules that rely on their higher specificity. Remove `!important` only after the inline styles are gone.
- Keep every existing element `id` (JS and the contract tests depend on them).

## 6. How to verify success
- Contrast: run a script over all `color` / `background` pairs from the tokens; all text at least 4.5 : 1.
- Type: `Select-String` for `font-size:\s*(9|10|10\.5|11)px` returns 0 in `builder.css` and `themes-builder.php`.
- Inline styles: `Select-String 'style="' themes-builder.php` returns only runtime-managed cases.
- Real users: give 3 non-technical people the tasks "change the main colour", "change the headline", "put it live", "check on your phone". Count clicks and hesitation. This is the only way to confirm the redesign works; I cannot do this for you.

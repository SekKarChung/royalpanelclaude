# Perfect Theme Builder — Manual Acceptance Matrix

**Test date:** \_\_\_\_\_\_\_\_\_\_
**Tester:** \_\_\_\_\_\_\_\_\_\_
**Browser:** Chromium desktop
**Auth:** Administrator / Client / Guest

Each row must be PASS or have a documented product-approved exception.

## A. Builder Bootstrap

| ID | Action | Expected | Actual | PASS/FAIL | Console | Network | Evidence |
|---|---|---|---|---|---|---|---|
| A01 | Open builder URL | Schema gate passes, canvas loads | | | | | |
| A02 | Check console after load | No uncaught exception | | | | | |
| A03 | Wait for loader | Loader exits within 15 s | | | | | |
| A04 | Open Block Manager | Block list is non-empty | | | | | |
| A05 | Select a component | Friendly Inspector mounts | | | | | |
| A06 | Open page dropdown | All registered pages present | | | | | |

## B. Every Page

Test every slug returned by `themeBuilderPages()`. Record one row per page.

| ID | Page | Action | Expected | Actual | PASS/FAIL | Console | Network | Evidence |
|---|---|---|---|---|---|---|---|---|
| B01 | | Switch page | Preview returns 200 JSON | | | | | |
| B02 | | Inspect sections | All registered sections appear once | | | | | |
| B03 | | Check blocks | Compatible blocks visible | | | | | |
| B04 | | Check blocks | Incompatible blocks hidden | | | | | |
| B05 | | Save and reload | Layout preserved | | | | | |
| B06 | | Open frontend route | Renders without PHP warning | | | | | |

## C. Every Visible Library Block

Test every safe block. Record one row per block.

| ID | Block | Action | Expected | Actual | PASS/FAIL | Console | Network | Evidence |
|---|---|---|---|---|---|---|---|---|
| C01 | | Drop into allowed section | Component renders | | | | | |
| C02 | | Select | Inspector shows traits | | | | | |
| C03 | | Edit every visible trait | Canvas updates | | | | | |
| C04 | | Edit typography/bg/spacing | Style applies | | | | | |
| C05 | | Duplicate | Clone appears | | | | | |
| C06 | | Move before base | Position changes | | | | | |
| C07 | | Move after base | Position changes | | | | | |
| C08 | | Undo | Previous state restored | | | | | |
| C09 | | Redo | Next state restored | | | | | |
| C10 | | Delete | Component removed | | | | | |
| C11 | | Save + reload | Changes persist | | | | | |
| C12 | | Publish | Published successfully | | | | | |
| C13 | | Verify live output | Matches editor | | | | | |

## D. Responsive Rendering

Test one text block and one container block.

| ID | Action | Expected | Actual | PASS/FAIL | Console | Network | Evidence |
|---|---|---|---|---|---|---|---|
| D01 | Set desktop padding 24px | Rule has no media wrapper | | | | | |
| D02 | Set tablet padding 16px | Rule inside @media (max-width: 768px) | | | | | |
| D03 | Set mobile padding 8px | Rule inside @media (max-width: 375px) | | | | | |
| D04 | Set hover color change | Selector has :hover suffix | | | | | |
| D05 | Publish | Publish succeeds | | | | | |
| D06 | Inspect live CSS | Desktop/tablet/mobile/hover rules separate | | | | | |

## E. Dynamic Data

| ID | Block | Action | Expected | Actual | PASS/FAIL | Console | Network | Evidence |
|---|---|---|---|---|---|---|---|---|
| E01 | balance-widget | Drop + save + reload | Live balance shown, no sample duplicates | | | | | |
| E02 | total-spent-card | Same | Live total shown | | | | | |
| E03 | active-orders-card | Same | Live count shown | | | | | |
| E04 | total-orders-card | Same | Live count shown | | | | | |
| E05 | recent-orders-table | Same | Live rows, no sample rows | | | | | |
| E06 | services-preview | Same | Live services, no sample rows | | | | | |
| E07 | announcement-banner | Same | Live heading/subheading/cta | | | | | |
| E08 | faq-accordion | Same | Live FAQ items | | | | | |
| E09 | news-slider | Same | Live news items | | | | | |
| E10 | referral-widget | Same | Referral link shown | | | | | |
| E11 | ticket-summary-card | Same | Ticket counts shown | | | | | |
| E12 | api-key-card | Same | API key shown | | | | | |
| E13 | Guest page | Load any page with auth=0 | Client-private blocks suppressed | | | | | |
| E14 | Empty DB | Block with no data | Empty state shown | | | | | |
| E15 | Failed fetch | Block data unavailable | Preview warning, saved content intact | | | | | |

## F. Persistence and Versioning

| ID | Action | Expected | Actual | PASS/FAIL | Console | Network | Evidence |
|---|---|---|---|---|---|---|---|
| F01 | Manual save | Draft saved (200) | | | | | |
| F02 | Ctrl/Cmd+S | Same | | | | | |
| F03 | Wait 30 s | Autosave fires | | | | | |
| F04 | Publish | Published (200) | | | | | |
| F05 | Verify status | Status = published | | | | | |
| F06 | Revert to draft | Draft restored | | | | | |
| F07 | Restore history version | Previous layout loaded | | | | | |
| F08 | Publish restored version | Published (200) | | | | | |
| F09 | Export | JSON with valid checksum | | | | | |
| F10 | Checksum equality | Export hash matches recalculated hash | | | | | |
| F11 | Save global color | Color persists on reload | | | | | |
| F12 | Legacy color fallback | Old layout colors appear when no settings row | | | | | |

## G. Error and Concurrency Cases

| ID | Action | Expected | Actual | PASS/FAIL | Console | Network | Evidence |
|---|---|---|---|---|---|---|---|
| G01 | Expire admin session, then save | 401/redirect | | | | | |
| G02 | Send invalid CSRF | 403 | | | | | |
| G03 | Preview missing template | 404 JSON | | | | | |
| G04 | Save invalid layout | 422 JSON | | | | | |
| G05 | Publish after concurrent edit | Checksum conflict error | | | | | |
| G06 | Rapid page switching | No duplicate sections | | | | | |
| G07 | Save then immediately switch page | Draft saved before navigation | | | | | |
| G08 | Double-click publish | One publish request succeeds | | | | | |
| G09 | Disconnect network during save | Toast error, no data loss | | | | | |

---

**Summary:** \_\_\_\_\_ PASS / \_\_\_\_\_ FAIL / \_\_\_\_\_ N/A out of \_\_\_\_\_ total

**Release-ready?** Yes / No

---

## H. Page Persistence

| ID | Action | Expected | Actual | PASS/FAIL | Console | Network | Evidence |
|---|---|---|---|---|---|---|---|
| P01 | Open builder with `?page=services` | Services is selected before canvas load | | | | | |
| P02 | Switch to Orders | URL becomes `?page=orders` | | | | | |
| P03 | Reload | Orders remains selected | | | | | |
| P04 | Force Orders preview to return 500 | Previous page, URL, canvas, and block policy are restored | | | | | |
| P05 | Rapidly switch Services -> Blog -> FAQ | Final page is FAQ; no stale response replaces it | | | | | |

## I. Reported Publish Regression

For every registered page:

```text
Drop one allowed block
-> edit one trait
-> edit one style
-> Save Draft
-> inspect request JSON
-> Publish
-> reload builder
-> open live page
```

Expected:

```text
No PROPS_INVALID
No CSS_PROPERTY_INVALID for numeric property names
No unknown section
No duplicate section
Block remains after reload
Live page contains the block
```

| ID | Page | PASS/FAIL |
|---|---|---|
| I01 | dashboard | |
| I02 | header | |
| I03 | footer | |
| I04 | login | |
| I05 | signup | |
| I06 | neworder | |
| I07 | orders | |
| I08 | services | |
| I09 | tickets | |
| I10 | blog | |
| I11 | faq | |
| I12 | terms | |
| I13 | blogpost | |
| I14 | addfunds | |
| I15 | massorder | |
| I16 | account | |
| I17 | transferfunds | |
| I18 | affiliates | |
| I19 | api | |
| I20 | resetpassword | |
| I21 | viewticket | |
| I22 | child-panels | |
| I23 | verify | |
| I24 | 404 | |

## J. Color Transaction

| ID | Action | Expected | Actual | PASS/FAIL | Console | Network | Evidence |
|---|---|---|---|---|---|---|---|
| C01 | Change Primary then click X | Canvas returns to committed color | | | | | |
| C02 | Change Primary then click Cancel | Canvas returns to committed color | | | | | |
| C03 | Change Primary then switch page | Next page uses committed color | | | | | |
| C04 | Change Primary then Apply | One settings POST succeeds | | | | | |
| C05 | Reload builder | Applied color remains | | | | | |
| C06 | Open live dashboard, new order, services, orders, login, signup, header, footer, and 404 | Canonical primary/surface/bg/text/border colors are present | | | | | |
| C07 | Simulate settings POST 500 | Drawer remains open; committed state is unchanged | | | | | |

## K. Trait Matrix

At minimum test:

```text
balance-widget.label_text
balance-widget.show_decimals
balance-widget.currency_position
total-spent-card.time_period
row-container.columns
row-container.gap
column-block.col_width
spacer.height
divider.color
divider.thickness
divider.margin
announcement-banner.heading
announcement-banner.cta_url
services-preview.max_items
services-preview.show_price
```

Each trait must:

```text
change canvas
-> mark dirty
-> save
-> reload
-> retain value
-> render without validation error
```

| ID | Block.Trait | PASS/FAIL |
|---|---|---|
| K01 | balance-widget.label_text | |
| K02 | balance-widget.show_decimals | |
| K03 | balance-widget.currency_position | |
| K04 | total-spent-card.time_period | |
| K05 | row-container.columns | |
| K06 | row-container.gap | |
| K07 | column-block.col_width | |
| K08 | spacer.height | |
| K09 | divider.color | |
| K10 | divider.thickness | |
| K11 | divider.margin | |
| K12 | announcement-banner.heading | |
| K13 | announcement-banner.cta_url | |
| K14 | services-preview.max_items | |
| K15 | services-preview.show_price | |

---

## Fine-Grained Base Node Editing

1. Open `/admin/appearance/themes/Perfect/builder?page=dashboard`.
2. Click `Profile Information`; confirm the selected label is `Profile title`.
3. Change only its text and color.
4. Click the password submit button; confirm it selects the button rather than the card.
5. Save Draft and reload. Confirm both changes remain.
6. Publish and open `/account`. Confirm both changes render.
7. On New Order, edit the submit-button border radius. Confirm category buttons do not change.
8. On Services, click a service row. Confirm service name, ID, rate, and modal URL are locked.
9. On Header, test authenticated and guest preview audiences.
10. Open Color Scheme, change Primary, and close with the palette button. Confirm committed colors return.
11. Repeat and close with Escape. Confirm committed colors return.
12. Apply a color and confirm it persists across dashboard, services, orders, login, header, and footer.
13. Drag one custom block before and one after a base section. Save, reload, publish, and confirm ordering.
14. Test Desktop, Tablet, and Mobile selection overlays.
15. Use Layers and breadcrumb parent buttons to move between title, card, section, and page root.

## V10 Text Editing and Persistence

1. Open `/admin/appearance/themes/Perfect/builder?page=dashboard&debug=1`.
2. Select a registered title with `data-bld-can-content="1"`.
3. In the Design inspector, hold Backspace until the text is empty.
4. Confirm no `Theme elements cannot be deleted` toast appears.
5. Type at least 30 characters without pausing.
6. Confirm the inspector keeps every keystroke and the canvas catches up within 120 ms.
7. Confirm the status changes to `Unsaved changes`.
8. Click `Save Draft`; require HTTP 200 and a 64-character checksum.
9. Change the text again and click `Save Draft` a second time; require HTTP 200.
10. Reload the builder and confirm the second text value remains.
11. Change the text a third time and click `Publish`.
12. Confirm the forced save and publish both return HTTP 200.
13. Reload the public Perfect-theme page and confirm the published text is visible.
14. Double-click the same canvas title and edit inline.
15. Press Backspace during inline editing; confirm it erases text and does not trigger block deletion.

## V10 Drag and Drop

1. On every page in the page selector, drag each visible basic block into every highlighted section.
2. Confirm drops inside base content are rejected with a message and do not alter base markup.
3. Reorder custom blocks before and after base content.
4. Duplicate a nested preset using the overlay and `Ctrl/Cmd+D`.
5. Confirm all clone `data-bld-instance` values differ from the source tree.
6. Save, reload, and confirm order, styles, and text persist.
7. Delete a multi-child preset; confirm a destructive-action prompt appears.

## V10 Page Switching

1. Switch from Dashboard to Login, Services, Orders, Header, Footer, and back.
2. On each page select one registered base node.
3. Confirm the Design inspector displays the correct node label and controls for that page.
4. Confirm Header audience switching loads both authenticated and guest previews.
5. Confirm links and forms inside the canvas do not navigate or submit.

## Redesign (Simple mode / Pro tools) — UI/UX pass

1. Open the builder; confirm the left icon rail shows Pages, Add, Brand, Outline (Pro tag) and Help, with Add active by default.
2. Confirm the mode pill reads "Simple mode"; the Advanced tab, the Page outline tab, the Import HTML menu item and the Custom HTML block are hidden.
3. Click the pill; confirm it becomes "Pro tools", the hidden items appear, and the first switch shows a one-time explanation toast.
4. Confirm only one gold button is visible in the top bar (Go live); confirm the ⋯ menu holds Restore points, Brand & colours, grid overlay, dark canvas, Export and Import.
5. Hover any area on the canvas; confirm a purple "+ Add section here" pill appears at its top; click it and confirm the Add search receives focus.
6. Select any element; confirm the floating toolbar (move, duplicate, hide, delete, gold Edit) appears above it and the footer breadcrumb becomes clickable.
7. Open the style editor; confirm the Content / Design / Show hide tabs (max 3). Confirm the Design tab shows Compact / Comfortable / Spacious, corner and depth presets, and that exact-value sliders are hidden in Simple mode only.
8. In Text, pick a very light text colour on a light background and confirm the readability warning appears; fix it and confirm the praise message returns.
9. In Content, set a link of type Website without https and confirm the ⚠ message on blur; switch to Phone and confirm the tel: prefix is stored.
10. Change a picture's description; confirm the alt-text helper warns when empty and praises when filled.
11. Switch the device to Phone; confirm items hidden on phone show as dashed ghost outlines with a "Hidden on phone" chip and remain selectable.
12. Open Brand from the rail; confirm the eight presets, friendly colour names, and the readability line; pick a preset and confirm the canvas preview changes before saving.
13. Confirm the Add drawer footer says "N more sections work on other pages" when sections are hidden on this page, and clicking it focuses the page selector.
14. Open Help from the rail; confirm the drawer opens (not a modal), search filters answers, "Show getting started" reopens the welcome, and "Keyboard shortcuts" opens the shortcut sheet.
15. On a fresh browser profile, confirm the welcome guide appears once, and "Show me where" runs the 3-step spotlight tour (page picker → canvas → Go live).
16. Click Go live; confirm the review screen names the page, explains visitor impact and undo-ability, and only "Yes, go live" publishes.
17. Trigger a session expiry (or use an old CSRF token); confirm the error is rewritten as plain language with a Refresh action.
18. Confirm the checklist marks steps as they are completed (add a section, click to edit, try a suggestion, preview on a phone, go live).
19. Click a theme element that shows the lock explanation; confirm no style controls render, that the panel offers "Edit: <name>" for the nearest editable part, and that the shortcut selects it. Save draft afterwards and confirm it succeeds (no "nested inside a theme part" error).
20. In the Go-live review, confirm the pre-publish suggestions appear (missing picture descriptions, links without a destination, placeholder text) and never block publishing.
21. After a fresh load, click any element in the canvas: the chip must stay "All changes saved" (selecting is not an edit). Change a text style (e.g., alignment) and confirm the chip flips to "Unsaved changes" so autosave persists it; undo restores the original and Save draft still succeeds.
22. Switch the device to Phone with items hidden on phone: a red dashed banner reads "N items are hidden on phone"; clicking it selects and scrolls to the first hidden (ghost) item.
23. In the Edit panel, confirm each design group ends with a "Reset spacing / text / background / corners / shadow" button that only resets that group (base theme elements return to their original values).
24. Confirm the Text and Background colour rows show brand colour swatches (from Brand & colours) that apply the colour in one click, with the current colour outlined.
25. Add an element by clicking it in the Add panel: the canvas scrolls to it and it flashes a purple outline briefly. Clicking a section not made for this page suggests a page where it does work.
26. Click the active Add rail icon: the drawer collapses and reopens on the next click; collapse state survives a reload (panel layout remembered per admin).
27. On Header, select an image; in Edit → Content confirm "Upload picture" and "My uploads" appear. Upload a photo larger than 1 MB: it is compressed in the browser, saved under uploads/builder, applied to the picture, and a success toast appears. Reopen "My uploads" and pick the same file from the grid.
28. Upload an oversized or non-image file: a friendly error appears (no crash) and the picture keeps its previous source.
29. Open Brand from the rail; pick a different Font pairing and Button style and confirm the canvas preview updates before saving; Apply and reload the builder to confirm the selection sticks.
30. In Brand, upload a logo and a favicon; the previews update immediately, the canvas header logo swaps, and after a hard refresh of the public site both images are served from uploads/builder.
31. Replace a logo a second time: the old uploads/builder file is removed (cleanup) and the new one is referenced.
32. Open ⋯ → Restore points; click "Preview" on an older published version. The canvas shows that version with a banner ("Previewing restore point …"); Save draft and Go live are disabled; "Back to my draft" returns the current draft without marking it dirty; "Restore this version" loads it into the draft and shows a confirmation toast.
33. With the device set to Phone or Tablet, click the rotate button; the frame turns landscape (Phone 667px / Tablet 1024px logical width) and the button shows pressed state; rotate back and confirm portrait widths return.
34. In ⋯ More, toggle "Bigger text" and "Light canvas theme"; both apply instantly and survive a reload (remembered per admin).
35. Select one of your own areas, open ⋯ → "Save to My blocks", name it and save; the Add drawer shows the My blocks list; clicking it inserts a copy on any other page, marks the page as unsaved, and Delete (×) removes it from the list after confirming the row disappears.
36. Open a page with no custom areas yet; after the canvas loads, a one-time friendly nudge toast appears per page (Services gets the pricing suggestion).
37. Hover elements on the canvas; a small chip names the element under the cursor; it never blocks clicking or selecting.
38. On an empty service area, confirm the placeholder shows "A hero / Add features / Add pricing" buttons that add the matching ready-made block in one click.
39. Open ⋯ → "Ready-made pages"; choose a layout from the new "Start from a ready-made layout" select; with "Replace this page" the custom areas are swapped for the template (Undo toast offered); with "Add to the bottom" the template is appended.
40. In the Page outline (Pro tools), double-click a custom area name, rename it, press Enter; the outline label and the canvas chip keep the new name and it persists after reload. Built-in theme parts ignore renames.
41. With unsaved changes, click the back arrow: the dialog offers "Save & leave", "Leave without saving" and "Stay here"; Save & leave saves first (HTTP 200) then navigates; Stay returns with edits intact.
42. Simulate a checksum conflict on Go live (edit the same page in a second tab): the error toast includes a "Reload latest" action that reloads the page content.
43. Open the Go-live review with changes present: a "This update includes" summary lists the number of sections with your content, theme elements changed and areas re-styled; an unchanged page shows no summary line.
44. Open Help from the rail: "Replay the 30-second tour" restarts the spotlight guide, and "Contact support" opens the tickets page in a new tab.
45. Force the i18n dictionary file to fail loading (rename the file in dev); the builder still shows the default English strings (fallback path) with no console errors.
46. Click Go live on a page with no changes since the last publish: the review still opens and names the page (no regressions to the previously verified publish flow).
47. Add an Image element from the Add panel and save immediately without uploading: the placeholder picture is accepted (draft saved, HTTP 200) and the picture shows "Click to set image src" until you upload or paste a URL. Clearing the picture URL and saving must also succeed.
48. Open the Pages dropdown: after the builder loads, pages with a published version show a filled dot (●) and pages that only have a draft show an empty dot (○); publishing a page updates its dot without a reload.
49. Click Go live with saved changes: the review now shows a "Before / after preview" with two panes ("Live now" and "After you go live"). Confirm the right pane matches the canvas and the left pane shows the currently published version; switch the Desktop / Phone tabs and confirm both panes resize.
50. Open ⋯ → "Preview in a new tab": a new tab opens showing this page rendered with your saved draft (no editor chrome). First-time pop-up blocking shows a friendly warning instead of failing silently.
51. Open ⋯ → "Preview on your phone": the modal shows a QR code and the editor address; "Copy link" copies it; opening the link on a phone (signed in as admin) loads the same builder page. If the QR image cannot load, the fallback note appears.
52. Select a Row element: the Edit panel shows "Quick fixes" with "Stack the columns on top of each other"; clicking it stacks the columns live (grid rows become one column) and Undo restores. Select a text element: "Make the text larger" bumps the size one step each click (up to a limit); both changes mark the page unsaved and save normally.
53. In Simple mode, edit something and watch the save chip: it reads "Saving automatically soon" (no countdown numbers); switch to Pro tools and the autosave countdown returns.
54. In the Edit panel Size group, confirm Width now offers Auto / Full width / Narrow / Custom; "Narrow" centers the element with a reading-width cap. In Simple mode the Custom option and its px inputs are hidden; they appear in Pro tools only.
55. With a production-style deployment (document root = public/), upload a logo from the Brand drawer and confirm it displays on the live site (uploads are served through the front controller with an image whitelist; PHP and unknown file types must return 404).
56. Open Restore points on a page that has published versions (e.g. Login): each row shows a small live thumbnail of that version next to the date, author and buttons. Thumbnails load one by one (a "…" shimmer while loading); rows whose versions cannot be rendered show "No preview". Clicking Preview still opens the full version on the canvas.
57. In the Edit panel, pick a colour with the colour input (or type a hex code). Reopen the same or another element's colour row: a "Recent" row of small dashed swatches appears under the brand swatches; clicking one applies it instantly, newest first, up to 8, and it survives a reload (stored per browser).
58. Open Help from the rail: a "Video guides" section lists four clips (Change your headline, Add a new section, Change your brand colours, Go live safely). Until the files exist it shows "This clip has not been recorded yet" — to enable a clip, record a ~30 s screen capture, save it as `assets/videos/builder/<name>.mp4` (names: change-your-headline, add-a-section, change-brand-colours, go-live-safely), mirror it to `public/assets/videos/builder/`, and reload: the player appears and plays inline. Searching help hides the video section while a query is active.

## Visual Section Library

| ID | Action | Expected | Actual | PASS/FAIL |
|---|---|---|---|---|
| VSL01 | Open Add sidebar on Dashboard | Ready-made sections appear before Basic elements | | |
| VSL02 | Inspect section cards | Miniature layouts, readable captions, two columns | | |
| VSL03 | Inspect Basic elements on first load | Category is collapsed | | |
| VSL04 | Open Basic elements with Enter and Space | Category toggles and aria-expanded follows | | |
| VSL05 | Search price | Pricing plans appears | | |
| VSL06 | Search picture | Image appears and Basic elements opens | | |
| VSL07 | Clear search | Previous category expansion state returns | | |
| VSL08 | Search questions, then change Dashboard to FAQ | Query remains; compatible FAQ variants update | | |
| VSL09 | Select a goal filter | Query, goal, and page policy all apply | | |
| VSL10 | Click a section card | One section is added and selected | | |
| VSL11 | Press Enter or Space on a card | One section is added per activation | | |
| VSL12 | Drag a card into an allowed page area | One section is added without a second click insertion | | |
| VSL13 | Drag into locked theme content | Existing rejection message appears; invalid insertion is removed | | |
| VSL14 | Add, edit, save draft, and reload | Section content and style persist | | |
| VSL15 | Undo and redo an insertion | Section count changes by exactly one | | |
| VSL16 | Inspect 1440px, 1200px, and 1000px viewport widths | No sidebar horizontal overflow; previews retain proportions | | |
| VSL17 | Inspect Phone and Tablet canvas previews | Existing section rendering is unchanged | | |
| VSL18 | Toggle Pro tools | Custom HTML follows existing advanced policy and remains under Developer tools | | |
| VSL19 | Inspect Saved sections | Existing saved-section insertion remains usable | | |
| VSL20 | Inspect disabled transaction forms | No new order/login/payment form cards appear | | |
| VSL21 | Compare source and public assets | All four changed asset pairs have identical hashes | | |
| VSL22 | Inspect browser console and network | No new uncaught errors or missing library assets | | |

## Usability V2 — Direct Editing and Predictable Placement

| ID | Action | Expected | Actual | PASS/FAIL | Evidence |
|---|---|---|---|---|---|
| UV201 | Select `dashboard.profile-title` on Dashboard | Content textarea is visible without another click | Content textarea visible at once (single control) | PASS | `builder-usability.spec.js` direct editing |
| UV202 | Type several characters with 20ms between keystrokes | Same field keeps focus and caret position | Focus and caret stayed in the field through the canvas commit | PASS | `builder-usability.spec.js` focus stability |
| UV203 | Type a unique marker and immediately press Save draft | Save payload and reloaded content contain the full marker | Payload contained the marker; reloaded draft showed it | PASS | `builder-usability.spec.js` save flush |
| UV204 | Edit item A, then select item B within 120ms | Only A receives the typed value | A updated; B kept its own text | PASS | `builder-usability.spec.js` owner binding |
| UV205 | Dispatch compositionstart, input, then attempt Save | No partial text is committed; compositionend allows saving | Save was blocked (no request) mid-composition; saving worked after compositionend | PASS | `builder-usability.spec.js` IME protection |
| UV206 | Record custom-root count, click a card's Preview | Dialog opens; root count does not change | "Welcome banner" preview opened; canvas count unchanged | PASS | `builder-usability.spec.js` larger preview; `usability-v2-section-preview-1440.png` |
| UV207 | Click Add section in the preview | Exactly one section is added | Count +1, then restored | PASS | `builder-usability.spec.js` preview add |
| UV208 | Open preview, press Escape | Dialog closes and focus returns to its opening button | Esc closed the dialog; focus returned to the Preview button | PASS | `builder-usability.spec.js` preview cancellation |
| UV209 | Click a keyed section's before button, then add Hero | Hero becomes that section's first custom child before base content | First non-overlay child = hero root | PASS | `builder-usability.spec.js` before insertion |
| UV210 | Click its after button, then add Features | Features appears after base content | Last non-overlay child = feature root (DOM synced to component order) | PASS | `builder-usability.spec.js` after insertion |
| UV211 | Select a child of an existing custom Hero, add Features | Features is a sibling immediately after that Hero | Next sibling of hero = feature root | PASS | `builder-usability.spec.js` selection insertion |
| UV212 | Add Pricing plans, select a child, add Hero | Hero is inserted into the registered page section, not nested inside Pricing | Hero sibling after pricing inside the keyed section | PASS | `builder-usability.spec.js` template boundaries |
| UV213 | Duplicate/delete a custom Pricing template | Actions work; original keyed page section stays locked | Duplicate and delete changed the count by one; keyed section untouched (delete toast offers Undo) | PASS | `builder-usability.spec.js` template actions; one-click delete recovery contract |
| UV214 | Locked theme protection during template actions | Original page section remains protected | Keyed section count and lock unchanged | PASS | same run; `round_b`/`v6` contracts PASS |
| UV215 | Set a goal, enter nonsense, click Show all sections | Query clears; All is pressed; compatible cards return | Query empty, All active, hero card visible | PASS | `builder-usability.spec.js` search reset |
| UV216 | Edit current page, choose another page, select Save & switch | Save completes before page load starts | save POST observed before `/builder/load?page=neworder`; marker persisted; back-switch lost theme overrides (pre-existing `applyBaseOverrides` bug) — FIXED, round-trip now preserves overrides | PASS | `builder-usability.spec.js` save & switch; `applyBaseOverrides(overrides, pageSlug)` fix |
| UV217 | Abort the save request during Save & switch | Previous page remains selected and edits remain available | Select reverted to Dashboard; marker edit still present | PASS | `builder-usability.spec.js` save failure |
| UV218 | Search for a section incompatible with the current page | It remains unavailable | "Services Grid" stayed hidden (`data-policy-hidden="1"`) | PASS | `builder-usability.spec.js` existing restrictions |
| UV219 | Select items near canvas edges and scroll | Toolbar stays inside bounds or hides when selection leaves view | Toolbar clamped inside the canvas; hidden at top scroll, returned at bottom | PASS | `builder-usability.spec.js` toolbar clipping |
| UV220 | Set 720, 900, 1024, 1280, 1440px viewports | Main actions remain visible with no topbar horizontal overflow | Zero document/topbar overflow at 720/900/1024/1280/1440; Save + Go live visible | PASS | `builder-usability.spec.js` narrow layout; topbar reflow at ≤1500px |
| UV221 | Enlarge to 1920px | Layout remains overflow-free | 0px overflow; Save/Go live visible | PASS | viewport probe 1920x1080 |
| UV222 | Toggle Light editor theme and Bigger editor text | Both apply and stay reversible | `bld-text-large` + `bld-chrome-light` on body; `aria-pressed="true"`; toggles reversible | PASS | acceptance evidence session |
| UV223 | Compare source and public assets | All six changed asset pairs have identical hashes | 6/6 SHA-256 MATCH | PASS | mirror hash check: editor-interactions, section-library, friendly-inspector, editor-app, smm-blocks, builder.css |
| UV224 | Inspect the saved payload | No preview or inspector UI metadata is persisted | 398-byte payload; none of friendlyInspector/bldSectionPreview/bldFloatingToolbar/bldChecklist/bld-checklist/fi-action/bldInsertDestination present | PASS | acceptance evidence session |
| UV225 | Inspect the browser console during the flows | No new uncaught errors | 0 console errors, 0 page errors | PASS | acceptance evidence session + full e2e run |

### Verification runs (Usability V2)

- `npm run test:builder:js` — PASS (including 8 new usability contract assertions and `section_library_test` detailsById checks).
- `npm run test:builder:php` — PASS.
- `php -l core/temp/admin/appearance/themes-builder.php` — no syntax errors.
- `npm run test:builder:e2e` — **30/30 passed** (builder-editor 2, builder-redesign 8, builder-usability 20).
- Screenshots: `usability-v2-docked-inspector-1440.png`, `usability-v2-responsive-1024.png`, `usability-v2-section-preview-1440.png`.
- Fixes recorded during acceptance: insert-lane DOM/component index sync for added blocks ("after" placement), topbar reflow extended to ≤1500px, checklist moved clear of the docked panel, topbar menus stacked above the ≤1280 panel overlay, and the pre-existing `applyBaseOverrides` stale-page bug fixed so switching pages keeps theme content overrides.

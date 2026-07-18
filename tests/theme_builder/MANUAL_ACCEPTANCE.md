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

# Admin Orders — Bulk Actions Manual Acceptance

Page: `/admin/orders/1/<status>` (status = all, completed, pending, partial, canceled, error, fail…).
Use a staging/clone database. Bulk actions write immediately (no draft), so never run these against production data.

## New actions in this release

| Action | Where | What it does |
| --- | --- | --- |
| Change status → **Partial / Error / Fail** | Actions → Change status | Sets the order status for selected orders (canceled orders are skipped). `order_error`/`order_detail` are cleared so the new status is what technicians see. Error/Fail make the selection eligible for **Resend**. |
| **Set start count** | Actions → Set start count | Sets `order_start` for all selected orders in one write. Display-only: it does not contact the provider. Canceled orders are skipped. |
| **Export selected (CSV)** | Actions → Export selected | Downloads only the checked rows with the same columns as the full-page export. |
| Copy **User names / Service IDs / Service names / Charges / Statuses** | Actions → Copy to clipboard | Copies the selected rows' values (IDs comma-separated, others newline-separated). |

## Checklist

- [ ] Select 2–3 non-canceled orders. The bulk bar shows “N orders selected” and the Actions menu opens.
- [ ] Actions → Change status shows Pending, In Progress, Processing, Completed, — Partial, — Error, Fail.
- [ ] Changing to Partial updates every selected order's status and does not touch canceled orders.
- [ ] Changing to Error/Fail makes the “Resend” item appear for that selection.
- [ ] Set start count opens with the shared current value prefilled (or 0 for mixed); entering 4242 updates every selected row's Start count after reload and writes one `admin_logs` row `bulk_update_start_count`.
- [ ] Set start count rejects empty, negative and decimal values with a message and writes nothing.
- [ ] Export selected downloads `orders_selected_export_<date>.csv`; row count equals the selection, only selected IDs appear, and the toast reports the count.
- [ ] Copy → User names copies exactly the selected usernames, one per line; Service IDs are comma-separated.
- [ ] Actions menu groups items with dividers; “Cancel and refund” remains last of the destructive group.
- [ ] Viewing the **Canceled** filter: Change status, Set start count and Cancel and refund are hidden; Export selected and Copy remain available.
- [ ] Server rejects an unknown status (`awaiting`, arbitrary text): POST `/admin/orders/bulk_status` returns `{"success":false,"message":"Invalid status for bulk update."}`.
- [ ] POST without a valid `csrf_token` performs no write.
- [ ] No JS console errors while opening the menu/modals.

## Automated coverage

- `php tests/admin/orders_bulk_actions_test.php` — 38 static contract assertions (menu wiring, modal, allow-list, prepared statement, canceled skip, audit log, copy fields, selected CSV).
- `php tests/admin/admin_audit_test.php` — admin access/CSRF/prepared-statement audit.
- Functional Playwright run (clone DB): 3-row selection → start count 4242 in DB + audit row, selected CSV with 3 rows, clipboard users, status → partial for all 3, invalid status/start rejected, canceled filter hides unsafe actions, zero console errors.

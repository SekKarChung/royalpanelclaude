# Orders Page Manual Acceptance Checklist

**Test Site:** `http://127.0.0.1:8080`
**Test Account:** Must own at least one order in each applicable state.
**Browser DevTools:** Network panel only for response/status verification.
**Warning:** Do NOT use another client's production account.

## Scenarios

- [ ] 1. `/orders` loads without console errors.
- [ ] 2. All status tabs show only the selected status.
- [ ] 3. Invalid status route falls back to All.
- [ ] 4. Page routes `0`, negative, and text do not cause 500 errors.
- [ ] 5. Search each filter: one ID, multiple IDs, service ID, service name containing an apostrophe, URL containing `%`, and malicious text `"x%' OR 1=1 --"`.
- [ ] 6. Search returns only the logged-in client's orders.
- [ ] 7. Pagination preserves `filter` and every active query parameter.
- [ ] 8. Card/table preference persists; first mobile visit uses cards.
- [ ] 9. Single-copy and bulk-copy provide success feedback.
- [ ] 10. HTTP/HTTPS links open in a new tab; unsafe/non-URL values render as text.
- [ ] 11. Cancel asks for confirmation, sends one POST, and changes only cancel buttons for that order.
- [ ] 12. Refill asks for confirmation, sends one POST, and changes only refill buttons for that order.
- [ ] 13. CSRF-missing action returns 403.
- [ ] 14. GET cancel/refill returns 405.
- [ ] 15. Another client's order ID returns 404 and causes no provider request/database insert.
- [ ] 16. Double-click/concurrent action produces one provider request and one database row.
- [ ] 17. Completed order less than 24 hours old shows cooldown.
- [ ] 18. Completed order after cooldown and within refill period shows refill.
- [ ] 19. Expired refill period hides refill.
- [ ] 20. Active refill shows requested.
- [ ] 21. Final refill less than 24 hours old shows cooldown.
- [ ] 22. Subscription old/new child views paginate their own result set.
- [ ] 23. Keyboard-only navigation reaches view controls, copy IDs, checkboxes, pagination, cancel, and refill.
- [ ] 24. Screen reader names exist for select-all and row checkboxes.

## Results

| Scenario | Pass/Fail | Tested Order IDs | Notes |
|----------|-----------|------------------|-------|
| 1 | | | |
| 2 | | | |
| ... | | | |

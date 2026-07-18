# Child Panels Manual Acceptance

## Client Access
- [ ] Logged-out request redirects to logout/sign-in.
- [ ] A client with required SMS verification is redirected and execution stops.
- [ ] A client with required email verification is redirected and execution stops.
- [ ] Disabled panel selling renders the 404 flow.

## Purchase Validation
- [ ] Empty domain is blocked.
- [ ] Scheme, path, port, whitespace, and single-label domains are blocked.
- [ ] `Example.COM.` is stored as `example.com`.
- [ ] Username shorter than 3 characters is blocked.
- [ ] Username with spaces is blocked.
- [ ] Password shorter than 12 characters is blocked.
- [ ] Mismatched passwords are blocked client-side and server-side.
- [ ] Disabled/unknown currency is blocked.
- [ ] Insufficient balance is blocked without inserting a row.

## Purchase Integrity
- [ ] One valid submit inserts one pending row.
- [ ] One valid submit deducts the configured panel price once.
- [ ] One valid submit increments spent once.
- [ ] One valid submit creates one client_report row.
- [ ] Browser double-click cannot submit twice.
- [ ] Reusing a request key cannot charge twice.
- [ ] A duplicate live domain cannot be ordered.
- [ ] A previously canceled domain can be ordered again.
- [ ] Database password value is encrypted and starts with `v1:`.

## Client Rendering
- [ ] Domain, currency, and username survive a validation error.
- [ ] Password values never survive a validation error.
- [ ] Currency uses a keyboard-accessible native select.
- [ ] Password visibility controls work with mouse and keyboard.
- [ ] Nameservers come from language values and no third-party image request occurs.
- [ ] History rows show domain, currency, price, created date, and translated status.
- [ ] Mobile layout has no page-level horizontal overflow.

## Admin Search and Filters
- [ ] Search layout visually matches `admin/orders`.
- [ ] Panel ID search returns one exact ID.
- [ ] Partial username search returns matching users.
- [ ] Partial domain search returns matching domains.
- [ ] `%` and `_` are treated as literal search characters.
- [ ] Unknown search type returns no rows.
- [ ] Status buttons filter all five statuses plus All.
- [ ] Status buttons preserve active search parameters.
- [ ] Pagination preserves status and search parameters.
- [ ] Empty results render the empty-state row.

## Admin Lifecycle
- [ ] Pending can become active.
- [ ] Pending cannot become expired directly.
- [ ] Active can become frozen.
- [ ] Frozen can become active.
- [ ] Active/frozen can become expired.
- [ ] Canceled cannot transition.
- [ ] Every mutation rejects missing/invalid CSRF.

## Cancel and Refund
- [ ] Cancel uses POST.
- [ ] Cancel preserves original panel_price.
- [ ] Cancel sets panel_refund_amount and panel_refunded_at.
- [ ] Cancel clears panel_domain_claim.
- [ ] Cancel increases balance exactly once.
- [ ] Cancel decreases spent exactly once and never below zero.
- [ ] A second cancel attempt produces an error and no balance change.
- [ ] Refund creates one client_report entry.

## Credential Handling
- [ ] Admin list does not show passwords until the eye button is activated.
- [ ] Valid encrypted credentials decrypt for authorized admins.
- [ ] A missing/wrong environment key shows `Unavailable` and logs no plaintext.
- [ ] HTML source contains escaped credential values only.

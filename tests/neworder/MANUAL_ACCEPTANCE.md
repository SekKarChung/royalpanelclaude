# New Order Manual Acceptance

Record service IDs and starting balance before testing.

| ID | Scenario | Expected Result |
|---|---|---|
| N01 | Load authenticated `/neworder` | One real submit button; no console error |
| N02 | Load builder preview | Button is `type=button`; no POST action |
| N03 | Change category | Only visible active services in that category appear |
| N04 | Rapidly change categories | Final list matches final category |
| N05 | Search by exact service ID | Correct category and service are selected |
| N06 | Search by service name containing ` - ` | Full name renders and selection works |
| N07 | Post hidden service ID manually | Error shown; no order or balance change |
| N08 | Package 1 valid quantity | One order; one balance deduction |
| N09 | Package 1 quantity 0 | Positive quantity error |
| N10 | Increment min=250 step=100 qty=300 | Accepted |
| N11 | Increment min=250 step=100 qty=350 | Rejected |
| N12 | Package 2 | Link required; flat charge displayed |
| N13 | Package 3 | Non-empty comment lines determine quantity |
| N14 | Package 4 | Link and comments required |
| N15 | Subscription reselling | Old Posts required; New Posts absent |
| N16 | Regular subscription | Posts and Old Posts present; both zero rejected |
| N17 | Subscription expiry invalid | Error; never stores 1970-01-01 |
| N18 | Drip-feed unchecked | Runs normalized to 1 |
| N19 | Drip-feed checked | Runs and interval required; total updates |
| N20 | Drip-feed total above max | Rejected |
| N21 | Insufficient balance | No order, no report, no balance change, visible error |
| N22 | Double click Place Order | One order and one balance deduction |
| N23 | Replay same request key | Redirect to original order; no second charge |
| N24 | Same link by different clients | One client does not block the other |
| N25 | Same active link by same client | Duplicate policy blocks second order |
| N26 | Manual service | Order, balance, and report commit together |
| N27 | API service | Queued order commits and redirects |
| N28 | API non-drip with forged runs=5 | Stored charge equals full calculated charge |
| N29 | AJAX network failure | Visible retry message; button can be used after recovery |
| N30 | JavaScript disabled | Native form submits; backend displays validation errors |
| N31 | Mobile 360px | No horizontal scroll; sticky button does not cover fields |
| N32 | Keyboard only | Dropdowns, search, fields, terms, and submit are reachable |
| N33 | Screen reader | Errors announce through `role=alert` |
| N34 | Announcement unsafe action URL | Non-HTTP(S) action link is not rendered |
| N35 | Session storage | Unrelated keys survive page load |
| N36 | Normal API package 1 order | `subscriptions_type=1`, `order_detail=cronpending`, picked by `api_orders.php` |
| N37 | Package 3 and package 4 comments | Quantity equals non-empty lines; `order_extras.comments` is an array |
| N38 | Package 1 with overflow | Client quantity remains unchanged; provider receives `order_extras.provider_quantity` |
| N39 | Drip-feed provider error | No child row; delivery count unchanged; retry/error state recorded |
| N40 | Account with no visible services | Disabled Place Order button and visible empty-state message |
| N41 | Browser Back after submit navigation | Button is enabled and label is `Place Order` |
| N42 | New Order GET query profile | `logs/db.log` query count is below 30 |
| N43 | Missing or invalid AJAX CSRF | JSON 403; no state change |
| N44 | Replay same request key | Redirects to original order and does not charge twice |
| N45 | Platform category filter with no match | No category request; visible no-match message |
| N46 | Enabled GetButton with incomplete config | Integration is disabled or corrected; no `GetButton is empty` console line |

For N08, N26, and N27, verify these database invariants:

```
orders delta = 1
client balance delta = exactly displayed charge
client_report delta = 1 when charged immediately
orders.order_request_key = submitted 64-character key
```

For N36 through N46, verify these database invariants:

```sql
SELECT
    order_id,
    order_request_key,
    order_url_norm,
    order_detail,
    subscriptions_type,
    order_quantity,
    order_charge,
    order_extras,
    dripfeed,
    dripfeed_runs,
    dripfeed_delivery,
    dripfeed_totalquantity
FROM orders
WHERE order_id = :order_id;
```

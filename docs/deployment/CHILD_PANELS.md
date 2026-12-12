# Child panels: automatic install

A child panel is a reseller's own panel that runs from this same codebase.
Each child panel has its own database and its own MySQL account, and is
selected by the domain the visitor uses.

## What happens when a client orders one

1. The client enters a domain, admin username, password and currency on
   **Child panels** and the fee is taken from their wallet. The order is saved
   as `pending`.
2. Within about two minutes the scheduler job **Child Panel Install & Billing**
   creates the database and MySQL account, loads `db/schema.sql`, applies
   every registered migration with `run_migration_cli.php --apply` (the install
   fails and is retried if any migration fails), creates the
   admin account the client chose, copies ticket subjects, pages, menus and
   payment methods (switched off, with all credentials removed), and adds the
   main panel as the only provider using the client's API key.
3. The panel becomes `active` and is paid for one month.
4. The client points their domain at this server (see DNS below) and signs in
   at `https://their-domain/admin`.

If an install fails, the reason is shown under the status on
**Admin → Child panels**. The job tries five times. To try again after fixing
the cause:

```sql
UPDATE child_panels SET panel_provision_attempts = 0 WHERE id = <panel id>;
```

## One-time setup

1. Apply the migration to the main database:

   ```bash
   php core/module/admin/migrations/run_migration_cli.php --apply
   ```

2. Give the **scheduler container only** a MySQL account that may create
   databases and users. `docker-compose.yml` already passes the database root
   account to the `cron` service as `CHILD_PANEL_DB_ADMIN_USER` /
   `CHILD_PANEL_DB_ADMIN_PASS`. The web application never receives it.

3. Set `CHILD_PANEL_PARENT_URL` to the public address of the main panel, for
   example `https://panel.example.com`. If it is not set, the first entry of
   `ALLOWED_HOSTS` is used with `https://`.

4. Turn on **Settings → Modules → Child panels** and set the monthly fee.

5. Update the instructions shown to clients on the Child panels page
   (language keys `smmspot.child.text`, `smmspot.child.ns.title`,
   `smmspot.child.ns1`, `smmspot.child.ns2`) so they tell the client to create
   an **A record** pointing to this server's IP address.

## DNS and HTTPS

The client creates an A record for their domain (and `www` if they want it)
pointing to this server. The `web` container answers for any hostname; the
application decides whether the host is the main panel, a child panel, or
unknown.

HTTPS certificates for client domains must be issued by the HTTPS proxy in
front of the `web` container. With Caddy this is on-demand TLS:

```
{
    on_demand_tls {
        ask http://127.0.0.1:8080/internal/tls-check
    }
}

https:// {
    tls {
        on_demand
    }
    @internal path /internal/*
    respond @internal 404
    reverse_proxy 127.0.0.1:8080
}
```

`/internal/tls-check?domain=<host>` returns 200 only for the main panel's
hosts and for installed child panels, so certificates are never requested for
unknown domains. The proxy must not forward public requests for `/internal/`.

The proxy's address must be listed in `TRUSTED_PROXIES`.

## Monthly billing

When a panel's paid month ends, the same job charges the current
**Monthly Fee** to the owner's wallet on the main panel and extends the panel
by one month. If the balance is too low the panel becomes `expired`: its site
shows "This panel is currently unavailable" and its scheduled jobs stop. As
soon as the wallet can cover the fee, the panel is charged and reactivated
automatically. No data is deleted.

`frozen` is the manual suspension status; frozen panels are not billed.

## How a child panel differs from the main panel

- **One provider.** The main panel is its only provider. Providers cannot be
  added, edited or deleted, whatever permissions its admins hold.
- **No reselling.** It cannot sell child panels.
- **Shared theme files are read-only.** The template code editor is refused;
  the visual builder works.
- **Import service details.** *Settings → Providers → Import service details
  from the main panel* copies descriptions and average times onto services
  imported from the main panel. Names and prices are not changed.
- **Order tickets go to the main panel.** When a child panel's customer opens
  an Order ticket (Request Refill, Request Refund, Speed Up) about orders that
  went through the main panel, the ticket is created on the main panel under
  the child panel owner's account. Replies from main-panel support appear in
  the customer's ticket, and the customer's replies are sent back, within about
  two minutes. Attachments are not forwarded. After ten failed attempts a
  ticket is left for the child panel's own staff.

## Releases

Run the migrations for every child panel right after the main database:

```bash
php core/module/admin/migrations/run_migration_cli.php --apply
php tools/child_panels.php migrate --apply
```

`php tools/child_panels.php list` shows every installed child panel.

## Backups

`tools/backup.php` backs up one database. Child-panel databases are named
`<main database>_cp<panel id>` and must be backed up as well.

## Scheduler load

Every job that is not main-only runs once per active child panel, one after
another. Watch the cron log if the number of child panels grows large.

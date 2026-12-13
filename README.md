# RoyalPanel — Enterprise SMM Panel Platform

RoyalPanel is an enterprise full-stack Social Media Marketing (SMM) Panel platform built with PHP 8.3 (backend, PSR-4 autoloading, Twig templating engine, PDO/MySQL) and Node.js (Theme Builder, asset pipeline, automated test harnesses).

---

## 🚀 Key Features

- **Full-Stack SMM Storefront & Admin Portal**: Customer order management, dynamic category/service catalogs, custom pricing tiers, user balance management, and support ticketing.
- **Provider API Integration**: Multi-provider failover, atomic order dispatch, balance caching, rate-limited polling, and retry budgets.
- **Visual Theme Builder**: Visual page builder with AST node representation, section library packs, live preview engine, responsive breakpoints, and draft publishing workflows.
- **Financial Accounting Integrity**: Atomic balance settlements with `DECIMAL(20,8)` precision, idempotent transaction protection, row-level locking, and payment gateway support (Stripe, PayPal, Payeer, and more).
- **Hardened Security Architecture**: CSRF tokens across all mutating actions, constant-time hash comparisons, strict output escaping, session isolation, and rate-limiting middleware.

---

## 📚 Essential Documentation

- [Production retest, 14 December 2026](docs/reports/PRODUCTION_RETEST_2026-12-14.md) covers the latest local fixes, results and remaining staging checks.
- [Earlier production readiness evaluation](PRODUCTION_READINESS_REPORT.md) records the original review.
- **[Master Documentation Index](docs/INDEX.md)**: Complete catalog of all architectural specifications, operational guides, deployment procedures, QA test matrices, and archived implementation plans.
- **[Local Quick Start Guide](docs/deployment/QUICK_START.md)**: Local developer onboarding for Windows / XAMPP / PHP 8.3 / MySQL / `dev_router.php`.
- **[Production Deployment Guide](docs/deployment/PRODUCTION_DEPLOYMENT.md)**: Production deployment instructions for Linux, Nginx/PHP-FPM, Docker, and MySQL 8.
- **[Production Acceptance & Release Gates](docs/deployment/PRODUCTION_ACCEPTANCE.md)**: Local release gates, disposable database verification, and CI test pipelines.
- **[Maintenance & Engineering Contracts](docs/deployment/MAINTENANCE.md)**: Accounting precision rules, Composer discipline, and controller architecture standards.

---

## 🛠️ Quick Start (Local Development)

### Prerequisites
- PHP 8.3+ with PDO, cURL, OpenSSL, and MBString extensions
- Node.js 22+ and npm
- Python 3.9+ for the organized-checkout test runner
- MySQL 8.0+

### Setup

From the repository root (which is also the application root), install dependencies:

```bash
composer install
npm ci
```

For a new installation, import `db/schema.sql` into a new
database, configure the environment, and run:

```bash
php core/module/admin/migrations/run_migration_cli.php --apply
php tools/schema_check.php
```

Start the local server using `START_ROYALPANEL.bat` or
`start_royalpanel.ps1`. See the deployment guide for
production setup.

---

## 🧪 Automated Testing & Verification

The check runner copies the checkout into a disposable snapshot and runs the
command there; it does not modify the source directories. From the repository root:

```bash
python tools/run_project_checks.py -- npm test
python tools/run_project_checks.py -- npm run test:all-features
python tools/run_project_checks.py -- php tests/backend/run_behavior_tests.php
composer analyse
```

Database tests require explicit `DB_HOST`, `DB_USER` and `DB_PASS` for an account
that can create and drop disposable test databases. A failed check retains its
snapshot in the system temporary directory for inspection.

---

## 📁 Repository Structure

```
RoyalPanel_1462026/              # Repository and application root
├── core/                        # Application code: lib/, module/ (controllers), temp/ (views)
├── int/                         # Bootstrap and configuration
├── db/                          # schema.sql for new installs
├── assets/, public/             # Static assets; public/ is the web document root
├── docker/, Dockerfile          # Container build and nginx configuration
├── tests/                       # Automated tests and fixtures
├── tools/                       # Maintenance commands and check runner
├── docs/                        # Deployment guides, specifications and reports
├── .github/workflows/           # Repository-level GitHub Actions
├── PRODUCTION_READINESS_REPORT.md
└── README.md
```

---

## 📄 License & Terms

All proprietary application source code is confidential and property of RoyalPanel. Third-party vendor library licenses are cataloged in [`docs/licenses/vendor-admin/`](docs/licenses/vendor-admin/).

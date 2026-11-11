# RoyalPanel — Enterprise SMM Panel Platform

RoyalPanel is an enterprise full-stack Social Media Marketing (SMM) Panel platform built with PHP 8.3 (backend, PSR-4 autoloading, Twig templating engine, PDO/MySQL) and Node.js (Theme Builder, asset pipeline, automated test harnesses).

---

## 🚀 Key Features

- **Full-Stack SMM Storefront & Admin Portal**: Customer order management, dynamic category/service catalogs, custom pricing tiers, user balance management, and support ticketing.
- **Provider API Integration**: Multi-provider failover, atomic order dispatch, balance caching, rate-limited polling, and retry budgets.
- **Visual Theme Builder**: Visual page builder with AST node representation, section library packs, live preview engine, responsive breakpoints, and draft publishing workflows.
- **Financial Accounting Integrity**: Atomic balance settlements with `DECIMAL(18,8)` precision, idempotent transaction protection, row-level locking, and payment gateway support (Stripe, PayPal, Payeer, and more).
- **Hardened Security Architecture**: CSRF tokens across all mutating actions, constant-time hash comparisons, strict output escaping, session isolation, and rate-limiting middleware.

---

## 📚 Essential Documentation

- **[Production Readiness Evaluation Report](PRODUCTION_READINESS_REPORT.md)**: Authoritative forensic evaluation covering operational readiness, security vulnerabilities, database integrity, error handling, test coverage, and code maintainability.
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

From the repository root, install dependencies in the application directory:

```bash
composer --working-dir=RoyalPanel_1462026 install
npm --prefix RoyalPanel_1462026 ci
```

For a new installation, import `RoyalPanel_1462026/db/schema.sql` into a new
database, configure the environment, and run:

```bash
php RoyalPanel_1462026/core/module/admin/migrations/run_migration_cli.php --apply
php tools/schema_check.php
```

Start the local server using `RoyalPanel_1462026/START_ROYALPANEL.bat` or
`RoyalPanel_1462026/start_royalpanel.ps1`. See the deployment guide for
production setup.

---

## 🧪 Automated Testing & Verification

The existing tests expect a flat application root. The check runner creates a
disposable snapshot combining the application, tests, tools and documentation;
it does not move or modify the source directories. Common and individual npm test scripts invoked from the application directory use the same adapter automatically. From the repository root:

```bash
python tools/run_project_checks.py -- npm test
python tools/run_project_checks.py -- npm run test:all-features
python tools/run_project_checks.py -- php tests/backend/run_behavior_tests.php
composer --working-dir=RoyalPanel_1462026 analyse
```

Database tests require explicit `DB_HOST`, `DB_USER` and `DB_PASS` for an account
that can create and drop disposable test databases. A failed check retains its
snapshot in the system temporary directory for inspection.

---

## 📁 Repository Structure

```
RoyalPanel_1462026/              # Repository root
├── RoyalPanel_1462026/          # Application, assets, dependencies, Docker files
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

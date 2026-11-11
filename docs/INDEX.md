# RoyalPanel Documentation Index & Technical Knowledgebase

Welcome to the central documentation repository for **RoyalPanel**, an enterprise full-stack Social Media Marketing (SMM) Panel platform built with PHP 8.3 (backend, Twig templates, PDO/MySQL) and Node.js (Theme Builder, asset pipeline, automated test harnesses).

This index is the authoritative entry point for engineers, operators, auditors, and system administrators. All technical specifications, deployment procedures, operational contracts, QA matrices, and historical project plans are cataloged below with direct relative links.

---

## 📑 Quick Navigation
- [1. Root Deliverables](#1-root-deliverables)
- [2. Deployment & Operational Guides](#2-deployment--operational-guides)
- [3. Active Architectural & UI/UX Specifications](#3-active-architectural--uiux-specifications)
- [4. Verification, Remediation & Execution Reports](#4-verification-remediation--execution-reports)
- [5. Theme Builder Visual Mockups & Suites](#5-theme-builder-visual-mockups--suites)
- [6. Quality Assurance & Manual Test Acceptance Protocols](#6-quality-assurance--manual-test-acceptance-protocols)
- [7. Third-Party & Vendor Licenses](#7-third-party--vendor-licenses)
- [8. Historical Implementation Plans & Audit Archive](#8-historical-implementation-plans--audit-archive)

---

## 1. Root Deliverables

The root level of the workspace contains two canonical deliverables:

| Document | Purpose & Description |
|---|---|
| [**`../PRODUCTION_READINESS_REPORT.md`**](../PRODUCTION_READINESS_REPORT.md) | **Comprehensive Production Readiness Evaluation Report**.<br>The authoritative audit deliverable evaluating operational readiness, infrastructure security, error handling, database integrity, financial accounting precision, test coverage, and code maintainability. |
| [**`../README.md`**](../README.md) | **Project Master Overview**.<br>Main entry point detailing technology stack, architecture layout, quick-start commands, Docker container instructions, and repository structure. |

---

## 2. Deployment & Operational Guides

Guides for configuring, provisioning, deploying, and maintaining RoyalPanel in production and local development environments:

| Document | Location | Purpose & Key Topics |
|---|---|---|
| **Production Deployment Guide** | [`deployment/PRODUCTION_DEPLOYMENT.md`](deployment/PRODUCTION_DEPLOYMENT.md) | Linux production setup, Nginx reverse proxy configuration, PHP-FPM socket tuning, MySQL 8 InnoDB settings, systemd scheduler daemons, environment secrets management, and automated backup routines. |
| **Local Quick Start Guide** | [`deployment/QUICK_START.md`](deployment/QUICK_START.md) | Local development workstation setup (Windows / XAMPP / PHP 8.3 / MySQL / dev_router.php), service verification, port 8080 routing, and startup/shutdown utility scripts (`START_ROYALPANEL.bat`, `status_royalpanel.ps1`). |
| **Production Acceptance & Release Gates** | [`deployment/PRODUCTION_ACCEPTANCE.md`](deployment/PRODUCTION_ACCEPTANCE.md) | Release validation protocols, reproducible local acceptance gates, disposable test database suites, Playwright headless browser checks, and schema drift validation (`php tools/schema_check.php`). |
| **Maintenance & Engineering Contracts** | [`deployment/MAINTENANCE.md`](deployment/MAINTENANCE.md) | Strict behavioral contracts: atomic financial settlement, DECIMAL(18,8) money precision, Composer root lockfile discipline, API provider order purchase status rules, and controller extraction conventions. |

---

## 3. Active Architectural & UI/UX Specifications

Technical specifications governing the current architecture, AST data formats, and UI/UX interaction models:

| Specification | Location | Scope & Topics |
|---|---|---|
| **Theme Builder v7 Section Library Spec** | [`specs/BUILDER_V7_SECTION_LIBRARY_SPEC.md`](specs/BUILDER_V7_SECTION_LIBRARY_SPEC.md) | Technical architecture of Theme Builder v7: AST node definitions, Design Pack A & Pack B section components, responsive breakpoint rules, slot registries, and sanitization policies. |
| **Theme Builder UX Redesign Recommendations** | [`specs/THEME_BUILDER_UX_REDESIGN_RECOMMENDATIONS.md`](specs/THEME_BUILDER_UX_REDESIGN_RECOMMENDATIONS.md) | Comprehensive ergonomic overhaul: non-technical owner mental models, 3-click customization, outline panel workflows, real-phone preview architecture, and recovery patterns. |
| **Theme Builder Copy Audit & Tone Standards** | [`specs/THEME_BUILDER_COPY_AUDIT.md`](specs/THEME_BUILDER_COPY_AUDIT.md) | UI microcopy standards, plain-English tone guidelines, error messaging rules, accessible screen-reader labels, and user guidance conventions. |
| **Theme Builder UX 2026-11-10 Package** | [`specs/theme-builder-ux-2026-11-10/`](specs/theme-builder-ux-2026-11-10/) | Complete active UX implementation package:<br>• [`IMPLEMENTATION_PLAN.md`](specs/theme-builder-ux-2026-11-10/IMPLEMENTATION_PLAN.md): 15-step execution plan for guided workspace.<br>• [`IMAGE_PROMPTS.md`](specs/theme-builder-ux-2026-11-10/IMAGE_PROMPTS.md): AI visual generation prompts.<br>• High-resolution editor mockups in `images/`. |

---

## 4. Verification, Remediation & Execution Reports

Formal execution reports detailing codebase remediation, security hardening, and test verification results:

| Report | Location | Focus Area & Verified Outcomes |
|---|---|---|
| **Production Readiness Remediation (2026-11-09)** | [`reports/REMEDIATION_STATUS_2026-11-09.md`](reports/REMEDIATION_STATUS_2026-11-09.md) | Complete audit remediation report: Stripe/Google Composer SDK upgrades, atomic database rate limiting, Twig 3.30 compatibility, removal of legacy crons, and disposable DB verification. |
| **Frontend Implementation Execution Report** | [`reports/FRONTEND_IMPLEMENTATION_REPORT.md`](reports/FRONTEND_IMPLEMENTATION_REPORT.md) | Execution report verifying frontend security hardening: CSRF token integration in admin modals, table responsiveness, mojibake cleansing, and protocol sanitization. |
| **Perfect Guided Workspace Execution Report** | [`reports/theme-builder-guided-execution-report.md`](reports/theme-builder-guided-execution-report.md) | Verification report for Theme Builder guided workspace: beginner workspace JS bridge, contrast checks, scoped CSS layering, and test suite results. |

---

## 5. Theme Builder Visual Mockups & Suites

Interactive visual prototypes, HTML mockups, and wireframes designed for non-technical user testing:

| Visual Suite | Directory | Artifacts & Mockups |
|---|---|---|
| **Theme Builder UX Round E** | [`theme-builder/builder-ux-round-e/`](theme-builder/builder-ux-round-e/) | Wireframes and interactive HTML prototype:<br>• [`mockups.html`](theme-builder/builder-ux-round-e/mockups.html): Standalone HTML preview of guided studio.<br>• 6 PNG wireframes (`01-guided-studio-overview.png`, `02-edit-panel-before-after.png`, etc.). |
| **Theme Builder Comfort Kit** | [`theme-builder/theme-builder-comfort-kit/`](theme-builder/theme-builder-comfort-kit/) | Usability comfort enhancements suite:<br>• [`IMPLEMENTATION_PLAN.md`](theme-builder/theme-builder-comfort-kit/IMPLEMENTATION_PLAN.md)<br>• [`EXECUTION_REPORT.md`](theme-builder/theme-builder-comfort-kit/EXECUTION_REPORT.md)<br>• [`mockups.html`](theme-builder/theme-builder-comfort-kit/mockups.html) & 3 PNG interaction diagrams. |
| **Theme Builder Easy Studio** | [`theme-builder/theme-builder-easy-studio/`](theme-builder/theme-builder-easy-studio/) | Simplified studio workflow prototype:<br>• [`IMPLEMENTATION_PLAN.md`](theme-builder/theme-builder-easy-studio/IMPLEMENTATION_PLAN.md)<br>• [`EXECUTION_REPORT.md`](theme-builder/theme-builder-easy-studio/EXECUTION_REPORT.md)<br>• [`mockups.html`](theme-builder/theme-builder-easy-studio/mockups.html) & 5 PNG UI walkthroughs. |

---

## 6. Quality Assurance & Manual Test Acceptance Protocols

Manual acceptance test matrices and QA verification protocols located in the `tests/` directory:

| Protocol / Matrix | Location | Scope & Target Component |
|---|---|---|
| **First-Time Owner Usability Session** | [`../tests/theme_builder/FIRST_TIME_OWNER_USABILITY_SESSION.md`](../tests/theme_builder/FIRST_TIME_OWNER_USABILITY_SESSION.md) | 11-step facilitator script and observation matrix evaluating unaided non-technical panel owner usability. |
| **Perfect Builder Manual Acceptance Matrix** | [`../tests/theme_builder/MANUAL_ACCEPTANCE.md`](../tests/theme_builder/MANUAL_ACCEPTANCE.md) | Exhaustive manual QA matrix covering all editor interactions, inspectors, responsive modes, and undo/redo stacks. |
| **Builder Acceptance (Comprehensive Audit)** | [`../tests/theme_builder/PERFECT_BUILDER_ACCEPTANCE.md`](../tests/theme_builder/PERFECT_BUILDER_ACCEPTANCE.md) | Verification criteria and sign-off checklist for Perfect Theme Builder core functionality. |
| **Theme Builder v7 Independent Verification** | [`../tests/theme_builder/BUILDER_V7_VERIFICATION.md`](../tests/theme_builder/BUILDER_V7_VERIFICATION.md) | Verification report asserting section counts, design packs, and DOM AST rendering integrity. |
| **Theme Builder Production Release Gates** | [`../tests/theme_builder/PRODUCTION_RELEASE.md`](../tests/theme_builder/PRODUCTION_RELEASE.md) | Pre-flight release checklist for Theme Builder deployment. |
| **API Resiliency & Rate Limiter Status** | [`../tests/REMEDIATION.md`](../tests/REMEDIATION.md) | Status guide for third-party provider failover, retry budgets, and limiter behavior. |
| **Orders Bulk Actions Manual Acceptance** | [`../tests/admin/ORDERS_BULK_ACTIONS_MANUAL_ACCEPTANCE.md`](../tests/admin/ORDERS_BULK_ACTIONS_MANUAL_ACCEPTANCE.md) | Admin order management manual acceptance protocol (bulk status updates, pagination, filtering). |
| **Child Panels Manual Acceptance** | [`../tests/child_panels/MANUAL_ACCEPTANCE.md`](../tests/child_panels/MANUAL_ACCEPTANCE.md) | Reseller child panel synchronization, domain mapping, and API credential management test checklist. |
| **New Order Page Manual Acceptance** | [`../tests/neworder/MANUAL_ACCEPTANCE.md`](../tests/neworder/MANUAL_ACCEPTANCE.md) | Customer storefront order placement, category selection, price calculation, and modal validation. |
| **Orders Page Manual Acceptance Checklist** | [`../tests/orders/MANUAL_ACCEPTANCE.md`](../tests/orders/MANUAL_ACCEPTANCE.md) | Member portal order history, search filtering, and refill/cancel button acceptance. |
| **Cron Scheduling & Overlap Tests** | [`../tests/cron/README.md`](../tests/cron/README.md) | Scheduler daemon concurrency guards, task timeouts, and PID lockfile tests. |

---

## 7. Third-Party & Vendor Licenses

Open-source and commercial component licenses for dependencies bundled in the admin panel:

| Component | License File | License Type |
|---|---|---|
| **Bootstrap Toggle** | [`licenses/vendor-admin/bootstrap-toggle.txt`](licenses/vendor-admin/bootstrap-toggle.txt) | MIT License |
| **DOMPurify (Apache)** | [`licenses/vendor-admin/dompurify-apache.txt`](licenses/vendor-admin/dompurify-apache.txt) | Apache License 2.0 |
| **DOMPurify (MPL)** | [`licenses/vendor-admin/dompurify-mpl.txt`](licenses/vendor-admin/dompurify-mpl.txt) | Mozilla Public License 2.0 |
| **jQuery UI** | [`licenses/vendor-admin/jquery-ui.txt`](licenses/vendor-admin/jquery-ui.txt) | MIT License |
| **jQuery** | [`licenses/vendor-admin/jquery.txt`](licenses/vendor-admin/jquery.txt) | MIT License |
| **Moment.js** | [`licenses/vendor-admin/moment.txt`](licenses/vendor-admin/moment.txt) | MIT License |
| **Summernote** | [`licenses/vendor-admin/summernote.txt`](licenses/vendor-admin/summernote.txt) | MIT License |
| **SweetAlert** | [`licenses/vendor-admin/sweetalert.txt`](licenses/vendor-admin/sweetalert.txt) | MIT License |

---

## 8. Historical Implementation Plans & Audit Archive

The `docs/archive/` directory contains 29 completed, historical, or superseded audit plans and technical reports. These documents are preserved for architectural history, forensic audits, and design provenance. **They describe past execution cycles and should not be treated as current behavioral contracts.**

### 8.1 Theme Builder Evolution Plans
1. [`archive/BUILDER_UX_ROUND_A_IMPLEMENTATION_PLAN.md`](archive/BUILDER_UX_ROUND_A_IMPLEMENTATION_PLAN.md) — Theme Builder UX Round A atomic plan (publish counters, draft states).
2. [`archive/BUILDER_UX_ROUND_B_IMPLEMENTATION_PLAN.md`](archive/BUILDER_UX_ROUND_B_IMPLEMENTATION_PLAN.md) — Theme Builder UX Round B atomic plan (batch publishing, mobile previews).
3. [`archive/BUILDER_UX_ROUND_C_IMPLEMENTATION_PLAN.md`](archive/BUILDER_UX_ROUND_C_IMPLEMENTATION_PLAN.md) — Theme Builder UX Round C atomic plan (visual helpers, CSS isolation).
4. [`archive/BUILDER_V2_AUDIT_AND_IMPLEMENTATION_PLAN.md`](archive/BUILDER_V2_AUDIT_AND_IMPLEMENTATION_PLAN.md) — Theme Builder v2 audit and refactoring plan.
5. [`archive/BUILDER_V3_AUDIT_AND_IMPLEMENTATION_PLAN.md`](archive/BUILDER_V3_AUDIT_AND_IMPLEMENTATION_PLAN.md) — Theme Builder v3 audit and execution plan.
6. [`archive/BUILDER_V4_AUDIT_AND_IMPLEMENTATION_PLAN.md`](archive/BUILDER_V4_AUDIT_AND_IMPLEMENTATION_PLAN.md) — Theme Builder v4 audit and execution plan.
7. [`archive/BUILDER_V5_AUDIT_AND_IMPLEMENTATION_PLAN.md`](archive/BUILDER_V5_AUDIT_AND_IMPLEMENTATION_PLAN.md) — Theme Builder v5 audit and execution plan.
8. [`archive/BUILDER_V6_AUDIT_AND_IMPLEMENTATION_PLAN.md`](archive/BUILDER_V6_AUDIT_AND_IMPLEMENTATION_PLAN.md) — Theme Builder v6 audit and execution plan.
9. [`archive/THEME_BUILDER_GUIDED_STUDIO_IMPLEMENTATION_PLAN.md`](archive/THEME_BUILDER_GUIDED_STUDIO_IMPLEMENTATION_PLAN.md) — Round E Guided Studio design proposal.
10. [`archive/THEME_BUILDER_MERGED_PLAN.md`](archive/THEME_BUILDER_MERGED_PLAN.md) — Decision record for merging UX Round E into 2026-11-10 main plan.
11. [`archive/THEME_BUILDER_REDESIGN_IMPLEMENTATION_PLAN.md`](archive/THEME_BUILDER_REDESIGN_IMPLEMENTATION_PLAN.md) — Multi-phase Theme Builder redesign plan.
12. [`archive/PERFECT_BUILDER_AUDIT_AND_EXECUTION_PLAN.md`](archive/PERFECT_BUILDER_AUDIT_AND_EXECUTION_PLAN.md) — Perfect theme builder initial audit and remediation plan.
13. [`archive/PERFECT_BUILDER_COMPREHENSIVE_AUDIT_IMPLEMENTATION_PLAN.md`](archive/PERFECT_BUILDER_COMPREHENSIVE_AUDIT_IMPLEMENTATION_PLAN.md) — Comprehensive Perfect Builder audit plan.
14. [`archive/PERFECT_BUILDER_RECHECK_AUDIT_IMPLEMENTATION_PLAN.md`](archive/PERFECT_BUILDER_RECHECK_AUDIT_IMPLEMENTATION_PLAN.md) — Re-check audit plan and regression test definitions.

### 8.2 Frontend & Storefront Evolution Plans
15. [`archive/FRONTEND_IMPLEMENTATION_PLAN.md`](archive/FRONTEND_IMPLEMENTATION_PLAN.md) — Original frontend audit findings and 9-step atomic execution plan.
16. [`archive/FRONTEND_AUDIT_ROUND2_IMPLEMENTATION_PLAN.md`](archive/FRONTEND_AUDIT_ROUND2_IMPLEMENTATION_PLAN.md) — Frontend audit Round 2 remediation plan.
17. [`archive/FRONTEND_AUDIT_ROUND3_IMPLEMENTATION_PLAN.md`](archive/FRONTEND_AUDIT_ROUND3_IMPLEMENTATION_PLAN.md) — Frontend audit Round 3 fixes (CSRF modals, search folding, Twig whitespace).

### 8.3 Backend & Core System Remediation Plans
18. [`archive/BACKEND_AUDIT_IMPLEMENTATION_PLAN_2026-11-09.md`](archive/BACKEND_AUDIT_IMPLEMENTATION_PLAN_2026-11-09.md) — Full backend architectural audit and remediation plan.
19. [`archive/BACKEND_COMPREHENSIVE_AUDIT_IMPLEMENTATION_PLAN_2026-11-09.md`](archive/BACKEND_COMPREHENSIVE_AUDIT_IMPLEMENTATION_PLAN_2026-11-09.md) — Comprehensive backend hardening plan (payment contracts, rate limiting).
20. [`archive/BACKEND_ROUND3_IMPLEMENTATION_PLAN_2026-11-09.md`](archive/BACKEND_ROUND3_IMPLEMENTATION_PLAN_2026-11-09.md) — Backend Round 3 hardening (Stripe/Google SDK migration, shared budgets).
21. [`archive/BACKEND_REMEDIATION_PROGRESS_2026-11-09.md`](archive/BACKEND_REMEDIATION_PROGRESS_2026-11-09.md) — Intermediate backend remediation progress tracking notes.
22. [`archive/Admin Services Bug Fixes & Improvements.md`](archive/Admin%20Services%20Bug%20Fixes%20%26%20Improvements.md) — Admin services controller fixes and service catalog optimization plan.
23. [`archive/Modules Enhancements & Bug Fixes Plan.md`](archive/Modules%20Enhancements%20%26%20Bug%20Fixes%20Plan.md) — Client and admin module bug fixes and enhancement specifications.

### 8.4 Historical Audit Reports & Visual Assessments
24. [`archive/SMM_PANEL_AUDIT_2026-07-11.md`](archive/SMM_PANEL_AUDIT_2026-07-11.md) — Baseline SMM panel audit report (July 2026).
25. [`archive/BUILDER_AUDIT_AND_IMPROVEMENTS.md`](archive/BUILDER_AUDIT_AND_IMPROVEMENTS.md) — Early audit report of Theme Builder code quality and usability issues.
26. [`archive/BUILDER_EDIT_PANEL_REDESIGN.md`](archive/BUILDER_EDIT_PANEL_REDESIGN.md) — Visual assessment and redesign proposal for builder inspector panels.
27. [`archive/BUILDER_PRODUCTION_READINESS_REPORT.md`](archive/BUILDER_PRODUCTION_READINESS_REPORT.md) — Early production-readiness assessment of Theme Builder.
28. [`archive/BUILDER_UIUX_REDESIGN_RECOMMENDATIONS.md`](archive/BUILDER_UIUX_REDESIGN_RECOMMENDATIONS.md) — Early UI/UX recommendations for builder controls.
29. [`archive/BUILDER_UIUX_ROUND3_VISUAL_FUNCTIONAL.md`](archive/BUILDER_UIUX_ROUND3_VISUAL_FUNCTIONAL.md) — Round 3 visual and functional assessment notes.

---

## 9. Documentation Maintenance Rules

To keep the documentation clean, reliable, and up to date:
1. **No Markdown Clutter at Root**: All future documentation, implementation plans, or design specs must be created within the appropriate `docs/` subdirectory. Only `PRODUCTION_READINESS_REPORT.md` and `README.md` belong in the workspace root.
2. **Relative Link Integrity**: Always use relative paths when linking between documents. When moving or resizing a document, run a workspace-wide search to update cross-references.
3. **Historical Archiving Discipline**: Once an implementation plan has been completely executed or superseded, move it to `docs/archive/` and update its entry in this index. Never delete historical plans without an explicit forensic audit.
4. **Co-located QA Protocols**: Test checklists that belong directly to automated test suites reside in `tests/` and are cross-referenced in Section 6 above.

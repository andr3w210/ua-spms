# AGENTS.md - UA-SPMS (University of Antique Supply and Property Management System)

Laravel 13 / PHP 8.3 / MySQL (XAMPP) system that must follow COA and Government Accounting
Manual (GAM) rules. Operated strictly by the Supply Office. Read README.md first.

## Stack
Laravel, Breeze (Blade), Tailwind, Alpine, spatie/laravel-permission, spatie/laravel-activitylog,
maatwebsite/excel. DB: MySQL on XAMPP (127.0.0.1:3306, db `ua_spms`); tests also run on SQLite
(MySQL-only tests are skipped there). Add dompdf and simple-qrcode when Stage 8 starts.

## Core concept
ALL supply and property data enters through uploaded Purchase Orders (PO). Flow:
PO upload -> preview/classify -> confirm -> IAR (partial deliveries) -> Supplies (FIFO stock),
Semi-Expendable, or PPE -> issue (RIS / ICS / PAR) -> transfer, return, loss, disposal.

## Status
- Done: Stage 1 scaffold/schema, 2 master data + settings, 3 PO import, 4 IAR/RIS/stock/Stock Card/
  SLC/RSMI/RPCI, 5 semi-expendable (ICS, registry, counts), 6 PPE (PAR, RRPPE, PTR, PPELC,
  RPCPPE, straight-line depreciation with monthly `ppe:depreciate`).
- Role cleanup: Accounting is OUT of scope for now but planned later. It must be DORMANT behind
  `SPMS_ACCOUNTING_ENABLED` (default false) with role groups centralized in App\Support\Roles.
  Do not delete the "Accounting Staff" role or the "Accounting Office" office.
  Check `git log` to confirm this was applied; if not, do it first.
- Next: Stage 7 (RLSDDP, IIRUP, WMR, disposal workflow), Stage 8 (PDF/Excel exports matching COA
  forms, QR labels, PO register, traceability, dashboard), Stage 9 (test review, backup command,
  security hardening, deployment guide).

## Architecture conventions
- Business logic in app/Services (IarService, RisService, StockService, DepreciationService, ...);
  controllers stay thin. Form Requests for validation, Policies for authorization.
- Every stock or ownership change runs in a DB transaction with lockForUpdate in a consistent order.
- Money and quantities use bcmath strings, never floats.
- Document numbers come only from DocumentNumberService (sequential, yearly, transaction-only).
- Posted documents are immutable. Corrections use reversal documents (DocumentReversalService).
  Immutability is enforced in models (ProtectsDocumentRecords) AND MySQL triggers (new tables
  must add triggers in the same migration pattern).
- Custody history (property_assignments) is append-only. No hard deletes; soft deletes only.
- Every state change writes an activity log row attributed to the user. WorkflowAuditTest checks this.
- Separation of duties: preparer, reviewer, approver, and issuer must be different users.
- Role names are never hardcoded in policies or views; use App\Support\Roles.

## Roles
Admin, Supply Officer, Property Custodian, Approving Authority, Requesting Officer
(own office only), Department Head/Requesting Officer, Auditor (read-only).
Accounting Staff: dormant, read-only if enabled, no write/approve/depreciation rights.

## COA rules to keep enforcing
Fund Cluster, Entity Name, Responsibility Center Code on every document; stock never negative;
each semi-expendable/PPE item has one current accountable officer with full history;
thresholds and property number format come from Settings (defaults: 5,000 / 50,000;
YEAR-ACCOUNTCODE-SERIAL-LOCATION); PPE residual 5% default, useful life per category.
Open question for UA: FIFO (implemented) vs moving average costing; confirm with the University.

## Working rules
- Run `php artisan test` before every commit; run MySQL-only tests against XAMPP before releases.
- One commit per stage or sub-stage with a clear message; never commit .env, vendor, storage/app, or real PO files.
- If a stage is large, checkpoint-commit working parts, then continue in smaller steps.
- Do not redesign existing services; extend them. Follow the existing test style.
- After each stage, summarize files changed and wait for approval before the next stage.

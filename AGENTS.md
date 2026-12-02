# AGENTS.md - UA-SPMS (University of Antique Supply and Property Management System)

Laravel 13 / PHP 8.3 / MySQL (XAMPP) system that must follow COA and Government Accounting
Manual (GAM) rules. Operated strictly by the Supply Office. Read README.md first.

## Stack
Laravel, Breeze (Blade), Tailwind, Alpine, spatie/laravel-permission, spatie/laravel-activitylog,
maatwebsite/excel, and barryvdh/laravel-dompdf. DB: MySQL on XAMPP (127.0.0.1:3306, db
`ua_spms`); tests also run on SQLite (MySQL-only tests are skipped there). Add simple-qrcode
when Stage 8B starts.

## Core concept
ALL supply and property data enters through uploaded Purchase Orders (PO). Flow:
PO upload -> preview/classify -> confirm -> IAR (partial deliveries) -> Supplies (FIFO stock),
Semi-Expendable, or PPE -> issue (RIS / ICS / PAR) -> transfer, return, loss, disposal.

## Status
- Done: Stage 1 scaffold/schema, 2 master data + settings, 3 PO import, 4 IAR/RIS/stock/Stock Card/
  SLC/RSMI/RPCI, 5 semi-expendable (ICS, registry, counts), 6 PPE (PAR, RRPPE, PTR, PPELC,
  RPCPPE, straight-line depreciation with monthly `ppe:depreciate`), and Stage 8A-1 official
  supplies PDFs (IAR, RIS, Stock Card, Supplies Ledger Card, RSMI, RPCI).
- Accounting Staff is active when `SPMS_ACCOUNTING_ENABLED=true` (default in `.env.example`).
  Keep role groups centralized in App\Support\Roles. Accounting can read records and reports
  and manage PPE depreciation, but remains read-only for supplies, PO import, counts, and disposal.
  Preserve the "Accounting Staff" role and "Accounting Office" office.
- Next: Stage 7 (RLSDDP, IIRUP, WMR, disposal workflow), then after approval Stage 8A-2 official
  semi-expendable/PPE PDFs, Stage 8B exports/QR labels/PO register/traceability/dashboard, and
  Stage 9 (test review, backup command, security hardening, deployment guide). Do not start the next
  stage without approval.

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
Accounting Staff: conditional read access and depreciation management when enabled; no supply,
PO import, count, or disposal writes and no approval or issue rights.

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

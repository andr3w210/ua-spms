# UA Supply and Property Management System

Stage 6 foundation using Laravel 13, Breeze (Blade), Spatie Permission and
Spatie Activitylog. Laravel 13 requires PHP 8.3 or later.

## Local setup

1. Install Composer dependencies and run `npm install` and `npm run build`.
2. Copy `.env.example` to `.env`, generate the application key with
   `php artisan key:generate`, and configure the local MySQL password.
3. Ensure the `ua_spms` database exists and the configured user can access it.
   Do not run migrations against a shared database without checking its contents.
4. To create an initial admin, set `SPMS_ADMIN_EMAIL` and
   `SPMS_ADMIN_PASSWORD` in the local `.env`, then run `php artisan migrate`
   and `php artisan db:seed`. Remove the password from `.env` afterwards.
   Seeding will not promote an existing non-admin user.
5. Run `php artisan serve` or configure XAMPP to serve the `public` directory.
   For development assets, run `npm run dev`.

The office and UACS entries in the seeder are examples and must be checked
against the university's actual master data and current chart of accounts. The
sample college names are drawn from the [University of Antique website](https://antiquespride.edu.ph/).
Responsibility-center codes must be entered from the university's records. The
sample account titles follow COA's [GAM account descriptions](https://www.coa.gov.ph/wp-content/uploads/abc-help/gam_3/3main.htm)
and [property account descriptions](https://coa.gov.ph/wp-content/uploads/ABC-Help/GAM_3/7pro.htm);
they are not a substitute for the applicable current chart.
Existing seeded values are not overwritten on subsequent runs.

## Status and limitations

This is a foundation, not a production-ready or COA-certified system. Public registration is disabled;
an administrator-facing account-creation screen has not yet been implemented.

The Accounting Staff role is active when `SPMS_ACCOUNTING_ENABLED=true` (the
provided `.env.example` enables it). When enabled, Accounting Staff can view
records and reports and can activate PPE depreciation, reverse depreciation
entries, and serve as the configured depreciation scheduler actor. They remain
read-only for IAR, RIS issuance, physical counts, PO entry/import, and loss or
disposal workflows; they cannot approve or issue documents. When disabled,
Accounting Staff is hidden from account pickers and has no application access.
Refresh Laravel's configuration cache after changing the flag. Spatie's
automatic permission-to-Gate hook is disabled so stored permissions cannot
bypass role-based policies; role and permission history is retained.

Campuses, offices, employees, suppliers, funds, UACS accounts, units and
categories can be managed from the sidebar. Admin, Supply Officer and Property
Custodian can create, edit and archive master data; other named roles can view
it. Only Admin can link employees to user accounts or change settings. Archives
are soft deletes, and active dependent master data blocks archiving its parent.

POs can be entered manually or uploaded, reviewed, and confirmed by Admin or
Supply Officer. Uploaded originals are stored privately with a SHA-256 hash.
Confirmed PO numbers and file hashes must be unique. Preview uploads are
temporary; run Laravel's scheduler to purge abandoned previews after 24 hours,
or run `php artisan po:purge-previews`. Admin, Supply Officer and Property
Custodian can maintain category/UACS classification mappings in master data.
Existing IAR links are nullable to preserve legacy data; new IARs and posting
require PO links. The Stage 4 migration stops if existing posted PO receipts
need reconciliation; historical receipt movements and FIFO allocations without
recorded values also require reconciliation before they can be used in a ledger
or new issue.

## Supplies workflow

Admin and Supply Officer can create and advance IARs. Requesting Officers can
create and submit RIS documents for their linked employee's active office;
Admin and Supply Officer can also create and submit them. Only an Approving
Authority can approve an RIS, and only a Supply Officer can issue it. Approver
and issuer must be different users, each linked to the employee selected as
their respective signatory. An approved legacy RIS without a recorded
approving user cannot be issued and requires review and correction. Admin and
Supply Officer can reverse IARs and RIS documents with a reason. Named reader
roles can view them and the reports; Auditor is read-only. Count and property
permissions are unchanged. IARs are created from pending PO lines, progress through
draft, inspection and acceptance, and update PO balances when posted. Supply
lines create stock receipts. Semi-expendable and PPE lines create one property
record per whole unit with the IAR receiver as the initial custodian.
Previously posted PPE lines without records can be reconciled from the IAR
screen with a current custodian, date and reason. Partially populated lines
require manual review.

RIS issuance may be partial; the difference between requested and issued
quantity is the shortfall. Stock is segregated by item and fund. Issues use
FIFO receipt lots and centavo-valued allocations. Fractional partial receipts
use cumulative PO-line rounding; issues use cumulative lot-value rounding, so
fully received PO lines and fully issued lots conserve their centavo values.
UA must verify FIFO against its applicable accounting policy.

Conflicting backdated movements are rejected. Reversals are separate posted
documents: an IAR cannot be reversed while its receipts have active dependent
issues. Later receipts for a PO line and later issues for an item must be
reversed before earlier ones to preserve valuation. A physical count records
the book balance and variance; an
approved shortage consumes FIFO lots, while a surplus requires a documented
unit cost and valuation basis. Counts must be repeated if stock changes before
approval. These approved surplus adjustments are the exception to PO-sourced
stock entry.

Stock Card, Supplies Ledger Card, RSMI and RPCI screens remain working data
views. Their Stage 8A-1 Print PDF routes render the COA Appendix 58, 57, 64 and
66 layouts; IAR and RIS PDFs render Appendices 62 and 63. PDF generation is
read-only and audited. Fields without corresponding stored data print blank,
and selected names under signature lines are not electronic signatures. Stage 8B adds audited
Excel exports and QR labels.

## Semi-expendable property

Posting an IAR creates one property record per received whole unit, initially
assigned to the IAR receiver. The property number uses the configured SEMI
format and a transaction-protected annual sequence. For previously posted
IARs, an authorized user can reconcile missing semi-expendable lines from the
IAR screen by selecting the current custodian, date and reason. Partially
populated lines must be reviewed rather than silently reconciled.

ICS and RRSP post immediately and require different current and receiving
custodians. The RRSP recipient becomes the new accountable custodian. Custody
is append-only: the assignment with the highest ID is current; prior rows are
never ended or overwritten. A custody document can be reversed by a separate
posted document only when there is no later custody or count activity, and
the prior custodian is active. The reversal appends an assignment rather than
erasing history. IAR reversal is blocked after custody or count activity.
These safeguards are conservative; a subsequent reversal does not erase the
intervening history. ICS/RRSP documents currently support at most 250 items.

The RegSPI screen is a filterable issuance, return and reversal history, not an
official COA form. RPCSP counts cover all currently available or issued
semi-expendable property for the selected office and fund. Missing items are
reported for investigation without changing custody or status. A count is
rejected if custody or the inventory scope changed since the form was loaded;
custody changes cannot be backdated before a posted count. Posted counts are
immutable; reverse an incorrect count with a separate document and create a
new count. Reversed counts remain part of the history and retain the same
conservative restrictions on backdating and earlier reversals. Official layouts
remain to be implemented. Operational procedures and form content must be verified
against the university's applicable COA/GAM requirements.

## PPE workflow

The PPE screens provide a property card, ledger data view and filterable
custody registry. Admin, Supply Officer and Property Custodian can post PAR,
RRPPE and PTR documents. A PTR can change the custodian, the office, or both;
custody changes and reversals append assignments. Reader roles, including
Auditor, can view but not change property. The PPE ledger displays cost,
posted depreciation and reversals, accumulated depreciation and carrying amount.

RPCPPE covers the currently available or issued PPE in a selected fund and
office. A preparer creates and submits a count; a different user with the
Approving Authority role and a linked active employee approves it. The
approver must also differ from the employee who counted the items. Approval
is rejected if inventory or custody changed since the count.

An approved missing item is marked `missing` for investigation and cannot
be issued or transferred. Custody and carrying value remain unchanged: this
is not a loss declaration, derecognition or relief from accountability. To
restore an item, reverse the adjustment with a reason; reversal is blocked
by subsequent property or count activity. Unrecorded assets may be entered
as count surpluses using an existing property item, known acquisition date,
custodian, valuation basis and evidence. Approval creates individually
numbered property records without inventing a PO. Reversing an untouched
surplus adjustment marks its records reversed without deleting their history.
UA must verify the supporting documentation, valuation and accounting
treatment before use. These screens are data views, not official COA forms,
and they do not post accounting journal entries.

## Loss, disposal and waste workflows

Admin, Supply Officer and Property Custodian can prepare and submit RLSDDP loss or
damage reports. An Approving Authority approves each report and must be a different
user from its preparer. Admin alone records or reverses accountability relief, with
an authority reference. Relief is separate from declaring a loss and does not erase
custody or report history. Reversal is blocked when later property activity exists.

Admin, Supply Officer and Property Custodian can prepare and submit IIRUP disposal
reports, including the inspection committee and findings. A different eligible
Supply Office user reviews the report, then an Approving Authority who differs from
both preparer and reviewer approves it. Approval ends custody and records the
carrying amount. A posted disposal can be reversed only when no later property or
count activity prevents it.

Admin, Supply Officer and Property Custodian can prepare, submit and reverse a WMR
for unserviceable supplies. A different Approving Authority approves it; approval
issues available stock using FIFO, and reversal restores stock through a reversal
document. These workflows record operational and custody changes, not accounting
journal entries. Verify forms, evidence and approval procedures against UA policy
and current COA/GAM requirements before operational use.

`SPMS_ACCOUNTING_ENABLED` defaults to `false` in `.env.example`. Set it to `true`
and refresh Laravel's configuration cache to enable Accounting Staff read access and
depreciation management. Accounting Staff cannot prepare, review, approve or reverse
loss, disposal or WMR workflows.

### PPE depreciation

Back up and review the database before applying the Stage 6 migrations; do not
run migrations against a shared database without authorization. Set a positive
useful life in months for each applicable property category. An Admin or
Supply Officer or Property Custodian records the actual available-for-use date on each PPE
card. Activation snapshots that category's life and the configured residual
percentage (default 5%) for the asset; later settings changes do not change
activated estimates. Estimate changes require a reviewed adjustment workflow,
which is not yet implemented. Assets not activated are reported but not posted.

In Settings, an Admin selects the scheduler actor: an Admin, Supply Officer or Property Custodian
user linked to an active employee. Configure the Laravel scheduler to invoke
`php artisan schedule:run` every minute on the host. Depreciation is scheduled
on the first day of each month at 01:00 Asia/Manila for the previous completed
month. `php artisan ppe:depreciate 2025-01` posts through a specified completed
month; omitting the period uses the previous month. Posting catches up in order,
is idempotent and uses the COA 15th-day convention: availability by the 15th
starts that month, otherwise the following month. Disposed, lost and reversed
assets are skipped; `missing` remains depreciable pending investigation.
Historical custody and document metadata must be verifiable, or the transaction
fails for review. A failed asset rolls back the run, except that blocked reversed
periods are reported while unrelated successful postings are retained.

Admin, Supply Officer or Property Custodian may reverse entries from the PPE card with a reason,
starting with the latest period. Reversed periods are not automatically reposted:
the command reports them and returns failure. After review, an authorized
operator with restricted host access may explicitly run
`php artisan ppe:depreciate 2025-01 --repost-reversed`; the configured actor
is recorded as the causer. This option reposts all eligible reversed periods
encountered through the selected month, so review the affected assets first.
The period-filtered schedule compares formula estimates to posted entries and
reversals; estimates are not journal entries. Existing legacy entries or
inconsistent histories require reconciliation rather than automatic repair.
Accounting treatment, dates, useful lives and residual values must be confirmed
against current COA guidance and university policy before operational use.
When another eligible user with an active employee record exists, the reversing
user must differ from both the original poster and the activation user. Legacy
activation records without identifiable audit history require reconciliation
before reversal.

### PO spreadsheet convention

The importer accepts `.xls`, `.xlsx`, or `.csv` up to 2 MB, using the supplied
blank COA Appendix 61 layout. Because no completed spreadsheet was available,
the following filling convention is required and should be checked with UA
before operational use. The PO entry page provides a sample CSV.

- Use one sheet. Keep the six column labels in row 15: `Stock/ Property No.`,
  `Unit`, `Description`, `Quantity`, `Unit Cost`, and `Amount`.
- Enter the value after the label and colon in the same cell: supplier in A7,
  PO number in D7 (`P.O. No.: ...`), PO date in D8, procurement mode in D9,
  delivery place in A13, and delivery date in A14. Use `YYYY-MM-DD` dates.
- Enter item values in columns A-F starting at row 16. Keep `(Total Amount in
  Words)` in column A immediately after the item area, and `Fund Cluster: ...`
  in column A 13 rows after that footer. Preserve the form layout.
- Use numeric values rather than formulas for quantities and amounts. Up to
  three decimal places are supported for quantity and two for monetary values.
  Supply-versus-property, the category and UACS must be reviewed in the preview.
  Property quantities must be whole numbers. Unknown suppliers and units can be
  entered in the preview and are created only on confirmation.
- Preview files are stored under the private local disk, not the public web
  directory. Configure the Laravel scheduler and protect backups accordingly.

The intended per-item thresholds are low-value semi-expendable up to and
including PHP 5,000, high-value above PHP 5,000 and below PHP 50,000, and PPE
at PHP 50,000 or more. Supply-versus-property is determined by the approved
category/account mapping, subject to an authorized override. Automatic
classification and the whole-unit requirement are enforced at PO confirmation;
an override is recorded and must be reviewed for compliance. Annual numbering
uses separate SEMI and PPE sequences, with permanent assigned numbers.
The settings seeder preserves existing settings; old
`semi_expendable_high_value_min` and `property_number_format` keys from the
earlier foundation are retained but are not the new approved defaults.

The IAR, RIS and count workflows use transactions and lock the fund and item
rows during stock changes. A MySQL migration adds triggers against updates and
deletes of posted documents and their document lines, and against changes to
stock movements, allocations and custody assignments. SQLite skips these
triggers; the isolated MySQL tests exercise them. These database guards do not
protect against users who can drop or alter triggers. Model guards also protect posted documents and their
lines and prevent deletion of stock movements and allocations. Eloquent bulk
queries, quiet operations and direct SQL bypass model events and must not be
used to change these records. Property records cannot be force-deleted through
their models, and custody history is append-only. Traceability and dashboard work still require
implementation and verification against applicable COA/GAM requirements.

Activity logging records model state changes with the acting user and before
and after values, excluding passwords and remember tokens. Workflow services
that accept a user propagate that actor through their transactions; direct
stock changes require an authenticated or explicitly scoped audit actor.
Bulk query updates/deletes and role assignment are not automatically audited
by model hooks. A retention policy is still required.

Run the isolated SQLite tests with `php artisan test`. The simultaneous-issue
test is skipped unless explicitly enabled against a separately created,
disposable MySQL database named `ua_spms_test_` followed by 16 hexadecimal
characters; never run it against `ua_spms`.

## Stage 8A property, loss, and disposal PDFs

Property document show pages print ICS (Appendix 59), PAR (Appendix 71), PTR (Appendix 76), RRSP (Annex A.6), and RRPPE. Property Card (Appendix 69) and PPELC print from an authorized property record; RPCSP, RPCPPE (Appendix 73), and RegSPI print count or registry data. RegSPI uses the same fund, office, and date filters as its on-screen registry. RLSDDP (Appendix 75), IIRUP (Appendix 74), and WMR (Appendix 65) print from their show pages. Requesting Officers can print only records for their own office. Each print uses stored values, writes a PDF activity log row, and leaves business records unchanged. Draft and reversed documents show their status watermark. Set `SPMS_ACCOUNTING_ENABLED=true` in `.env` to enable Accounting Staff read access and depreciation actions.

## Stage 8B exports and QR labels

Export Excel buttons are available beside the PDF actions for Stock Card, Supplies Ledger Card,
RSMI, RPCI, RegSPI, RPCSP, PPELC, RPCPPE and the depreciation schedule. They use the report data
and filters shown on screen, include entity, fund cluster, period and export audit details, and
write an activity log row. Numeric quantities and amounts are numeric spreadsheet cells. Text
beginning with `=`, `+`, `-` or `@` is escaped to prevent formula injection. Requesting Officers
are restricted to their own office where reports have an office scope; global stock, issue and
schedule exports are not available to them.

The authenticated Property QR Labels page prints one label or a filtered batch for PPE and
semi-expendable records. Each QR points to a protected record page and requires login plus the
usual view policy. Admin configures label size (50×25, 70×35 or 100×50 mm) in Settings. Printing
records an activity log entry and does not change property data.

### Blank fields for Supply Office review

The official forms have fields that this application does not store. These remain blank and should be reviewed with the Supply Office:

- **ICS:** entity name when absent on the source, received-from signature, signature images, and signer dates.
- **PAR:** entity name when absent, signature images, and signer dates.
- **PTR:** transfer category, item condition, transfer reason, approval name when no signatory is stored, signature images, and signer dates.
- **RRSP:** return-specific remarks, signature images, and signer dates.
- **RRPPE:** no official blank was available in `docs/forms`; return-specific reference/reason, signature images, and signer dates are not stored.
- **RLSDDP:** police-notified choice, police station/date, government ID details, notary identity and document/page/book/series fields, signature images, and dates.
- **IIRUP:** accumulated impairment, sale receipt number/amount, witness, and signature dates. Carrying amount is blank unless recorded on the disposal item; it is not estimated.
- **WMR:** sale receipt number/date/amount, disposal method checkboxes, inspection officer, witness, and inspection certificate signatures.
- **Property Card:** entity name when no linked source document stores it, per-event quantities beyond the one-record-per-property custody history, and transaction values beyond acquisition cost (which is printed once).
- **PPELC:** entity name when no linked source document stores it, impairment, and ledger fields beyond stored depreciation entries. Residual value and carrying amount per depreciation period are calculated from stored values. No official PPELC blank was available in `docs/forms`.
- **RPCSP and RPCPPE:** accountable officer designation and assumption date, shortage/overage value, and COA representative identity/signature/date.
- **RegSPI:** re-issued/disposed quantities and remarks not represented in ICS/RRSP data. ICS issuance and RRSP return quantities are shown from the one-property-per-record event history; RRSP rows are marked Returned.

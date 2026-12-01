# UA Supply and Property Management System

Stage 3 foundation using Laravel 13, Breeze (Blade), Spatie Permission and
Spatie Activitylog. Laravel 13 requires PHP 8.3 or later.
Stage 4 is in progress: the transactional document-number generator is not
yet connected to IAR or RIS workflows.
The selected design uses FIFO, allows partial PO deliveries, defers property
receipts, and rejects backdated movements that conflict with later movements
for the same item and fund. IAR reversals must wait until dependent issues
are reversed. FIFO's suitability for UA must still be verified against the
applicable accounting policy.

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

This is a foundation, not a production-ready or COA-certified system. The
operational module entries in the sidebar are placeholders. Public registration is disabled;
an administrator-facing account-creation screen has not yet been implemented.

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
Existing IAR links are nullable to preserve legacy data; later posting logic
must require a PO link.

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
will use separate SEMI and PPE sequences, with permanent assigned numbers.
The settings seeder preserves existing settings; old
`semi_expendable_high_value_min` and `property_number_format` keys from the
earlier foundation are retained but are not the new approved defaults.

The schema captures document metadata, signatories, stock movements, and
custody history, but does **not** yet enforce posting immutability, nonnegative
stock, current custody, signatory completeness, safe concurrent movements, or
prohibition of hard deletion. Soft deletes alone do not prohibit force deletion.
Operational authorization policies, transaction services, operational screens, approvals,
reports and official COA print layouts remain to be implemented and verified
against applicable COA/GAM requirements.

Activity logging is configured for Eloquent model events, excluding user
passwords and remember tokens. Bulk query updates/deletes and role assignment
are not automatically audited by these model hooks; transaction-specific audit
events and a retention policy are still required.

Run the isolated SQLite tests with `php artisan test`.

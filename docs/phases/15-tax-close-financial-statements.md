# Phase 15 — Sales Tax, 1099, Expenses, Recurring Entries, Period Close & Financial Statements

**Milestone:** M4 – Accounting & E-Commerce
**Depends on:** 03 (resale certificates), 09–14
**Unblocks:** 18 (go-live accounting), CPA handover
**Workflow reference:** Workflow 12 — *Daily and month-end accounting close* (month-end, year-end); Requirements §8 (sales tax, 1099, expenses, recurring/reversing, fixed assets & loans, payroll entry, owner's equity, financial statements, CPA access)

---

## 1. Goal

- **Sales tax** by ship-to state and local jurisdiction; taxable/exempt product categories; resale-certificate exemption with expiry; tax-liability report per jurisdiction for filing; tax-rate service integration (Avalara/TaxJar) with manual-rate fallback.
- **1099**: W-9 on file, year-end totals of payments per 1099-eligible vendor (cash/check/ACH only — card payments excluded per IRS rules).
- **Expenses**: simple expense entry by category with receipt attachment.
- **Recurring & reversing entries**: rent, accruals, prepaid amortization, loan payments, depreciation from CPA schedule — posted on schedule; accruals reverse next period.
- **Fixed assets & loans** simple register (no depreciation engine — CPA schedule posted via recurring JE).
- **Payroll entry**: summary journal per pay run, typed or imported (payroll provider CSV).
- **Owner's equity**: contributions, distributions; net income closed to retained earnings at year-end.
- **Month-end and year-end close** checklists, period lock, Owner approval of statements.
- **Financial statements** (US GAAP format): balance sheet (classified, comparative), income statement (month/quarter/year), cash flows (indirect), changes in owner's equity, P&L by channel and stock type, sub-ledger reconciliations, trial balance, GL detail, journal report; Excel/PDF; full ledger export for CPA.
- Retain all transactions and audit logs ≥ 7 years.

---

## 2. Workflows

### 2.1 Sales tax at order time (used by Phases 09, 10, 16)
1. `TaxService::quote(TaxRequest)` with ship-from warehouse, ship-to address (or counter address for POS/Will Call), customer exemption, lines (amount, tax category).
2. Customer with **valid resale certificate** for the ship-to state → exempt (certificate id stored on order); expired → taxed (Phase 03 rule).
3. Provider mode (`TaxProvider::Avalara|TaxJar|Manual`): external API returns jurisdiction breakdown; manual mode uses `tax_rates` by ZIP/jurisdiction.
4. On invoice/credit memo the tax lines are **committed** (`tax_transactions`) per jurisdiction — the source of the liability report and, if provider mode, sent as committed transactions.

### 2.2 Sales-tax filing (month-end step 6)
1. **Accountant** runs *Sales-tax liability* report for the period: per jurisdiction — gross sales, exempt sales (resale, by certificate), taxable sales, tax collected, credit memos.
2. Prepares the filing (external portal / provider autofile), records a `tax_filing` (period, jurisdiction, amount, filed on, confirmation no.); payment recorded as a bill/payment to the tax authority vendor (Dr Sales tax payable / Cr Bank).
3. *Accounting deadline* alert before each filing due date (per jurisdiction frequency).

### 2.3 Expense entry
1. **Accountant** creates expense: date, payee (vendor or free text), category (expense account), amount, paid from (bank / cash / company card), memo, receipt photo/PDF, channel tag optional.
2. Post → Dr Expense / Cr Bank|Card liability.

### 2.4 Recurring & reversing entries
1. **Accountant** defines a recurring template: type (journal / bill), frequency (monthly, quarterly, yearly, custom day), start/end, lines, auto-post or create-draft, auto-reverse next period flag (accruals).
2. Scheduler job creates/posts entries on schedule; reversing entries posted on day 1 of next period (Phase 13 `AutoReverseEntries`).

### 2.5 Payroll entry
- **Accountant** imports the provider's pay-run summary CSV (mapping: gross wages, employer taxes, deductions, net pay, by department/channel) or types it → one summary JE (Dr Wages, Dr Payroll tax expense / Cr Payroll liabilities, Cr Bank).

### 2.6 Month-end close (Workflow 12)
A **period close checklist** (`period_closes`) is generated for each period with tasks the system checks automatically where possible:
1. Bank & card accounts reconciled (Phase 14) — auto-check each account has a completed reconciliation through period end.
2. All vendor bills entered; review **GRNI** (received-not-billed) report.
3. AR & AP aging reviewed; approved write-offs posted.
4. **Inventory valuation report vs GL** (sub-ledger reconciliation) reviewed; approved NRV write-downs of short-dated/damaged stock posted (Phase 08).
5. Recurring & adjusting entries posted (rent, accruals, prepaid).
6. Sales-tax liability report run and filing prepared.
7. Trial balance, balance sheet, income statement, cash-flow reviewed vs prior month (variance %).
8. **Owner reviews and approves the statements** (approval action on the close record).
9. **Accountant locks the period**. Later corrections go into the next open period or require Owner to reopen (`PeriodReopen` approval).

### 2.7 Year-end
1. Full stock count completed and posted (Phase 07) before the last period is locked — checklist item.
2. System produces **1099 vendor totals** (NEC/MISC boxes per vendor; exclude card/third-party network payments) and the **full ledger export** for the CPA (CSV/Excel: all journal lines with accounts, segments, sources).
3. CPA posts year-end adjusting entries (Phase 13 permission).
4. **Accountant closes the year**: closing entry moves net income to Retained earnings; fiscal year Closed; next year opened.

---

## 3. Enums

| Enum | Values |
|---|---|
| `TaxProvider` | Manual, Avalara, TaxJar |
| `TaxJurisdictionLevel` | State, County, City, Special |
| `FilingFrequency` | Monthly, Quarterly, Annual |
| `TaxFilingState` | Draft, Filed, Paid |
| `RecurringFrequency` | Weekly, Monthly, Quarterly, Yearly |
| `RecurringType` | JournalEntry, VendorBill |
| `ExpensePaidFrom` | Bank, Cash, CompanyCard |
| `FixedAssetCategory` | Equipment, Vehicle, Furniture, Computer, Leasehold, Other |
| `CloseTaskStatus` | Pending, AutoPassed, Done, Waived |
| `Form1099Box` | Nec1, Misc1Rents, Misc3Other, … |

---

## 4. Migrations

```text
tax_jurisdictions
  id, code unique, name, level, state(2), parent_id nullable, filing_frequency, liability_account_id -> accounts,
  authority_vendor_id nullable -> vendors, has_nexus boolean, nexus_since date nullable, is_active

tax_rates                   (manual mode)
  id, tax_jurisdiction_id, zip nullable, tax_category_id nullable, rate_percent decimal(9,6),
  effective_from, effective_to nullable

tax_transactions
  id, taxable_type/taxable_id morphs (invoice, credit_memo, pos sale), document_date,
  tax_jurisdiction_id, taxable_amount_cents, exempt_amount_cents, tax_cents (signed),
  exemption_reason nullable, resale_certificate_id nullable, provider_ref nullable, committed_at

tax_filings
  id, tax_jurisdiction_id, period_start, period_end, gross_sales_cents, exempt_sales_cents,
  taxable_sales_cents, tax_due_cents, state, filed_on nullable, confirmation_number nullable,
  vendor_bill_id nullable, filed_by nullable, timestamps

expenses
  id, number unique (EXP-…), expense_date, vendor_id nullable, payee_name nullable,
  account_id -> accounts, amount_cents, tax_cents default 0, paid_from (ExpensePaidFrom),
  bank_account_id nullable, channel nullable, memo, created_by, voided_at nullable, timestamps
  (receipt via media)

recurring_entries
  id, name, type (RecurringType), frequency, interval integer default 1, day_of_month nullable,
  starts_on, ends_on nullable, next_run_on, auto_post boolean, auto_reverse boolean,
  vendor_id nullable (bills), template json (lines), last_run_on nullable, is_active, created_by, timestamps

fixed_assets
  id, tag unique, name, category, acquired_on, cost_cents, account_id (asset), accumulated_account_id,
  depreciation_expense_account_id, recurring_entry_id nullable (CPA schedule), disposed_on nullable,
  disposal_proceeds_cents nullable, notes, timestamps

loans
  id, name, lender, principal_cents, interest_rate decimal(7,4), start_date, term_months,
  liability_account_id, interest_account_id, recurring_entry_id nullable, balance_cents, timestamps

payroll_imports
  id, pay_date, period_start, period_end, provider, source_file nullable, totals json,
  journal_entry_id nullable, imported_by, timestamps

equity_transactions
  id, type (contribution|distribution), date, amount_cents, bank_account_id, memo, journal_entry_id, created_by

period_closes
  id, fiscal_period_id unique, state (open|in_review|approved|locked),
  approved_by nullable, approved_at nullable, locked_by nullable, locked_at nullable, notes
period_close_tasks
  id, period_close_id cascade, key, label, status (CloseTaskStatus), auto_check_result json nullable,
  completed_by nullable, completed_at nullable, note nullable

form_1099_totals            (generated per year)
  id, year, vendor_id, box, amount_cents, tax_id_on_file boolean, generated_at

saved_financial_reports      (optional cache of approved statements)
  id, fiscal_period_id, type, payload json, approved_by, approved_at
```

---

## 5. Models

| Model | Relations / notes |
|---|---|
| `TaxJurisdiction` | `parent()`, `rates()`, `liabilityAccount()`, `authorityVendor()`, `transactions()`, `filings()` |
| `TaxRate`, `TaxTransaction` (`taxable(): MorphTo`, `jurisdiction()`, `certificate()`), `TaxFiling` (`jurisdiction()`, `bill()`) | |
| `Expense` | HasDocumentNumber, Postable, InteractsWithMedia; `vendor()`, `account()`, `bankAccount()` |
| `RecurringEntry` | `vendor()`, `journalEntries(): HasMany`, `bills()`; `dueToRun()` scope |
| `FixedAsset` | `account()`, `recurringEntry()` |
| `Loan` | `liabilityAccount()`, `recurringEntry()` |
| `PayrollImport` | Postable |
| `EquityTransaction` | Postable; `bankAccount()` |
| `PeriodClose` | HasApprovals; `period()`, `tasks()` |
| `PeriodCloseTask` | `periodClose()` |
| `Form1099Total` | `vendor()` |

---

## 6. Services / actions / jobs

| Class | Responsibility |
|---|---|
| `Services\Tax\TaxService` + `Contracts\TaxRateProvider` → `ManualTaxProvider`, `AvalaraProvider`, `TaxJarProvider` | quote, commit, void; exemption handling |
| `Actions\Tax\CommitDocumentTax` | Listener on InvoiceIssued / CreditMemoIssued / PosSaleCompleted |
| `Reports\SalesTaxLiabilityReport` | Per jurisdiction & period |
| `Actions\Tax\RecordTaxFiling` | + bill to authority |
| `Actions\Expenses\RecordExpense` |
| `Jobs\RunRecurringEntries` (daily) |
| `Actions\Payroll\ImportPayrollSummary` | CSV mapping → JE |
| `Actions\Equity\RecordEquityTransaction` |
| `Actions\Close\OpenPeriodClose` / `RunAutoChecks` / `ApproveStatements` (Owner) / `LockPeriod` / `RequestReopen` |
| `Actions\Close\CloseFiscalYear` | Closing entry → retained earnings; new year |
| `Actions\Tax\Generate1099Totals` | Sum vendor payments (excluding card) for eligible vendors |
| `Exports\FullLedgerExport` | CPA package (CSV/XLSX + TB + statements PDF) |
| `Reports\Financial\BalanceSheet`, `IncomeStatement`, `CashFlowIndirect`, `ChangesInEquity`, `SegmentProfitAndLoss`, `TrialBalance`, `GeneralLedgerDetail`, `JournalReport`, `SubledgerReconciliation` (AR/AP/Inventory vs GL) | Built from `account_balances` + `journal_lines`; comparative periods |

### Cash-flow (indirect) mapping
Accounts carry a `cash_flow_category` (operating / investing / financing / cash) column (add to `accounts`): net income + non-cash (depreciation, write-downs) ± changes in working-capital accounts (AR, inventory, prepaid, AP, accrued, tax payable, deposits) → operating; fixed assets → investing; loans & equity → financing.

---

## 7. Filament (group *Accounting*)

- **`TaxJurisdictionResource`** — code, level, state, nexus flags, filing frequency, liability account, authority vendor; RM `RatesRelationManager` (manual mode), `FilingsRelationManager`.
- **`TaxCategoryResource`** (Phase 02) — external tax code mapping.
- **`TaxFilingResource`** — create from liability report (prefilled), mark filed/paid.
- **`SalesTaxLiability` page** — period & jurisdiction filters; drill to documents; *Prepare filing* action.
- **`ExpenseResource`** — form: date, payee (vendor select or text), category (expense accounts), amount, paid from, bank/card, memo, receipt upload (`SpatieMediaLibraryFileUpload`, camera on mobile); table with category filter; `Void` (reversal).
- **`RecurringEntryResource`** — form: name, type, frequency/interval/day, dates, auto post, auto reverse, vendor (bills), **Repeater** `template.lines` → account, debit, credit, memo, segment; action `Run now`; RM `GeneratedEntriesRelationManager`.
- **`FixedAssetResource`**, **`LoanResource`** — simple registers with link to recurring JE.
- **`PayrollImportResource`** — upload CSV + mapping preset; preview JE; `Post`.
- **`EquityTransactionResource`** — contributions/distributions.
- **`PeriodCloseResource`** — one row per period: state, tasks done %; view: checklist (RM `TasksRelationManager` with auto-check results, *Mark done*, *Waive* with note), embedded statement previews; actions `RunChecks`, `SubmitForApproval`, `Approve statements` (Owner), `Lock period`, `Request reopen`.
- **`FiscalYearResource`** (Phase 13) + action `Close year` (checks all periods locked & year-end count posted).
- **Report pages** (group *Reports › Finance*): `BalanceSheet`, `IncomeStatement`, `CashFlowStatement`, `ChangesInEquity`, `ProfitAndLossBySegment` (channel × stock type), `TrialBalance`, `GeneralLedger`, `JournalReport`, `SubledgerReconciliation`, `GrniReport`, `Vendor1099Report`, `ExpensesByCategory`, `DailyCashPosition`, `ExpectedReceiptsAndPayments`. Each: date/period selector, comparative toggle (prior period / same period last year), click-through to documents, Export Excel/PDF; `FullLedgerExport` action (CPA).

---

## 8. Roles & permissions

### New permissions
```
manage_tax_jurisdictions, manage_tax_rates, view_sales_tax_report, record_tax_filing
view_any_expense, create_expense, void_expense
manage_recurring_entries, run_recurring_entries
manage_fixed_assets, manage_loans
import_payroll
record_equity_transaction
view_any_period_close, run_close_checks, approve_financial_statements (owner), lock_period (existing), request_period_reopen
close_fiscal_year
view_financial_statements, export_financial_statements, export_full_ledger
generate_1099
```

### Matrix

| Permission | owner | manager | seller | cashier | inventory | accountant | cpa |
|---|---|---|---|---|---|---|---|
| tax setup & filings | ✓ | – | – | – | – | ✓ | view |
| sales tax report | ✓ | – | – | – | – | ✓ | ✓ |
| expenses | ✓ | – | – | – | – | ✓ | view |
| recurring entries / assets / loans / payroll import | ✓ | – | – | – | – | ✓ | view |
| equity transactions | ✓ | – | – | – | – | ✓ | view |
| period close checklist | ✓ | – | – | – | – | ✓ | view |
| approve statements | ✓ | – | – | – | – | – | – |
| close fiscal year | ✓ | – | – | – | – | ✓ | – |
| financial statements view/export | ✓ | view (reports) | – | – | – | ✓ | ✓ |
| full ledger export / 1099 | ✓ | – | – | – | – | ✓ | ✓ |

---

## 9. Alerts
- *Accounting deadline*: bank reconciliation, month-end close, sales-tax filing coming due → Accountant.
- Close checklist item failing auto-check 3 days after period end → Accountant, Owner.

---

## 10. Acceptance criteria / tests
- Wholesale customer with valid resale certificate for ship-to state → zero tax, certificate recorded on invoice; expired → taxed.
- Liability report per jurisdiction ties to Sales tax payable GL balance for the period.
- 1099 totals exclude card payments and only include eligible vendors; W-9 missing flagged.
- Recurring monthly rent posts on its day; accrual auto-reverses on day 1 of next period.
- Payroll import produces one balanced summary JE.
- Balance sheet balances (Assets = Liabilities + Equity) with comparative columns; income statement by month/quarter/year; cash-flow ending cash equals cash accounts.
- P&L by channel × stock type sums to total P&L.
- Sub-ledger reconciliation shows zero difference for AR, AP, Inventory after scenario tests (any difference reported).
- Period cannot be locked before Owner approves statements; locked period refuses postings; reopen needs Owner.
- Year close moves net income to Retained earnings and opens next year.

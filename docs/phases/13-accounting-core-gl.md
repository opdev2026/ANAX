# Phase 13 — Accounting Core: Chart of Accounts, Periods, Journal Entries & Automatic Posting

**Milestone:** M4 – Accounting & E-Commerce
**Depends on:** 01; consumes events from 04–12
**Unblocks:** 14, 15, 18 (opening balances)
**Workflow reference:** Requirements §8 (general ledger, segment tracking, revenue accounts, automatic postings, audit trail, CPA access); Workflow 12 (period lock)

> **Build note:** the posting engine and default accounts are needed as soon as stock and sales documents exist. Recommended: build §4–§6 (tables + `PostingService` + default COA) **at the start of M2** behind a feature flag so receipts, adjustments, POS and invoices post from day one; the Filament accounting UI lands in M4.

---

## 1. Goal

- **Double-entry general ledger**, accrual basis, USD only, US GAAP statement format.
- US-style **chart of accounts** (assets, liabilities, equity, income, COGS, expenses) with sub-accounts.
- **Fiscal years & periods** with period lock, Owner-approved reopen, year-end close to retained earnings.
- **Manual journal entries** (Accountant; CPA for year-end adjusting entries).
- **Automatic postings** for every receipt, sale, payment, return, adjustment and write-off — no re-keying.
- **Segment tagging** of every revenue & COGS line by **channel** (Wholesale, Retail counter, Online) and **stock type** (Regular, Closeout).
- Separate revenue accounts: product sales, sales discounts, returns & allowances, delivery income.
- **Immutable** posted entries: never deleted, only voided by a reversing entry; changes in locked periods need Owner approval.
- Perpetual inventory; cost method (FIFO / weighted average) chosen once; COGS at shipment.

---

## 2. Workflow

### 2.1 Setup (once)
1. **Accountant** reviews the seeded US chart of accounts (template below), adjusts names/numbers, maps the QuickBooks COA (Phase 18).
2. **Owner/Accountant** sets fiscal year start, creates the fiscal year → system generates 12 monthly periods (Open).
3. **Accountant** fills the **posting account map** (`posting_rules`): which account each automatic posting uses (Inventory, GRNI, AR, AP, Sales by channel, COGS, Sales tax payable, Undeposited funds, Card clearing, Customer deposits, Vendor prepayments, Inventory variance, Write-off accounts by reason, Over/short, Delivery income, Discounts, Returns & allowances, Retained earnings…).
4. **Owner** confirms the inventory cost method (locked after the first receipt; CPA confirmation required).

### 2.2 Automatic posting (runtime)
1. A business action completes (e.g. `ConfirmHandover`) and fires a domain event.
2. A queued listener calls `PostingService::post(Postable $document)`.
3. The document's **Poster** class (one per document type) builds balanced journal lines using `posting_rules` and segment tags.
4. `PostingService` validates Σ debit = Σ credit, period open for the posting date (else posts to the first open period with a note, or blocks per setting), writes `journal_entries` + `journal_lines` (status Posted), links via morph `source`.
5. Voiding a document calls `PostingService::reverse($entry)` → mirrored entry dated in an open period, linked by `reverses_entry_id`.

### 2.3 Posting matrix (summary)

| Event (phase) | Debit | Credit |
|---|---|---|
| Receipt confirmed (06) | Inventory (ordered cost + est. landed cost) | GRNI; Landed-cost accrual |
| Vendor bill matched (14) | GRNI; Landed-cost accrual; PPV (diff) | AP |
| Actual landed cost (06/14) | Inventory (unsold share), COGS (sold share) | Landed-cost accrual / AP |
| Vendor deposit (05) | Vendor prepayments | Bank |
| Vendor payment (14) | AP | Bank / Credit card liability; Purchase discounts |
| Customer deposit on order (10) | Cash/Undeposited funds / Card clearing | Customer deposits (liability) |
| Invoice at shipment (11) | AR (or Customer deposits applied); | Sales – {channel}/{stock type}; Delivery income; Sales tax payable |
| | Sales discounts | (contra revenue shown separately) |
| COGS at shipment (11) | COGS – {channel}/{stock type} | Inventory |
| POS sale (10) | Undeposited funds / Card clearing | Sales – Retail counter; Sales tax payable |
| Customer payment (10/14) | Undeposited funds / Card clearing / Bank | AR |
| Bank deposit (14) | Bank | Undeposited funds |
| Card settlement (14) | Bank; Merchant fees | Card clearing |
| Credit memo (12) | Sales returns & allowances; Sales tax payable | AR / Customer credits |
| Restock on return (12) | Inventory | COGS |
| Refund (12) | Customer credits / AR | Cash / Card clearing |
| Stock adjustment / count (07) | Inventory variance / write-off (by reason) | Inventory (or reverse for gains) |
| Disposal / sample / donation (07) | Expired-stock / Samples / Donations expense | Inventory |
| NRV write-down (08) | Inventory write-down expense | Inventory (valuation allowance) |
| Shift over/short (10) | Cash over/short | Undeposited funds (or reverse) |
| Pay-out (10) | Expense (by reason) | Undeposited funds |
| Vendor return / credit (12) | AP / Vendor credits receivable | Inventory; PPV |
| Vendor rebate accrual (14) | Rebates receivable | COGS – rebates |
| Bad-debt write-off (14) | Bad-debt expense | AR |
| Returned check (14) | AR (+ fee income) | Bank |
| Year-end close (15) | Income accounts | Expense accounts; Retained earnings |

### 2.4 Manual journal entry
1. **Accountant** creates JE: date, memo, lines (account, debit/credit, segment tags, customer/vendor optional), attachments. Draft.
2. *Post* → balanced check, open period check → Posted. Auto-reversing option (accrual) → system creates reversing entry on day 1 of next period.
3. Locked period → requires `PeriodReopen` approval by Owner (Phase 15 close).
4. **CPA** may post entries of type *Year-end adjusting* only.

---

## 3. Enums

| Enum | Values |
|---|---|
| `AccountType` | Asset, Liability, Equity, Income, CostOfGoodsSold, Expense, OtherIncome, OtherExpense |
| `AccountSubtype` | Bank, Cash, AccountsReceivable, Inventory, OtherCurrentAsset, FixedAsset, AccumulatedDepreciation, OtherAsset, AccountsPayable, CreditCard, SalesTaxPayable, OtherCurrentLiability, LongTermLiability, OwnerEquity, RetainedEarnings, Sales, ContraRevenue, Cogs, OperatingExpense, … |
| `NormalBalance` | Debit, Credit |
| `FiscalPeriodState` | Open, Closing, Locked |
| `JournalEntryType` | Automatic, Manual, Adjusting, YearEndAdjusting, Reversing, Recurring, Closing, Opening |
| `JournalEntryState` | Draft, Posted, Reversed |
| `PostingKey` | Inventory, Grni, LandedCostAccrual, PurchasePriceVariance, AccountsReceivable, AccountsPayable, CustomerDeposits, VendorPrepayments, UndepositedFunds, CardClearing, SalesTaxPayable, SalesWholesale, SalesRetail, SalesOnline, SalesDiscounts, SalesReturns, DeliveryIncome, CogsWholesale, CogsRetail, CogsOnline, InventoryVariance, InventoryWriteDown, CashOverShort, MerchantFees, BadDebt, RebatesReceivable, CogsRebates, PurchaseDiscounts, RetainedEarnings, CustomerCredits, VendorCreditsReceivable, ReturnedCheckFees |
| `Segment` dims | channel (Wholesale, RetailCounter, Online), stock_type (Regular, Closeout) |

---

## 4. Migrations

```text
accounts
  id
  number                  string unique              // 1000, 1200, 4000-10 …
  name                    string
  type                    string                     // AccountType
  subtype                 string                     // AccountSubtype
  normal_balance          string
  parent_id               foreignId nullable -> accounts
  description             text nullable
  is_bank                 boolean default false      // linked bank account (Phase 14)
  is_control              boolean default false      // AR/AP/Inventory: no manual lines
  is_active               boolean default true
  is_system               boolean default false
  legacy_qbo_name         string nullable
  timestamps

fiscal_years
  id, name ('FY2027'), starts_on, ends_on, state (open|closed), closed_by nullable, closed_at nullable,
  closing_entry_id nullable, timestamps

fiscal_periods
  id, fiscal_year_id cascade, number (1..12), name ('Jan 2027'), starts_on, ends_on,
  state (FiscalPeriodState), locked_by nullable, locked_at nullable, reopened_by nullable, reopened_at nullable
  unique(fiscal_year_id, number)

posting_rules
  id, key (PostingKey) unique-with-segment, channel nullable, stock_type nullable, reason_code_id nullable,
  account_id -> accounts, description
  unique(key, channel, stock_type, reason_code_id)

journal_entries
  id
  number                  string unique              // JE-2026-000123
  type                    string                     // JournalEntryType
  state                   string                     // JournalEntryState
  entry_date              date
  fiscal_period_id        foreignId -> fiscal_periods
  memo                    string nullable
  source_type/source_id   nullableMorphs             // document that produced it
  reverses_entry_id       foreignId nullable -> journal_entries
  reversed_by_entry_id    foreignId nullable -> journal_entries
  auto_reverse_on         date nullable
  recurring_entry_id      foreignId nullable         // Phase 15
  total_cents             bigInteger                 // sum of debits
  posted_by               foreignId nullable -> users
  posted_at               datetime nullable
  created_by, timestamps
  index(entry_date), index(source_type, source_id)

journal_lines
  id
  journal_entry_id        foreignId -> journal_entries
  line_no
  account_id              foreignId -> accounts
  debit_cents             bigInteger default 0
  credit_cents            bigInteger default 0
  memo                    string nullable
  channel                 string nullable            // segment
  stock_type              string nullable            // segment
  customer_id             foreignId nullable
  vendor_id               foreignId nullable
  product_id              foreignId nullable
  warehouse_id            foreignId nullable
  tax_jurisdiction_code   string nullable
  index(account_id, journal_entry_id)
  CHECK (debit_cents = 0 OR credit_cents = 0)

account_balances           (period summary, maintained on post — fast reports)
  account_id, fiscal_period_id, channel nullable, stock_type nullable,
  debit_cents, credit_cents, primary/unique(account_id, fiscal_period_id, channel, stock_type)
```

FK back-fills: `reason_codes.gl_account_id`, `vendors.ap_account_id`, `customers.ar_account_id`.

### Seeded chart of accounts (template)
```
1000 Cash on hand · 1010 Operating bank · 1020 Payroll bank · 1050 Undeposited funds · 1060 Card clearing
1100 Accounts receivable (control) · 1150 Allowance for doubtful accounts · 1160 Rebates receivable · 1170 Vendor credits receivable
1200 Inventory (control) · 1210 Inventory valuation allowance (NRV)
1300 Vendor prepayments · 1350 Prepaid expenses
1500 Equipment · 1510 Vehicles · 1590 Accumulated depreciation
2000 Accounts payable (control) · 2050 GRNI · 2060 Landed-cost accrual
2100 Company credit card(s)
2200 Sales tax payable · 2300 Customer deposits · 2310 Customer credits · 2400 Accrued liabilities · 2500 Payroll liabilities
2700 Loans payable (long-term)
3000 Owner's equity · 3100 Owner contributions · 3200 Owner distributions · 3900 Retained earnings
4000 Sales – Wholesale · 4010 Sales – Retail counter · 4020 Sales – Online
4100 Sales discounts · 4200 Sales returns & allowances · 4300 Delivery income · 4400 Late fees / returned-check fees
5000 COGS – Wholesale · 5010 COGS – Retail · 5020 COGS – Online · 5100 Freight-in & landed cost variance
5200 Purchase price variance · 5300 Inventory variance (shrinkage) · 5310 Expired/damaged stock · 5320 Inventory write-down (NRV)
5400 Vendor rebates & allowances (contra COGS) · 5500 Purchase discounts
6000 Operating expenses (rent, utilities, wages summary, payroll taxes, insurance, vehicle, fuel, office, software, marketing,
     samples & promotion, donations, merchant fees, bank fees, bad-debt expense, cash over/short, depreciation, professional fees)
7000 Other income · 8000 Other expense (interest)
```

---

## 5. Models

### `Account`
- Casts: enums. Relations: `parent()`, `children()`, `lines(): HasMany<JournalLine>`, `balances(): HasMany<AccountBalance>`, `bankAccount(): HasOne` (Phase 14), `postingRules()`.
- Methods: `balanceAsOf(Carbon $date, array $segments = []): Money`. Scopes: `active()`, `ofType()`, `postableManually()` (not control).
### `FiscalYear` — `periods()`, `closingEntry()`.
### `FiscalPeriod` — `fiscalYear()`, `journalEntries()`; scopes `open()`, `containing(Carbon $d)`; `isLocked()`.
### `PostingRule` — `account()`, `reasonCode()`; static `accountFor(PostingKey, ?channel, ?stockType, ?reason)`.
### `JournalEntry`
- Traits: `HasDocumentNumber`, `LogsActivity`, `InteractsWithMedia`, `HasApprovals` (locked-period changes).
- Immutable once Posted (`updating` guard except reversal linkage).
- Relations: `lines(): HasMany<JournalLine>`, `period()`, `source(): MorphTo`, `reverses()`, `reversedBy()`, `poster()`, `recurringEntry()`.
### `JournalLine` — `entry()`, `account()`, `customer()`, `vendor()`, `product()`, `warehouse()`.
### Trait `Postable` — `journalEntries(): MorphMany`, `postingEntry(): MorphOne` (latest non-reversed), `isPosted()`.

---

## 6. Services

| Class | Responsibility |
|---|---|
| `Services\Accounting\PostingService` | `post(Postable)`, `postManual(JournalEntry)`, `reverse(JournalEntry, date, reason)`; balance & period validation; updates `account_balances` |
| `Services\Accounting\Posters\*` | One per document: `ReceiptPoster`, `VendorBillPoster`, `LandedCostPoster`, `VendorDepositPoster`, `VendorPaymentPoster`, `InvoicePoster` (revenue + tax + COGS), `PosSalePoster`, `CustomerPaymentPoster`, `DepositPoster`, `CardSettlementPoster`, `CreditMemoPoster`, `RefundPoster`, `StockAdjustmentPoster`, `StockCountPoster`, `DisposalPoster`, `NrvWritedownPoster`, `ShiftPoster`, `PayOutPoster`, `VendorReturnPoster`, `VendorCreditPoster`, `RebatePoster`, `BadDebtPoster`, `ReturnedCheckPoster`, `ExpensePoster`, `PayrollImportPoster`, `OpeningBalancePoster` |
| `Services\Accounting\SegmentResolver` | channel from document; stock type from lot/product |
| `Jobs\AutoReverseEntries` (daily) | Post reversing entries due |
| `Listeners\PostDocument` | Queued listener for all `*Posted`-worthy events; failures go to a *Posting exceptions* queue visible to Accountant |
| `Services\Accounting\SubledgerReconciler` | AR, AP, Inventory sub-ledger vs GL control accounts (difference reported, Phase 15) |

---

## 7. Filament (group *Accounting*)

**`AccountResource`** — tree table (parent/child indentation), number, name, type, subtype, balance (current period), active; form fields; RM `LinesRelationManager` (GL detail with running balance, filter by date/segment). Control/system accounts can't be deleted.

**`FiscalYearResource`** — create year (generates periods); RM `PeriodsRelationManager` with actions `Lock`, `Reopen` (Owner approval), shows state.

**`PostingRuleResource`** — table of keys × segment × account (`SelectColumn`); validation that every required key is mapped (header widget shows missing).

**`JournalEntryResource`**
- Form (Draft, manual types only): date, type (Manual / Adjusting / YearEndAdjusting for CPA), memo, auto-reverse date, attachments, **Repeater::relationship('lines')** (table layout) → account (excludes control accounts), debit, credit, memo, channel, stock type, customer, vendor; live totals and *difference* placeholder; Post button disabled until balanced.
- Table: number, date, type, memo, source (link), total, state, posted by. Filters: type, period, source type, account.
- Actions: `Post`, `Reverse` (reason, date), `Duplicate`, `DownloadPdf`. Automatic entries are read-only (`Reverse` only via voiding their source document).
- RM: `LinesRelationManager` (read-only after post), `ActivityRelationManager`.

**`PostingExceptions` page** — failed postings with error and *Retry* action.

**Pages**: `TrialBalance`, `GeneralLedgerDetail`, `JournalReport` (detailed in Phase 15 reporting).

---

## 8. Roles & permissions

### New permissions
```
view_any_account, create_account, update_account, export_account
view_any_fiscal_year, manage_fiscal_years, lock_period, approve_period_reopen (owner)
manage_posting_rules
view_any_journal_entry, view_journal_entry, create_journal_entry, post_journal_entry, reverse_journal_entry, export_journal_entry
create_year_end_adjusting_entry (cpa)
view_posting_exceptions, retry_posting
view_general_ledger, export_general_ledger
```

### Matrix ("Accounting" row)

| Permission | owner | manager | seller | cashier | inventory | accountant | cpa |
|---|---|---|---|---|---|---|---|
| chart of accounts manage | ✓ | – | – | – | – | ✓ | view |
| journal entries create/post/reverse | ✓ | – | – | – | – | ✓ | YE adjusting only |
| lock period | ✓ | – | – | – | – | ✓ | – |
| reopen period | ✓ | – | – | – | – | request | – |
| posting rules | ✓ | – | – | – | – | ✓ | view |
| GL / trial balance view & export | ✓ | view reports | – | – | – | ✓ | ✓ |

---

## 9. Acceptance criteria / tests
- Every Poster produces balanced entries; unit tests per Poster with fixture documents.
- Invoice posting tags revenue & COGS lines with channel and stock type; P&L by segment sums to total.
- Posted entries cannot be edited or deleted; reversal creates a mirrored, linked entry.
- Posting into a locked period is refused (or redirected per setting) and requires Owner reopen approval to change.
- Control accounts (AR, AP, Inventory) reject manual lines.
- `account_balances` equals the sum of journal lines per account/period.
- CPA can only create YearEndAdjusting entries and cannot touch sales/stock/settings.

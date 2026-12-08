# Phase 14 — Receivables, Collections, Payables, Banking & Reconciliation

**Milestone:** M4 – Accounting & E-Commerce
**Depends on:** 03, 05, 06, 10, 11, 12, 13
**Unblocks:** 15 (close, statements), 16 (online invoice payment)
**Workflow reference:** Workflow 11 — *Credit, collections and customer payments*; Workflow 2 steps 8–10 (bills, landed cost, payment); Workflow 12 daily steps 1–3 and month-end step 1

---

## 1. Goal

### Receivables
- Invoices (from Phase 11) with terms (Net 15/30), aging (current, 1–30, 31–60, 61–90, > 90), statements, credit memos, bad-debt write-off.
- Customer payments: cash, check, card, ACH, Zelle; one payment across several invoices (oldest first or customer-named); partial payments; deposits/prepayments held as liability until invoiced; unapplied credits; refunds; **returned checks** reversed with a fee.
- **Collections**: automatic reminders (before, on, after due date; Seller copied on overdue), aging worklist, call log & promise-to-pay, **automatic credit hold** when over limit or overdue beyond N days (lifts automatically), optional late fee, disputes (excluded from reminders), payment plans (instalments), bad debt with Owner approval.
- Card settlement batches and online payouts through a **clearing account**, matched to bank deposits; processing fees to expense; **chargebacks** recorded against the customer.

### Payables
- Vendor bills with **three-way match** (PO ↔ receipt ↔ bill): qty billed vs received, price billed vs ordered; mismatch → bill held in Draft, Manager notified, payable only after difference accepted or vendor credit recorded.
- Freight/duty bills linked to receipts → actual landed cost (Phase 06).
- Bill approval before payment; payment run by due date; check printing; ACH; card; partial payments; deposits applied; vendor credits applied; early-payment discounts.
- Vendor rebates, promotional allowances and price protection under distribution agreements tracked as receivables from the vendor, credited against COGS.
- AP aging; *Bill due* alerts.

### Cash & bank
- Several bank and cash accounts; company credit cards as liability accounts.
- Bank deposits from undeposited funds (cashier shifts).
- **Bank statement import** (CSV/OFX/QFX; bank-feed API ready), **bank rules** to categorize lines, matching to system transactions, **reconciliation** per account; credit-card statement reconciliation & payment from bank.

---

## 2. Workflows

### 2.1 Granting credit — Phase 03 (credit request → Owner). Until approved the customer is COD.

### 2.2 Collecting (Workflow 11)
1. **System** emails each invoice when issued (Phase 11) and a **monthly statement** of open invoices on day 1 (`statement_day` setting) to contacts with `receives_statements`.
2. **System** runs the reminder schedule daily: *N days before due*, *on due date*, then every *X* days after (template per step). The customer's Seller is CC'd on overdue notices. Disputed invoices are skipped.
3. **Accountant** works the **aging report** (buckets current, 1–30, 31–60, 61–90, > 90) and logs each call or **promise to pay** (date, amount) on the customer (collection activity). Missed promise → task/alert.
4. **System** nightly: when a customer is overdue beyond `credit_hold_overdue_days` or `balance > credit_limit`, set `credit_status = CreditHold` → *Customer on credit hold* alert (Seller, Accountant); new orders need Owner approval (Phase 09).
5. Optional **late fee**: setting-driven monthly fee invoice line (Late fees income).

### 2.3 Receiving payment (Workflow 11)
1. **Cashier** (counter, Phase 10) or **Accountant** (check by mail, ACH, Zelle, online) records the payment against the customer: method, amount, reference, deposit-to (Undeposited funds or bank).
2. **System** applies it to the **oldest invoices first**, or to the invoices the customer names (allocation **Repeater**). Part payments leave invoices **PartlyPaid**.
3. **Overpayment** stays as unapplied credit on the account (applied later). **Returned check:** Accountant marks payment Returned → allocations reversed, invoices reopened, bank fee invoice/charge added (Returned check fees), *Payment failed* alert (Accountant, Seller).
4. **Hold lifts automatically** when the account is back within terms.

Exceptions: **Dispute** → invoice Disputed with note, excluded from reminders until Manager resolves. **Payment plan** → Accountant splits overdue balance into dated instalments, each tracked like an invoice (reminders per instalment). **Bad debt** → Owner approval → write-off to bad-debt expense; customer stays on hold.

Opening AR (~$102,000, 27 overdue invoices) is imported in Phase 18 as open invoices and worked through this process from day one.

### 2.4 Vendor bill & payment (Workflow 2 steps 8–10)
1. **Accountant** enters the vendor bill: vendor, bill no., date, due date (from terms), linked PO(s) — lines prefilled from **received but unbilled** receipt lines; or expense lines (non-stock); or freight/duty lines linked to a receipt (landed cost).
2. **System three-way match** per line: qty billed ≤ qty received (tolerance), price billed vs PO price (tolerance %). Within tolerance → **Matched**. Otherwise bill stays **Draft** with exceptions, Manager notified; resolution: *Accept difference* (Manager; PPV posted) or *Record vendor credit* for the difference.
3. Cost on bill > last cost by threshold → *Vendor cost increase* alert.
4. Freight/duty lines → `ApplyActualLandedCost` (Phase 06).
5. **Bill approval** (Manager/Owner as configured) → **Approved** → posting Dr GRNI/Inventory/Expense, Cr AP.
6. **Payment run**: Accountant filters approved bills due by date, selects, system applies vendor deposits and credits, takes early-payment discount if within discount days, chooses method (check → printed with MICR template & check number sequence; ACH → NACHA file export; card → company card liability). Partial payments allowed. Bills → **Paid**.
7. PO closes when fully received and billed (Phase 05 listener).

### 2.5 Vendor rebates & allowances
- From agreement `rebate_terms`, monthly job accrues rebates (% of purchases or per unit sold) → `vendor_rebate_accruals` (Dr Rebates receivable / Cr COGS-rebates). When vendor pays or credits → settle against receivable (vendor credit or payment received).

### 2.6 Daily cash (Workflow 12 daily)
1. **Accountant** reviews each closed cashier shift and approves it (Phase 10), confirms the **bank deposit** (select undeposited payments → deposit slip → Dr Bank / Cr Undeposited funds).
2. **Accountant** matches **card settlement batches** / online payouts (imported from Stripe/Authorize.net API) to the day's card payments: gross, fees, chargebacks → net deposit (Dr Bank, Dr Merchant fees / Cr Card clearing). Chargebacks → reopen invoice / customer receivable + *Payment failed* alert.
3. **Accountant** reviews the exception list (voids, refunds, overrides, adjustments, unmatched bills) — dashboard widget (Phase 17).

### 2.7 Bank reconciliation (Workflow 12 month-end step 1)
1. **Accountant** imports a bank (or credit-card) statement file → `bank_statement_lines`.
2. **System** auto-matches lines to unreconciled GL bank transactions (amount + date window + reference); **bank rules** suggest category/payee for unmatched lines (e.g. "ADP" → Payroll expense) → *Create transaction* (expense / transfer / payment) from the line.
3. **Accountant** confirms matches, starts reconciliation with statement ending balance, ticks cleared items; difference must be 0 → *Finish* (reconciliation locked; cleared items flagged).
4. Credit card: same flow; *Pay card* from bank creates a transfer (Dr Card liability / Cr Bank).

---

## 3. Enums & states

| Enum / State | Values |
|---|---|
| `InvoiceState` (Phase 11) | Open, PartlyPaid, Paid, Overdue, Disputed, WrittenOff, Void |
| `AgingBucket` | Current, Days1To30, Days31To60, Days61To90, Over90 |
| `CollectionActivityType` | Call, Email, Note, PromiseToPay, Dispute, Reminder |
| `PaymentPlanState` | Active, Completed, Defaulted, Cancelled |
| `VendorBillState` | Draft, Matched, Approved, PartlyPaid, Paid, Void |
| `BillLineType` | Item, LandedCost, Expense |
| `MatchException` | QtyOverReceived, PriceVariance, NotReceived, NotOnPo |
| `VendorPaymentMethod` | Check, Ach, Card, Wire, Cash |
| `VendorPaymentState` | Draft, Approved, Printed, Sent, Cleared, Void |
| `BankAccountType` | Checking, Savings, Cash, CreditCard, Clearing |
| `StatementLineStatus` | Unmatched, Suggested, Matched, Created, Excluded |
| `ReconciliationState` | InProgress, Completed |
| `SettlementState` | Imported, Matched, Posted |

---

## 4. Migrations

```text
-- Receivables (invoices/payments/allocations exist from Phases 10–12)
collection_activities
  id, customer_id, invoice_id nullable, type, body text, promise_date date nullable,
  promise_amount_cents nullable, promise_kept boolean nullable, follow_up_on date nullable,
  user_id, created_at

reminder_schedules
  id, name, steps json      // [{offset_days:-3, template:'invoice_due_soon'}, {0,…}, {7,…}, {14,…}, {30,…}]
  is_default boolean

invoice_reminders
  id, invoice_id, step_index, sent_at, channel (email|sms), cc_seller boolean

payment_plans
  id, number unique (PPL-…), customer_id, state, total_cents, created_by, approved_by nullable, timestamps
payment_plan_invoices        (pivot) payment_plan_id, invoice_id
payment_plan_instalments
  id, payment_plan_id cascade, due_date, amount_cents, paid_cents default 0, state (open|paid|overdue)

bad_debt_writeoffs
  id, number unique (BDW-…), customer_id, invoice_id, amount_cents, reason, approved_by, approved_at, journal_entry_id nullable, timestamps

chargebacks
  id, payment_id, customer_id, amount_cents, fee_cents, reason, status (open|won|lost), opened_at, resolved_at nullable

-- Payables
vendor_bills
  id, number unique (BILL-…), vendor_id, vendor_invoice_number, state,
  bill_date, due_date, payment_term_id, discount_due_date nullable, discount_cents nullable,
  subtotal_cents, tax_cents, total_cents, paid_cents default 0, credited_cents default 0, balance_cents,
  has_match_exceptions boolean default false, match_summary json nullable,
  approved_by nullable, approved_at nullable, notes, created_by, voided_by, voided_at, void_reason, timestamps
  unique(vendor_id, vendor_invoice_number)

vendor_bill_purchase_order   (pivot) vendor_bill_id, purchase_order_id

vendor_bill_lines
  id, vendor_bill_id cascade, type (BillLineType),
  purchase_order_line_id nullable, receipt_line_id nullable, receipt_id nullable (landed cost target),
  product_id nullable, account_id nullable (expense), description,
  qty_base nullable, unit_cost_cents nullable, line_total_cents,
  po_unit_cost_cents nullable, qty_received_base nullable,
  price_variance_cents default 0, match_exception nullable (MatchException), exception_accepted_by nullable,
  allocation_basis nullable (landed cost), channel nullable, stock_type nullable

vendor_payments
  id, number unique (VPY-…), vendor_id, method, state, payment_date, bank_account_id,
  amount_cents, discount_taken_cents default 0, check_number nullable, ach_batch_id nullable,
  memo, approved_by nullable, created_by, voided_by, voided_at, void_reason, timestamps

vendor_payment_allocations
  id, vendor_payment_id, vendor_bill_id, amount_cents, discount_cents default 0

vendor_deposit_applications
  id, vendor_deposit_id, vendor_bill_id, amount_cents, applied_at

ach_batches
  id, number unique, bank_account_id, effective_date, file_path, total_cents, created_by, created_at

vendor_rebate_accruals
  id, distribution_agreement_id, vendor_id, period (YYYY-MM), basis_amount_cents, rate, amount_cents,
  settled_cents default 0, state (accrued|partly_settled|settled), journal_entry_id nullable, timestamps

-- Cash & bank
bank_accounts
  id, account_id -> accounts (GL), name, type (BankAccountType), institution, last4 nullable,
  routing_last4 nullable, next_check_number integer nullable, currency 'USD',
  feed_provider nullable, is_active, timestamps

bank_deposits
  id, number unique (DEP-…), bank_account_id, deposit_date, total_cents, cashier_shift_id nullable,
  created_by, journal_entry_id nullable, reconciled boolean default false, timestamps
bank_deposit_payments        (pivot) bank_deposit_id, payment_id

card_settlement_batches
  id, gateway, external_batch_id unique, settled_on, gross_cents, fees_cents, chargebacks_cents,
  refunds_cents, net_cents, bank_account_id, state (SettlementState), journal_entry_id nullable, raw json, timestamps
card_settlement_items
  id, card_settlement_batch_id cascade, payment_id nullable, refund_id nullable, chargeback_id nullable,
  gross_cents, fee_cents, net_cents, external_id

bank_statements
  id, bank_account_id, period_start, period_end, opening_balance_cents, closing_balance_cents,
  source_file, imported_by, imported_at

bank_statement_lines
  id, bank_statement_id cascade, bank_account_id, posted_on, description, reference nullable,
  amount_cents (signed), status (StatementLineStatus),
  matched_type/matched_id nullableMorphs (payment, vendor_payment, deposit, journal_line…),
  bank_rule_id nullable, created_journal_entry_id nullable

bank_rules
  id, name, priority, bank_account_id nullable, conditions json  // [{field:'description', op:'contains', value:'ADP'}]
  action json // {account_id, payee_vendor_id?, memo, channel?}
  is_active

reconciliations
  id, bank_account_id, statement_id nullable, statement_end_date, statement_ending_balance_cents,
  cleared_balance_cents, difference_cents, state, completed_by nullable, completed_at nullable, timestamps
reconciliation_items
  id, reconciliation_id cascade, journal_line_id, cleared boolean
```

---

## 5. Models

| Model | Key relations / methods |
|---|---|
| `Invoice` (ext.) | `collectionActivities()`, `reminders()`, `paymentPlans()`, `badDebtWriteoff()`, `agingBucket()` accessor, scope `overdue()`, `open()` |
| `Customer` (ext.) | `payments()`, `collectionActivities()`, `paymentPlans()`, `unappliedCredits()`, `refreshCreditStatus()`, `agingSummary()` |
| `Payment` (ext.) | `deposit()`, `settlementItem()`, `chargebacks()`; `markReturned()` |
| `CollectionActivity` | `customer()`, `invoice()`, `user()` |
| `PaymentPlan` | HasDocumentNumber; `customer()`, `invoices(): BelongsToMany`, `instalments()` |
| `BadDebtWriteoff` | HasDocumentNumber, HasApprovals, Postable; `customer()`, `invoice()` |
| `Chargeback` | `payment()`, `customer()` |
| `VendorBill` | HasDocumentNumber, HasStates, HasApprovals, Postable, InteractsWithMedia (scanned bill); `vendor()`, `purchaseOrders(): BelongsToMany`, `lines()`, `paymentAllocations()`, `depositApplications()`, `creditApplications()` (Phase 12), `landedCostAllocations()` |
| `VendorBillLine` | `bill()`, `purchaseOrderLine()`, `receiptLine()`, `receipt()`, `product()`, `account()` |
| `VendorPayment` | HasDocumentNumber, HasStates, Postable; `vendor()`, `bankAccount()`, `allocations()`, `achBatch()` |
| `VendorRebateAccrual` | Postable; `agreement()`, `vendor()` |
| `BankAccount` | `account(): BelongsTo<Account>`, `statements()`, `deposits()`, `reconciliations()`, `rules()` |
| `BankDeposit` | HasDocumentNumber, Postable; `bankAccount()`, `payments(): BelongsToMany`, `shift()` |
| `CardSettlementBatch` | Postable; `items()`, `bankAccount()` |
| `BankStatement`, `BankStatementLine` (`matched(): MorphTo`, `rule()`), `BankRule`, `Reconciliation` (`items()`), `ReconciliationItem` | |

---

## 6. Services / actions / jobs

| Class | Responsibility |
|---|---|
| `Actions\AR\RecordCustomerPayment` | Create payment; allocate (oldest-first or explicit); unapplied remainder; refresh credit status |
| `Actions\AR\ApplyCredit` | Apply unapplied payment / credit memo to invoices |
| `Actions\AR\MarkPaymentReturned` | Reverse allocations, reopen invoices, fee, alert |
| `Actions\AR\MarkInvoiceDisputed` / `ResolveDispute` |
| `Actions\AR\CreatePaymentPlan` |
| `Actions\AR\WriteOffBadDebt` | Owner approval → journal; customer stays on hold |
| `Jobs\SendInvoiceReminders` (daily), `Jobs\SendMonthlyStatements` (monthly), `Jobs\RefreshCreditHolds` (nightly), `Jobs\FlagOverdueInvoices` (nightly), `Jobs\ApplyLateFees` (monthly, optional) |
| `Services\AR\AgingService` | Buckets per customer / invoice as of date |
| `Actions\AP\CreateVendorBillFromReceipts` | Prefill unbilled receipt lines |
| `Services\AP\ThreeWayMatcher` | Exceptions per line with tolerances (`AccountingSettings`) |
| `Actions\AP\AcceptMatchException` (Manager), `ApproveVendorBill`, `VoidVendorBill` |
| `Actions\AP\CreatePaymentRun` / `ExecutePaymentRun` | Apply deposits/credits/discounts; checks PDF; NACHA file |
| `Jobs\AccrueVendorRebates` (monthly), `Jobs\BillsDueAlert` (daily) |
| `Actions\Bank\CreateBankDeposit`, `ImportCardSettlements` (gateway API, daily), `MatchSettlement` |
| `Services\Bank\StatementImporter` | CSV (column mapping per bank), OFX/QFX parser |
| `Services\Bank\TransactionMatcher` + `BankRuleEngine` |
| `Actions\Bank\StartReconciliation`, `CompleteReconciliation` |

---

## 7. Filament (group *Accounting*)

### Receivables
- **`InvoiceResource`** (from Phase 11) + actions `RecordPayment`, `MarkDisputed`, `ResolveDispute`, `WriteOff` (bad debt, Owner approval), `SendReminderNow`, `CreatePaymentPlan` (bulk on selected invoices); RM `CollectionActivitiesRelationManager`, `RemindersRelationManager`.
- **`PaymentResource`**
  - Form: customer, method, amount, received at, reference, deposit to (Undeposited / bank), **Repeater** `allocations` (custom, not relationship until save) → invoice (open invoices of customer), amount — with *Auto-apply oldest first* button; unapplied remainder placeholder.
  - Table: number, date, customer, method, amount, unapplied, status, shift, deposit. Actions: `Apply`, `MarkReturned`, `Void`, `Refund` (unapplied).
  - RM: `AllocationsRelationManager`.
- **`AgingReport` page** — buckets per customer, drill to invoices; actions *Log call / promise* (modal → collection activity), *Statement*.
- **`CustomerResource`** additions: RM `PaymentsRelationManager`, `CollectionActivitiesRelationManager`, `PaymentPlansRelationManager`; header action *Send statement*; widget aging summary.
- **`PaymentPlanResource`** — invoices (Select multiple), **Repeater::relationship('instalments')** (date, amount; *Split evenly* helper).
- **`ReminderScheduleResource`** — steps **Repeater** (offset days, template).
- **`ChargebackResource`**.

### Payables
- **`VendorBillResource`**
  - Form: vendor, vendor invoice no., bill date, due date (auto), POs (`Select multiple` open POs of vendor), *Load unbilled receipt lines* action, **Repeater::relationship('lines')** → type, PO line / receipt line (read-only), product / expense account, qty, unit cost, total, exception badge (qty/price variance), landed-cost target receipt + basis; attachment (scanned bill).
  - Table: number, vendor, vendor inv. no., date, due date, total, balance, state, exceptions icon. Tabs: Draft (exceptions) · Matched · Approved · Due this week · Paid.
  - Actions: `Match`, `AcceptException` (Manager), `RecordVendorCredit` (difference), `Approve`, `Void`.
  - RM: `LinesRelationManager`, `PaymentsRelationManager`, `CreditsAppliedRelationManager`, `LandedCostRelationManager`.
- **`PaymentRun` page** — filter approved bills by due date/vendor; table with select + amount to pay (`TextInputColumn`), credits/deposits applied, discount; method & bank → *Create payments* → print checks / download NACHA.
- **`VendorPaymentResource`** — list/view; actions `PrintCheck`, `Void` (reversal), `MarkCleared`.
- **`VendorRebateAccrualResource`** — per agreement/period; action `Settle` (vendor credit or payment).
- **`ApAgingReport` page**.

### Cash & bank
- **`BankAccountResource`** — GL account link, type, institution, next check no.; RM `StatementsRelationManager`, `ReconciliationsRelationManager`, `DepositsRelationManager`.
- **`BankDepositResource`** — create: bank account, date, **CheckboxList/table select** of undeposited payments (filter by shift/method); deposit slip PDF.
- **`CardSettlementBatchResource`** — imported batches, items matched/unmatched, `Post`.
- **`BankStatementResource`** — *Import* (file + bank account + column mapping); RM `LinesRelationManager` with actions per line: *Match* (search candidates), *Create transaction* (prefilled by rule), *Exclude*; bulk *Accept suggestions*.
- **`BankRuleResource`** — conditions **Repeater** (field, operator, value), action fields (account, vendor, memo).
- **`ReconcileAccount` page** — statement end date & balance; two-column list (payments/deposits vs withdrawals) with cleared toggles; live difference; *Finish* when 0.

---

## 8. Roles & permissions

### New permissions
```
view_any_payment, record_customer_payment, apply_payment, mark_payment_returned, void_payment, refund_payment
view_aging_report, log_collection_activity, manage_reminder_schedules, send_statements
mark_invoice_disputed, resolve_invoice_dispute (manager)
create_payment_plan, write_off_bad_debt, approve_bad_debt_write_off (owner)
view_any_vendor_bill, create_vendor_bill, accept_match_exception (manager), approve_vendor_bill, void_vendor_bill
run_vendor_payments, print_checks, export_ach, void_vendor_payment
manage_rebates
view_any_bank_account, manage_bank_accounts, create_bank_deposit, import_card_settlements,
import_bank_statement, manage_bank_rules, reconcile_bank_account
view_ap_aging
```

### Matrix

| Permission | owner | manager | seller | cashier | inventory | accountant | cpa |
|---|---|---|---|---|---|---|---|
| record customer payment | ✓ | ✓ | – | ✓ (counter, own shift) | – | ✓ | – |
| apply / returned check / void payment | ✓ | – | – | – | – | ✓ | – |
| aging, collections log, statements | ✓ | view | own customers (view) | name+balance | – | ✓ | view |
| dispute mark / resolve | ✓ | resolve | mark | – | – | mark | – |
| payment plan | ✓ | – | – | – | – | ✓ | – |
| bad-debt write-off approve | ✓ | – | – | – | – | request | – |
| vendor bills create | ✓ | – | – | – | – | ✓ | – |
| accept match exception | ✓ | ✓ | – | – | – | – | – |
| approve vendor bill | ✓ | ✓ | – | – | – | ✓ (≤ limit) | – |
| payment run / checks / ACH | ✓ | – | – | – | – | ✓ | – |
| bank deposits / settlements / statements / reconcile | ✓ | – | – | – | – | ✓ | view |
| AP aging | ✓ | view | – | – | – | ✓ | ✓ |

---

## 9. Alerts
- *Invoice overdue* → Accountant, Seller of customer.
- *Customer on credit hold* → Seller, Accountant.
- *Payment failed* (returned check, declined online payment, chargeback) → Accountant, Seller.
- *Bill due* (within N days) → Accountant.
- *Receiving discrepancy* / match exceptions → Manager, Accountant.
- *Vendor cost increase* (bill) → Manager.
- *Accounting deadline* (reconciliation due) → Accountant.

---

## 10. Acceptance criteria / tests
- Payment auto-applies oldest-first; explicit allocation respected; overpayment remains unapplied.
- Deposit on an order is a liability until the invoice is issued, then applied automatically.
- Returned check reopens invoices, adds fee, alerts; customer credit status recalculated.
- Nightly credit-hold job sets and lifts hold correctly (overdue days and over-limit).
- Disputed invoices receive no reminders; Seller CC'd on overdue reminders.
- Bad-debt write-off requires Owner approval; customer stays on hold.
- Three-way match flags qty over received and price variance; bill can't be approved until resolved.
- Payment run applies vendor credits/deposits and early-payment discount; check numbers sequential; NACHA file balanced.
- Card settlement: gross − fees = net; fees to merchant fees; clearing account nets to zero after match.
- Reconciliation can only finish with difference = 0; cleared items locked.
- AR and AP sub-ledgers equal GL control accounts after a full scenario run.

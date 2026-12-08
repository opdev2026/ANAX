# Phase 12 — Returns: Customer RMAs, Credit Memos, Refunds, Vendor Returns & Credits

**Milestone:** M3 – Sales & POS
**Depends on:** 04, 05, 06, 09, 10, 11
**Unblocks:** 13/14 (credit memo & vendor credit postings), 08 (recall returns)
**Workflow reference:** Workflow 8 — *Returns*

---

## 1. Goal

- A customer return is **always tied to its original invoice** (exception: no-invoice return with Manager approval at lowest price sold in the period), **inspected before any credit**, and only goods fit for sale go back into stock.
- Return policy check: days since invoice, closeout/sold-as-is items (not returnable unless Manager approves), value; outside policy → Manager; refund above limit → Owner.
- Inspection outcomes: **Restock** (original lot & bin), **Damaged**, **Expired** → own locations and written off by reason.
- **Credit memo** for the approved amount with sales tax reversed; settlement by original method: card refund, cash refund by Cashier (Manager PIN), or credit left on account.
- **Return to vendor**: against original receipt, reason + vendor RA number, pick from named lot and ship, stock reduced; **vendor credit** tracked until applied to a bill or refunded.
- Online return requests (Phase 16) and recall returns (Phase 08) feed the same flow.

---

## 2. Workflow (Workflow 8)

### 2.1 Customer return
1. **Seller or Cashier** finds the original invoice (by number, customer, or scanning the receipt barcode), selects lines and quantities returned (≤ shipped − already returned), reason (damaged, wrong item, expired, customer changed mind, recall). Return state **Requested**.
2. **System** checks the return policy:
   - days since invoice > `return_window_days`;
   - line `is_sold_as_is` / closeout;
   - total value > Seller/Cashier refund limit (`RefundOverLimit`).
   Any breach → `RequestApproval(ReturnOutsidePolicy)` → **Manager**; refund above Manager limit → **Owner**. Otherwise auto **Approved**.
3. **Warehouse** receives the goods into the `RET` location (`CustomerReturn` movement, status Returned) and inspects each line: **Restock** / **Damaged** / **Expired** (+ photo, note). State **Inspected**.
4. **System** moves restocked items back to their **original lot** and bin (or put-away task), status Available; damaged → `DMG`, expired → `EXP`; write-off movements post to the reason's GL account (damaged/expired stock expense).
5. **System** issues a **credit memo** for the approved lines (price as invoiced, proportional discount) and reverses the sales tax; journal Dr *Sales returns & allowances* + Dr *Sales tax payable* / Cr *AR* (or refund clearing); COGS reversed for restocked qty (Dr Inventory / Cr COGS). Commissions reversed (Phase 09). State **Credited**.
6. Settlement by the original payment method:
   - **Card refund** via `PaymentGateway::refund()` against the original payment;
   - **Cash refund** at POS by Cashier with **Manager PIN** (cash movement out of shift);
   - **Credit on account** (customer store credit / unapplied credit memo, applied to future invoices in Phase 14).
7. **Accountant** sees the return on the shift report and the receivables ledger.

### 2.2 Return to vendor
1. **Manager** creates a vendor return against the original receipt (or from a quarantine/rejected lot, recall, or expired lot decision): lines (product, lot, qty), reason, vendor RA number, ship method. State **Draft → Approved**.
2. **Warehouse** picks the goods from the **named lot** (reservation + scan) and ships them; stock reduced (`VendorReturn` movement). State **Shipped**.
3. **Accountant** records the **vendor credit** (expected amount from receipt cost; actual from vendor credit note), tracked until **applied** to the next bill or **refunded** (Phase 14). Journal Dr *Vendor credits receivable / AP* / Cr *Inventory* (difference to purchase price variance).

### Exceptions
| Case | Handling |
|---|---|
| No invoice | Manager approval; credited at the **lowest price sold in the period** for that product/unit |
| Vendor recall | Lot trace lists customers → Manager blocks stock → returns opened per customer (Phase 08) |
| Refund above limit | Owner approval |
| Closeout / sold as is | Not returnable unless Manager approves |
| Online request | Arrives as Requested from customer account (Phase 16) |

Result: revenue and tax reduced, stock and cost corrected, write-offs posted to separate accounts by reason.

---

## 3. Enums & states

| Enum / State | Values |
|---|---|
| `CustomerReturnState` | Requested, Approved, Received, Inspected, Credited, Rejected, Cancelled |
| `ReturnReason` | Damaged, WrongItem, Expired, ChangedMind, Recall, ShortShipped, Other |
| `InspectionOutcome` | Restock, Damaged, Expired |
| `CreditMemoState` | Open, PartlyApplied, Applied, Refunded, Void |
| `RefundMethod` | OriginalCard, Cash, Check, Ach, StoreCredit |
| `VendorReturnState` | Draft, Approved, Picking, Shipped, Credited, Closed, Cancelled |
| `VendorCreditState` | Expected, Received, PartlyApplied, Applied, Refunded, Void |

---

## 4. Migrations

```text
customer_returns
  id, number unique (RMA-…), customer_id, invoice_id nullable, sales_order_id nullable,
  state, source (counter|phone|online|recall), recall_id nullable,
  requested_by -> users nullable, customer_user_id nullable (web), requested_at,
  policy_breaches json nullable, approved_by nullable, approved_at nullable,
  received_at, received_by, inspected_at, inspected_by,
  total_requested_cents, total_approved_cents, notes, rejection_reason, timestamps

customer_return_lines
  id, customer_return_id cascade, invoice_line_id nullable, product_id, product_variant_id nullable,
  lot_id nullable, uom_id, uom_qty, qty_base, unit_price_cents, reason (ReturnReason),
  is_sold_as_is boolean, outcome (InspectionOutcome) nullable, restock_location_id nullable,
  inspection_note nullable, approved_qty_base nullable, line_credit_cents nullable

credit_memos
  id, number unique (CM-…), customer_id, invoice_id nullable, customer_return_id nullable,
  state, memo_date, subtotal_cents, tax_cents, total_cents, applied_cents default 0, refunded_cents default 0,
  balance_cents, channel, reason, created_by, voided_by, voided_at, void_reason, timestamps

credit_memo_lines
  id, credit_memo_id cascade, customer_return_line_id nullable, invoice_line_id nullable, product_id nullable,
  description, qty_base nullable, unit_price_cents, line_total_cents, tax_category_id nullable, tax_cents,
  restocked_cost_cents default 0

credit_memo_applications
  id, credit_memo_id, invoice_id, amount_cents, applied_at, applied_by

refunds
  id, number unique (RFD-…), customer_id, credit_memo_id, method (RefundMethod), amount_cents,
  original_payment_id nullable -> payments, payment_id nullable -> payments (direction Out),
  cashier_shift_id nullable, approved_by nullable (PIN approver), gateway_refund_id nullable,
  status (pending|completed|failed), processed_by, processed_at, timestamps

vendor_returns
  id, number unique (VRT-…), vendor_id, receipt_id nullable, purchase_order_id nullable,
  state, vendor_ra_number nullable, reason, ship_method nullable, tracking_number nullable,
  shipped_at, shipped_by, expected_credit_cents, created_by, approved_by, timestamps

vendor_return_lines
  id, vendor_return_id cascade, receipt_line_id nullable, product_id, lot_id, location_id,
  qty_base, unit_cost_cents, line_total_cents

vendor_credits
  id, number unique (VCR-…), vendor_id, vendor_return_id nullable, vendor_bill_id nullable (price diff),
  vendor_reference nullable, state, credit_date, amount_cents, applied_cents default 0,
  refunded_cents default 0, balance_cents, type (return|price_adjustment|rebate|allowance),
  created_by, timestamps

vendor_credit_applications
  id, vendor_credit_id, vendor_bill_id (Phase 14), amount_cents, applied_at, applied_by
```

---

## 5. Models

| Model | Traits | Relations |
|---|---|---|
| `CustomerReturn` | HasDocumentNumber, HasStates, HasApprovals, LogsActivity, InteractsWithMedia | `customer()`, `invoice()`, `salesOrder()`, `recall()`, `lines()`, `creditMemo(): HasOne`, `movements(): MorphMany` |
| `CustomerReturnLine` | — | `customerReturn()`, `invoiceLine()`, `product()`, `lot()`, `restockLocation()` |
| `CreditMemo` | HasDocumentNumber, HasStates, Postable, LogsActivity | `customer()`, `invoice()`, `customerReturn()`, `lines()`, `applications(): HasMany`, `refunds(): HasMany` |
| `CreditMemoLine`, `CreditMemoApplication` | — | |
| `Refund` | HasDocumentNumber, Postable | `customer()`, `creditMemo()`, `originalPayment()`, `payment()`, `shift()`, `approver()` |
| `VendorReturn` | HasDocumentNumber, HasStates, HasApprovals, LogsActivity | `vendor()`, `receipt()`, `purchaseOrder()`, `lines()`, `credit(): HasOne<VendorCredit>`, `reservations(): MorphMany` |
| `VendorReturnLine` | — | `vendorReturn()`, `product()`, `lot()`, `location()`, `receiptLine()` |
| `VendorCredit` | HasDocumentNumber, HasStates, Postable | `vendor()`, `vendorReturn()`, `applications(): HasMany`, `bill()` |

`Invoice` gains `creditMemos()`, `returns()`. `Customer` gains `returns()`, `creditMemos()`, `openCredits()`. `Vendor` gains `returns()`, `credits()`.

---

## 6. Actions / services

| Class | Responsibility |
|---|---|
| `Services\Returns\ReturnPolicy` | Evaluate breaches (window, sold-as-is, value) |
| `Actions\Returns\RequestCustomerReturn` | Validate returnable qty per invoice line; policy → approval or Approved |
| `Actions\Returns\ReceiveCustomerReturn` | Into RET (Returned status) |
| `Actions\Returns\InspectCustomerReturn` | Outcomes; restock to original lot/bin; damaged/expired write-off movements |
| `Actions\Returns\IssueCreditMemo` | Lines, tax reversal, journal, commission reversal |
| `Actions\Returns\SettleCreditMemo` | Card refund / cash refund (PIN) / leave as credit |
| `Actions\Returns\NoInvoiceReturnPricing` | Lowest price sold in period |
| `Actions\VendorReturns\CreateVendorReturn`, `ApproveVendorReturn`, `ShipVendorReturn` (reserve lot, pick scan, movement), `RecordVendorCredit`, `ApplyVendorCredit` (Phase 14), `RefundVendorCredit` |

Events: `CustomerReturnRequested` (*Return requested* alert), `CreditMemoIssued`, `RefundProcessed`, `VendorReturnShipped`.

---

## 7. Filament

### Group *Sales*
**`CustomerReturnResource`**
- Create page: invoice (`Select` searchable; or *No invoice* toggle → customer select, requires Manager approval), **Repeater::relationship('lines')** prefilled from invoice lines → include toggle, qty (max returnable), reason; notes; photos.
- Table: number, customer, invoice, source, state, requested/approved amount, age. Filters: state, reason, source.
- Actions: `Approve` / `Reject` (Manager/Owner), `Receive` (warehouse), `Inspect` (modal table: per line outcome + note + photo), `IssueCreditMemo`, `Settle` (method choice), `Cancel`.
- RM: `LinesRelationManager`, `MovementsRelationManager`, `ApprovalsRelationManager`.

**`CreditMemoResource`** (also group *Accounting*)
- View only + actions `Apply to invoice` (select open invoices, amounts — **Repeater** of invoice + amount), `Refund`, `Void` (Accountant, reversal), `DownloadPdf`, `Email`.
- RM: `LinesRelationManager`, `ApplicationsRelationManager`, `RefundsRelationManager`.

**`RefundResource`** — read list.

### POS panel
- `CounterReturn` page: scan receipt/invoice → pick lines → reason → (Manager PIN if needed) → goods to RET bin → cash/card refund in the current shift (same-day inspection can be immediate *Restock* for sealed goods when permitted by setting).

### Warehouse panel
- `ReturnsInspection` page: queue of Received returns; per line outcome + photo.
- `VendorReturnPicking` page: scan named lot → ship.

### Group *Purchasing*
**`VendorReturnResource`**
- Form: vendor, receipt (`Select` filtered by vendor), reason, RA number, ship method, **Repeater::relationship('lines')** → product, lot (from receipt or available lots), location, qty, unit cost (`view_cost`).
- Actions: `Approve`, `Ship` (tracking), `RecordCredit`, `Cancel`.
- RM: `LinesRelationManager`, `CreditRelationManager`, `MovementsRelationManager`.

**`VendorCreditResource`** (group *Accounting*) — table: number, vendor, type, amount, balance, state; actions `Apply to bill`, `Record refund`, `Void`.

---

## 8. Roles & permissions

### New permissions
```
view_any_customer_return, create_customer_return, receive_customer_return, inspect_customer_return,
approve_return_outside_policy, approve_refund_over_limit, cancel_customer_return
view_any_credit_memo, issue_credit_memo, apply_credit_memo, void_credit_memo
process_refund, process_cash_refund (POS, PIN-approved)
view_any_vendor_return, create_vendor_return, approve_vendor_return, ship_vendor_return
view_any_vendor_credit, record_vendor_credit, apply_vendor_credit, refund_vendor_credit
```

### Matrix

| Permission | owner | manager | seller | cashier | inventory | accountant | cpa |
|---|---|---|---|---|---|---|---|
| create customer return | ✓ | ✓ | own customers | ✓ (counter) | – | ✓ | – |
| approve outside policy | ✓ | ✓ | – | – | – | – | – |
| approve refund over limit | ✓ | – | – | – | – | – | – |
| receive / inspect return | ✓ | ✓ | – | – | ✓ | – | – |
| issue / apply / void credit memo | ✓ | ✓ (issue) | – | – | – | ✓ | view |
| cash refund (with Manager PIN) | ✓ | ✓ | – | ✓ | – | – | – |
| card refund | ✓ | ✓ | – | ✓ (approved) | – | ✓ | – |
| vendor return create/approve | ✓ | ✓ | – | – | – | – | – |
| vendor return ship | ✓ | ✓ | – | – | ✓ | – | – |
| vendor credit record/apply/refund | ✓ | – | – | – | – | ✓ | view |

---

## 9. Alerts
- *Return requested* (counter or online) → Manager.
- *Approval needed* (outside policy / refund over limit).
- *Unusual activity* (refunds above daily count/value per user) → Owner.

---

## 10. Acceptance criteria / tests
- Cannot return more than shipped − already returned per invoice line.
- Sold-as-is line requires Manager approval; refund above Manager limit requires Owner.
- No credit before inspection; restocked qty returns to original lot; damaged/expired go to DMG/EXP and post write-off.
- Credit memo reverses tax; COGS reversed only for restocked qty; commission reversed.
- Cash refund requires Manager PIN and appears on the shift report.
- Card refund goes against the original payment via gateway.
- No-invoice return priced at lowest price sold in period.
- Vendor return reduces stock from the named lot; vendor credit tracked until applied/refunded.

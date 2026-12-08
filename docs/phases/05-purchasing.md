# Phase 05 — Purchasing: Reorder, Purchase Orders, Approvals, Closeout Buys

**Milestone:** M2 – Inventory & Purchasing
**Depends on:** 01–04
**Unblocks:** 06 (receiving), 14 (vendor bills / 3-way match)
**Workflow reference:** Workflow 2 — *Purchasing* (steps 1–7, 11 and exceptions). Bills & payments (steps 8–10) are in Phase 14.

---

## 1. Goal

Every purchase starts with a purchase order so that *on order* qty, expected landed cost and vendor liability are known before goods arrive. (Today only ~1,186 POs exist against 177,000 sales orders — this is a process change; receiving without a PO is blocked.)

- Daily **reorder suggestions** from reorder points, sales velocity, lead time and stock on order; convert to PO in one step.
- POs in pallets/cartons/pieces, expected date, receiving warehouse, Regular or Closeout type.
- Expected landed-cost charges on the PO (freight, duty, brokerage, pallet fees).
- **Cost-increase check** vs last purchase price.
- **Approval** above a value limit (no self-approval).
- Email PDF to vendor; **revisions** kept with history.
- Closeout / spot buys: lot cost, expected expiry, condition, photos, new items created during entry, remaining shelf life and expected margin before approval.
- Vendor **deposits/prepayments** against a PO.
- **Vendor performance** metrics.
- Statuses: Draft → Awaiting approval → Approved → Sent → Partly received → Received → Closed, plus Cancelled.

---

## 2. Workflow (Workflow 2)

1. **System** (nightly job) builds the **reorder list**: products where `qty_available + qty_on_order − qty_backordered ≤ reorder_point`; suggested qty = `max(max_stock − projected, avg_daily_sales × (lead_time + review_days))`, rounded up to the vendor's purchase unit / min order qty; grouped by preferred vendor.
2. **Manager** creates the PO from the list (*Create PO* bulk action → one draft PO per vendor) or from scratch: vendor, warehouse, expected date, type (Regular/Closeout), lines (product, unit, qty, cost pre-filled from vendor price list incl. quantity breaks).
   - Validation: vendor not On hold; product active and **covered by a valid distribution agreement** if the product/brand requires one (expired agreement → blocked).
3. **Manager** adds expected landed-cost charges (freight, duty, brokerage, pallet fees) with allocation basis (value / qty / weight).
4. **System** compares each line cost to the product's last purchase cost; increase > `cost_increase_alert_percent` → line flagged + *Vendor cost increase* alert to Manager.
5. Manager clicks **Submit**:
   - total ≤ approval limit of the submitter's role → **Approved** automatically.
   - total > limit → **Awaiting approval** → `RequestApproval(PurchaseOrderOverValue)`; Owner (or a manager with higher limit, not the requester) approves/rejects with reason.
6. **Manager** clicks **Send**: system renders the PDF, emails it to vendor contacts with `receives_po`, status **Sent**; quantities count as **On order** in `product_stock_summaries`.
7. Goods are received (Phase 06) → status **Partly received** / **Received** automatically from receipt totals.
8–10. Vendor bill, landed-cost actuals and payment — Phase 14.
11. **System** closes the PO when fully received **and** fully billed (listener on receipt/bill events).

### Exceptions
- **Closeout offer:** PO type Closeout; each line captures expected lot expiry, condition, photos, planned selling price; the form shows remaining shelf life (days) and **expected margin %** before submit. New products can be created inline (*Create product* modal; product type Closeout, status Active after minimal checks with Manager confirmation).
- **Revision:** editing a Sent/Approved PO creates a new revision snapshot (`purchase_order_revisions`), bumps `revision`, re-runs approval if the total rises above the limit, and re-sends.
- **Short close:** Manager closes the PO short (reason) → open qty released from On order; PO → Closed (after billing) .
- **Cancellation:** only before any receipt; reason required; on-order released.
- **Deposit:** Manager/Accountant records a deposit against the PO (posts to *Vendor prepayments* asset in Phase 13); applied to the bill in Phase 14.

---

## 3. Enums & states

| Enum / State | Values |
|---|---|
| `PurchaseOrderState` (model-states) | Draft, AwaitingApproval, Approved, Sent, PartlyReceived, Received, Closed, Cancelled |
| `PurchaseOrderType` | Regular, Closeout, SpotBuy |
| `ChargeType` | Freight, Duty, Brokerage, Handling, PalletFee, Other |
| `AllocationBasis` | Value, Quantity, Weight |
| `ReorderSuggestionStatus` | Open, Converted, Dismissed |

Allowed transitions: Draft→AwaitingApproval|Approved|Cancelled; AwaitingApproval→Approved|Draft(rejected)|Cancelled; Approved→Sent|Cancelled; Sent→PartlyReceived|Received|Cancelled(no receipts); PartlyReceived→Received|Closed(short); Received→Closed.

---

## 4. Migrations

```text
reorder_suggestions
  id
  product_id, product_variant_id nullable, warehouse_id
  vendor_id               foreignId nullable -> vendors
  qty_available, qty_on_order, qty_backordered, reorder_point, avg_daily_sales  decimal(18,4)
  suggested_qty_base      decimal(18,4)
  suggested_unit_id       foreignId -> product_units
  suggested_uom_qty       decimal(18,4)
  status                  string
  purchase_order_id       foreignId nullable
  generated_on            date
  timestamps
  unique(product_id, product_variant_id, warehouse_id, generated_on)

purchase_orders
  id
  number                  string unique              // PO-2026-000123
  revision                integer default 0
  vendor_id               foreignId -> vendors
  warehouse_id            foreignId -> warehouses
  type                    string                     // PurchaseOrderType
  state                   string                     // PurchaseOrderState
  order_date              date
  expected_date           date nullable
  payment_term_id         foreignId -> payment_terms
  vendor_reference        string nullable
  ship_via                string nullable
  notes, internal_notes   text nullable
  subtotal_cents          bigInteger default 0
  charges_cents           bigInteger default 0
  total_cents             bigInteger default 0
  deposit_cents           bigInteger default 0
  received_value_cents    bigInteger default 0
  billed_value_cents      bigInteger default 0
  approved_by, approved_at
  sent_at                 datetime nullable
  sent_to                 json nullable
  closed_at, closed_reason
  cancelled_at, cancel_reason
  created_by, updated_by, timestamps

purchase_order_lines
  id
  purchase_order_id       foreignId -> purchase_orders cascade (while Draft)
  line_no                 integer
  product_id, product_variant_id nullable
  product_unit_id         foreignId -> product_units
  vendor_part_number      string nullable
  uom_qty                 decimal(18,4)              // qty in ordered unit
  qty_base                decimal(18,4)              // pieces
  unit_cost_cents         bigInteger                 // per ordered unit
  line_total_cents        bigInteger
  last_cost_cents         bigInteger nullable        // snapshot for comparison
  cost_increase_percent   decimal(7,4) nullable
  qty_received_base       decimal(18,4) default 0
  qty_billed_base         decimal(18,4) default 0
  qty_cancelled_base      decimal(18,4) default 0
  // closeout fields
  expected_expires_on     date nullable
  condition               string nullable
  planned_price_cents     bigInteger nullable        // per base unit
  expected_margin_percent decimal(7,4) nullable
  remaining_shelf_life_days integer nullable
  notes                   string nullable
  timestamps

purchase_order_charges
  id
  purchase_order_id       foreignId -> purchase_orders cascade
  type                    string                     // ChargeType
  description             string nullable
  vendor_id               foreignId nullable -> vendors   // freight forwarder / broker
  estimated_cents         bigInteger
  allocation_basis        string                     // AllocationBasis
  timestamps

purchase_order_revisions
  id
  purchase_order_id       foreignId -> purchase_orders
  revision                integer
  snapshot                json                       // header + lines + charges
  reason                  string nullable
  created_by, created_at

vendor_deposits
  id
  number                  string unique              // VDP-…
  vendor_id, purchase_order_id nullable
  amount_cents            bigInteger
  applied_cents           bigInteger default 0
  paid_on                 date
  method                  string                     // check, ach, card, wire
  bank_account_id         foreignId nullable         // Phase 14
  reference               string nullable
  created_by, timestamps
```

---

## 5. Models

### `PurchaseOrder`
- Traits: `HasDocumentNumber` (`purchase_order`), `HasStates`, `HasApprovals`, `LogsActivity`, `TracksUserstamps`, `InteractsWithMedia` (closeout photos, vendor docs), `Postable` (deposit postings).
- Casts: `state => PurchaseOrderState::class`, `type => PurchaseOrderType`, dates, money.
- Relations: `vendor()`, `warehouse()`, `paymentTerm()`, `lines(): HasMany<PurchaseOrderLine>`, `charges(): HasMany<PurchaseOrderCharge>`, `revisions(): HasMany`, `deposits(): HasMany<VendorDeposit>`, `receipts(): HasMany<Receipt>` (Phase 06), `bills(): HasMany<VendorBill>` (Phase 14), `vendorReturns()` (Phase 12), `creator()`, `approver()`.
- Methods: `recalculateTotals()`, `isFullyReceived()`, `isFullyBilled()`, `openQtyFor(PurchaseOrderLine)`, `requiresApproval(User $u): bool`.
- Scopes: `open()`, `overdue()` (expected_date < today and not fully received), `forVendor()`.

### `PurchaseOrderLine`
- Relations: `purchaseOrder()`, `product()`, `variant()`, `unit(): BelongsTo<ProductUnit>`, `receiptLines(): HasMany` (Phase 06), `billLines()` (Phase 14).
- Accessors: `qty_open_base`, `unit_cost_per_base`.
- Observers: `saving` → compute `qty_base`, `line_total_cents`, `cost_increase_percent`, closeout margin.

### `PurchaseOrderCharge`, `PurchaseOrderRevision`, `VendorDeposit` (`vendor()`, `purchaseOrder()`, `Postable`), `ReorderSuggestion` (`product()`, `vendor()`, `warehouse()`, `purchaseOrder()`).

---

## 6. Actions / jobs / events

| Class | Responsibility |
|---|---|
| `Jobs\GenerateReorderSuggestions` (daily 05:00) | Builds list; sends *Low stock* digest |
| `Actions\Purchasing\CreatePurchaseOrdersFromSuggestions` | One draft PO per vendor |
| `Actions\Purchasing\SubmitPurchaseOrder` | Validates (vendor hold, agreements, prices), auto-approve or request approval |
| `Actions\Purchasing\ApprovePurchaseOrder` / `RejectPurchaseOrder` | Listener of `ApprovalDecided` |
| `Actions\Purchasing\SendPurchaseOrder` | Render PDF (`resources/views/pdf/purchase-order.blade.php`), mail `PurchaseOrderMail`, mark Sent |
| `Actions\Purchasing\RevisePurchaseOrder` | Snapshot, bump revision, re-approve if needed |
| `Actions\Purchasing\ShortClosePurchaseOrder` | Release open qty |
| `Actions\Purchasing\CancelPurchaseOrder` | Only without receipts |
| `Actions\Purchasing\RecordVendorDeposit` | + journal entry (Phase 13) |
| `Listeners\UpdatePurchaseOrderReceiptStatus` | On `GoodsReceived` |
| `Listeners\ClosePurchaseOrderWhenComplete` | On `GoodsReceived` / `VendorBillApproved` |
| `Jobs\FlagOverduePurchaseOrders` (daily) | *PO overdue* alert |
| `Services\Purchasing\VendorPerformanceService` | On-time %, fill rate, price change %, rejected qty % per vendor & period |

Events: `PurchaseOrderSubmitted`, `PurchaseOrderApproved`, `PurchaseOrderSent`, `PurchaseOrderClosed`, `PurchaseOrderCancelled`.

---

## 7. Filament resources (group *Purchasing*)

### `PurchaseOrderResource`
- **Form**
  - Header section: vendor (Select, only Active vendors; shows lead time & min order hint), warehouse, type, order date, expected date (default today + lead time), payment term (default vendor's), vendor reference, ship via, notes.
  - **Lines: `Repeater::relationship('lines')`** (table repeater layout) → product (searchable by SKU/name/barcode; filtered to vendor products first), unit (Select from product units where `can_buy`), qty, unit cost (prefilled from `vendor_products` + breaks), line total (computed, live), cost-increase badge; closeout-only columns (visible when type ≠ Regular): expected expiry, condition, planned price, expected margin % (computed), shelf-life days (computed). Inline `createOptionForm` for new product on closeout POs.
  - **Charges: `Repeater::relationship('charges')`** → type, description, forwarder vendor, estimated amount, allocation basis.
  - Totals placeholder: subtotal, charges, total, expected landed cost per line (computed preview).
  - Attachments: closeout photos, vendor offer sheet.
  - Repeaters are **editable only in Draft**; in later states the form is read-only and changes go through `Revise`.
- **Table**: number, vendor, type, state badge, order/expected date (overdue red), total, received %, billed %, created by. Filters: state, vendor, type, overdue, warehouse. Tabs: Draft · Awaiting approval · Open · Received · Closed · All.
- **Header actions (view page)**: `Submit`, `Approve`, `Reject` (Owner/approver, not creator), `Send` (preview PDF + editable recipients/message), `Revise`, `RecordDeposit`, `ShortClose`, `Cancel`, `DownloadPdf`, `Duplicate`, `Receive` (shortcut to Phase 06 page).
- **Relation managers**: `ReceiptsRelationManager` (Phase 06), `BillsRelationManager` (Phase 14), `DepositsRelationManager`, `RevisionsRelationManager` (view snapshot diff), `ApprovalsRelationManager`, `ActivityRelationManager`.

### `ReorderSuggestionResource` (page *Reorder list*)
- Table: product, vendor, warehouse, available, on order, backordered, reorder point, avg daily sales, suggested qty (editable inline `TextInputColumn`), unit.
- Bulk actions: `CreatePurchaseOrders`, `Dismiss`. Header action `Regenerate`.

### `VendorDepositResource` — list/create; RM none.

### Widgets
- `VendorPerformanceWidget` on Vendor view (on-time %, fill rate, price changes, rejected %).
- `OpenPurchaseOrdersWidget` (Manager dashboard).

---

## 8. Roles & permissions

### New permissions
```
view_any_purchase_order, view_purchase_order, create_purchase_order, update_purchase_order,
submit_purchase_order, approve_purchase_order_over_value, send_purchase_order,
revise_purchase_order, cancel_purchase_order, close_purchase_order, export_purchase_order
view_reorder_suggestions, convert_reorder_suggestions
create_vendor_deposit, view_any_vendor_deposit
view_vendor_performance
```

### Matrix ("Vendors and purchasing" row)

| Permission | owner | manager | seller | cashier | inventory | accountant | cpa |
|---|---|---|---|---|---|---|---|
| view POs | ✓ | ✓ | – | – | receive view (no cost) | ✓ | ✓ |
| create/update/submit/send/revise | ✓ | ✓ | – | – | – | – | – |
| approve over value | ✓ | ✓ (within own limit, never own PO) | – | – | – | – | – |
| cancel/short close | ✓ | ✓ | – | – | – | – | – |
| reorder list | ✓ | ✓ | – | – | view (no cost) | – | – |
| vendor deposits | ✓ | ✓ | – | – | – | ✓ | view |
| vendor performance | ✓ | ✓ | – | – | – | ✓ | – |

Inventory role sees PO lines (product, qty, unit, expected date) but `unit_cost`, totals and charges are hidden (`view_cost`).

---

## 9. Alerts
- *Approval needed* (PO over value) → approvers.
- *Vendor cost increase* → Manager.
- *PO overdue* → Manager, Inventory.
- *Low stock* (reorder list) → Manager.
- *Agreement expiring* (from Phase 03) shown on PO form if the vendor's agreement ends before expected date.

---

## 10. Acceptance criteria / tests
- Cannot create PO for On-hold vendor or product with only expired agreements.
- PO total above submitter's limit → AwaitingApproval; the creator can never approve their own PO (separation of duties). POs created by the Owner auto-approve within the Owner's limit (Owner limit = unlimited by default) — **to confirm with client** whether Owner POs need a second approver.
- Sending sets on-order qty; cancelling/short-closing releases it.
- Cancel blocked once any receipt exists.
- Revision stores a snapshot and re-triggers approval when total increases above limit.
- Cost increase above threshold flags the line and notifies Manager.
- Closeout PO shows expected margin and shelf life before submit.
- PO auto-closes when fully received and billed.

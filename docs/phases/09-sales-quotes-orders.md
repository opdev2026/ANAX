# Phase 09 — Sales: Quotes, Sales Orders, Pricing, Order Checks, Approvals & Commissions

**Milestone:** M3 – Sales & POS
**Depends on:** 01–04, 08 (lot prices/stages)
**Unblocks:** 10 (cashier collects payment), 11 (fulfillment), 12 (returns), 14 (AR), 16 (web orders land here)
**Workflow reference:** Workflow 4 — *Wholesale sale by phone or in person*; Workflow 6 placing-order steps 5 (order creation side)

---

## 1. Goal

One sales order pipeline for phone, in-person and online orders, with strict hand-offs **Seller → (Manager approval) → Cashier → Warehouse → Accountant** — no single person both changes an order and takes its money.

- Fast order entry by SKU / barcode / name; mixed units (piece, dozen, package, carton, pallet) on one order; each line shows available stock, customer's price, last price paid, lot expiry that will ship.
- Customer price list + quantity breaks + promotions applied automatically; lot markdown/closeout price respected; sales tax computed (exempt with valid resale permit).
- Line and order discounts within the Seller's limit; beyond limit or below minimum price → Manager approval.
- **Order checks** at confirm: credit limit, overdue balance, minimum selling price, discount limit, stock availability, brand territory, resale permit validity, credit hold.
- Stock **reserved on confirm** by lot (FEFO), released on cancel; backorders for short qty, auto-filled when stock arrives.
- **Quotes** with validity date → convert to order in one step (no reservation).
- Order source (phone, in person, online, POS) + Seller recorded; repeat previous order.
- Amend after payment → difference to collect/refund.
- **Commission** by sales or by margin, calculated on **paid invoices**.

---

## 2. Workflow (Workflow 4)

1. **Seller** finds the customer by name, phone or account number. New customer → created (Phase 03) and usable after Manager approval (wholesale).
2. **Seller** adds products by scan, SKU or name and picks the unit. Each line shows: available qty (in chosen unit), customer price (from `PriceResolver`), last price this customer paid, the expiry of the lot that will ship (FEFO preview; short-dated badge), closeout/sold-as-is badge.
3. **System** applies price list, quantity breaks, active promotions, first-order discount (wholesale, once), computes sales tax via `TaxService` (Phase 15; until then flat rate table) — customers with a valid resale permit are exempt.
4. **Seller** may give line/order discounts up to their limit (`role/user approval limit DiscountOverLimit`), sets fulfillment method (Will Call / Own truck / Carrier), ship-to, requested date, customer PO no., notes.
5. **Seller** clicks **Confirm** → `OrderCheckRunner` runs and stores results in `sales_order_checks`:
   | Check | Fails when | Approver |
   |---|---|---|
   | Credit limit | open AR + this order > credit limit (on-account orders) | Manager (`CreditLimitOverride`) |
   | Overdue balance | customer has invoices overdue beyond setting | Manager |
   | Credit hold | customer `credit_status = CreditHold` / On hold | **Owner** (`CreditHoldOverride`) |
   | Minimum price / margin | line price < product min price or margin < min margin | Manager (`BelowMinimumPrice`) |
   | Discount limit | discount % > seller limit | Manager (`DiscountOverLimit`) |
   | Stock | qty > available (warning — Seller chooses sell available / backorder / substitute lot/product) | — |
   | Brand territory | ship-to state outside the product's agreement territory | warning + Manager |
   | Resale permit | wholesale tax-exempt but permit expired → order taxed (info) | — |
6. If any blocking check fails → **AwaitingApproval**; one approval request per failed rule; Manager/Owner approves, changes (e.g. lowers discount) or rejects with reason from the notification.
7. Order becomes **Confirmed**; `ReservationService` reserves stock by lot (FEFO, customer min shelf life). Short qty → backorder lines (feed reorder list).
8. **Cashier** opens the order (Phase 10) and collects payment (cash, card, check, ACH; full or deposit) → **Paid**; or order is **OnAccount** automatically if customer has approved terms and passed credit check.
9. **System** prints/emails receipt and **releases** the order to the warehouse (*Order to pick* alert).
10. **Warehouse** picks, packs, hands over/ships (Phase 11).
11. **System** issues the invoice at delivery, reduces stock, records COGS (Phase 11/13).
12. **Accountant** reconciles the shift and follows up unpaid balances (Phases 10/14).

### Exceptions
- **Not enough stock:** sell available, backorder rest, or offer another lot/product (substitute action on line).
- **Quote first:** save as Quote with expiry date; no reservation; *Convert to order* in one step (re-prices if expired, re-runs checks).
- **Change after payment:** Cashier can't edit lines; Seller *Amend* → creates revision; system shows difference to collect or refund (refund via Phase 12/10).
- **Cancellation:** before picking → Seller cancels, stock released; after payment → refund through returns workflow.
- **Customer on credit hold:** confirm needs Owner approval.
- **Closeout items:** sold as is, marked on invoice, not returnable unless Manager approves.
- **Uncollected order:** confirmed order not paid/picked/collected within `uncollected_order_days` → *Order delayed* alert to Manager + Seller; reservation can be released.

### Backorder fill
On `PutawayCompleted` / `StockMoved` into Available: `BackorderAllocator` allocates oldest backorders first (by order date), reserves, notifies Seller (*Backorder available*), and if the order was already paid releases the new lines to the warehouse.

### Commissions
- Commission rules per Seller (or default): basis **Sales** (% of net invoice) or **Margin** (% of gross margin), optional tiers, exclusions (closeout lines, etc.).
- When an invoice becomes **Paid** (Phase 14), `CalculateCommission` creates commission lines per invoice line; reversed by credit memos. Monthly commission statement per Seller.

---

## 3. Enums & states

| Enum / State | Values |
|---|---|
| `QuoteState` | Draft, Sent, Accepted (converted), Expired, Declined |
| `SalesOrderState` | Draft, AwaitingApproval, Confirmed, Paid, OnAccount, Picking, Packed, PartlyShipped, Delivered, Shipped, Invoiced, Closed, Cancelled |
| `OrderSource` | Phone, InPerson, Online, Pos |
| `SalesChannel` (segment) | Wholesale, RetailCounter, Online |
| `FulfillmentMethod` | WillCall, OwnTruck, Carrier |
| `PaymentStatus` | Unpaid, DepositPaid, Paid, OnAccount, Refunded |
| `OrderCheckType` | CreditLimit, OverdueBalance, CreditHold, MinimumPrice, DiscountLimit, Stock, BrandTerritory, ResalePermit |
| `OrderCheckResult` | Passed, Warning, Failed, Approved, Rejected |
| `BackorderStatus` | Open, Allocated, Cancelled |
| `CommissionBasis` | Sales, Margin |

---

## 4. Migrations

```text
quotes
  id, number unique (QT-…), customer_id, seller_id -> users, state, source,
  valid_until date, ship_to_address_id nullable, fulfillment_method,
  subtotal_cents, discount_cents, tax_cents, shipping_cents, total_cents,
  notes, customer_notes, converted_sales_order_id nullable, sent_at nullable,
  requested_via_web boolean default false (Phase 16 quote request),
  created_by, timestamps

quote_lines
  id, quote_id cascade, line_no, product_id, product_variant_id nullable, product_unit_id,
  uom_qty, qty_base, unit_price_cents, list_price_cents, discount_percent, discount_cents,
  line_total_cents, tax_category_id, notes

sales_orders
  id
  number                  string unique              // SO-2026-000123
  revision                integer default 0
  customer_id             foreignId -> customers
  seller_id               foreignId nullable -> users
  quote_id                foreignId nullable -> quotes
  source                  string                     // OrderSource
  channel                 string                     // SalesChannel (segment)
  state                   string                     // SalesOrderState
  payment_status          string                     // PaymentStatus
  order_date              datetime
  requested_date          date nullable
  warehouse_id            foreignId -> warehouses
  price_list_id           foreignId nullable -> price_lists
  payment_term_id         foreignId -> payment_terms
  fulfillment_method      string
  bill_to                 json                       // address snapshot
  ship_to                 json nullable
  ship_to_address_id      foreignId nullable -> customer_addresses
  customer_po_number      string nullable
  is_tax_exempt           boolean
  resale_certificate_id   foreignId nullable
  tax_jurisdiction_code   string nullable
  subtotal_cents, line_discount_cents, order_discount_cents, order_discount_percent decimal(7,4),
  tax_cents, shipping_cents, total_cents,
  paid_cents default 0, deposit_cents default 0, balance_due_cents
  cost_cents              bigInteger default 0       // view_cost only
  margin_cents            bigInteger default 0
  is_first_order_discount boolean default false
  register_id, cashier_shift_id nullable             // POS sales (Phase 10)
  confirmed_at, confirmed_by, released_at, cancelled_at, cancel_reason, closed_at
  notes, internal_notes
  created_by, updated_by, timestamps
  index(customer_id, state), index(seller_id), index(order_date)

sales_order_lines
  id
  sales_order_id          foreignId -> sales_orders cascade (draft)
  line_no
  product_id, product_variant_id nullable
  product_unit_id         foreignId -> product_units
  uom_qty, qty_base       decimal(18,4)
  qty_reserved_base, qty_picked_base, qty_shipped_base, qty_invoiced_base, qty_returned_base, qty_backordered_base decimal(18,4) default 0
  list_price_cents        bigInteger                 // per unit before discounts
  unit_price_cents        bigInteger                 // after breaks/markdown
  price_source            string                     // customer_list, wholesale, markdown, promotion, manual
  discount_percent        decimal(7,4) default 0
  discount_cents          bigInteger default 0
  line_total_cents        bigInteger
  min_price_cents         bigInteger nullable        // snapshot
  unit_cost_cents         bigInteger nullable        // estimated, view_cost
  tax_category_id         foreignId -> tax_categories
  tax_cents               bigInteger default 0
  is_sold_as_is           boolean default false
  preferred_lot_id        foreignId nullable -> lots
  last_price_cents        bigInteger nullable        // customer's last price (display)
  promotion_id            foreignId nullable         // Phase 16
  notes
  timestamps

sales_order_checks
  id, sales_order_id cascade, type (OrderCheckType), result (OrderCheckResult),
  details json, approval_request_id nullable -> approval_requests, created_at

sales_order_revisions
  id, sales_order_id, revision, snapshot json, difference_cents bigInteger, reason, created_by, created_at

backorders
  id, sales_order_line_id -> sales_order_lines, product_id, product_variant_id nullable,
  qty_base, qty_allocated_base default 0, status (BackorderStatus), created_at, allocated_at nullable

commission_rules
  id, name, seller_id nullable -> users (null = default), basis (CommissionBasis),
  rate_percent decimal(7,4), tiers json nullable, exclude_closeout boolean, effective_from, effective_to nullable

commissions
  id, seller_id, invoice_id (Phase 11), invoice_line_id nullable, credit_memo_id nullable,
  basis, base_amount_cents, rate_percent, amount_cents (signed), period (YYYY-MM),
  status (accrued|approved|paid), timestamps
```

---

## 5. Models

### `Quote`
- Traits: `HasDocumentNumber`, `HasStates`, `LogsActivity`.
- Relations: `customer()`, `seller()`, `lines(): HasMany<QuoteLine>`, `salesOrder(): BelongsTo` (converted).
### `SalesOrder`
- Traits: `HasDocumentNumber`, `HasStates`, `HasApprovals`, `LogsActivity`, `TracksUserstamps`, `Postable` (deposits), `HidesSensitiveAttributes` (cost/margin).
- Casts: state, enums, `bill_to/ship_to => array`, money.
- Relations: `customer()`, `seller(): BelongsTo<User>`, `quote()`, `warehouse()`, `priceList()`, `paymentTerm()`, `shipToAddress()`, `lines(): HasMany<SalesOrderLine>`, `checks(): HasMany<SalesOrderCheck>`, `revisions()`, `reservations(): HasManyThrough` (via lines morph), `payments(): MorphToMany`/`paymentAllocations()` (Phase 10), `pickLists()`, `shipments()` (Phase 11), `invoices()` (Phase 11), `returns()` (Phase 12), `register()`, `cashierShift()` (Phase 10).
- Scopes: `ownedBy(User)`, `open()`, `awaitingPayment()`, `releasedToWarehouse()`, `delayed()`, `bySource()`.
- Methods: `recalculate()`, `isReleasable()` (Paid or OnAccount), `balanceDue()`.
### `SalesOrderLine`
- Relations: `salesOrder()`, `product()`, `variant()`, `unit()`, `taxCategory()`, `preferredLot()`, `reservations(): MorphMany<StockReservation>`, `backorder(): HasOne`, `pickLines()`, `shipmentLines()`, `invoiceLines()`, `returnLines()`.
### `SalesOrderCheck` — `salesOrder()`, `approvalRequest()`.
### `SalesOrderRevision`, `Backorder` (`line()`, `product()`), `CommissionRule` (`seller()`), `Commission` (`seller()`, `invoice()`, `creditMemo()`).

`Customer` gains `quotes()`, `salesOrders()`, `lastPriceFor(Product, ProductUnit)`.
`User` gains `salesOrders()` (seller), `commissions()`, `commissionRules()`.

---

## 6. Services / actions

| Class | Responsibility |
|---|---|
| `Services\Sales\OrderPricingService` | Per line: `PriceResolver` + lot markdown + promotion + first-order discount; order discount; tax via `TaxService` |
| `Services\Sales\OrderCheckRunner` | Runs checks, persists results, returns blocking failures |
| `Actions\Sales\CreateQuote`, `SendQuote` (PDF/email), `ConvertQuoteToOrder`, `ExpireQuotes` (daily job) |
| `Actions\Sales\CreateSalesOrder`, `RepeatOrder` (copy lines from previous order) |
| `Actions\Sales\ConfirmSalesOrder` | Pricing → checks → approvals or Confirmed → reserve → backorders → events |
| `Actions\Sales\ApplyApprovalDecision` | Listener: all approvals approved → Confirmed; any rejected → Draft with reason |
| `Actions\Sales\MarkOnAccount` | Auto after confirm for credit customers |
| `Actions\Sales\ReleaseToWarehouse` | On Paid/OnAccount → creates pick list (Phase 11) + *Order to pick* |
| `Actions\Sales\AmendSalesOrder` | Revision; re-price; re-check; reserve delta; compute difference |
| `Actions\Sales\CancelSalesOrder` | Before picking; release reservations & backorders; refund path if paid |
| `Services\Sales\BackorderAllocator` | Listener on stock arrival |
| `Jobs\FlagDelayedOrders` (hourly) | *Order delayed* |
| `Actions\Sales\CalculateCommission` | On `InvoicePaid`; reverse on `CreditMemoIssued` |

Events: `SalesOrderConfirmed`, `SalesOrderAwaitingApproval`, `SalesOrderReleased`, `SalesOrderCancelled`, `SalesOrderAmended`, `BackorderAllocated`.

---

## 7. Filament (group *Sales*)

### `SalesOrderResource`
- **Create/Edit page** (custom fast-entry layout):
  - Header: customer (`Select` with search on name/phone/account no.; shows status badge, credit status, available credit, overdue, tax exempt; `createOptionForm` quick customer), source (default Phone/InPerson), fulfillment method, ship-to (`Select` from customer addresses), requested date, customer PO, notes.
  - **Lines: `Repeater::relationship('lines')`** (table layout, `->live()`): product (search by SKU/barcode/name; barcode scan input above the repeater appends a line), unit (`Select` from `can_sell` units), qty, **available** (placeholder, chosen unit), **price** (prefilled; editable only within `override_price` + limit), last price (placeholder), discount %, lot expiry preview & badges (short-dated / closeout / sold as is), line total; cost & margin columns only with `view_cost`/`view_margin`.
  - Footer: order discount %, totals (subtotal, discounts, tax, shipping, total), first-order discount indicator.
  - Repeater editable in Draft only; later via `Amend`.
- **Table**: number, date, customer, seller, source, state badge, payment status badge, total, balance due, fulfillment. Tabs: Drafts · Awaiting approval · Awaiting payment · Released · Shipped · Invoiced · All. Filters: seller, source, channel, state, date. Seller default scope: own orders.
- **Header actions**: `Confirm`, `Amend`, `Cancel` (reason), `RepeatOrder`, `PrintOrder`, `EmailConfirmation`, `ReleaseReservation` (delayed), `SubstituteLine` (table action on line), `CollectPayment` (link to POS page, Cashier only).
- **Relation managers**: `ChecksRelationManager` (results + approval status), `ReservationsRelationManager` (lot/location, read-only), `BackordersRelationManager`, `PaymentsRelationManager` (Phase 10), `PickListsRelationManager` / `ShipmentsRelationManager` / `InvoicesRelationManager` (Phase 11), `ReturnsRelationManager` (Phase 12), `RevisionsRelationManager`, `ApprovalsRelationManager`, `ActivityRelationManager`.

### `QuoteResource`
- Form: customer, valid until (default + `quote_validity_days`), **Repeater::relationship('lines')** same columns (no reservation), notes.
- Actions: `Send` (PDF email), `ConvertToOrder`, `Decline`, `Duplicate`.

### `BackorderResource` — open backorders by product/customer; actions `Allocate now`, `Cancel`.
### `CommissionRuleResource` (Owner/Manager) — basis, rate, tiers **Repeater** (JSON), exclusions.
### `CommissionResource` — Seller sees own; Manager all; filters by period; export; action `Approve period`.

### Widgets (Seller dashboard): my open orders, my orders awaiting payment, my commission this month, my customers overdue.

---

## 8. Roles & permissions

### New permissions
```
view_any_quote, create_quote, update_quote, send_quote, convert_quote
view_any_sales_order, view_sales_order, create_sales_order, update_sales_order, confirm_sales_order,
amend_sales_order, cancel_sales_order, export_sales_order
scope_all_sales_orders                (else own orders)
override_price                        (within limit)
approve_discount_over_limit, approve_below_minimum_price, approve_credit_limit_override,
approve_credit_hold_override (owner)
release_reservation
view_any_backorder, allocate_backorder
manage_commission_rules, view_any_commission, scope_all_commissions, approve_commissions
```

### Matrix ("Sales orders" row)

| Permission | owner | manager | seller | cashier | inventory | accountant | cpa |
|---|---|---|---|---|---|---|---|
| quotes & orders create/confirm | ✓ | ✓ | own customers | – | – | – | – |
| view orders | ✓ | ✓ | own | for payment (POS) | released for picking | ✓ | ✓ |
| override price (within limit) | ✓ | ✓ | ✓ (limit) | – | – | – | – |
| approve discount / below min / credit limit | ✓ | ✓ (not own) | – | – | – | – | – |
| approve credit hold override | ✓ | – | – | – | – | – | – |
| amend / cancel | ✓ | ✓ | own (before picking) | – | – | – | – |
| view cost / margin on orders | ✓ | ✓ | – | – | – | ✓ | ✓ |
| commissions | ✓ | ✓ | own | – | – | ✓ | view |

Cashier has **no** update permission on lines (SoD) — only `collect_payment` (Phase 10).

---

## 9. Alerts
- *Approval needed* (discount, below min, credit, hold) → Manager/Owner; escalation.
- *Order to pick* → Inventory.
- *Order delayed* → Manager, Seller of order.
- *Backorder available* → Seller of order.
- *Out of stock* (on active product during order entry) → Manager, Sellers.
- *Unusual activity* (price overrides above daily count/value per user) → Owner.

---

## 10. Acceptance criteria / tests
- Mixed units on one order convert correctly to base qty; availability shown in chosen unit.
- Customer list price beats channel list; quantity break applies; closeout lot markdown applies.
- Discount within Seller limit → Confirmed; above → AwaitingApproval; Manager can't approve own order; approval → Confirmed + reserved.
- Credit hold customer → approval requires Owner.
- Confirm reserves FEFO lots respecting customer min shelf life; short qty → backorder.
- Quote creates no reservation; conversion re-prices if expired.
- Cashier cannot edit lines (UI hidden + policy + API).
- Amend after payment shows difference to collect/refund.
- Cancel before picking releases reservations.
- Backorder auto-allocates on stock arrival and notifies Seller.
- Commission created only when invoice is Paid; reversed by credit memo.
- Seller sees only own orders/customers; cost/margin absent in their views/exports.

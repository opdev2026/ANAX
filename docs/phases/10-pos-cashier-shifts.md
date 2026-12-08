# Phase 10 — Point of Sale: Registers, Cashier Shifts, Walk-in Sales & Order Payments

**Milestone:** M3 – Sales & POS
**Depends on:** 01 (PIN, approvals), 02, 04, 08, 09, 11 (invoice tables + `InvoiceService` — build first within M3)
**Unblocks:** 12 (counter refunds), 14 (cash/bank, card settlements), 13 (postings)
**Workflow reference:** Workflow 5 — *Walk-in retail sale and the cashier shift*; Workflow 4 step 8–9 (Cashier collects payment on a wholesale order)

---

## 1. Goal

A touch-friendly register (Filament `pos` panel) that replaces Fishbowl Checkout:

- **Shift** per Cashier per register: opening float count, no sale without an open shift, blind closing count by payment type, over/short, deposit, float left, Accountant approval; variance above tolerance alerts Accountant + Owner; a Cashier cannot approve their own variance.
- **Walk-in sale**: scan items, Retail price by piece/package, sales tax, optional customer account (else *Walk-in*), automatic promotions, manual discount/price change needs **Manager PIN**, cash / card / split, change calculation, receipt print/email, stock reduced from the counter location, sale posted.
- **Collect payment on sales orders** (Seller-created wholesale orders): open by order number or customer, take full payment or deposit, or mark on account; receipt; release to warehouse.
- Hold & recall sale; void/refund needs Manager PIN + reason; pay-outs with reason and receipt photo.
- Expired lot scan is blocked; unknown items cannot be sold.
- **Offline**: register keeps selling during a short outage and syncs afterwards (card payments rely on terminal offline mode).
- Hardware: barcode scanner (keyboard wedge), receipt printer, cash drawer (kick via printer), card terminal (Stripe Terminal / Authorize.net), several registers at once.

---

## 2. Workflow (Workflow 5)

### 2.1 Opening the shift
1. **Cashier** signs in to the POS panel (email + password once per device, then **personal PIN** for quick switch), selects/confirms the register (device bound to register).
2. Enters the **opening cash count** (denomination grid or total). System opens a `cashier_shift` tied to Cashier + register; one open shift per register and per cashier.

### 2.2 Walk-in sale
1. **Cashier** scans each item → `product_barcodes` resolves product + unit; system adds at **Retail** price (piece or package; units with `can_sell_retail`), FEFO lot from the `CTR` (counter) location (fallback: any sellable location in the warehouse per setting), applies sales tax.
   - Unknown barcode → search by name; an item not in catalog cannot be sold.
   - Expired / on-hold lot → blocked with "Set item aside" message.
2. **Cashier** optionally selects a customer account (search name/phone; sees name + balance due only), else sale recorded to the **Walk-in** customer.
3. **System** applies automatic promotions. Manual discount or price change → **Manager PIN** modal (`ApproveWithPin`, approver must have permission and limit; cannot be the cashier).
4. **Cashier** takes payment: cash (change computed), card on terminal (payment intent via `PaymentGateway`; card data never touches the app), or split across methods.
5. **System** prints/emails the receipt, issues stock (`PosSale` movement from counter location), creates the sales order (`source = Pos`, `channel = RetailCounter`, state **Closed** with an invoice marked Paid — Phase 11 `InvoiceService` reused), posts journal (Phase 13), kicks drawer.

### 2.3 Collect payment on an existing order (Workflow 4 step 8)
1. **Cashier** opens *Orders to collect* (Confirmed orders awaiting payment) → search by number/customer.
2. Sees totals and lines (read-only, **no editing**), balance due, existing deposits.
3. Takes payment (cash/card/check/ACH reference) in full or as a deposit; or *Post on account* (only if order flagged OnAccount-eligible by Phase 09 checks).
4. **System** records payment + allocation to the order (deposit liability until invoiced), prints/emails receipt, state → **Paid**, releases to warehouse (*Order to pick*).

### 2.4 Closing the shift
1. **Cashier** clicks *Close shift*, counts the drawer and enters totals by payment type (cash by denomination, card slips total, checks) **without seeing expected figures** (blind).
2. **System** compares counted vs expected per type, shows over/short.
3. **Cashier** records the bank deposit amount and float left in the drawer; prints shift report (Z-report).
4. Variance > `register_variance_tolerance_cents` → *Register variance* alert → Accountant, Owner. **Accountant** reviews and approves the shift (`RegisterVariance` approval; cashier cannot approve own). Approved shift posts over/short journal and moves cash to *Undeposited funds* (Phase 13/14).

### Exceptions
| Case | Handling |
|---|---|
| Void line / void sale before payment | Manager PIN + reason; listed on shift report |
| Void paid sale / refund | Manager PIN + reason → refund (Phase 12 return flow simplified at counter for same-day) |
| Item won't scan | Search by name; unknown item cannot be sold |
| Expired lot | Blocked; set aside |
| Internet outage | Offline mode (see §6) |
| Pay-out from drawer | Reason + receipt photo; reduces expected cash |
| Hold & recall | Sale saved as held cart on the register; recall later by the same or another cashier |

---

## 3. Enums & states

| Enum / State | Values |
|---|---|
| `ShiftState` | Open, Closing, Closed, Approved, Disputed |
| `PaymentMethod` | Cash, Card, Check, Ach, Zelle, StoreCredit, OnAccount, Online |
| `PaymentStatus` (payment record) | Pending, Authorized, Captured, Failed, Voided, Refunded, Returned (bounced) |
| `PaymentDirection` | In, Out (refund) |
| `CashMovementType` | Float, PayOut, PayIn, Drop, Deposit |
| `PosDeviceStatus` | Online, Offline, Syncing |

---

## 4. Migrations

```text
registers
  id, code unique, name, warehouse_id, counter_location_id -> locations,
  receipt_printer, card_terminal_id nullable, cash_drawer boolean,
  is_active, device_token nullable (bind device), timestamps

cashier_shifts
  id
  number                  string unique              // SHF-2026-000123
  register_id             foreignId -> registers
  cashier_id              foreignId -> users
  state                   string                     // ShiftState
  opened_at, closed_at, approved_at datetime nullable
  opening_float_cents     bigInteger
  expected_cash_cents, counted_cash_cents, cash_variance_cents bigInteger default 0
  expected_card_cents, counted_card_cents, card_variance_cents bigInteger default 0
  expected_check_cents, counted_check_cents, check_variance_cents bigInteger default 0
  total_variance_cents    bigInteger default 0
  deposit_cents           bigInteger default 0
  float_left_cents        bigInteger default 0
  sales_count             integer default 0
  sales_total_cents, tax_total_cents, refunds_total_cents, voids_count, payouts_total_cents
  approved_by             foreignId nullable -> users
  approval_note           text nullable
  timestamps
  unique open shift per register & per cashier (partial unique / app-level lock)

shift_counts
  id, cashier_shift_id cascade, type (opening|closing), payment_method,
  denominations json nullable, amount_cents, counted_by, created_at

payments                   (customer payments — shared with Phase 14)
  id
  number                  string unique              // PAY-2026-000123
  customer_id             foreignId -> customers
  direction               string                     // PaymentDirection
  method                  string                     // PaymentMethod
  status                  string                     // PaymentStatus
  amount_cents            bigInteger
  unapplied_cents         bigInteger default 0
  received_at             datetime
  reference               string nullable            // check no., ACH trace, Zelle id
  gateway                 string nullable            // stripe, authorize_net
  gateway_payment_id      string nullable            // payment intent / transaction id (no card data)
  card_brand, card_last4  string nullable
  cashier_shift_id        foreignId nullable -> cashier_shifts
  register_id             foreignId nullable
  bank_account_id         foreignId nullable         // Phase 14
  deposit_id              foreignId nullable         // Phase 14 bank deposit
  settlement_batch_id     foreignId nullable         // Phase 14
  received_by             foreignId -> users
  voided_by, voided_at, void_reason
  offline_uuid            uuid nullable unique        // idempotent offline sync
  timestamps

payment_allocations
  id
  payment_id              foreignId -> payments
  allocatable_type/id     morphs                     // sales_order (deposit), invoice (Phase 11/14)
  amount_cents            bigInteger
  allocated_at            datetime
  reversed_at             datetime nullable

cash_movements
  id, cashier_shift_id, type (CashMovementType), amount_cents, reason_code_id nullable,
  note, approved_by nullable, user_id, created_at
  (receipt photo via media)

held_sales
  id, register_id, cashier_id, customer_id nullable, cart json, label nullable, held_at, recalled_at nullable

pos_offline_batches
  id, register_id, uuid unique, payload json, received_at, processed_at nullable, errors json nullable
```

The **Walk-in** customer is seeded (`account_number = WALKIN`, type Retail).

---

## 5. Models

### `Register` — `warehouse()`, `counterLocation()`, `shifts()`, `openShift(): HasOne` (state Open).
### `CashierShift`
- Traits: `HasDocumentNumber`, `HasStates`, `HasApprovals`, `LogsActivity`, `Postable`.
- Relations: `register()`, `cashier(): BelongsTo<User>`, `counts(): HasMany<ShiftCount>`, `payments(): HasMany<Payment>`, `salesOrders(): HasMany<SalesOrder>`, `cashMovements(): HasMany`, `approver()`.
- Methods: `expectedByMethod(): array`, `recalculateExpected()`.
- Global scope for cashiers: own shifts only (`scope_all_shifts` bypasses).
### `ShiftCount`, `CashMovement` (`InteractsWithMedia`), `HeldSale`.
### `Payment`
- Traits: `HasDocumentNumber`, `HasStates`, `LogsActivity`, `Postable`.
- Relations: `customer()`, `allocations(): HasMany<PaymentAllocation>`, `shift()`, `register()`, `receiver()`, Phase 14 `bankAccount()`, `deposit()`, `settlementBatch()`.
- Methods: `allocateTo(Model $doc, Money $amount)`, `unapplied()`.
### `PaymentAllocation` — `payment()`, `allocatable(): MorphTo`.

`SalesOrder` gains `paymentAllocations(): MorphMany`, `cashierShift()`, `register()`. `User` gains `shifts()`.

---

## 6. Services / actions

| Class | Responsibility |
|---|---|
| `Actions\Pos\OpenShift` | Validate no open shift; opening count |
| `Actions\Pos\AddItemByBarcode` | Resolve product/unit; retail price; FEFO counter lot; expired block |
| `Actions\Pos\CompleteWalkInSale` | Create SO (Pos/Closed), payments, `PosSale` movements, invoice (Paid), journal, receipt |
| `Actions\Pos\CollectOrderPayment` | Payment + allocation (deposit), Paid/deposit status, release to warehouse |
| `Actions\Pos\HoldSale` / `RecallSale` |
| `Actions\Pos\VoidLine` / `VoidSale` | Manager PIN, reason, reversal |
| `Actions\Pos\RecordPayOut` | Reason + photo, approval if above setting |
| `Actions\Pos\CloseShift` | Blind count, variance, deposit, Z-report PDF, alert |
| `Actions\Pos\ApproveShift` | Accountant/Owner (not the cashier); over/short journal |
| `Services\Payments\PaymentGateway` (interface) → `StripeGateway` / `AuthorizeNetGateway` | create intent, capture, refund, terminal reader actions; webhooks update status |
| `Services\Pos\ReceiptPrinter` | ESC/POS via browser print (QZ Tray or WebUSB) + email receipt |
| **Offline mode** | POS page built as a Livewire/Alpine PWA: service worker caches catalog (sellable products, barcodes, retail prices, tax rates, promotions), carts stored in IndexedDB; offline sales get `offline_uuid`; on reconnect `POST /api/v1/pos/sync` → `pos_offline_batches` → `ProcessOfflineBatch` job replays sales idempotently; conflicts (stock now negative) create a *negative stock exception* for Manager review instead of failing the sale; card payments only if the terminal supports offline (store-and-forward) |

---

## 7. Filament — `pos` panel

| Page / Resource | Description |
|---|---|
| `OpenShiftPage` | Shown when no open shift; denomination grid |
| `Register` (custom page, home) | Left: scan field (autofocus), cart lines (qty +/−, unit toggle piece/package), customer chip; right: totals, promo badges, buttons *Discount* (PIN), *Hold*, *Recall*, *Void*, *Pay* → payment modal (cash keypad with change, card → terminal status, split rows **Repeater** of method + amount) |
| `OrdersToCollect` (table page) | Confirmed orders awaiting payment; row action *Collect* → read-only order infolist + payment modal (method, amount, full/deposit, reference) |
| `CustomerLookup` | name, phone, balance due (no other data) |
| `PayOutPage` | amount, reason, photo |
| `CloseShiftPage` | blind count by method, deposit amount, float left → summary with variance → print Z-report |
| `MyShiftReport` | current shift totals (no cost/margin) |
| `ManagerPinModal` (component) | approver selector + PIN; used by discount/void/refund/price change |

### Admin panel — group *POS*
**`RegisterResource`** — code, name, warehouse, counter location, printer, terminal, drawer, active; RM `ShiftsRelationManager`.
**`CashierShiftResource`**
- Table: number, register, cashier, opened/closed, sales total, variance (color), state. Filters: register, cashier, date, variance above tolerance.
- View: infolist (expected vs counted per method), RM `PaymentsRelationManager`, `SalesRelationManager`, `CashMovementsRelationManager`, `CountsRelationManager`.
- Actions: `Approve` (Accountant/Owner, not the cashier), `Dispute` (note), `PrintZReport`.
**`PaymentResource`** (shared with Phase 14) — list/view; Cashier sees own shift's payments only.

---

## 8. Roles & permissions

### New permissions
```
access_panel_pos (existing)
open_shift, close_shift, view_own_shift
scope_all_shifts
pos_sell, collect_payment, post_on_account, hold_sale
void_pos_line, void_paid_sale, approve_void_paid_sale        (Manager PIN)
pos_manual_discount (requires PIN approval), pos_price_change
record_pay_out, approve_pay_out
approve_register_variance
view_any_register, manage_registers
view_any_cashier_shift, view_any_payment, void_payment
```

### Matrix ("Point of sale" row)

| Permission | owner | manager | seller | cashier | inventory | accountant | cpa |
|---|---|---|---|---|---|---|---|
| open/close own shift, sell, collect payment | ✓ | ✓ | – | ✓ | – | – | – |
| see other cashiers' drawers (scope_all_shifts) | ✓ | ✓ | – | – | – | ✓ | ✓ |
| manual discount / price change / void (via PIN) | ✓ (PIN) | ✓ (PIN) | – | request only | – | – | – |
| approve register variance | ✓ | – | – | – (never own) | – | ✓ | – |
| pay-out | ✓ | ✓ | – | ✓ (reason+photo) | – | – | – |
| registers setup | ✓ | ✓ | – | – | – | – | – |
| shift reports | ✓ | ✓ | – | own | – | ✓ | ✓ |
| see cost/margin at POS | – (hidden in POS UI for everyone) | | | | | | |

---

## 9. Alerts
- *Register variance* → Accountant, Owner.
- *Unusual activity* (voids, refunds, overrides above daily count/value per user) → Owner.
- *Order to pick* when order payment collected → Inventory.
- *Payment failed* (card declined at terminal is shown inline; chargebacks in Phase 14).

---

## 10. Acceptance criteria / tests
- No sale possible without an open shift; one open shift per register & per cashier.
- Scan adds Retail price for piece/package; expired lot scan blocked; unknown barcode cannot be sold.
- Discount without Manager PIN is refused; PIN of the cashier themself is refused; approval recorded with `channel = pin`.
- Split payment cash + card totals the sale; change computed for cash.
- Walk-in sale issues stock from counter location, creates a Closed POS order and a Paid invoice, posts journal.
- Collecting payment on a Seller's order releases it to the warehouse; Cashier cannot edit lines.
- Closing count is blind; variance over tolerance alerts Accountant + Owner; cashier cannot approve own shift.
- Offline sales sync idempotently (same `offline_uuid` twice → one sale).
- Cashier never sees cost, margin, vendors, reports or other cashiers' drawers.

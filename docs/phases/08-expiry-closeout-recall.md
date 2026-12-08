# Phase 08 — Expiry, Closeout Management & Recall

**Milestone:** M2 – Inventory & Purchasing
**Depends on:** 02 (markdown rules), 04 (lots), 06 (receiving), 07 (disposals)
**Unblocks:** 09/10/16 (closeout pricing & blocking expired lots), 13 (NRV write-downs)
**Workflow reference:** Workflow 10 — *Expiry and closeout management*; requirements §7 (closeout control, valuation, recall)

---

## 1. Goal

Watch every dated lot from receipt to its last unit and push it to sale, markdown or write-off before its value is lost.

- **Nightly lot staging**: days to expiry → stage *Available → ShortDated → Closeout → Expired*, thresholds per category (Owner-set, e.g. 90/30 days), global defaults.
- Aging buckets: > 180, 91–180, 31–90, ≤ 30 days, expired.
- **Short-dated** lots: notified, sold first under FEFO, short-date badge for Sellers.
- **Weekly closeout review**: per-lot action — keep price, markdown, move to Closeout, bundle (kit), offer to specific customers.
- **Closeout stage**: closeout price rule applied, listed in *Close Out Deals* online, marked "sold as is".
- **Automatic markdown rules** (20% at 90 days, 40% at 30 days …) with *Closeout markdown applied* alert.
- **NRV write-down proposals** for lots whose expected selling price < cost → Accountant approval → journal.
- **Expired**: blocked from every channel and from picking; moved to Expired location; Manager decides return to vendor / donate / destroy; write-off approval; lot closed.
- Products without expiry: **slow-moving** list by days without sale for the same weekly review.
- **Recall**: from a lot number, list remaining stock + every customer who received it; put lot on hold in one action; open returns for affected customers.

---

## 2. Workflow (Workflow 10)

1. **System** (nightly, 01:00 warehouse time) computes `days_to_expiry` for every lot with stock and sets its stage using category thresholds (`categories.expiry_short_dated_days`, `expiry_closeout_days`) or `InventorySettings` defaults. Stage changes are recorded in `lot_stage_histories`. Alerts at configured days (90/60/30 per category) → *Expiry approaching* → Manager, Inventory, Owner.
2. Lot becomes **ShortDated** → Manager + Warehouse notified; still allocated first by FEFO; Sellers see a "Short-dated (45 d)" badge on order lines.
3. **Manager** opens the weekly **Closeout review** (generated every Monday): list of short-dated lots and slow movers with qty, cost (`view_cost`), current price, days left, suggested action. Chooses per lot:
   - *Keep price*
   - *Apply markdown* (% or new price per unit) → `lot_markdowns`
   - *Move to Closeout* (stage Closeout now)
   - *Bundle* → creates a draft kit build (Phase 07)
   - *Offer to customers* → selects customers → creates draft quotes (Phase 09) / email offer
4. When a lot reaches the **Closeout threshold** the system applies the closeout price rule (markdown rule with `move_to_closeout`), sets `lots.closeout_price_cents`, `is_sold_as_is = true`, lists it in *Close Out Deals* on the storefront (if product web-enabled) — *Closeout markdown applied* → Manager, Sellers.
5. **Accountant** receives a list of lots whose expected selling price (closeout/markdown price) < unit cost; system proposes **NRV write-down** = (cost − NRV) × qty; Accountant approves (above limit Owner) → journal Dr *Inventory write-down expense* / Cr *Inventory valuation allowance* (or direct inventory credit, per CPA); lot carrying cost updated.
6. On the expiry date the lot becomes **Expired**: stage Expired, all balances status → Expired (status-change movements), reservations released (affected orders re-allocated or backordered, Seller notified), blocked in every channel (`Lot::sellable()` excludes) — *Lot expired* → Manager, Inventory.
7. **Warehouse** moves expired stock to the `EXP` location (task generated). **Manager** decides: *Return to vendor* (if agreement allows → Phase 12 vendor return), *Donate*, or *Destroy* → creates a Disposal (Phase 07).
8. **Manager** approves the write-off (above limit Owner) → posts to *Expired stock expense*; when qty reaches 0 lot stage → **WrittenOff** / **Depleted**.

**Closeout bought as closeout:** lots received on a Closeout PO start in stage *Closeout* with their own cost and price (Phase 06) and follow steps 4–8.

### Exceptions
- Products without expiry → slow-moving list (no sale for `slow_moving_days`) in the same weekly review.
- Expiry entered wrongly → only Manager can correct (`correct_lot_expiry`, Phase 04), logged; stage recalculated immediately.
- Customer minimum shelf life → picking/reservation skips lots below `customers.min_shelf_life_days` (Phase 04 ReservationService).

### Recall
1. **Manager** opens *Recall*, enters lot number(s) (or product + date range).
2. **System** shows: remaining stock by location/status, and **every customer who received the lot** (via shipment/POS movements → sales order → customer) with qty, date, invoice.
3. *Put on hold* → all balances status OnHold in one action (reservations released).
4. *Open returns* → creates customer return requests (Phase 12) for selected customers; *Notify customers* sends a templated email.
5. *Return to vendor* → draft vendor return.

---

## 3. Enums

| Enum | Values |
|---|---|
| `LotStage` (Phase 04) | Quarantine, Available, ShortDated, Closeout, Expired, WrittenOff, Depleted |
| `AgingBucket` | Over180, From91To180, From31To90, UpTo30, Expired, NoExpiry |
| `CloseoutAction` | KeepPrice, Markdown, MoveToCloseout, Bundle, OfferToCustomers, ReturnToVendor, Donate, Destroy |
| `WriteDownState` | Proposed, Approved, Posted, Rejected |
| `RecallState` | Open, OnHold, Closed |

---

## 4. Migrations

```text
lot_stage_histories
  id, lot_id -> lots, from_stage, to_stage, days_to_expiry integer nullable,
  reason string (nightly|manual|receipt|expiry_correction), user_id nullable, created_at

lot_markdowns
  id
  lot_id                  foreignId -> lots
  markdown_rule_id        foreignId nullable -> markdown_rules
  closeout_review_line_id foreignId nullable
  previous_price_cents    bigInteger nullable        // per base unit
  new_price_cents         bigInteger
  discount_percent        decimal(7,4) nullable
  effective_from          datetime
  effective_to            datetime nullable
  applied_by              foreignId nullable -> users   // null = automatic
  timestamps

closeout_reviews
  id, number unique (COR-2026-W49), week_starting date, warehouse_id nullable,
  state (open|completed), reviewed_by nullable, completed_at nullable, timestamps

closeout_review_lines
  id, closeout_review_id cascade, lot_id nullable, product_id,
  qty_base, unit_cost_cents, current_price_cents, days_to_expiry nullable, days_without_sale nullable,
  suggested_action, chosen_action nullable, new_price_cents nullable, target_customer_ids json nullable,
  result_type/result_id nullableMorphs (kit build, quote, disposal, vendor return), note nullable

nrv_writedowns
  id, number unique (NRV-…), lot_id, qty_base, unit_cost_cents, nrv_per_unit_cents,
  writedown_cents, state (WriteDownState), proposed_at, approved_by nullable, approved_at nullable,
  journal_entry_id nullable (Phase 13), timestamps

recalls
  id, number unique (RCL-…), reason text, vendor_id nullable, state (RecallState),
  opened_by, closed_by nullable, closed_at nullable, timestamps

recall_lots
  id, recall_id cascade, lot_id

recall_customers
  id, recall_id cascade, customer_id, lot_id, sales_order_id nullable, invoice_id nullable,
  qty_base, shipped_at, notified_at nullable, customer_return_id nullable (Phase 12)
```

Settings additions (`InventorySettings`): `short_dated_days_default` (90), `closeout_days_default` (30), `expiry_alert_days` ([90,60,30]), `slow_moving_days` (60), `closeout_review_weekday` (Mon).

---

## 5. Models

- **`Lot`** (extends Phase 04): `stageHistories(): HasMany`, `markdowns(): HasMany<LotMarkdown>`, `currentMarkdown(): HasOne` (latest effective), `writedowns(): HasMany<NrvWritedown>`, `recalls(): BelongsToMany<Recall>`; methods `effectivePrice(ProductUnit $unit): Money`, `stageFor(int $days, Category $c): LotStage`.
- **`LotStageHistory`** — `lot()`, `user()`.
- **`LotMarkdown`** — `lot()`, `rule()`, `appliedBy()`; scope `effective()`.
- **`CloseoutReview`** — `HasDocumentNumber`; `lines()`, `reviewer()`.
- **`CloseoutReviewLine`** — `review()`, `lot()`, `product()`, `result(): MorphTo`.
- **`NrvWritedown`** — `HasDocumentNumber`, `HasApprovals`, `Postable`; `lot()`, `approver()`.
- **`Recall`** — `HasDocumentNumber`, `LogsActivity`; `lots(): BelongsToMany<Lot>`, `customers(): HasMany<RecallCustomer>`, `vendor()`.
- **`RecallCustomer`** — `recall()`, `customer()`, `lot()`, `salesOrder()`, `invoice()`, `customerReturn()`.

`PriceResolver` (Phase 02) now checks lot: if the allocated lot has an effective markdown or closeout price, that price wins for that line.

---

## 6. Jobs / actions / services

| Class | Responsibility |
|---|---|
| `Jobs\StageLotsNightly` | Recompute stage for every lot with stock; history; status-change movements for Expired; release reservations; alerts |
| `Jobs\ApplyMarkdownRules` (nightly, after staging) | Match rules by product/category/type & days → `lot_markdowns`; move to Closeout when rule says; alert |
| `Jobs\GenerateCloseoutReview` (weekly) | Short-dated lots + slow movers → review lines with suggested action |
| `Jobs\ProposeNrvWritedowns` (nightly) | Lots where effective price < cost → proposals; Accountant digest |
| `Actions\Closeout\ApplyReviewDecision` | Per action: markdown / closeout / kit draft / draft quotes / disposal / vendor return |
| `Actions\Closeout\ApproveNrvWritedown` | Journal + lot cost update |
| `Services\Trace\LotTraceService` | Forward trace (lot → movements → customers/invoices) & backward (lot → receipt → PO → vendor; kit components) |
| `Actions\Recall\OpenRecall`, `HoldRecallLots`, `NotifyRecallCustomers`, `OpenRecallReturns`, `CloseRecall` |

---

## 7. Filament

### Group *Warehouse*
**`ExpiryDashboard` page** — widgets: stock value by stage (`view_cost`) / qty by stage, aging buckets chart, lots expiring in 30 days table, slow movers.

**`LotResource`** (Phase 04) additions: columns stage, days to expiry, aging bucket, effective price, markdown %; filters by bucket/stage; actions `ApplyMarkdown`, `MoveToCloseout`, `Trace`; RM `StageHistoryRelationManager`, `MarkdownsRelationManager`, `WritedownsRelationManager`.

**`CloseoutReviewResource`**
- Table: week, lines, completed %, state.
- View: RM `LinesRelationManager` with inline `SelectColumn` *chosen action*, `TextInputColumn` new price; bulk actions `ApplyMarkdown %`, `MoveToCloseout`, `CreateDisposal`, `CreateVendorReturn`; header action `Complete review`.

**`NrvWritedownResource`** (group *Accounting*) — proposals; actions `Approve` (Accountant, Owner above limit), `Reject`; shows cost, NRV, write-down.

**`RecallResource`**
- Form: reason, vendor, lots (`Select multiple` searchable by lot number/product).
- View: infolist summary; RM `RemainingStockRelationManager` (balances of the lots), `CustomersRelationManager` (customer, qty, shipped date, invoice link, notified, return); header actions `PutOnHold`, `NotifyCustomers`, `OpenReturns`, `ReturnToVendor`, `Close`.

**`LotTrace` page** — enter lot → tree view backwards (vendor, PO, receipt, kit components) and forwards (orders, customers, invoices, disposals).

---

## 8. Roles & permissions

### New permissions
```
view_expiry_dashboard
view_any_closeout_review, decide_closeout_review
apply_lot_markdown, move_lot_to_closeout
view_any_nrv_writedown, approve_nrv_writedown
view_any_recall, create_recall, hold_lot (existing), notify_recall_customers, close_recall
view_lot_trace
```

### Matrix

| Permission | owner | manager | seller | cashier | inventory | accountant | cpa |
|---|---|---|---|---|---|---|---|
| expiry dashboard | ✓ | ✓ | – | – | ✓ (qty only) | ✓ | ✓ |
| closeout review decide | ✓ | ✓ | – | – | – | – | – |
| markdown / move to closeout | ✓ | ✓ | – | – | – | – | – |
| see short-date badge & closeout price | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ |
| NRV write-down approve | ✓ | – | – | – | – | ✓ (≤ limit) | view |
| recall create / hold / notify | ✓ | ✓ | – | – | view | view | – |
| lot trace | ✓ | ✓ | – | – | ✓ | ✓ | ✓ |
| write-off approve | ✓ | ✓ (≤ limit) | – | – | – | – | – |

---

## 9. Alerts
- *Expiry approaching* (90/60/30, per category) → Manager, Inventory, Owner.
- *Lot expired* → Manager, Inventory.
- *Closeout markdown applied* → Manager, Sellers.
- *Slow-moving stock* → Manager, Owner.
- *Approval needed* (write-down, write-off).

---

## 10. Acceptance criteria / tests
- Nightly job moves a lot through Available → ShortDated → Closeout → Expired at configured thresholds (category overrides global).
- Expired lot: excluded from availability, POS scan blocked ("set aside"), storefront hidden, pick refused; existing reservations released and orders re-allocated or backordered.
- Markdown rule 20%@90d / 40%@30d sets the effective lot price; `PriceResolver` returns it.
- Closeout lot shows in storefront closeout section with best-by date, qty left and sold-as-is notice; disappears when sold out or expired.
- NRV proposal created when effective price < cost; approval posts journal.
- Recall lists every customer who received the lot (including POS sales to named customers) and holds all remaining stock in one action.
- Expiry correction by non-Manager is refused; correction recalculates stage and logs.

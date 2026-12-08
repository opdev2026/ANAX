# Phase 07 — Inventory Control: Counts, Adjustments, Transfers, Unit Handling, Kits, Disposals, Replenishment

**Milestone:** M2 – Inventory & Purchasing
**Depends on:** 04, 06
**Unblocks:** 18 (go-live count), 13 (variance / write-off postings)
**Workflow reference:** Workflow 9 — *Stock count, adjustments and transfers*; requirements §7 (unit handling, kits, disposal, samples, replenishment, pick-bin refill)

---

## 1. Goal

Keep stock records true: every change has a person, a reason and (where required) an approval before it touches stock or the books.

- **Stock counts**: full physical and rolling cycle counts by zone, category, or ABC value class; blind counting; movement freeze; variance by qty & value; recount above tolerance by a different person; approval; posting to stock + inventory variance account.
- **Manual adjustments** with reason codes (damage, expiry, theft, sample, internal use, count variance); nothing changes until approved; above value → Owner.
- **Transfers** bin-to-bin and warehouse-to-warehouse with in-transit and receipt confirmation; transfer variance.
- **Unit handling**: break pallet → cartons → pieces and repack, stock and cost following automatically.
- **Kits & assortments**: build mixed cartons/bundles/display packs from components and break down again; component lots/cost roll into the kit.
- **Disposal, samples, donations** as their own movement types with reason, photo, recipient, value, approval.
- **Replenishment** (min/max/reorder point — feeds Phase 05) and **pick-bin refill tasks** (bulk → pick face, oldest expiry first).

---

## 2. Workflows

### 2.1 Stock count (Workflow 9)
1. **Manager** schedules a count: type Full / Cycle; scope = warehouse, zones, categories, ABC class, or specific bins/products; date; blind flag; freeze flag; counters assigned. (Cycle-count calendar job proposes counts: A items monthly, B quarterly, C twice a year; plus any bin flagged by a short pick.)
2. **System** (on *Start*) snapshots expected qty per bin × product × lot into `stock_count_lines` (hidden from counters), sets status **Counting**, freezes the bins/zones if requested (`locations.is_frozen = true` → `InventoryService` refuses movements).
3. **Warehouse** scans each bin, then product + lot (or pallet — one scan counts the whole pallet), enters qty in any unit. System quantity is **never shown** (blind). Items found that weren't expected are added as new lines.
4. **System** computes variance qty and value per line (value at lot cost).
5. Lines where |variance| > tolerance (`count_tolerance_percent` or `count_tolerance_value_cents`) are flagged **Recount** and assigned to a **different** user (validated). Status **Review** when all counts are in.
6. **Manager** reviews final differences, enters a reason code per variance line. If total |value| > `adjustment_approval_value_cents` → `RequestApproval(CountVariance)` to Owner. Status **Approved**.
7. **System** posts: `CountAdjustment` movements per line, journal Dr/Cr *Inventory* vs *Inventory variance (shrinkage)* with the count as reference, unfreezes bins → **Posted**. *Count variance* alert above tolerance → Manager, Owner.

> **Go-live count** (Phase 18) uses the same feature with type `Opening`: expected = 0, every counted qty becomes an `OpeningBalance` movement.

### 2.2 Manual adjustment
1. **Warehouse** creates an adjustment: lines with product, lot, bin, qty (+/−), reason code (damage, expiry, theft, sample, internal use), note, photo when reason requires.
2. Status **Pending approval** → **Manager** approves; above value limit → **Owner**. Requester can't approve own (SoD). *Nothing moves until approval.*
3. **System** posts `Adjustment` movements and journal to the reason code's GL account (e.g. Inventory write-off, Shrinkage, Samples expense).

### 2.3 Transfer
1. **Warehouse** creates a transfer: type Bin-to-bin (same warehouse, immediate) or Warehouse-to-warehouse.
2. Scans goods out (product/lot/pallet + qty). Warehouse→warehouse: stock moves to the `TRANSIT` location of the destination, status **In transit**, visible as `qty_in_transit`.
3. Receiving side scans goods in to a bin. Shortfall → **transfer variance** line → Manager decides (adjust with reason / investigate). Status **Received**.

### 2.4 Unit break & repack
- **Break**: select pallet/carton (scan) → choose target unit (carton/piece) → system moves qty (all stock is in base units so qty is unchanged) but updates pallet/lot location linkage and records a `UnitBreak` movement for traceability; the picked remainder stays in the bin. Triggered automatically during picking when pieces are taken from a carton (Phase 11).
- **Repack**: combine pieces into cartons (e.g. repack loose pieces into a 12/CS) → `Repack` movement; optional new carton label.
- Cost follows automatically because cost is per base unit per lot.

### 2.5 Kits & assortments
1. **Manager** defines a kit product (`products.is_kit = true`) with a bill of components (product, unit, qty) — *not manufacturing BOM; assembly only*.
2. **Warehouse** creates a **Kit build**: qty of kits, picks components (FEFO lots), system issues components (`KitBuild` out), receives kits into a new lot whose cost = Σ component cost and expiry = earliest component expiry; component lots recorded for trace.
3. **Kit break** reverses: issues kit lot, returns components to their original lots.

### 2.6 Disposal, samples, donations
1. **Warehouse/Manager** creates disposal (type Disposal / Sample / Donation / InternalUse): lines (product, lot, location, qty), reason, photo (required for disposal), recipient (sample/donation), value shown.
2. Approval: Manager; above value → Owner.
3. **System** issues stock with the movement type; journal to the matching account (Expired/damaged stock expense, Samples & promotion, Donations).

### 2.7 Replenishment & pick-bin refill
- Product min/max/reorder point (Phase 02 fields) drive the reorder list (Phase 05).
- Hourly job: for each pick-face location with `min_qty`, if on-hand < min → create **replenishment task** from bulk locations (oldest expiry first) for `max_qty − on_hand`, rounded to cartons. Warehouse performs it via scan (bin → bin transfer).

---

## 3. Enums & states

| Enum / State | Values |
|---|---|
| `StockCountState` | Scheduled, Counting, Review, Approved, Posted, Cancelled |
| `StockCountType` | Full, Cycle, Opening, Spot |
| `CountLineStatus` | Pending, Counted, Recount, Final |
| `AbcClass` | A, B, C |
| `AdjustmentState` | Draft, PendingApproval, Approved, Posted, Rejected |
| `TransferState` | Draft, InTransit, Received, Completed, Cancelled |
| `TransferType` | BinToBin, WarehouseToWarehouse |
| `KitBuildType` | Build, Break |
| `DisposalType` | Disposal, Sample, Donation, InternalUse |
| `ReplenishmentTaskStatus` | Open, InProgress, Done, Cancelled |

---

## 4. Migrations

```text
stock_counts
  id
  number                  string unique              // CNT-2026-0001
  warehouse_id            foreignId -> warehouses
  type, state             string
  scope                   json                       // {zones:[], categories:[], abc:[], locations:[], products:[]}
  is_blind                boolean default true
  freeze_movements        boolean default false
  scheduled_for           date
  started_at, review_at, approved_at, posted_at datetime nullable
  approved_by             foreignId nullable -> users
  total_variance_value_cents bigInteger default 0
  notes                   text nullable
  created_by, timestamps

stock_count_assignments
  id, stock_count_id cascade, user_id, zone_id nullable, location_id nullable

stock_count_lines
  id
  stock_count_id          foreignId -> stock_counts cascade
  location_id, product_id, product_variant_id nullable, lot_id nullable, pallet_id nullable
  expected_qty            decimal(18,4)              // hidden from counters
  counted_qty             decimal(18,4) nullable
  counted_by              foreignId nullable -> users
  counted_at              datetime nullable
  recount_qty             decimal(18,4) nullable
  recounted_by            foreignId nullable -> users   // must differ from counted_by
  recounted_at            datetime nullable
  final_qty               decimal(18,4) nullable
  variance_qty            decimal(18,4) nullable
  unit_cost_cents         bigInteger nullable
  variance_value_cents    bigInteger nullable
  reason_code_id          foreignId nullable -> reason_codes
  status                  string                     // CountLineStatus
  is_unexpected           boolean default false
  timestamps

stock_adjustments
  id, number unique (ADJ-…), warehouse_id, state, reason_code_id (header default), notes,
  total_value_cents, requested_by, approved_by, approved_at, posted_at,
  stock_count_id nullable -> stock_counts (when generated by a count), timestamps

stock_adjustment_lines
  id, stock_adjustment_id cascade, product_id, product_variant_id nullable, lot_id, location_id,
  qty_delta decimal(18,4) (signed), uom_id nullable, uom_qty nullable,
  unit_cost_cents, value_cents, reason_code_id, note nullable

transfers
  id, number unique (TRF-…), type, state,
  from_warehouse_id, to_warehouse_id,
  shipped_at, shipped_by, received_at, received_by,
  notes, created_by, timestamps

transfer_lines
  id, transfer_id cascade, product_id, product_variant_id nullable, lot_id, pallet_id nullable,
  from_location_id, to_location_id nullable,
  qty_sent decimal(18,4), qty_received decimal(18,4) nullable, variance_qty decimal(18,4) nullable,
  variance_reason_code_id nullable

unit_conversions            (break/repack log)
  id, number unique (UBR-…), type (break|repack), product_id, lot_id, location_id,
  from_unit_id, from_uom_qty, to_unit_id, to_uom_qty, pallet_id nullable,
  source_type/source_id nullableMorphs (pick line when automatic), user_id, created_at

kit_components
  id, kit_product_id -> products, component_product_id -> products,
  component_unit_id -> product_units, qty decimal(18,4)
  unique(kit_product_id, component_product_id)

kit_builds
  id, number unique (KIT-…), type (KitBuildType), kit_product_id, qty decimal(18,4),
  warehouse_id, location_id, kit_lot_id nullable -> lots, state (draft|posted|voided),
  total_cost_cents, user_id, posted_at, timestamps

kit_build_lines
  id, kit_build_id cascade, component_product_id, lot_id, location_id, qty_base, unit_cost_cents

disposals
  id, number unique (DSP-…), type (DisposalType), warehouse_id, state (draft|pending_approval|approved|posted|rejected),
  reason_code_id, recipient_name nullable, recipient_details nullable, total_value_cents,
  requested_by, approved_by, approved_at, posted_at, notes, timestamps

disposal_lines
  id, disposal_id cascade, product_id, lot_id, location_id, qty_base, unit_cost_cents, value_cents

replenishment_tasks
  id, product_id, lot_id nullable, from_location_id, to_location_id,
  qty_base, status, assigned_to nullable, completed_by nullable, completed_at nullable, timestamps

product_abc_classes         (refreshed monthly)
  product_id, warehouse_id, abc_class, annual_value_cents, computed_at
```

---

## 5. Models

| Model | Traits | Key relations |
|---|---|---|
| `StockCount` | HasDocumentNumber, HasStates, HasApprovals, LogsActivity, Postable | `warehouse()`, `lines()`, `assignments()`, `adjustment(): HasOne<StockAdjustment>`, `approver()` |
| `StockCountLine` | — | `stockCount()`, `location()`, `product()`, `lot()`, `pallet()`, `counter()`, `recounter()`, `reasonCode()` |
| `StockAdjustment` | HasDocumentNumber, HasStates, HasApprovals, LogsActivity, Postable, InteractsWithMedia | `lines()`, `reasonCode()`, `stockCount()`, `requester()`, `approver()`, `movements(): MorphMany` |
| `StockAdjustmentLine` | — | `adjustment()`, `product()`, `lot()`, `location()`, `reasonCode()` |
| `Transfer` | HasDocumentNumber, HasStates, LogsActivity | `lines()`, `fromWarehouse()`, `toWarehouse()`, `reservations(): MorphMany` |
| `TransferLine` | — | `transfer()`, `product()`, `lot()`, `pallet()`, `fromLocation()`, `toLocation()` |
| `UnitConversion` | LogsActivity | `product()`, `lot()`, `location()`, `fromUnit()`, `toUnit()`, `source(): MorphTo` |
| `KitComponent` | — | `kit(): BelongsTo<Product>`, `component(): BelongsTo<Product>`, `unit()` |
| `KitBuild` | HasDocumentNumber, Postable | `kitProduct()`, `kitLot()`, `lines()` |
| `Disposal` | HasDocumentNumber, HasStates, HasApprovals, InteractsWithMedia, Postable | `lines()`, `reasonCode()` |
| `ReplenishmentTask` | — | `product()`, `lot()`, `fromLocation()`, `toLocation()`, `assignee()` |

`Product` gains `kitComponents(): HasMany<KitComponent>` (fk `kit_product_id`) and `usedInKits()`.

---

## 6. Actions / jobs

| Class | Responsibility |
|---|---|
| `Actions\Counts\ScheduleCount`, `StartCount` (snapshot + freeze), `RecordCount`, `RequestRecount` (assign different user), `SubmitCountForReview`, `ApproveCount`, `PostCount` (movements + journal + unfreeze), `CancelCount` (unfreeze) |
| `Jobs\ProposeCycleCounts` (weekly) | ABC-based calendar + short-pick bins |
| `Jobs\RecalculateAbcClasses` (monthly) | Pareto on 12-month COGS value |
| `Actions\Adjustments\SubmitAdjustment`, `ApproveAdjustment`, `PostAdjustment`, `RejectAdjustment` |
| `Actions\Transfers\ShipTransfer`, `ReceiveTransfer`, `CancelTransfer` |
| `Actions\Units\BreakUnit`, `RepackUnit` |
| `Actions\Kits\BuildKit`, `BreakKit` |
| `Actions\Disposals\SubmitDisposal`, `ApproveDisposal`, `PostDisposal` |
| `Jobs\GenerateReplenishmentTasks` (hourly) / `Actions\Replenishment\CompleteTask` |

---

## 7. Filament

### Admin panel — group *Warehouse*

**`StockCountResource`**
- Form: warehouse, type, scope builder (zones `Select multiple`, categories, ABC class, specific locations/products), scheduled date, blind, freeze, **Repeater::relationship('assignments')** (user, zone/location).
- Table: number, type, warehouse, scheduled, state, lines counted %, variance value (`view_cost`).
- Actions: `Start`, `SubmitForReview`, `Approve` (Manager/Owner), `Post`, `Cancel`, `PrintCountSheets` (PDF by bin, without system qty).
- RM: `LinesRelationManager` — in Review: columns expected (hidden while Counting), counted, recount, final, variance qty/value, reason code (`SelectColumn`), status; table actions `RequestRecount` (choose different user), `AcceptCount`; filter *above tolerance*.

**`StockAdjustmentResource`**
- Form: warehouse, header reason, notes, photos, **Repeater::relationship('lines')** → product, lot (filtered by product), location, qty delta, unit, reason, note; live value total (`view_cost`).
- Actions: `Submit`, `Approve`, `Reject`, `Post` (auto after approve).
- RM: `MovementsRelationManager`, `ApprovalsRelationManager`.

**`TransferResource`**
- Form: type, from/to warehouse, **Repeater::relationship('lines')** → product, lot, pallet, from location, to location, qty.
- Actions: `Ship`, `Receive` (enter received qty per line), `Cancel`.

**`KitComponentsRelationManager`** on Product (when `is_kit`) — component, unit, qty.
**`KitBuildResource`** — kit product, qty, location; preview of component lots (FEFO); actions `Post`, `Break`.
**`DisposalResource`** — type, reason, recipient, photos, **Repeater::relationship('lines')**; actions `Submit`, `Approve`, `Post`.
**`ReplenishmentTaskResource`** — list/assign.
**`UnitConversionResource`** — read-only log.

### Warehouse panel pages
- `CountSheet` (scan bin → scan product/lot/pallet → qty; blind).
- `QuickAdjustment` (scan, qty, reason, photo → submit).
- `TransferOut` / `TransferIn` (scan).
- `BreakUnit` (scan carton/pallet → target unit).
- `ReplenishmentQueue` (scan from-bin → scan to-bin).

---

## 8. Roles & permissions

### New permissions
```
view_any_stock_count, create_stock_count, start_stock_count, record_stock_count, approve_count_variance, post_stock_count, cancel_stock_count
view_any_stock_adjustment, create_stock_adjustment, approve_stock_adjustment_over_value, approve_stock_adjustment, post_stock_adjustment
view_any_transfer, create_transfer, ship_transfer, receive_transfer, cancel_transfer
break_unit, repack_unit
manage_kits, build_kit, break_kit
view_any_disposal, create_disposal, approve_write_off, post_disposal
view_any_replenishment_task, perform_replenishment
```

### Matrix

| Permission | owner | manager | seller | cashier | inventory | accountant | cpa |
|---|---|---|---|---|---|---|---|
| schedule/start count | ✓ | ✓ | – | – | – | – | – |
| record count (blind) | ✓ | ✓ | – | – | ✓ | – | – |
| approve count variance (≤ limit) | ✓ | ✓ | – | – | – | – | – |
| approve count/adjustment above value | ✓ | – | – | – | – | – | – |
| create adjustment | ✓ | ✓ | – | – | ✓ | – | – |
| approve adjustment | ✓ | ✓ (not own) | – | – | – | – | – |
| transfers / unit break / repack | ✓ | ✓ | – | – | ✓ | – | – |
| kits define | ✓ | ✓ | – | – | – | – | – |
| kit build/break | ✓ | ✓ | – | – | ✓ | – | – |
| disposals create | ✓ | ✓ | – | – | ✓ | – | – |
| disposals approve | ✓ | ✓ | – | – | – | – | – |
| view variance values / costs | ✓ | ✓ | – | – | – | ✓ | ✓ |

---

## 9. Alerts
- *Count variance* above tolerance → Manager, Owner.
- *Approval needed* (adjustment/disposal/count over limit).
- *Unusual activity*: adjustments above daily count/value per user → Owner.
- Transfer variance → Manager.

---

## 10. Acceptance criteria / tests
- Counter never sees expected qty (not in HTML, not in API).
- Recount must be by a different user (validation).
- Frozen bins refuse any movement until the count posts or is cancelled.
- Posting a count writes one `CountAdjustment` per variance line and a journal entry referencing the count.
- Adjustment does not move stock before approval; approver ≠ requester.
- Transfer W→W shows stock as in transit; receive with shortfall records variance.
- Breaking a carton keeps total base qty and cost unchanged and logs the conversion.
- Kit build: kit lot cost = Σ components; kit expiry = earliest component expiry; trace lists component lots.
- Disposal requires photo when reason requires it; posts to the reason's GL account.
- Pick face below min creates a replenishment task from the oldest-expiry bulk lot.

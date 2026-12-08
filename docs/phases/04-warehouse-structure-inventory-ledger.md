# Phase 04 — Warehouse Structure & Inventory Ledger

**Milestone:** M2 – Inventory & Purchasing
**Depends on:** 01, 02, 03
**Unblocks:** 05–12 (every document that moves or reserves stock)

---

## 1. Goal

The inventory engine every other module writes through:

- Multiple **warehouses** → **zones** → **locations** (aisle/rack/bin), with special areas: receiving, quarantine, damaged, returns, expired, staging, counter (POS), in-transit.
- **Lots** for every stock receipt (vendor lot/expiry when tracked, internal lot otherwise) so FIFO, FEFO, landed-cost valuation and recall trace all work from one structure.
- **Pallets** (license plates) carrying product/lot/qty, mixed pallets allowed.
- **Stock balances** per product × variant × lot × location × status — on hand, reserved, available; plus on order / in transit per product.
- An **immutable stock movement ledger**: every change has user, time, source document, lot, from/to location, qty, unit cost. No deletes — corrections are reversing movements.
- **Reservations** (soft allocation by order line → lot/location) and the rule **no negative stock**.
- Costing: method chosen once at setup (**weighted average** expected, FIFO supported) via `InventorySettings::costing_method`, locked after the first receipt.

> Opening balances are loaded in Phase 18 after the go-live physical count. Today all Fishbowl stock is in one location ("Main-Receiving"); bins are built from scratch here.

---

## 2. Workflow

### 2.1 Set up the warehouse
1. **Owner/Manager** creates warehouse(s): code, name, address, time zone, is_default.
2. Creates zones (e.g. A – Fast pick, B – Bulk, RCV, QUA, DMG, RET, EXP, STG, CTR).
3. Creates locations in bulk with a generator: aisle range × rack range × level range × bin range → codes like `A-01-02-03`. Each location: type, capacity (pallets / cubic ft / max weight), pick sequence (route order), is_pick_face, product fixed-bin assignment (optional).
4. **System** auto-creates per warehouse the mandatory system locations: `RCV`, `QUA`, `DMG`, `RET`, `EXP`, `STG-WILLCALL`, `STG-DELIVERY`, `CTR` (POS counter), `TRANSIT`.
5. Prints bin labels (Phase 06 label service).

### 2.2 How stock changes (used by all later phases)
Every module calls **one service**: `InventoryService::move(MovementData)` inside a DB transaction:
1. Validate: product active (or allowed), lot status allows the move, destination location accepts the status, **resulting balance ≥ 0** (row lock with `lockForUpdate`).
2. Write `stock_movements` row (immutable).
3. Update `stock_balances` (upsert source −qty, destination +qty).
4. Update cost (average cost recalculation on receipts; FIFO consumes lot cost).
5. Fire `StockMoved` event → listeners: posting engine (Phase 13), backorder release (Phase 09), low/out-of-stock alerts (Phase 17), web stock cache (Phase 16).

### 2.3 Stock statuses
| Status | Sellable | Typical location |
|---|---|---|
| Available | ✓ | storage / pick / counter |
| Reserved | (allocated) | any available location — tracked as `reserved_qty`, not a separate row |
| Quarantine | – | QUA |
| OnHold | – | anywhere (recall/hold action) |
| Damaged | – | DMG |
| Expired | – | EXP (auto from lot stage, Phase 08) |
| Returned | – | RET (awaiting inspection) |

Every status change is a movement of type `StatusChange` with user + reason (logged in `stock_movements`).

### 2.4 Reservations
- `ReservationService::reserve(line, qty, rules)` picks lots by **FEFO** for expiry-tracked products (respecting customer `min_shelf_life_days`, excluding Expired/OnHold/Quarantine) and **FIFO** for others; increments `reserved_qty` on balances and writes `stock_reservations`.
- `release(line)` on cancellation; `consume(line)` at pick confirmation (converted to actual movement).
- Available = on_hand − reserved for status Available. One pool for phone, counter and online.

---

## 3. Enums

| Enum | Cases |
|---|---|
| `LocationType` | Receiving, Storage, PickFace, Bulk, Quarantine, Damaged, Returns, Expired, Staging, Counter, InTransit |
| `StockStatus` | Available, Quarantine, OnHold, Damaged, Expired, Returned |
| `LotStage` | Quarantine, Available, ShortDated, Closeout, Expired, WrittenOff, Depleted |
| `MovementType` | Receipt, PutAway, Transfer, TransferOut, TransferIn, Pick, Shipment (issue), PosSale, CustomerReturn, VendorReturn, Adjustment, CountAdjustment, StatusChange, UnitBreak, Repack, KitBuild, KitBreak, Disposal, Sample, Donation, InternalUse, OpeningBalance, Reversal |
| `CostingMethod` | WeightedAverage, Fifo |
| `PalletStatus` | Open, Closed, Shipped, Dissolved |

---

## 4. Migrations

```text
warehouses
  id, code unique, name, address json, timezone default 'America/Los_Angeles',
  is_default boolean, is_active boolean, timestamps, softDeletes

zones
  id, warehouse_id -> warehouses, code, name, type nullable (LocationType default for children),
  is_frozen boolean default false       // count freeze
  unique(warehouse_id, code)

locations
  id
  warehouse_id            foreignId -> warehouses
  zone_id                 foreignId nullable -> zones
  code                    string                       // A-01-02-03
  barcode                 string unique                // printed on bin label
  type                    string                       // LocationType
  aisle, rack, level, bin string nullable
  pick_sequence           integer default 0            // route order
  is_pick_face            boolean default false
  fixed_product_id        foreignId nullable -> products  // fixed pick bin
  min_qty, max_qty        decimal(18,4) nullable       // pick-bin refill thresholds (base units)
  capacity_pallets        integer nullable
  capacity_cuft           decimal(10,2) nullable
  max_weight_lb           decimal(10,2) nullable
  allowed_status          string default 'available'   // StockStatus accepted
  is_system               boolean default false
  is_frozen               boolean default false
  is_active               boolean default true
  timestamps
  unique(warehouse_id, code)

lots
  id
  product_id              foreignId -> products
  product_variant_id      foreignId nullable -> product_variants
  lot_number              string                       // vendor lot or generated "L-260001"
  is_internal             boolean default false        // generated for non-tracked items
  expires_on              date nullable
  manufactured_on         date nullable
  stage                   string default 'available'   // LotStage
  stage_changed_at        timestamp nullable
  received_at             datetime                     // FIFO key
  vendor_id               foreignId nullable -> vendors
  receipt_line_id         foreignId nullable           // FK Phase 06 (origin)
  unit_cost_cents         bigInteger                   // landed cost per base unit (updated by landed cost)
  closeout_price_cents    bigInteger nullable          // per base unit (Phase 08)
  is_sold_as_is           boolean default false
  condition_notes         text nullable
  is_on_hold              boolean default false
  hold_reason             string nullable
  timestamps
  unique(product_id, product_variant_id, lot_number)
  index(expires_on), index(stage)

pallets
  id
  code                    string unique                // license plate printed on label (PLT-000123)
  warehouse_id            foreignId -> warehouses
  location_id             foreignId nullable -> locations
  status                  string                       // PalletStatus
  is_mixed                boolean default false
  timestamps

stock_balances
  id
  product_id              foreignId -> products
  product_variant_id      foreignId nullable
  lot_id                  foreignId -> lots
  location_id             foreignId -> locations
  warehouse_id            foreignId -> warehouses      // denormalized for fast queries
  pallet_id               foreignId nullable -> pallets
  status                  string                       // StockStatus
  qty_on_hand             decimal(18,4) default 0      // base units, CHECK >= 0
  qty_reserved            decimal(18,4) default 0      // CHECK <= qty_on_hand
  updated_at
  unique(product_id, product_variant_id, lot_id, location_id, status, pallet_id)
  index(product_id, warehouse_id, status)

stock_movements            (append-only; no update/delete at model level + DB trigger optional)
  id
  uuid                    uuid unique
  batch_uuid              uuid index                   // groups the rows of one document action
  type                    string                       // MovementType
  product_id, product_variant_id, lot_id
  warehouse_id
  from_location_id        foreignId nullable
  to_location_id          foreignId nullable
  from_status, to_status  string nullable
  pallet_id               foreignId nullable
  qty                     decimal(18,4)                // base units, positive
  uom_id                  foreignId nullable -> product_units   // unit user worked in
  uom_qty                 decimal(18,4) nullable
  unit_cost_cents         bigInteger                   // cost used for valuation
  total_cost_cents        bigInteger
  source_type/source_id   nullableMorphs               // receipt line, pick line, adjustment line …
  reason_code_id          foreignId nullable -> reason_codes
  reverses_movement_id    foreignId nullable -> stock_movements
  notes                   string nullable
  user_id                 foreignId -> users
  occurred_at             datetime
  created_at
  index(product_id, occurred_at), index(lot_id), index(source_type, source_id)

stock_reservations
  id
  reservable_type/id      morphs                       // sales_order_line, transfer_line, vendor_return_line
  product_id, product_variant_id, lot_id, location_id
  stock_balance_id        foreignId -> stock_balances
  qty                     decimal(18,4)
  status                  string                       // active, consumed, released
  created_by, timestamps

product_stock_summaries    (materialized per product × warehouse; refreshed by listener)
  product_id, product_variant_id, warehouse_id
  qty_on_hand, qty_reserved, qty_available, qty_on_order, qty_in_transit,
  qty_quarantine, qty_damaged, qty_expired, qty_backordered
  value_cents                                          // view_cost only
  last_movement_at, last_sale_at
  primary(product_id, product_variant_id, warehouse_id)
```

FK back-fills: `users.home_warehouse_id`, `products.default_location_id`, `vendors.default_warehouse_id`.

---

## 5. Models

### `Warehouse`
- Relations: `zones()`, `locations()`, `balances(): HasMany<StockBalance>`, `systemLocation(LocationType $t)` helper, `users(): HasMany<User>` (home warehouse).

### `Zone` — `warehouse()`, `locations()`.

### `Location`
- Casts: `type => LocationType`, `allowed_status => StockStatus`.
- Relations: `warehouse()`, `zone()`, `fixedProduct(): BelongsTo<Product>`, `balances()`, `pallets()`, `movementsIn()` / `movementsOut()`.
- Scopes: `sellable()`, `pickable()` ordered by `pick_sequence`, `ofType()`, `notFrozen()`.

### `Lot`
- Casts: `stage => LotStage`, `expires_on => date`, money.
- Relations: `product()`, `variant()`, `vendor()`, `receiptLine()` (Phase 06), `balances()`, `movements()`, `reservations()`, `stageHistories()` (Phase 08).
- Accessors: `days_to_expiry`, `aging_bucket` (>180, 91–180, 31–90, ≤30, expired), `is_sellable`.
- Scopes: `sellable()` (stage in Available/ShortDated/Closeout, not on hold, not expired), `fefo()` (`orderBy expires_on, received_at`), `fifo()` (`orderBy received_at`), `expiringWithin(int $days)`.

### `Pallet` — `warehouse()`, `location()`, `balances()`.

### `StockBalance`
- Relations: `product()`, `variant()`, `lot()`, `location()`, `warehouse()`, `pallet()`, `reservations()`.
- Accessor `qty_available` = on_hand − reserved (only when status Available).

### `StockMovement` (immutable)
- `booted()`: `updating`/`deleting` throw `ImmutableRecordException`.
- Casts: `type => MovementType`, statuses, money, `occurred_at => datetime`.
- Relations: `product()`, `lot()`, `fromLocation()`, `toLocation()`, `source(): MorphTo`, `reasonCode()`, `user()`, `reverses(): BelongsTo<self>`, `reversedBy(): HasOne<self>`, Phase 13 `journalEntry()` (morph).

### `StockReservation` — `reservable(): MorphTo`, `balance()`, `lot()`, `location()`.

### `ProductStockSummary` — read model; `product()`, `warehouse()`.

---

## 6. Services / actions

| Class | Responsibility |
|---|---|
| `Services\Inventory\InventoryService` | `move()`, `receive()`, `issue()`, `transfer()`, `changeStatus()`, `reverse(StockMovement)`; enforces non-negative stock, frozen locations, lot stage rules; writes ledger; recalculates average cost |
| `Services\Inventory\ReservationService` | `reserve()`, `release()`, `consume()`, `reallocate()`; FEFO/FIFO with min-shelf-life filter |
| `Services\Inventory\CostingService` | Weighted-average recompute on receipt/landed-cost; FIFO lot cost consumption; returns cost for each issue |
| `Services\Inventory\AvailabilityService` | Available-to-promise per product/warehouse/unit (used by order entry, POS, storefront) |
| `Data\MovementData` | DTO: type, product, lot, from/to, qty, uom, cost, source, reason, user |
| `Actions\Warehouse\GenerateLocations` | Bulk bin generator |
| `Actions\Warehouse\PlaceLotOnHold` / `ReleaseLotHold` | Status change movements for all balances of the lot |
| `Listeners\RefreshStockSummary` | On `StockMoved` |
| `Exceptions\InsufficientStockException`, `ImmutableRecordException` | |

---

## 7. Filament resources

### Admin panel — group *Warehouse*

**`WarehouseResource`**
- Form: code, name, address (fieldset), timezone, default, active.
- RM: `ZonesRelationManager`, `LocationsRelationManager` (with header action `GenerateLocations` form: zone, aisle from/to, rack from/to, level from/to, bin from/to, type, capacity), `UsersRelationManager`.

**`LocationResource`**
- Form: warehouse, zone, code, barcode (auto from code), type, pick sequence, pick face, fixed product, min/max qty, capacities, allowed status, active.
- Table: code, zone, type, fixed product, qty on hand (sum), frozen icon. Filters: warehouse, zone, type, empty/occupied.
- Actions: `PrintLabel`, `Freeze`/`Unfreeze` (manager).
- RM: `BalancesRelationManager` (read-only), `MovementsRelationManager` (read-only).

**`LotResource`** (read-mostly)
- Table: product, lot number, expires_on, days to expiry (color), aging bucket, stage badge, on hand, available, unit cost (`view_cost`), vendor (`view_vendor_private`). Filters: stage, aging bucket, warehouse, product, on hold.
- Actions: `PlaceOnHold`, `ReleaseHold`, `CorrectExpiry` (Manager only, reason, logged — Workflow 10 exception), `Trace` (Phase 08 recall view).
- RM: `BalancesRelationManager`, `MovementsRelationManager`, `ReservationsRelationManager`.

**`StockBalanceResource`** → page **Stock on hand** (read-only): product, variant, lot, location, status, on hand, reserved, available, value (`view_cost`). Group by product/location. Export.

**`StockMovementResource`** → page **Movement ledger** (read-only, no edit/delete): date, type, product, lot, from → to, qty, unit, cost (`view_cost`), source (link), user, reason. Filters: type, date range, product, lot, warehouse, user. Record action `Reverse` (manager, creates reversal movement via approvals when above value).

**`PalletResource`** — code, location, contents (RM balances), status; actions `Move` (one scan moves whole pallet), `Dissolve`, `PrintLabel`.

### Product resource additions (Phase 02 resource)
- Table column *Available* from `ProductStockSummary`.
- RM `StockRelationManager` (summary per warehouse), `LotsRelationManager`, `MovementsRelationManager`.

### Warehouse panel
- Page `StockLookup`: scan product/bin/lot/pallet → shows balances (no cost).

---

## 8. Roles & permissions

### New permissions
```
view_any_warehouse, create_warehouse, update_warehouse
view_any_location, create_location, update_location, generate_locations, freeze_location
view_any_lot, view_lot, hold_lot, correct_lot_expiry
view_stock_on_hand, export_stock_on_hand
view_stock_movements, export_stock_movements, reverse_stock_movement
view_any_pallet, move_pallet, dissolve_pallet
scope_all_warehouses       (else home warehouse only)
view_cost                  (enforced on value/cost columns)
```

### Matrix ("Warehouse and stock" row)

| Permission | owner | manager | seller | cashier | inventory | accountant | cpa |
|---|---|---|---|---|---|---|---|
| warehouses/locations setup | ✓ | ✓ | – | – | view | view | – |
| view stock on hand / availability | ✓ | ✓ | availability | availability | ✓ (no cost) | ✓ | ✓ |
| movement ledger | ✓ | ✓ | – | – | ✓ (no cost) | ✓ | ✓ |
| hold_lot | ✓ | ✓ | – | – | – | – | – |
| correct_lot_expiry | ✓ | ✓ | – | – | – | – | – |
| reverse_stock_movement | ✓ | ✓ (approval) | – | – | – | – | – |
| move/dissolve pallet | ✓ | ✓ | – | – | ✓ | – | – |
| scope_all_warehouses | ✓ | ✓ | ✓ | – | – | ✓ | ✓ |

---

## 9. Acceptance criteria / tests
- `InventoryService::move` throws `InsufficientStockException` when a balance would go negative (concurrency test with two parallel issues).
- `StockMovement` update/delete throws; reversal creates a mirrored movement and links both.
- Moving into a frozen location/zone is refused.
- Expired / on-hold / quarantine lots are never returned by `ReservationService` and never counted as available.
- FEFO picks earliest `expires_on`; FIFO picks earliest `received_at`; customer min-shelf-life excludes short lots.
- Average cost recalculates on receipt: `(old_qty*old_cost + new_qty*new_cost) / (old_qty+new_qty)`.
- Pallet move relocates all balances on the pallet with one movement batch.
- Inventory role sees no cost/value columns, including exports.

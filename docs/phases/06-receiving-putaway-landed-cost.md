# Phase 06 — Receiving, Inspection, Labels, Put-away & Landed Cost

**Milestone:** M2 – Inventory & Purchasing
**Depends on:** 04, 05
**Unblocks:** 07, 08, 09 (sellable stock), 14 (GRNI / 3-way match)
**Workflow reference:** Workflow 3 — *Receiving and put-away*; Workflow 2 step 9 (landed cost)

---

## 1. Goal

Goods become sellable only after they are checked against the PO, given a lot and expiry, inspected and stored in a bin.

- Receive against a PO, in full or in part, on a handheld/tablet, by scanning barcodes and entering qty in pallets/cartons/pieces (system converts to pieces).
- Several lots per line; lot number + expiry captured for tracked products.
- **Minimum remaining shelf-life check** → Quarantine + Manager decision (accept as Closeout / reject).
- Damaged units recorded with photo → Damaged location.
- Over/under-receipt tolerance; items not on the PO need Manager approval; **no receipt without a PO** (Manager creates PO first, even after the fact).
- Pallet and carton labels printed at confirmation (product, lot, expiry, qty).
- **Put-away**: system proposes bin (default bin → nearest free bin in zone, capacity aware), confirmed by scan.
- Stock becomes **Available**; waiting backorders are released for picking.
- **Landed cost**: estimated charges from the PO at receipt, replaced by actual freight/duty bills (Phase 14), spread by value/qty/weight → lot unit cost and average cost updated.
- Accounting: stock up at ordered cost; **Goods Received Not Invoiced (GRNI)** liability posted (Phase 13).

---

## 2. Workflow (Workflow 3)

1. **Warehouse** opens *Receive* on the warehouse panel, scans vendor paperwork (PO number barcode) or searches vendor → picks the open PO (state Sent / PartlyReceived). A draft `Receipt` is created.
2. **Warehouse** scans each product barcode → system resolves product + unit from `product_barcodes` → enters qty in that unit (pallet/carton/piece). System converts to base and shows ordered / previously received / open.
   - *Wrong or missing barcode:* Warehouse prints an internal label (`BarcodeType::Internal`) and links it to the product (permission `manage_barcodes`).
   - *Item not on the PO:* adds a new line flagged `unplanned` → `RequestApproval(OverReceipt)`; Manager approves → line added to the PO (revision) or set aside for return.
3. For lot-tracked products **Warehouse** enters lot number + expiry printed on the case; a line can be split across several lots (`receipt_line_lots`).
4. **System** checks expiry vs `products.min_shelf_life_days` (fallback category / global setting). Below minimum → lot stage **Quarantine**, stock to `QUA` location, *Short shelf life received* alert, `RequestApproval(ShortShelfLifeAcceptance)` → Manager chooses **Accept as Closeout** (lot stage Closeout, closeout price prompt) or **Reject** (stock to return-to-vendor queue, Phase 12).
5. **Warehouse** records damaged units with a photo → those units go to `DMG` location, status Damaged (not sellable); a receiving discrepancy is recorded.
6. **Warehouse** confirms the receipt:
   - Tolerance check per line: received > ordered × (1 + `receiving_over_tolerance_percent`) → Manager approval or set aside. Under-receipt is allowed (balance stays On order).
   - System creates lots, writes `Receipt` movements into `RCV` (or QUA/DMG), updates PO line `qty_received_base`, PO state, average cost; posts **Dr Inventory / Cr GRNI** at ordered cost + estimated charges (Phase 13).
   - Prints pallet labels (license plate per pallet) and carton labels.
   - Any discrepancy (short, over, damaged, unplanned) → *Receiving discrepancy* alert to Manager + Accountant.
7. **System** creates **put-away tasks** with a proposed bin: product's `default_location_id` / fixed pick bin if capacity allows, else nearest free bin in the same zone (by `pick_sequence`, capacity pallets/cuft/weight). **Warehouse** moves goods, scans bin label to confirm (may override with another valid bin) → `PutAway` movement RCV → bin.
8. Stock becomes **Available**. Listener releases backordered sales lines for picking (Phase 09) and sends *Backorder available* to the Seller.

### Exceptions
| Case | Handling |
|---|---|
| Short delivery | PO stays PartlyReceived; balance On order |
| Over delivery | Manager approval or set aside for return |
| Item not on order | New line only with Manager approval |
| No purchase order | Blocked; Manager creates PO (type SpotBuy allowed after the fact) then receives |
| Wrong/missing barcode | Internal label printed and linked |
| Short shelf life | Quarantine + Manager accept as Closeout / reject |
| Damaged | Photo, DMG location |

### Landed cost (Workflow 2 step 9, completed in Phase 14)
1. At receipt confirmation, PO estimated charges are allocated to receipt lines by their basis → `landed_cost_allocations` (type *estimate*).
2. When the Accountant enters actual freight/duty bills (Phase 14) and links them to the receipt, `ApplyLandedCost` replaces estimates with actuals: delta allocated to lines → lot `unit_cost_cents` updated; for stock already sold the delta goes to COGS (proportional), remainder adjusts inventory value/average cost.

---

## 3. Enums & states

| Enum / State | Values |
|---|---|
| `ReceiptState` | Draft, Confirmed, Voided |
| `ReceiptLineOutcome` | Accepted, Quarantined, Damaged, Rejected, SetAside |
| `PutawayTaskStatus` | Pending, InProgress, Done, Cancelled |
| `LabelType` | Product, Carton, Pallet, Bin, Internal |
| `LandedCostAllocationType` | Estimate, Actual |

---

## 4. Migrations

```text
receipts
  id
  number                  string unique              // RCV-2026-000123
  purchase_order_id       foreignId -> purchase_orders
  vendor_id               foreignId -> vendors
  warehouse_id            foreignId -> warehouses
  state                   string
  vendor_packing_slip     string nullable
  received_at             datetime
  received_by             foreignId -> users
  confirmed_at            datetime nullable
  has_discrepancy         boolean default false
  notes                   text nullable
  estimated_charges_cents bigInteger default 0
  actual_charges_cents    bigInteger default 0
  voided_by, voided_at, void_reason
  timestamps

receipt_lines
  id
  receipt_id              foreignId -> receipts cascade (draft)
  purchase_order_line_id  foreignId nullable -> purchase_order_lines   // null = unplanned until approved
  product_id, product_variant_id nullable
  product_unit_id         foreignId -> product_units
  uom_qty                 decimal(18,4)
  qty_base                decimal(18,4)
  qty_damaged_base        decimal(18,4) default 0
  unit_cost_cents         bigInteger                 // from PO line, per base unit
  is_unplanned            boolean default false
  over_receipt_base       decimal(18,4) default 0
  outcome                 string                     // ReceiptLineOutcome
  discrepancy_note        string nullable
  timestamps

receipt_line_lots
  id
  receipt_line_id         foreignId -> receipt_lines cascade
  lot_id                  foreignId nullable -> lots       // set on confirm
  lot_number              string nullable
  expires_on              date nullable
  qty_base                decimal(18,4)
  pallet_id               foreignId nullable -> pallets
  shelf_life_days         integer nullable                 // computed at entry
  is_below_min_shelf_life boolean default false
  location_id             foreignId -> locations           // RCV / QUA / DMG destination

landed_cost_allocations
  id
  receipt_id              foreignId -> receipts
  receipt_line_id         foreignId -> receipt_lines
  purchase_order_charge_id foreignId nullable -> purchase_order_charges
  vendor_bill_line_id     foreignId nullable              // Phase 14 (actual)
  type                    string                          // LandedCostAllocationType
  basis                   string                          // AllocationBasis
  amount_cents            bigInteger
  per_base_unit_cents     bigInteger
  is_superseded           boolean default false
  timestamps

putaway_tasks
  id
  receipt_line_lot_id     foreignId nullable -> receipt_line_lots
  source_type/source_id   nullableMorphs                  // also used for returns/transfers
  product_id, lot_id, pallet_id nullable
  from_location_id        foreignId -> locations
  suggested_location_id   foreignId nullable -> locations
  confirmed_location_id   foreignId nullable -> locations
  qty_base                decimal(18,4)
  status                  string
  assigned_to             foreignId nullable -> users
  completed_by, completed_at
  timestamps

label_print_jobs
  id
  type                    string                          // LabelType
  printable_type/id       morphs                          // product unit, pallet, location, lot
  copies                  integer default 1
  printer                 string nullable
  payload                 json                            // ZPL/PDF data
  status                  string                          // queued, printed, failed
  requested_by, timestamps
```

---

## 5. Models

### `Receipt`
- Traits: `HasDocumentNumber` (`receipt`), `HasStates`, `LogsActivity`, `InteractsWithMedia` (damage photos, paperwork), `Postable`.
- Relations: `purchaseOrder()`, `vendor()`, `warehouse()`, `lines(): HasMany<ReceiptLine>`, `lots(): HasManyThrough<ReceiptLineLot, ReceiptLine>`, `landedCostAllocations()`, `putawayTasks()` (through lots), `receiver(): BelongsTo<User>`, Phase 14 `billLines()`.
- Methods: `confirm()` → delegates to action; `totalValue()`, `discrepancies()`.

### `ReceiptLine`
- Relations: `receipt()`, `purchaseOrderLine()`, `product()`, `variant()`, `unit()`, `lots(): HasMany<ReceiptLineLot>`, `allocations(): HasMany<LandedCostAllocation>`, `approvalRequests()` (`HasApprovals` for unplanned/over-receipt).
- Accessor `landed_unit_cost_cents`.

### `ReceiptLineLot` — `receiptLine()`, `lot()`, `pallet()`, `location()`, `putawayTask(): HasOne`; `HasApprovals` (shelf-life acceptance).
### `LandedCostAllocation` — `receipt()`, `receiptLine()`, `charge()`, `billLine()`.
### `PutawayTask` — `product()`, `lot()`, `pallet()`, `fromLocation()`, `suggestedLocation()`, `confirmedLocation()`, `assignee()`, `source(): MorphTo`.
### `LabelPrintJob` — `printable(): MorphTo`.

`Lot.receiptLine()` now resolves through `receipt_line_lots`.

---

## 6. Actions / services

| Class | Responsibility |
|---|---|
| `Actions\Receiving\StartReceipt` | Draft receipt from PO; blocks if PO state not receivable |
| `Actions\Receiving\ScanReceiptItem` | Barcode → product/unit, add/increment line |
| `Actions\Receiving\ConfirmReceipt` | Tolerance & approvals, create lots, movements, PO update, average cost, estimated landed cost, journal (Dr Inventory / Cr GRNI), labels, put-away tasks, events |
| `Actions\Receiving\DecideShortShelfLife` | Accept as Closeout (lot stage Closeout + closeout price) or Reject (vendor return queue) |
| `Actions\Receiving\VoidReceipt` | Only if no stock from it has moved further; reversal movements + reversing journal |
| `Services\Warehouse\PutawaySuggester` | Default bin → fixed pick bin → nearest free bin in zone with capacity |
| `Actions\Warehouse\ConfirmPutaway` | Scan bin, `PutAway` movement |
| `Services\Costing\LandedCostAllocator` | Spread charges by value/qty/weight |
| `Actions\Costing\ApplyActualLandedCost` | Called from Phase 14 bill entry |
| `Services\Labels\LabelRenderer` | ZPL (thermal) + PDF fallback; templates for product/carton/pallet/bin/internal |
| Events | `GoodsReceived`, `ReceivingDiscrepancyFound`, `ShortShelfLifeReceived`, `PutawayCompleted` |

---

## 7. Filament

### Warehouse panel (scanner-first custom pages)
- **`ReceivePurchaseOrder` page**: step 1 scan/search PO; step 2 scan loop (big input autofocused, camera scanning on phones via a JS barcode component), list of lines with ordered/received/open, unit toggle (pallet/carton/piece), lot + expiry modal for tracked items (allows *Add another lot*), *Damaged* qty + photo upload; step 3 summary with discrepancies → *Confirm* → print labels.
- **`PutawayQueue` page**: list of pending tasks (suggested bin); tap task → scan pallet/product → scan bin → done.
- **`PrintLabels` page**: scan product/lot/pallet/bin → choose label type & copies.

### Admin panel — group *Warehouse*
**`ReceiptResource`** (mostly read; created from warehouse panel or PO view)
- Form (Draft only): PO (Select open POs), packing slip ref, received_at, notes, **Repeater::relationship('lines')** → product, unit, qty, damaged qty, discrepancy note; nested **Repeater::relationship('lots')** → lot number, expiry, qty, pallet.
- Table: number, PO, vendor, warehouse, received at, received by, discrepancy icon, state, value (`view_cost`).
- Actions: `Confirm`, `Void` (Manager, reason), `PrintLabels`, `DecideShortShelfLife` (on quarantined lots).
- RM: `LinesRelationManager` (read-only after confirm), `LandedCostRelationManager` (allocations; estimate vs actual; `view_cost`), `PutawayTasksRelationManager`, `MovementsRelationManager`, `ActivityRelationManager`.

**`PutawayTaskResource`** — list, assign, reassign, cancel.
**`LabelPrintJobResource`** — queue/reprint.

PO view (Phase 05) gains `ReceiptsRelationManager` + header action *Receive* linking to the warehouse page.

---

## 8. Roles & permissions

### New permissions
```
view_any_receipt, view_receipt, create_receipt, confirm_receipt, void_receipt
approve_over_receipt, approve_short_shelf_life_acceptance, approve_receipt_without_po
view_any_putaway_task, perform_putaway, assign_putaway_task
print_labels, manage_barcodes (existing)
view_landed_cost  (implies view_cost)
```

### Matrix

| Permission | owner | manager | seller | cashier | inventory | accountant | cpa |
|---|---|---|---|---|---|---|---|
| receive / confirm receipt | ✓ | ✓ | – | – | ✓ | – | – |
| void receipt | ✓ | ✓ | – | – | – | – | – |
| approve over-receipt / unplanned / short shelf-life | ✓ | ✓ | – | – | – | – | – |
| put-away | ✓ | ✓ | – | – | ✓ | – | – |
| print labels | ✓ | ✓ | – | – | ✓ | – | – |
| view receipts | ✓ | ✓ | – | – | ✓ (no cost) | ✓ | ✓ |
| view landed cost | ✓ | ✓ | – | – | – | ✓ | ✓ |

---

## 9. Alerts
- *Receiving discrepancy* → Manager, Accountant.
- *Short shelf life received* → Manager.
- *Backorder available* → Seller of the order.
- *Approval needed* (over-receipt, unplanned item, shelf-life).

---

## 10. Acceptance criteria / tests
- Receiving without a PO is impossible (no entry point; API validation).
- Carton qty 5 × factor 24 → 120 pieces in stock.
- One line split into two lots creates two lots with their own expiry.
- Expiry below min shelf life → lot Quarantine in QUA, approval requested; accept → Closeout stage; reject → set aside for vendor return.
- Damaged qty goes to DMG with Damaged status and photo attached.
- Over tolerance requires approval; under-receipt leaves PO PartlyReceived with open qty on order.
- Confirm posts Dr Inventory / Cr GRNI and labels are queued.
- Put-away suggestion respects capacity; scan of wrong bin type is refused.
- Backordered sales lines get reserved after stock becomes Available.
- Actual landed cost updates lot unit cost; portion already sold goes to COGS.

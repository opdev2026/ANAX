# Phase 11 — Fulfillment: Picking, Packing, Shipping, Delivery Runs & Invoicing

**Milestone:** M3 – Sales & POS
**Depends on:** 04, 07 (unit break), 09, 10
**Unblocks:** 12 (returns against invoices), 13 (COGS & revenue postings), 14 (AR)
**Workflow reference:** Workflow 7 — *Picking, packing and delivery*; Workflow 4 steps 10–11; Workflow 6 steps 6–7

---

## 1. Goal

Every released order is picked by scan from the bin and lot the system names (FEFO for dated goods, FIFO for others), packed with a scan check, handed over / delivered / shipped, and **invoiced at handover** — stock leaves inventory only at confirmed handover, giving a full trace from vendor receipt to customer invoice.

- Pick lists sorted by bin route; single-order and **batch** picking.
- Wrong product/lot scan refused; lot override only with Manager approval + reason.
- Automatic carton break when pieces are picked from a carton.
- Short-pick handling: look in other bins → else alert Seller to backorder/amend and schedule a bin count.
- Packing with scan check, packing slip, carton labels; staging areas for Will Call and delivery.
- Delivery methods: **Will Call** (signature at hand-over), **Own truck** (delivery runs, load sheet, driver mobile POD with signature/photo, refused/short delivery), **Carrier** (UPS/FedEx/USPS label + tracking).
- Partial shipments allowed when customer accepts: each shipment its own packing slip and invoice.
- Invoice created at delivery/pickup/shipment, emailed as PDF; COGS recognised at shipment.
- Uncollected Will Call orders → alert after N days; reservation can be released.

---

## 2. Workflow (Workflow 7)

1. **System** (on `SalesOrderReleased`) creates a **pick list** for the order (or adds it to the open batch wave if batch picking is enabled for the warehouse). Pick lines are generated from the order's reservations: bin + lot named per line (FEFO for expiry-tracked, FIFO otherwise), sorted by `locations.pick_sequence` (bin route). *Order to pick* notification.
2. **Warehouse** opens the pick list on a handheld (warehouse panel), goes to each bin: **scan bin → scan product (and lot/pallet)**. Wrong bin/product/lot → refused.
   - **Lot override:** picker selects another lot → `RequestApproval(LotOverride)` with reason; Manager approves (PIN or notification) → reservation reallocated.
3. **Warehouse** confirms qty in the ordered unit. If pieces are taken from a carton, `BreakUnit` runs automatically and the remainder stays in the bin (traceable).
   - **Short pick:** picker records shortage → system searches other sellable bins for the same lot/product and re-routes; if none, line marked short → Seller alerted to backorder or amend; a spot count of that bin is scheduled (Phase 07).
   - **Damaged item found:** moved to DMG (status change movement) and replaced from another unit.
   Picked qty moves from bin to the packing/staging location (`Pick` movement; still on hand, reserved for the order).
4. **Warehouse** brings goods to packing and **scans each line again** as it is packed into packages (cartons/pallets); system prints packing slip and carton/pallet labels; mismatch blocks pack completion. Order state **Packed**.
5. Delivery method decides the next step:
   - **Will Call:** order waits in `STG-WILLCALL`; *Ready for pickup* message to customer (email/SMS). At hand-over the customer/driver **signs on the handheld or printed slip** → POD.
   - **Own truck:** Manager/dispatcher groups orders into a **delivery run** (driver, vehicle, date, stops ordered); load sheet printed; driver opens the run on phone (driver panel), at each stop collects **signature or photo**, records *refused* or *short* delivery with reason.
   - **Carrier:** system requests rates and buys the label through `CarrierGateway`, prints it, stores tracking number; *Shipped* message with tracking.
6. **System** at confirmed handover (POD captured / carrier label shipped): creates the **shipment** (`Shipment` movements issuing stock from staging — stock leaves inventory here), consumes reservations, marks order **Delivered** / **Shipped**, creates the **invoice** for the shipped qty (deposits/payments allocated), posts revenue/tax/COGS (Phase 13), emails invoice PDF. Order → **Invoiced**; → **Closed** when fully invoiced and paid (or on account).

### Exceptions
| Case | Handling |
|---|---|
| Short pick | Re-route to other bin; else Seller alerted (backorder/amend), bin spot count scheduled |
| Damaged item found | DMG location, replace from another unit |
| Lot override | Manager approval + reason |
| Partial shipment | Allowed if order `allow_partial` (customer accepted); own packing slip + invoice per shipment; balance stays reserved/backordered |
| Customer does not collect | After `uncollected_order_days` → Seller alerted; *Release reservation* action |
| Refused delivery (own truck) | Goods return to warehouse `RET`; shipment not confirmed for refused lines; Seller notified |
| Short delivery | Driver records qty delivered; invoice for delivered qty; difference returned to stock (`RET` inspection) |

---

## 3. Enums & states

| Enum / State | Values |
|---|---|
| `PickListState` | Open, InProgress, Picked, PartlyPicked, Cancelled |
| `PickLineStatus` | Pending, Picked, Short, Overridden |
| `PickingMode` | SingleOrder, Batch |
| `ShipmentState` | Packing, Packed, Staged, OutForDelivery, Delivered, Shipped, Refused, PartlyDelivered, Cancelled |
| `DeliveryRunState` | Planned, Loaded, InProgress, Completed |
| `DeliveryStopStatus` | Pending, Delivered, PartlyDelivered, Refused, Skipped |
| `PodType` | Signature, Photo, Both |
| `InvoiceState` | Open, PartlyPaid, Paid, Overdue, Disputed, WrittenOff, Void |
| `Carrier` | Ups, Fedex, Usps, Other |

---

## 4. Migrations

```text
pick_lists
  id, number unique (PCK-…), warehouse_id, mode (PickingMode), state,
  assigned_to nullable -> users, started_at, completed_at, created_at, updated_at

pick_list_orders            (batch picking: many orders per list)
  id, pick_list_id cascade, sales_order_id

pick_list_lines
  id
  pick_list_id            foreignId -> pick_lists cascade
  sales_order_line_id     foreignId -> sales_order_lines
  stock_reservation_id    foreignId nullable -> stock_reservations
  product_id, product_variant_id nullable
  location_id             foreignId -> locations           // named bin
  lot_id                  foreignId -> lots                // named lot
  pallet_id               foreignId nullable
  qty_to_pick_base        decimal(18,4)
  qty_picked_base         decimal(18,4) default 0
  uom_id                  foreignId -> product_units
  picked_location_id      foreignId nullable               // if re-routed
  picked_lot_id           foreignId nullable               // if overridden
  status                  string                           // PickLineStatus
  short_reason            string nullable
  sequence                integer                          // route order
  picked_by, picked_at

shipments
  id
  number                  string unique                    // SHP-2026-000123
  sales_order_id          foreignId -> sales_orders
  warehouse_id            foreignId -> warehouses
  method                  string                           // FulfillmentMethod
  state                   string
  carrier                 string nullable
  service_level           string nullable
  tracking_number         string nullable
  label_url               string nullable
  shipping_cost_cents     bigInteger nullable              // our carrier cost
  shipping_charged_cents  bigInteger default 0             // charged to customer
  delivery_run_id         foreignId nullable
  staged_location_id      foreignId nullable -> locations
  packed_by, packed_at, handed_over_at, handed_over_by
  invoice_id              foreignId nullable
  timestamps

shipment_packages
  id, shipment_id cascade, package_type (carton|pallet|bag), pallet_id nullable,
  weight_lb, length_in, width_in, height_in, label_code, tracking_number nullable

shipment_lines
  id, shipment_id cascade, shipment_package_id nullable, sales_order_line_id,
  product_id, lot_id, qty_base, uom_id, uom_qty, qty_delivered_base nullable, qty_refused_base default 0

delivery_zones
  id, name, zip_codes json, fee_cents, min_order_cents nullable, days json (delivery weekdays), is_active

delivery_runs
  id, number unique (RUN-…), run_date, driver_id -> users, vehicle string nullable,
  state, notes, created_by, started_at, completed_at, timestamps

delivery_stops
  id, delivery_run_id cascade, shipment_id, sequence, status (DeliveryStopStatus),
  arrived_at nullable, completed_at nullable, refusal_reason nullable, notes nullable

proofs_of_delivery
  id, provable_type/id morphs (shipment / delivery_stop), type (PodType),
  signed_by_name string nullable, signature_svg longText nullable, latitude/longitude decimal nullable,
  captured_by -> users, captured_at
  (photo via media)

invoices
  id
  number                  string unique                    // INV-2026-000123
  customer_id             foreignId -> customers
  sales_order_id          foreignId nullable -> sales_orders
  shipment_id             foreignId nullable -> shipments
  channel                 string                           // segment
  state                   string                           // InvoiceState
  invoice_date            date
  due_date                date
  payment_term_id         foreignId -> payment_terms
  bill_to, ship_to        json
  subtotal_cents, discount_cents, tax_cents, shipping_cents, total_cents bigInteger
  paid_cents              bigInteger default 0
  credited_cents          bigInteger default 0
  balance_cents           bigInteger
  cost_cents              bigInteger default 0             // COGS snapshot (view_cost)
  is_tax_exempt           boolean
  tax_jurisdiction_code   string nullable
  emailed_at              datetime nullable
  disputed_at, dispute_note nullable
  voided_by, voided_at, void_reason
  created_by, timestamps
  index(customer_id, state), index(due_date)

invoice_lines
  id, invoice_id cascade, sales_order_line_id nullable, shipment_line_id nullable,
  product_id, lot_id nullable, description, uom_id, uom_qty, qty_base,
  unit_price_cents, discount_cents, line_total_cents, tax_category_id, tax_cents,
  unit_cost_cents, cost_cents, is_sold_as_is boolean, stock_type (regular|closeout)
```

---

## 5. Models

| Model | Traits | Relations |
|---|---|---|
| `PickList` | HasDocumentNumber, HasStates | `warehouse()`, `orders(): BelongsToMany<SalesOrder>` (pick_list_orders), `lines(): HasMany<PickListLine>` (ordered by sequence), `assignee()` |
| `PickListLine` | HasApprovals (lot override) | `pickList()`, `salesOrderLine()`, `reservation()`, `product()`, `location()`, `lot()`, `pickedLocation()`, `pickedLot()`, `picker()` |
| `Shipment` | HasDocumentNumber, HasStates, LogsActivity, InteractsWithMedia | `salesOrder()`, `warehouse()`, `packages()`, `lines()`, `deliveryRun()`, `stop(): HasOne<DeliveryStop>`, `proofs(): MorphMany<ProofOfDelivery>`, `invoice()`, `movements(): MorphMany<StockMovement>` |
| `ShipmentPackage`, `ShipmentLine` | — | `shipment()`, `salesOrderLine()`, `lot()`, `package()` |
| `DeliveryZone` | — | `addresses(): HasMany<CustomerAddress>` |
| `DeliveryRun` | HasDocumentNumber, HasStates | `driver(): BelongsTo<User>`, `stops(): HasMany<DeliveryStop>` (ordered), `shipments(): HasManyThrough` |
| `DeliveryStop` | — | `run()`, `shipment()`, `proof(): MorphOne` |
| `ProofOfDelivery` | InteractsWithMedia | `provable(): MorphTo`, `capturer()` |
| `Invoice` | HasDocumentNumber, HasStates, LogsActivity, Postable, HidesSensitiveAttributes | `customer()`, `salesOrder()`, `shipment()`, `paymentTerm()`, `lines()`, `paymentAllocations(): MorphMany`, Phase 12 `creditMemos()`, `returns()`, Phase 14 `collectionActivities()`, `instalments()`, Phase 09 `commissions()` |
| `InvoiceLine` | — | `invoice()`, `salesOrderLine()`, `shipmentLine()`, `product()`, `lot()`, `taxCategory()` |

`SalesOrder` gains `pickLists()`, `shipments()`, `invoices()`; `CustomerAddress` gains `deliveryZone()`; `User` gains `deliveryRuns()`.

---

## 6. Services / actions

| Class | Responsibility |
|---|---|
| `Actions\Fulfillment\CreatePickList` | From reservations; bin route sort; batch mode merges orders |
| `Actions\Fulfillment\ConfirmPickLine` | Scan validation (bin, product, lot), qty in unit, auto unit break, `Pick` movement to staging |
| `Actions\Fulfillment\RecordShortPick` | Re-route or flag short; Seller alert; schedule spot count |
| `Actions\Fulfillment\RequestLotOverride` | Approval + reallocation |
| `Actions\Fulfillment\PackShipment` | Scan check; packages; packing slip & labels |
| `Actions\Fulfillment\StageForWillCall` | Ready-for-pickup message |
| `Actions\Fulfillment\PlanDeliveryRun` / `StartRun` / `CompleteStop` (POD, refused/short) |
| `Actions\Fulfillment\BuyCarrierLabel` | `CarrierGateway` rates + label + tracking |
| `Actions\Fulfillment\ConfirmHandover` | Issue stock (`Shipment` movements from staging), consume reservations, state, `InvoiceService::createForShipment()`, events `OrderShipped` / `OrderDelivered` |
| `Services\Invoicing\InvoiceService` | Build invoice from shipped lines; allocate existing deposits/payments; due date from terms; PDF; email; COGS snapshot |
| `Services\Shipping\CarrierGateway` (interface) → EasyPost/Shippo or direct carriers | rates, label, tracking webhooks |
| `Jobs\FlagUncollectedOrders` (daily) | Seller alert |
| `Services\Messaging\CustomerMessenger` | Templated email/SMS: confirmation, ready for pickup, shipped (tracking), invoice |

---

## 7. Filament

### Warehouse panel
- `PickQueue` page — my assigned / unassigned pick lists; *Start*.
- `PickListScanner` page — one line at a time in route order: shows bin, product, lot, qty & unit; scan bin → scan product/lot → confirm qty; buttons *Short*, *Damaged*, *Other lot* (override request).
- `PackStation` page — scan order/pick list → scan each item into package → print packing slip & labels → choose staging.
- `WillCallHandover` page — search order → show packages → signature pad (`SignaturePad` field) + name → confirm.
- `CarrierShipping` page — packages, weights, rate shop, buy label, print.

### Driver panel
- `MyRun` page — today's run, stops in order with address/map link, packages; stop detail: *Delivered* (signature pad + photo upload), *Partly delivered* (qty per line), *Refused* (reason). No prices shown.

### Admin panel — group *Warehouse* / *Sales*
**`PickListResource`** — table: number, orders, mode, assignee, state, lines picked %; actions `Assign`, `Cancel`, `Print`; RM `LinesRelationManager` (read-only, shows overrides/shorts).
**`ShipmentResource`** — table: number, order, customer, method, state, carrier, tracking, run; view RM `LinesRelationManager`, `PackagesRelationManager`, `ProofsRelationManager`, `MovementsRelationManager`; actions `ConfirmHandover` (manager fallback), `Track`, `PrintPackingSlip`, `ReprintLabel`.
**`DeliveryRunResource`**
- Form: run date, driver (`Select` users with role driver), vehicle, **Repeater::relationship('stops')** (reorderable) → shipment (`Select` packed own-truck shipments not yet in a run), sequence.
- Actions: `PrintLoadSheet`, `Start`, `Complete`.
**`DeliveryZoneResource`** — name, ZIPs (`TagsInput`), fee, minimum, weekdays.
**`InvoiceResource`** (group *Sales* & *Accounting*)
- Table: number, date, customer, order, total, balance, due date, state badge (Overdue red), emailed icon. Filters: state, customer, seller, overdue, date. Seller scope: own customers.
- View: infolist + lines; actions `Email`, `DownloadPdf`, `Void` (Accountant, only without payments/credits, reversing journal), `MarkDisputed` (Phase 14).
- RM: `LinesRelationManager`, `PaymentsRelationManager`, `CreditMemosRelationManager` (Phase 12), `CollectionActivitiesRelationManager` (Phase 14).
- Invoices are **never created manually** from this resource (no Create page) — only by handover or POS.

---

## 8. Roles & permissions

### New permissions
```
view_any_pick_list, assign_pick_list, perform_picking, approve_lot_override
pack_shipment, handover_shipment, buy_carrier_label
view_any_shipment, cancel_shipment
view_any_delivery_run, manage_delivery_runs, perform_delivery (driver), manage_delivery_zones
view_any_invoice, view_invoice, email_invoice, void_invoice, export_invoice
scope_all_invoices   (seller: own customers)
```

### Matrix

| Permission | owner | manager | seller | cashier | inventory | accountant | driver | cpa |
|---|---|---|---|---|---|---|---|---|
| pick / pack / hand over / carrier label | ✓ | ✓ | – | – | ✓ | – | – | – |
| approve lot override | ✓ | ✓ | – | – | – | – | – | – |
| delivery runs plan | ✓ | ✓ | – | – | ✓ | – | – | – |
| perform delivery (own run only, no prices) | – | – | – | – | – | – | ✓ | – |
| delivery zones | ✓ | ✓ | – | – | – | – | – | – |
| view invoices | ✓ | ✓ | own customers | – | – | ✓ | – | ✓ |
| email invoice | ✓ | ✓ | own | – | – | ✓ | – | – |
| void invoice | ✓ | – | – | – | – | ✓ | – | – |

Inventory sees order lines and quantities but no prices on pick/pack screens.

---

## 9. Alerts / messages
- *Order to pick* → Inventory.
- Short pick → Seller of order (backorder/amend).
- *Order delayed* / uncollected → Manager, Seller.
- Customer messages: *Ready for pickup*, *Shipped* (tracking), *Invoice* (PDF) — editable templates (Phase 17).

---

## 10. Acceptance criteria / tests
- Pick list lines follow bin route; named lot = earliest expiry (dated) / earliest receipt (other).
- Scanning wrong bin/product/lot is refused; other lot requires Manager approval.
- Picking 5 pieces from a carton of 24 logs a unit break and leaves 19 in the bin.
- Stock on hand does **not** drop at pick, only at confirmed handover (`Shipment` movement).
- Partial shipment produces its own packing slip and invoice; balance stays open.
- Invoice equals shipped qty × order prices; deposits auto-allocated; due date from terms.
- Driver sees only own run, no prices; POD with signature/photo stored.
- Refused delivery returns goods to RET and no invoice line for refused qty.
- Invoices cannot be created manually; void blocked once payments exist.

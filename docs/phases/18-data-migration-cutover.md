# Phase 18 — Data Migration from Fishbowl & QuickBooks, Go-live Count & Cutover

**Milestone:** tooling starts in M1, trial migrations at end of M2 and M3, final cutover after M4 UAT
**Depends on:** 01–15 (targets must exist before each load)
**Workflow reference:** Requirements §10 (data migration), Workflow 9 (go-live count), Workflow 11 (opening receivables), Proposal §5 & §7

---

## 1. Goal

Move from **Fishbowl** (inventory, orders, Checkout POS) and **QuickBooks Online** (accounting) to the new system with validated data and a controlled cutover.

| Data | Source | Volume (observed Oct 2026) | Notes |
|---|---|---|---|
| Products, units, barcodes | Fishbowl | ~3,135 stocked items | Units held in "each"; case pack in description ("36CT 12/CS") → build carton/pallet conversions per product; barcode check |
| Customers | Fishbowl + QBO | ~3,850 (mostly LA stores) | Duplicate clean-up; many saved under a phone number |
| Vendors | Fishbowl + QBO | ~176 | W-9 / tax IDs from QBO |
| Price lists, payment terms | Fishbowl | | Typical order COD, Will Call, tax 0% (resale) |
| Warehouse locations | — | one location "Main-Receiving" | Bins built from scratch (Phase 04) |
| Opening stock | **Physical count** | 4,968 items ≈ $2.98M awaiting reconciliation | Count at go-live by product, lot, bin |
| Open POs / open SOs | Fishbowl | | Re-entered/imported as open documents |
| Unpaid invoices / bills | QBO | AR ≈ $102,000, 27 overdue | Opening AR/AP as open documents |
| Chart of accounts & opening balances | QBO trial balance at cutover date | | |
| History | Fishbowl | ~177,000 SOs since 2015, 1,186 POs | Read-only, depth to agree (e.g. 2–3 years) |
| Users & groups | Fishbowl | | Recreated with personal logins (no shared accounts) |

---

## 2. Workflow

### 2.1 Assessment & mapping (M1)
1. Export Fishbowl tables (CSV via Fishbowl reports/data export or database read) and QBO reports (customers, vendors, items, COA, trial balance, open invoices, open bills, transactions) into `storage/migration/<batch>/`.
2. **Data assessment** report: counts, nulls, duplicates, invalid barcodes, case-pack parse failures, unknown units.
3. **Mapping workshop** with client: field mapping per entity saved in `import_mappings` (source column → target attribute + transform); COA mapping QBO → new COA; customer type/price-list/terms mapping; history depth decision.

### 2.2 Cleansing (M1–M2)
- **Customers:** normalize phone (E.164 US), emails, addresses; detect duplicates (same phone / fuzzy name + address) → review queue → merge (Phase 03 `MergeCustomers`) keeping legacy ids; customers saved under a phone number get a display name task.
- **Products:** parse case pack from description (`(\d+)CT\s+(\d+)\/CS` → piece/package/carton factors); review queue for failures; validate UPC check digits; duplicate barcode resolution; category/brand assignment to the website categories.
- **Vendors:** dedupe Fishbowl vs QBO by name/tax ID; 1099 flags from QBO.

### 2.3 Trial migration (end of M2, repeated end of M3)
1. Run importers into a **staging copy** in order: users → settings/COA → categories/brands/tax categories → products/units/barcodes → price lists → vendors/vendor products → customers/addresses/certificates → warehouses/bins.
2. Validation reports: counts per entity source vs target, sample spot-checks (50 random products/customers compared side by side), rejected rows with reasons.
3. Client reviews; fixes go into mappings/cleansing; re-run (importers are idempotent by `legacy_*_id`).

### 2.4 User acceptance test (after M4)
- Business scenarios from every Workflow (1–12) executed on migrated staging data by client representatives; defects logged & fixed; sign-off.

### 2.5 Go-live count (Workflow 9 "Go-live count")
1. Bins labelled; warehouse organized into the new bin structure.
2. Fishbowl movements frozen (cut-off time agreed); counters assigned by zone.
3. **Opening stock count** (Phase 07 type *Opening*, blind): scan bin → product → lot/expiry → qty in any unit.
4. Variance review is against Fishbowl's last quantities for information only (report "Fishbowl vs count"), not posted as variance.
5. Unit cost per product taken from Fishbowl **average cost** (cost method carry-over: weighted average, CPA-confirmed) or, for closeout lots, the agreed lot cost.
6. *Post opening count* → `OpeningBalance` movements create lots & balances; journal Dr Inventory / Cr **Opening balance equity**.

### 2.6 Final cutover (go-live weekend)
1. Freeze Fishbowl & QBO entry (read-only from cutover time).
2. Final delta import: new/changed customers, products, prices, vendors since last trial.
3. **Open transactions**: open POs (state Sent/PartlyReceived with remaining qty), open SOs (Confirmed, re-reserved against counted stock; deposits recorded as customer deposits), unpaid customer invoices (as open invoices with original numbers/dates/due dates, `is_opening = true`, no stock/COGS posting), unpaid vendor bills (open bills, no GRNI matching).
4. **Accounting opening balances** from the QBO trial balance at cutover: one *Opening* journal entry per account; AR/AP/Inventory control accounts set by the open documents/count (difference vs QBO reported and cleared to opening balance equity with CPA sign-off).
5. **History** (agreed depth): past SOs/POs/invoices imported into **read-only history tables** for reference & reporting (no stock/GL effect).
6. Reconciliation checklist signed: AR total = QBO AR; AP total = QBO AP; Inventory GL = count value; TB balances.
7. **Short parallel run** (e.g. 1–2 weeks, agreed): new system is the system of record; spot-compare key figures with legacy reports; then legacy systems remain **read-only**.
8. Go-live support & hypercare; warranty period per proposal.

---

## 3. Enums

| Enum | Values |
|---|---|
| `ImportEntity` | Users, Accounts, Categories, Brands, TaxCategories, Products, ProductUnits, Barcodes, PriceLists, Vendors, VendorProducts, Customers, CustomerAddresses, Certificates, Locations, OpenPurchaseOrders, OpenSalesOrders, OpenInvoices, OpenBills, OpeningBalances, HistorySalesOrders, HistoryPurchaseOrders, HistoryInvoices |
| `ImportSource` | Fishbowl, QuickBooks, Squarespace, Manual |
| `ImportBatchState` | Uploaded, Validating, Validated, Importing, Imported, Failed, RolledBack |
| `ImportRowStatus` | Pending, Valid, Invalid, Imported, Skipped, NeedsReview |
| `ReviewIssueType` | DuplicateCustomer, CasePackUnparsed, InvalidBarcode, DuplicateBarcode, UnknownUnit, MissingCategory, MissingCost, UnmappedAccount |

---

## 4. Migrations

```text
import_mappings
  id, entity (ImportEntity), source (ImportSource), name, column_map json, transforms json, defaults json,
  is_default boolean, created_by, timestamps

import_batches
  id, number unique (IMP-…), entity, source, mapping_id nullable, file_path, state (ImportBatchState),
  is_trial boolean, total_rows, valid_rows, invalid_rows, imported_rows, skipped_rows,
  started_at, finished_at, error nullable, created_by, timestamps

import_rows
  id, import_batch_id cascade, row_number, payload json, normalized json nullable, status (ImportRowStatus),
  errors json nullable, target_type/target_id nullableMorphs, legacy_id nullable index

migration_review_issues
  id, import_batch_id nullable, type (ReviewIssueType), subject_type/subject_id nullableMorphs,
  details json, suggested_resolution json nullable, status (open|resolved|ignored), resolved_by nullable, resolved_at nullable

opening_balances
  id, cutover_date, account_id, debit_cents, credit_cents, source_reference (QBO TB line), journal_entry_id nullable

history_sales_orders         (read-only reference)
  id, legacy_number, legacy_customer_id, customer_id nullable, order_date, status, total_cents, lines json,
  source_payload json, index(customer_id, order_date)
history_purchase_orders      (same pattern)
history_invoices             (same pattern, from QBO)

-- columns already present on targets: legacy_fishbowl_id, legacy_qbo_id (customers, vendors, products), invoices.is_opening, vendor_bills.is_opening (add)
```

---

## 5. Models

`ImportMapping`, `ImportBatch` (`HasDocumentNumber`; `rows()`, `mapping()`, `issues()`), `ImportRow` (`batch()`, `target(): MorphTo`), `MigrationReviewIssue` (`subject(): MorphTo`), `OpeningBalance` (`account()`, `journalEntry()`), `HistorySalesOrder` / `HistoryPurchaseOrder` / `HistoryInvoice` (read-only: `booted()` guards create outside importer; `customer()`).

`Customer` / `Vendor` / `Product` gain `historySalesOrders()` etc. for the history tab.

---

## 6. Importers & commands

| Class / command | Responsibility |
|---|---|
| `Imports\Importer` (abstract) | parse (CSV/XLSX), normalize, validate (row rules), upsert by legacy id, record row result; chunked & queued |
| `Imports\Fishbowl\ProductImporter` | + `CasePackParser`, unit/barcode creation, review issues |
| `Imports\Fishbowl\CustomerImporter` | + phone normalization, duplicate detection |
| `Imports\Fishbowl\VendorImporter`, `PriceListImporter`, `OpenPurchaseOrderImporter`, `OpenSalesOrderImporter`, `HistorySalesOrderImporter`, `HistoryPurchaseOrderImporter` |
| `Imports\Qbo\AccountImporter`, `TrialBalanceImporter`, `OpenInvoiceImporter`, `OpenBillImporter`, `VendorTaxInfoImporter`, `HistoryInvoiceImporter` |
| `Imports\Squarespace\ProductContentImporter` | descriptions, images, legacy URLs → `redirects` |
| `php artisan migration:assess {batch}` | Assessment report |
| `php artisan migration:import {entity} {file} --mapping= --trial` | Run importer |
| `php artisan migration:validate` | Count & checksum comparison report |
| `php artisan migration:rollback {batch}` | Trial only: delete rows created by batch (never on production after go-live) |
| `php artisan migration:cutover-checklist` | Prints reconciliation checks (AR, AP, Inventory, TB) |
| `Actions\Migration\PostOpeningCount` | Opening movements + JE |
| `Actions\Migration\PostOpeningBalances` | Opening JE from TB, difference handling |

Importers bypass approvals/alerts (flag `MigrationContext::active()`), but keep the audit log (causer = migration user).

---

## 7. Filament (group *Administration › Migration*, Owner only; hidden after go-live)

- **`ImportMappingResource`** — entity, source, column map (`KeyValue` source → target), transforms, defaults.
- **`ImportBatchResource`** — upload file + entity + source + mapping + trial flag; actions `Validate`, `Import`, `Rollback` (trial), `DownloadErrors`; RM `RowsRelationManager` (filter invalid / needs review; inline fix of normalized values and re-validate), `IssuesRelationManager`.
- **`MigrationReviewIssueResource`** — queues by type: duplicate customers (side-by-side compare → *Merge* / *Not duplicate*), case-pack failures (enter factors), barcode problems, unmapped accounts.
- **`CutoverDashboard` page** — checklist with live checks: entity counts source vs target, AR/AP/Inventory/TB reconciliation, opening count status, open documents loaded, history loaded; sign-off buttons per item (Owner/Accountant).
- **History tabs**: RM `HistoryOrdersRelationManager` on Customer, Vendor and Product (read-only).

---

## 8. Roles & permissions

```
run_migration_imports, view_migration_batches, rollback_trial_import, resolve_migration_issues,
post_opening_count, post_opening_balances, sign_off_cutover, view_history_records
```

| Permission | owner | manager | seller | cashier | inventory | accountant | cpa |
|---|---|---|---|---|---|---|---|
| run imports / mappings / rollback trial | ✓ | – | – | – | – | – | – |
| resolve review issues | ✓ | ✓ (products, customers) | – | – | – | ✓ (accounts, AR/AP) | – |
| post opening count | ✓ | ✓ | – | – | – | – | – |
| post opening balances | ✓ | – | – | – | – | ✓ | – |
| cutover sign-off | ✓ | – | – | – | – | ✓ | – |
| view history records | ✓ | ✓ | own customers | – | – | ✓ | ✓ |

---

## 9. Acceptance criteria / tests
- Importers are idempotent: running the same file twice creates no duplicates (keyed by legacy id).
- `CasePackParser` turns "36CT 12/CS" into piece=1, package (36 count) & carton factors as agreed; failures go to review queue, never silently guessed.
- Duplicate customer detection flags same-phone records; merge keeps all legacy ids and history.
- Invalid/duplicate barcodes are rejected with reasons.
- Opening count posts lots/balances by bin and a balanced opening JE; inventory GL = count value.
- Opening AR equals QBO AR (≈ $102k, 27 overdue invoices visible in aging with original due dates).
- Opening TB balances; AR/AP/Inventory sub-ledgers equal control accounts after cutover.
- History records are read-only and appear on customer/product/vendor tabs and in sales reports when the date range includes them (flagged as legacy).
- Trial rollback removes only rows created by that batch.

---

## 10. Open decisions to confirm with the client
- History depth (2 or 3 years of the ~177k sales orders).
- Inventory cost method (weighted average assumed) — CPA confirmation.
- Opening-balance treatment of differences between QBO inventory and the physical count.
- Parallel-run duration and legacy read-only retention period.
- Whether Owner-created POs need a second approver (Phase 05) and whether Manager can edit settings/permissions (Phase 01).

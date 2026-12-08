# Phase 02 — Catalog: Products, Units of Measure, Barcodes & Pricing

**Milestone:** M1 – Foundation
**Depends on:** 01
**Unblocks:** 03 (vendor price lists), 04+ (everything that moves stock or sells)
**Workflow reference:** Workflow 1 — *Vendor and product setup* (product half)

---

## 1. Goal

A clean product master where:
- Every product is stocked in **one base unit (piece)** and bought/sold in larger units via fixed per-product conversion factors (package, dozen, carton, pallet).
- Every unit can have its own barcode and price.
- Products are **Regular** or **Closeout**, optionally **lot/expiry tracked**, optionally **variant** based (apparel/footwear size × color × style).
- Price lists (Wholesale, Retail, Online, customer-specific) with quantity breaks per unit, minimum price and minimum margin.
- A product becomes **Active** only when units, barcode, cost and at least one price are complete.

---

## 2. Workflow

### 2.1 Product setup (Workflow 1, steps 3–8)
1. **Manager** creates the product (status *Draft*): SKU, name, brand, category/subcategory, Regular/Closeout, tax category, *lot & expiry tracked* flag, *min remaining shelf life days*, web flag.
2. **Manager** defines units: piece (base, factor 1, auto-created), then package, dozen, carton, pallet with their factor to the base unit (pallet factor computed from cartons-per-pallet × carton factor). Flags per unit: `can_buy`, `can_sell`, `can_sell_retail`, `is_default_purchase`, `is_default_sale`.
3. **Warehouse** scans the barcode of each unit (piece UPC, carton case code, pallet code) and records weight and dimensions.
   - *Exception:* barcode already used by another product/unit → refused with link to the existing product (unique index + validation).
4. **Manager** enters vendor cost (via vendor price list, Phase 03 — until then a `standard_cost` field) and selling prices per price list (Wholesale, Retail, Online) per unit, with quantity breaks and the minimum selling price / minimum margin.
   - *Exception:* selling price below cost → warning and `PriceBelowCost` approval by Owner before the price row becomes effective.
5. **Manager** sets reorder point, max stock and default bin (bin FK lands in Phase 04; field stored now, nullable).
6. **System** runs `ActivateProduct` checks: base unit + ≥1 sellable unit, a barcode on the base unit (or explicit "no barcode" flag approved by Manager), cost present, ≥1 active price → status **Active**. Otherwise lists missing items.
   - *Exception (Phase 03):* product covered only by an expired distribution agreement is flagged and blocked from POs.
7. Result: product visible in purchasing, sales, POS and (if `is_web_enabled`) the storefront. Seller/Cashier see prices, never cost.

### 2.2 Price maintenance
- Price changes are new rows with `effective_from`/`effective_to` (history kept, audited).
- Bulk price update action (by category/brand, % or fixed) creates new effective rows.
- Closeout markdown rules (e.g. 20% at 90 days, 40% at 30 days) are defined here and executed nightly in Phase 08.

### 2.3 Variants (apparel/footwear)
- Product with `has_variants = true` defines attributes (Size, Color, Style) and values; *Generate variants* creates a `product_variants` grid. Each variant has its own SKU suffix, barcode(s) and stock. Units/prices are inherited from the parent unless overridden.

---

## 3. Enums

| Enum | Cases |
|---|---|
| `ProductType` | Regular, Closeout |
| `ProductStatus` | Draft, Active, Inactive, Discontinued |
| `UnitCode` | Piece, Package, Dozen, Carton, Pallet, Custom |
| `PriceListType` | Wholesale, Retail, Online, Customer |
| `BarcodeType` | Upc, Ean, CaseCode (ITF-14/GTIN-14), Internal |
| `MarkdownTrigger` | DaysToExpiry, DaysInStock |

---

## 4. Migrations

```text
categories
  id
  parent_id               foreignId nullable -> categories (subcategory tree)
  name                    string
  slug                    string unique
  description             text nullable
  expiry_short_dated_days integer nullable   // overrides global, used Phase 08
  expiry_closeout_days    integer nullable
  expiry_alert_days       json nullable      // [90,60,30]
  is_web_visible          boolean default true
  sort_order              integer default 0
  timestamps, softDeletes

brands
  id, name, slug unique, logo (media), is_web_visible, timestamps, softDeletes

tax_categories
  id, code unique, name, is_taxable boolean, external_tax_code string nullable (Avalara/TaxJar), timestamps

products
  id
  sku                     string unique
  name                    string
  slug                    string unique
  description             longText nullable
  brand_id                foreignId nullable -> brands
  category_id             foreignId -> categories
  tax_category_id         foreignId -> tax_categories
  type                    string default 'regular'   // ProductType
  status                  string default 'draft'     // ProductStatus
  is_lot_tracked          boolean default false
  is_expiry_tracked       boolean default false
  min_shelf_life_days     integer nullable           // receiving check
  has_variants            boolean default false
  is_sold_as_is           boolean default false      // closeout default
  is_returnable           boolean default true
  is_web_enabled          boolean default false
  is_kit                  boolean default false      // Phase 07
  standard_cost_cents     bigInteger nullable        // fallback until vendor cost
  average_cost_cents      bigInteger default 0       // maintained by inventory (Phase 04)
  last_cost_cents         bigInteger nullable
  min_price_cents         bigInteger nullable        // per base unit
  min_margin_percent      decimal(7,4) nullable
  reorder_point_qty       decimal(18,4) nullable     // base units
  max_stock_qty           decimal(18,4) nullable
  default_location_id     foreignId nullable         // FK added Phase 04
  storage_notes           text nullable
  weight_lb               decimal(10,4) nullable     // base unit
  length_in, width_in, height_in decimal(10,2) nullable
  vendor_part_number      string nullable            // primary vendor (detail in Phase 03)
  hs_code / country_of_origin string nullable        // imports from Mexico
  legacy_fishbowl_id      string nullable index      // migration
  activated_at            timestamp nullable
  created_by, updated_by
  timestamps, softDeletes
  index(category_id), index(brand_id), fulltext(name, sku) where supported

variant_attributes
  id, product_id -> products cascade, name (Size/Color/Style), values json, sort_order

product_variants
  id
  product_id              foreignId -> products cascade
  sku                     string unique
  attribute_values        json                       // {"Size":"9","Color":"Black"}
  is_active               boolean default true
  timestamps, softDeletes

units_of_measure          (global list)
  id, code unique (UnitCode), name, abbreviation, is_base boolean

product_units
  id
  product_id              foreignId -> products cascade
  unit_of_measure_id      foreignId -> units_of_measure
  factor                  decimal(18,4)              // base units per this unit; piece = 1
  can_buy                 boolean default false
  can_sell                boolean default true
  can_sell_retail         boolean default false
  is_default_purchase     boolean default false
  is_default_sale         boolean default false
  weight_lb               decimal(10,4) nullable
  length_in, width_in, height_in decimal(10,2) nullable
  unique(product_id, unit_of_measure_id)

product_barcodes
  id
  product_id              foreignId -> products cascade
  product_variant_id      foreignId nullable -> product_variants cascade
  product_unit_id         foreignId -> product_units cascade
  barcode                 string unique              // global uniqueness
  type                    string                     // BarcodeType
  is_primary              boolean default false
  timestamps

price_lists
  id
  name                    string
  type                    string                     // PriceListType
  customer_id             foreignId nullable         // customer-specific (FK Phase 03)
  parent_price_list_id    foreignId nullable -> price_lists  // falls back to parent
  is_tax_inclusive        boolean default false
  is_active               boolean default true
  timestamps

price_list_items
  id
  price_list_id           foreignId -> price_lists cascade
  product_id              foreignId -> products
  product_variant_id      foreignId nullable -> product_variants
  product_unit_id         foreignId -> product_units
  price_cents             bigInteger                 // price per that unit
  effective_from          date
  effective_to            date nullable
  approval_status         string default 'approved'  // pending when below cost
  created_by
  timestamps
  index(price_list_id, product_id, product_unit_id, effective_from)

price_breaks
  id
  price_list_item_id      foreignId -> price_list_items cascade
  min_qty                 decimal(18,4)              // in the item's unit
  price_cents             bigInteger

markdown_rules
  id
  name
  category_id             foreignId nullable -> categories
  product_id              foreignId nullable -> products
  applies_to_type         string nullable            // regular/closeout/null=all
  trigger                 string                     // MarkdownTrigger
  threshold_days          integer                    // 90, 30 …
  discount_percent        decimal(7,4)
  move_to_closeout        boolean default false
  is_active               boolean default true
  timestamps
```

---

## 5. Models

### `Product`
- Traits: `SoftDeletes`, `LogsActivity` (log price/cost fields with before/after), `InteractsWithMedia` (collections: `images`, `documents`), `HasApprovals`, `TracksUserstamps`.
- Casts: `type => ProductType`, `status => ProductStatus`, booleans, money casts for `*_cents`, decimals.
- Relations:
  - `brand(): BelongsTo<Brand>`, `category(): BelongsTo<Category>`, `taxCategory(): BelongsTo<TaxCategory>`
  - `units(): HasMany<ProductUnit>`, `baseUnit(): HasOne<ProductUnit>` (factor = 1)
  - `barcodes(): HasMany<ProductBarcode>`
  - `variants(): HasMany<ProductVariant>`, `variantAttributes(): HasMany<VariantAttribute>`
  - `priceListItems(): HasMany<PriceListItem>`
  - `markdownRules(): HasMany<MarkdownRule>`
  - Phase 03: `vendorProducts(): HasMany<VendorProduct>`, `vendors(): BelongsToMany<Vendor>` via vendor_products, `distributionAgreements(): BelongsToMany`
  - Phase 04: `lots(): HasMany<Lot>`, `stockBalances(): HasMany<StockBalance>`, `movements(): HasMany<StockMovement>`, `defaultLocation(): BelongsTo<Location>`
  - Phase 07: `kitComponents(): HasMany<KitComponent>`
- Scopes: `active()`, `sellable()`, `closeout()`, `webEnabled()`, `search(string $term)` (sku, name, barcode join).
- Methods: `convertToBase(ProductUnit $unit, float $qty): float`, `unitFor(UnitCode $code): ?ProductUnit`, `missingActivationRequirements(): array`.
- **Hidden attributes** for field security: `standard_cost_cents`, `average_cost_cents`, `last_cost_cents`, `min_margin_percent` are hidden in `toArray()` unless `Gate::allows('view_cost')` (via a `HidesSensitiveAttributes` trait used by API resources and exports).

### `ProductUnit`
- Relations: `product()`, `unitOfMeasure()`, `barcodes(): HasMany<ProductBarcode>`, `priceListItems()`.
- Accessor `label` → "Carton (24 pcs)".

### `ProductBarcode`, `ProductVariant`, `VariantAttribute`, `UnitOfMeasure`, `Category` (`parent()`, `children()`, `products()`), `Brand` (`products()`), `TaxCategory`.

### `PriceList`
- Relations: `items(): HasMany<PriceListItem>`, `parent(): BelongsTo<PriceList>`, `customer(): BelongsTo<Customer>` (Phase 03), `customers(): HasMany<Customer>` (default list).
### `PriceListItem`
- Relations: `priceList()`, `product()`, `variant()`, `unit(): BelongsTo<ProductUnit>`, `breaks(): HasMany<PriceBreak>`. Scope `effectiveOn(Carbon $date)`.
### `PriceBreak`, `MarkdownRule` (`category()`, `product()`).

---

## 6. Services / actions

| Class | Responsibility |
|---|---|
| `Services\Pricing\PriceResolver` | `resolve(Product, ProductUnit, qty, ?Customer, channel, date): PriceQuote` → walks customer list → channel list → parent; applies quantity break; returns unit price, source list, min price, below-min flag. Reused by sales, POS, storefront. |
| `Actions\Catalog\CreateProduct` | Creates product + base unit (piece) |
| `Actions\Catalog\GenerateVariants` | Cartesian product of attribute values |
| `Actions\Catalog\ActivateProduct` | Runs completeness checks, sets Active |
| `Actions\Catalog\SetPrice` | New effective row; below cost → `RequestApproval(PriceBelowCost)` and row `pending` |
| `Actions\Catalog\BulkPriceUpdate` | % / fixed change on filtered products |
| `Rules\UniqueBarcode` | Validation with link to the owning product |

---

## 7. Filament resources (group *Catalog*)

### `ProductResource`
- **Form (tabs)**
  - *General*: sku, name, slug, brand (`Select` + createOption), category (tree select), type, tax category, status (read-only), description (RichEditor), images (`SpatieMediaLibraryFileUpload` multiple, reorderable).
  - *Tracking*: is_lot_tracked, is_expiry_tracked, min_shelf_life_days, has_variants, is_sold_as_is, is_returnable.
  - *Units & barcodes*: **Repeater::relationship('units')** → unit_of_measure, factor, can_buy, can_sell, can_sell_retail, default flags, weight/dimensions; nested **Repeater::relationship('barcodes')** inside each unit → barcode (`UniqueBarcode` rule), type, primary.
  - *Cost & margins* (visible only with `view_cost`): standard_cost, average_cost (read-only), last_cost (read-only), min_price, min_margin_percent.
  - *Replenishment*: reorder_point_qty, max_stock_qty, default_location (Phase 04), storage_notes.
  - *Web*: is_web_enabled, SEO title/description (Phase 16 adds more).
  - *Compliance*: country_of_origin, hs_code; agreements (read-only list, Phase 03).
- **Table**: image, sku, name, brand, category, type badge, status badge, available qty (Phase 04), retail price, cost (`view_cost`). Filters: category, brand, type, status, lot tracked, web enabled. Global search on sku/name/barcode.
- **Header/record actions**: `Activate`, `Deactivate`, `Discontinue`, `GenerateVariants`, `PrintLabels` (Phase 06), `BulkPriceUpdate` (bulk), Export (cost columns removed without `view_cost`), Import (Phase 18).
- **Relation managers**:
  - `PricesRelationManager` (price_list_items for this product; inline create with nested breaks repeater; shows pending-approval badge).
  - `VariantsRelationManager` (when has_variants) — grid edit of SKU/barcode/active.
  - `VendorsRelationManager` (Phase 03, `view_vendor_private`).
  - `LotsRelationManager`, `StockRelationManager`, `MovementsRelationManager` (Phase 04).
  - `ActivityRelationManager`.

### `CategoryResource` — tree (parent select), expiry thresholds per category, web visibility. RM: `ProductsRelationManager`, `MarkdownRulesRelationManager`.
### `BrandResource` — name, logo; RM: products, agreements (Phase 03).
### `TaxCategoryResource` — owner/accountant.
### `UnitOfMeasureResource` — owner only.
### `PriceListResource`
- Form: name, type, customer (when type=Customer), parent list, active.
- RM: `ItemsRelationManager` — product, unit, price, effective dates, **Repeater::relationship('breaks')**; table action `CopyFromList`, bulk `AdjustByPercent`.
### `MarkdownRuleResource` — scope (category/product/type), trigger, days, %, move_to_closeout.

---

## 8. Roles & permissions

### New permissions
```
view_any_product, view_product, create_product, update_product, delete_product, export_product, activate_product
view_any_category … (CRUD), view_any_brand … (CRUD), manage_tax_categories, manage_units
view_any_price_list, view_price_list, create_price_list, update_price_list, export_price_list
set_price, bulk_update_price
manage_markdown_rules
manage_barcodes                 (warehouse can add barcodes/dimensions only)
view_cost, view_margin          (already seeded; enforced here)
```

### Matrix ("Catalog and prices" row of the requirements)

| Permission | owner | manager | seller | cashier | inventory | accountant | cpa |
|---|---|---|---|---|---|---|---|
| view products & selling prices | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ |
| create/update product | ✓ | ✓ | – | – | – | – | – |
| manage_barcodes (+ weight/dims) | ✓ | ✓ | – | – | ✓ | – | – |
| price lists / set_price | ✓ | ✓ | – | – | – | – | – |
| approve_price_below_cost | ✓ | – | – | – | – | – | – |
| view_cost / view_margin | ✓ | ✓ | – | – | – | ✓ | ✓ |
| markdown rules | ✓ | ✓ | – | – | – | – | – |
| export_product | ✓ | ✓ | – | – | ✓ (no cost) | ✓ | ✓ |

Inventory role: `UpdateProduct` policy allows only the *Units & barcodes* and logistics fields (form fields disabled otherwise).

---

## 9. Acceptance criteria / tests
- Creating a product auto-creates the piece unit with factor 1.
- Duplicate barcode (any product/unit) is rejected with a link.
- Product without base barcode/cost/price cannot be activated; error lists what's missing.
- Price below cost creates a pending approval; price is not used by `PriceResolver` until approved.
- `PriceResolver`: customer list overrides channel list; quantity breaks applied per unit; falls back to parent list.
- Seller/Cashier: cost fields absent from form, table, export and API JSON.
- Price change keeps history (old row closed with `effective_to`).

# Phase 03 — Vendors, Distribution Agreements & Customers

**Milestone:** M1 – Foundation
**Depends on:** 01, 02
**Unblocks:** 05 (purchasing), 09 (sales), 14 (AR/AP), 16 (online accounts)
**Workflow reference:** Workflow 1 (vendor half), Workflow 4 step 1, Workflow 6 (wholesale approval), Workflow 11 (granting credit)

---

## 1. Goal

- **Vendor master**: type, contacts, payment terms, lead time, minimum order, W-9 / tax ID, 1099 eligibility, documents, on-hold flag. Private data (contacts, prices, terms) visible only to Owner, Manager, Accountant.
- **Distribution agreements**: brand(s), territory, validity, exclusivity, pricing terms, signed contract, rebate terms; expiry alerts; block POs on expired agreements.
- **Vendor price lists**: cost per product & unit with quantity breaks, effective dates, vendor part number, case pack, full price history.
- **Customer master**: one list for phone, counter and online; type, bill-to + multiple ship-to, contacts, price list, payment terms, credit limit, assigned Seller, notes, on-hold, min shelf-life requirement, resale certificates with expiry, account approval before first order, credit request workflow.

---

## 2. Workflow

### 2.1 Vendor setup (Workflow 1, steps 1–2)
1. **Manager** creates vendor: legal name, DBA, type (manufacturer, brand owner, distributor, closeout source), tax ID (encrypted), W-9 upload, 1099 eligible flag, payment terms, currency (USD only, displayed), lead time days, minimum order value, default receiving warehouse, contacts, addresses.
2. **Manager** attaches distribution agreement(s): brands and/or specific products, territory (states/countries), start/end dates, exclusivity, pricing terms text, rebate/allowance terms, signed PDF.
3. **Manager** adds vendor price list lines: product, unit (typically carton/pallet), cost, quantity breaks, effective dates, vendor part number, case pack. Old rows are closed, never overwritten (history).
4. **System** updates `products.last_cost_cents` from the newest effective vendor cost for the preferred vendor (used for cost-increase checks in Phase 05).
5. Vendor can be placed **On hold** (reason) → blocks new POs.
- *Exception:* product covered only by an **expired agreement** → product flagged (`agreement_status = expired`) and cannot be added to a PO (validated in Phase 05). Sales outside the agreement territory are flagged at order confirm (Phase 09).
- *Alert:* *Agreement expiring* N days before `end_date` → Manager, Owner.

### 2.2 Customer creation & wholesale approval (Workflow 4 step 1, Workflow 6)
1. **Seller** (or online signup, Phase 16) creates customer: business name, type (wholesale / retail / online), phone (search key — many legacy customers are stored under a phone number), email, bill-to, ship-to(s), contacts, assigned Seller (defaults to creator), price list (default by type), payment terms = **COD** by default.
2. For **wholesale**: upload resale permit (number, state, expiry) + valid ID (expiry). Customer status = **Pending approval**.
3. **Manager** reviews documents → *Approve* (status Active, permit expiry saved, first-order discount flag set) or *Reject* (reason). Approval goes through the `WholesaleAccountApproval` rule.
4. Customer is usable for orders only when Active. Retail walk-in customers are Active immediately (no permit).
- *Exception:* resale permit expires → account stays Active but becomes **taxable** until a new permit is uploaded (tax exemption is derived from a valid certificate, Phase 15). Alert *Agreement expiring* covers certificates too.

### 2.3 Credit request (Workflow 11 — granting credit)
1. **Seller** submits a credit request: requested limit, requested terms (Net 15/30), justification, trade references.
2. **Owner** approves (optionally adjusting limit/terms) or rejects. Until approval the customer remains COD.
3. On approval the customer's `credit_limit_cents` and `payment_term_id` are updated (audited). Sellers can never edit credit limit directly.

### 2.4 Hold & reassignment
- Customer **On hold** (manual or automatic credit hold from Phase 14): new orders need Owner approval.
- When a Seller is deactivated, `ReassignUserRecords` moves their customers to another Seller.

---

## 3. Enums

| Enum | Cases |
|---|---|
| `VendorType` | Manufacturer, BrandOwner, Distributor, CloseoutSource |
| `VendorStatus` | Active, OnHold, Inactive |
| `AgreementStatus` | Draft, Active, Expiring, Expired, Terminated |
| `CustomerType` | Wholesale, Retail, Online |
| `CustomerStatus` | PendingApproval, Active, Rejected, OnHold, Inactive |
| `CreditStatus` | Ok, CreditHold, OverLimit |
| `CertificateType` | ResalePermit, GovernmentId, TaxExemption |
| `AddressType` | Billing, Shipping |
| `PaymentTermType` | Cod, Prepaid, Net |
| `CreditRequestStatus` | Pending, Approved, Rejected |

---

## 4. Migrations

```text
payment_terms
  id, code unique ('COD','PREPAID','NET15','NET30'), name, type (PaymentTermType),
  net_days integer default 0, discount_percent decimal(7,4) nullable, discount_days integer nullable,
  is_active, timestamps

vendors
  id
  code                    string unique
  legal_name              string
  dba_name                string nullable
  type                    string                     // VendorType
  status                  string default 'active'    // VendorStatus
  hold_reason             text nullable
  tax_id                  text nullable (encrypted)  // EIN/SSN from W-9
  is_1099_eligible        boolean default false
  payment_term_id         foreignId -> payment_terms
  lead_time_days          integer default 0
  minimum_order_cents     bigInteger nullable
  default_warehouse_id    foreignId nullable         // FK Phase 04
  email, phone, website   string nullable
  remit_to_address        json nullable
  notes                   text nullable
  ap_account_id           foreignId nullable         // FK Phase 13
  legacy_fishbowl_id, legacy_qbo_id string nullable index
  created_by, updated_by, timestamps, softDeletes

vendor_contacts
  id, vendor_id -> vendors cascade, name, title, email, phone, is_primary, receives_po boolean

distribution_agreements
  id
  number                  string unique              // AGR-2026-0001
  vendor_id               foreignId -> vendors
  title                   string
  status                  string                     // AgreementStatus
  territory               json                       // ["CA","NV"] / countries
  starts_on               date
  ends_on                 date nullable
  is_exclusive            boolean default false
  pricing_terms           text nullable
  rebate_terms            json nullable              // [{type: rebate|allowance|price_protection, basis, rate}]
  alert_days_before_end   integer default 60
  created_by, timestamps

agreement_brand            (pivot)  distribution_agreement_id, brand_id
agreement_product          (pivot)  distribution_agreement_id, product_id

vendor_products
  id
  vendor_id               foreignId -> vendors
  product_id              foreignId -> products
  product_unit_id         foreignId -> product_units   // unit the vendor sells in
  vendor_part_number      string nullable
  case_pack_text          string nullable              // "36CT 12/CS"
  cost_cents              bigInteger                   // per vendor unit
  effective_from          date
  effective_to            date nullable
  is_preferred            boolean default false
  min_order_qty           decimal(18,4) nullable
  created_by, timestamps
  index(vendor_id, product_id, effective_from)

vendor_price_breaks
  id, vendor_product_id -> vendor_products cascade, min_qty decimal(18,4), cost_cents bigInteger

customers
  id
  account_number          string unique              // CUS-000123
  type                    string                     // CustomerType
  status                  string                     // CustomerStatus
  business_name           string nullable
  first_name, last_name   string nullable
  display_name            string                     // computed / index
  phone                   string nullable index
  email                   string nullable index
  price_list_id           foreignId nullable -> price_lists
  payment_term_id         foreignId -> payment_terms (default COD)
  credit_limit_cents      bigInteger default 0
  credit_status           string default 'ok'        // CreditStatus (Phase 14 maintains)
  balance_cents           bigInteger default 0       // denormalized AR balance (Phase 14)
  overdue_cents           bigInteger default 0
  assigned_seller_id      foreignId nullable -> users
  is_tax_exempt           boolean default false      // derived from valid resale cert
  min_shelf_life_days     integer nullable           // picking skips shorter lots
  first_order_discount_used boolean default false
  hold_reason             text nullable
  approved_by             foreignId nullable -> users
  approved_at             timestamp nullable
  rejection_reason        text nullable
  source                  string                     // phone, counter, online, migration
  ar_account_id           foreignId nullable         // FK Phase 13
  legacy_fishbowl_id, legacy_qbo_id string nullable index
  created_by, updated_by, timestamps, softDeletes

customer_addresses
  id, customer_id -> customers cascade, type (AddressType), label, line1, line2, city, state (2), zip,
  country default 'US', is_default boolean, delivery_zone_id nullable (Phase 11), tax_jurisdiction_code nullable

customer_contacts
  id, customer_id cascade, name, title, email, phone, receives_invoices boolean, receives_statements boolean

resale_certificates
  id
  customer_id             foreignId -> customers cascade
  type                    string                     // CertificateType
  number                  string nullable
  state                   string(2) nullable
  issued_on, expires_on   date nullable
  verified_by             foreignId nullable -> users
  verified_at             timestamp nullable
  status                  string                     // pending, valid, expired, rejected
  (file via media collection 'certificate')
  timestamps

credit_requests
  id
  customer_id             foreignId -> customers
  requested_by            foreignId -> users
  requested_limit_cents   bigInteger
  requested_payment_term_id foreignId -> payment_terms
  justification           text nullable
  trade_references        json nullable
  status                  string                     // CreditRequestStatus
  approved_limit_cents    bigInteger nullable
  approved_payment_term_id foreignId nullable
  decided_by, decided_at, decision_reason
  timestamps

customer_notes
  id, customer_id cascade, user_id, type (note, call, promise_to_pay — extended Phase 14), body, follow_up_on date nullable, timestamps
```

FK back-fill: `price_lists.customer_id → customers`.

---

## 5. Models

### `Vendor`
- Traits: `SoftDeletes`, `LogsActivity`, `InteractsWithMedia` (`w9`, `documents`), `HidesSensitiveAttributes` (tax_id, terms, contacts gated by `view_vendor_private`).
- Casts: `type => VendorType`, `status => VendorStatus`, `tax_id => encrypted`, `remit_to_address => array`, money.
- Relations: `paymentTerm()`, `contacts(): HasMany`, `agreements(): HasMany<DistributionAgreement>`, `vendorProducts(): HasMany`, `products(): BelongsToMany<Product>` (through `vendor_products`, `withPivot('cost_cents','product_unit_id','is_preferred')`), `defaultWarehouse()`, Phase 05 `purchaseOrders()`, Phase 14 `bills()`, `payments()`, `credits()`, Phase 13 `apAccount()`.
- Scopes: `active()`, `eligible1099()`.

### `DistributionAgreement`
- Traits: `HasDocumentNumber`, `LogsActivity`, `InteractsWithMedia` (`contract`).
- Casts: `territory => array`, `rebate_terms => array`, dates, `status => AgreementStatus`.
- Relations: `vendor()`, `brands(): BelongsToMany`, `products(): BelongsToMany`.
- Methods: `covers(Product $p): bool`, `coversTerritory(string $state): bool`, `isValidOn(Carbon $d): bool`.
- Scopes: `active()`, `expiringWithin(int $days)`.

### `VendorProduct` — `vendor()`, `product()`, `unit()`, `breaks(): HasMany<VendorPriceBreak>`; scope `effectiveOn()`; accessor `cost_per_base_unit`.

### `Customer`
- Traits: `SoftDeletes`, `LogsActivity` (credit_limit, payment_term, price_list, status audited), `HasApprovals`, `InteractsWithMedia`.
- Casts: enums, money, booleans.
- Relations: `priceList()`, `paymentTerm()`, `assignedSeller(): BelongsTo<User>`, `addresses(): HasMany`, `billingAddress(): HasOne` (default billing), `shippingAddresses(): HasMany`, `contacts()`, `certificates(): HasMany<ResaleCertificate>`, `validResaleCertificate(): HasOne` (latestOfMany, valid & not expired), `creditRequests()`, `notes()`, `users(): HasMany<CustomerUser>` (Phase 16 logins). Later: `quotes()`, `salesOrders()`, `invoices()`, `payments()`, `returns()`, `creditMemos()`.
- Scopes: `active()`, `wholesale()`, `ownedBy(User $seller)`, `onHold()`, `search($term)` (name, phone, account no., email).
- Methods: `isTaxExempt(): bool` (valid resale cert), `availableCredit(): Money`, `isOverdue(): bool`.

### `ResaleCertificate`, `CustomerAddress`, `CustomerContact`, `CreditRequest` (`HasApprovals`), `CustomerNote`, `PaymentTerm`, `VendorContact`.

---

## 6. Actions / jobs

| Class | Responsibility |
|---|---|
| `Actions\Vendors\PlaceVendorOnHold` / `ReleaseVendorHold` | |
| `Actions\Vendors\SetVendorCost` | New effective `vendor_products` row; closes old; updates `products.last_cost_cents`; logs price history |
| `Actions\Customers\CreateCustomer` | Sets status by type; default price list & COD |
| `Actions\Customers\ApproveWholesaleAccount` / `RejectWholesaleAccount` | Through approvals engine; notifies customer (email) |
| `Actions\Customers\SubmitCreditRequest` / `DecideCreditRequest` | Owner only |
| `Actions\Customers\MergeCustomers` | Duplicate clean-up (used heavily in migration) |
| `Jobs\RefreshAgreementStatuses` (daily) | Active → Expiring → Expired; fires alerts |
| `Jobs\RefreshCertificateStatuses` (daily) | Expire certificates; recompute `is_tax_exempt`; alert |

---

## 7. Filament resources

### Group *Purchasing*

**`VendorResource`**
- Form tabs: *General* (code, legal name, DBA, type, status, payment term, lead time, minimum order, default warehouse), *Tax* (tax ID masked, 1099 eligible, W-9 upload) — visible with `view_vendor_private`, *Contacts* (**Repeater::relationship('contacts')**), *Remit-to address*, *Notes*.
- Table: code, name, type, status, lead time, open PO value (Phase 05), balance owed (Phase 14, `view_vendor_private`). Filters: type, status, 1099.
- Actions: `PlaceOnHold` (reason), `ReleaseHold`.
- Relation managers: `AgreementsRelationManager`, `VendorProductsRelationManager` (price list with nested breaks repeater; *Set new cost* action creating a new effective row; *Price history* view), `PurchaseOrdersRelationManager` (Phase 05), `BillsRelationManager` / `PaymentsRelationManager` (Phase 14), `PerformanceWidget` (Phase 05), `ActivityRelationManager`.

**`DistributionAgreementResource`**
- Form: vendor, title, status (read-only computed), territory (`CheckboxList` of states / `TagsInput`), dates, exclusive, pricing terms, **Repeater** `rebate_terms` (JSON) → type, basis (% of purchases / per unit / fixed), rate; brands (`Select multiple relationship`), products (`Select multiple relationship`), contract upload.
- Table: number, vendor, brands, territory, ends_on (color by days left), status. Filter: expiring within 60 days.

### Group *Sales*

**`CustomerResource`**
- Form tabs:
  - *Account*: type, business name / first+last, phone, email, assigned seller (only `scope_all_customers` can change), source, status (read-only).
  - *Addresses*: **Repeater::relationship('addresses')** → type, label, line1/2, city, state, zip, default.
  - *Contacts*: **Repeater::relationship('contacts')**.
  - *Terms & pricing*: price list, payment term (read-only for Seller), credit limit (read-only for Seller; editable only via credit request / Owner), min shelf-life days.
  - *Documents*: **Repeater::relationship('certificates')** → type, number, state, issued/expires, file upload, status.
- Table: account no., name, phone, type, seller, status badge, credit status badge, balance, overdue. Filters: type, status, seller, credit hold, permit expiring. Global search: name, phone, account no., email.
- Actions: `ApproveAccount`, `RejectAccount` (Manager), `PlaceOnHold`/`ReleaseHold`, `RequestCredit` (Seller → modal form → creates CreditRequest), `Merge` (Owner/Manager), `Reassign seller` (bulk).
- Query scope: Seller without `scope_all_customers` sees only `assigned_seller_id = auth()->id()`. Cashier sees a slim view (name + balance due) via `CustomerLookup` page in POS panel, not this resource.
- Relation managers: `NotesRelationManager`, `CreditRequestsRelationManager`, later `QuotesRelationManager`, `SalesOrdersRelationManager`, `InvoicesRelationManager`, `PaymentsRelationManager`, `ReturnsRelationManager`, `UsersRelationManager` (web logins, Phase 16), `ActivityRelationManager`.

**`CreditRequestResource`** — list of pending requests; Owner actions `Approve` (with adjust limit/terms form) / `Reject`.

**`PaymentTermResource`** (group *Administration* or *Accounting*) — Owner/Accountant.

---

## 8. Roles & permissions

### New permissions
```
view_any_vendor, view_vendor, create_vendor, update_vendor, hold_vendor, export_vendor
view_vendor_private                    (contacts, terms, tax id, prices)
view_any_distribution_agreement, create_…, update_…, export_…
view_any_vendor_product, set_vendor_cost
view_any_customer, view_customer, create_customer, update_customer, export_customer, merge_customer
approve_wholesale_account_approval, hold_customer
scope_all_customers                    (otherwise own customers only)
edit_customer_credit                   (owner)
create_credit_request, approve_credit_terms_grant
manage_payment_terms
```

### Matrix

| Permission | owner | manager | seller | cashier | inventory | accountant | cpa |
|---|---|---|---|---|---|---|---|
| vendors view | ✓ | ✓ | – | – | name only (receiving) | ✓ | ✓ |
| vendors create/update/hold | ✓ | ✓ | – | – | – | – | – |
| view_vendor_private | ✓ | ✓ | – | – | – | ✓ | ✓ |
| agreements CRUD | ✓ | ✓ | – | – | – | view | view |
| set_vendor_cost | ✓ | ✓ | – | – | – | – | – |
| customers view | ✓ | ✓ | own | name+balance (POS) | – | ✓ | ✓ |
| customers create/update | ✓ | ✓ | own | – | – | contacts/statements | – |
| scope_all_customers | ✓ | ✓ | – | – | – | ✓ | ✓ |
| approve wholesale account | ✓ | ✓ | – | – | – | – | – |
| create_credit_request | ✓ | ✓ | ✓ | – | – | ✓ | – |
| approve credit terms / edit_customer_credit | ✓ | – | – | – | – | – | – |
| hold_customer | ✓ | ✓ | – | – | – | ✓ | – |

---

## 9. Alerts
- *Agreement expiring* (agreement or resale certificate) → Manager, Owner.
- *New wholesale signup* → Manager (from Phase 16 too).
- *Customer on credit hold* (Phase 14) → Seller of customer, Accountant.

---

## 10. Acceptance criteria / tests
- Seller sees only own customers in list, search and relation selects.
- Seller cannot change credit limit or payment terms (field disabled + policy + request validation).
- Wholesale customer cannot be used on a sales order until approved.
- Expired resale certificate flips `is_tax_exempt` to false; account stays Active.
- New vendor cost closes the previous row and keeps history.
- Product with only expired agreements reports `agreement_status = expired`.
- Inventory role sees vendor name but never contacts, terms, tax id or costs.
- Vendor/customer are soft-deleted only when no transactions exist; otherwise only Inactive.

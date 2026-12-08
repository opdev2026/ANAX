# Phase 00 — Overview, Conventions & Phase Map

> Direct Source Distributors (DSD) — Business Management System
> Replaces **Fishbowl** (inventory, orders, Checkout POS) and **QuickBooks Online** (accounting) with one Laravel + Filament application.
> Source documents: *System Requirements* (Nov 12, 2026), *Workflow Diagrams* (Nov 12, 2026), *Development Proposal v1.0*.

---

## 1. Phase map

The client's four delivery phases are kept as **milestones**. Each milestone is split into implementation phases (one file each) so every file can be built, tested and demoed on its own.

| Milestone (proposal) | Phase file | Scope | Replaces |
|---|---|---|---|
| **M1 – Foundation** | [01](01-foundation-users-roles-security.md) | Project setup, panels, users, roles & permissions, MFA, PIN, audit, approvals engine, settings, document numbering | — |
| | [02](02-catalog-units-pricing.md) | Categories, brands, products, variants, units of measure, barcodes, price lists, quantity breaks, markdown rules | Fishbowl part setup |
| | [03](03-vendors-agreements-customers.md) | Vendors, distribution agreements, vendor price lists, customers, addresses, resale certificates, credit requests | Fishbowl vendor/customer setup |
| **M2 – Inventory & Purchasing** | [04](04-warehouse-structure-inventory-ledger.md) | Warehouses, zones, bins, lots, pallets, stock balances, immutable stock movement ledger, reservations | Fishbowl inventory |
| | [05](05-purchasing.md) | Reorder suggestions, purchase orders, approvals, revisions, closeout/spot buys, deposits | Fishbowl purchasing |
| | [06](06-receiving-putaway-landed-cost.md) | Receiving, inspection, shelf-life check, damaged goods, labels, put-away, landed cost | Fishbowl receiving |
| | [07](07-inventory-control.md) | Stock counts, adjustments, transfers, unit breaks/repack, kits, disposals/samples, replenishment, pick-bin refill | Fishbowl cycle count |
| | [08](08-expiry-closeout-recall.md) | Nightly lot staging, short-dated/closeout/expired, markdowns, NRV write-down proposals, recall | (new) |
| **M3 – Sales & POS** | [09](09-sales-quotes-orders.md) | Quotes, sales orders, pricing engine, order checks & approvals, reservations, backorders, commissions | Fishbowl sales orders |
| | [10](10-pos-cashier-shifts.md) | Registers, shifts, walk-in sales, payments at counter, holds, voids, pay-outs, offline sync | Fishbowl Checkout |
| | [11](11-fulfillment-delivery-invoicing.md) | Pick lists (FEFO/FIFO), packing, shipments, delivery runs, proof of delivery, invoicing | Fishbowl pick/pack/ship |
| | [12](12-returns-customer-vendor.md) | Customer RMAs, inspection, credit memos, refunds, vendor returns & vendor credits | Fishbowl RMA |
| **M4 – Accounting & E-Commerce** | [13](13-accounting-core-gl.md) | Chart of accounts, fiscal periods, journal entries, automatic posting engine, segments | QuickBooks GL |
| | [14](14-ar-ap-banking.md) | Invoices/AR, payments & allocation, collections, credit hold, vendor bills (3-way match), vendor payments, bank & card reconciliation | QuickBooks AR/AP/Banking |
| | [15](15-tax-close-financial-statements.md) | Sales tax, 1099, expenses, recurring entries, fixed assets/loans register, month/year-end close, financial statements | QuickBooks reports/tax |
| | [16](16-online-store.md) | B2B/B2C storefront, wholesale signup, cart, checkout, payments, shipping, CMS, SEO | Squarespace site |
| **Cross-cutting** | [17](17-notifications-reports-dashboards.md) | Notification center, alert rules, digests, escalation, role dashboards, report framework, scheduled reports | Fishbowl/QBO reports |
| | [18](18-data-migration-cutover.md) | Fishbowl/QBO import, cleansing, opening balances, go-live count, parallel run, cutover | — |

> Phase 17 is built incrementally: each phase registers its own alerts and reports into the framework delivered in Phase 01/17. Phase 18 tooling starts in M1 (import scaffolding) and finishes at cutover.

---

## 2. Technology stack

| Concern | Choice | Notes |
|---|---|---|
| Framework | Laravel 13, PHP 8.4 | Already installed |
| Admin / back-office UI | **Filament** (latest major compatible with Laravel 13) | Multiple panels (see §3) |
| Roles & permissions | **spatie/laravel-permission** | + `bezhansalleh/filament-shield` to generate resource permissions |
| Audit log | **spatie/laravel-activitylog** | Before/after values on every model that matters |
| Settings | **spatie/laravel-settings** + `filament/spatie-laravel-settings-plugin` | Owner-editable thresholds & limits |
| Media / attachments | **spatie/laravel-medialibrary** + `filament/spatie-laravel-media-library-plugin` | Product images, W-9, permits, PODs, photos |
| State machines | **spatie/laravel-model-states** | Forward-only document statuses |
| Money | Integer cents columns (`bigInteger`) + `App\Casts\MoneyCast` | No floats anywhere |
| Quantities | `decimal(18,4)` in **base unit (piece)** | Conversions via UOM factors |
| PDFs | `spatie/laravel-pdf` (or `barryvdh/laravel-dompdf`) | POs, invoices, statements, labels |
| Excel export/import | Filament Export/Import actions + `maatwebsite/excel` if needed | |
| MFA | Filament built-in MFA (app/TOTP + email codes) | Required for Owner, Manager, Accountant |
| Queues / scheduler | Laravel queues (Redis in prod), scheduler | Nightly lot staging, alerts, reminders |
| Payments | Stripe (or Authorize.net) via gateway interface | Card numbers never stored |
| Tax | Avalara / TaxJar via `TaxRateProvider` interface | Manual rate table fallback |
| Shipping | EasyPost/Shippo or direct UPS/FedEx/USPS via `CarrierGateway` | Rates, labels, tracking |
| Storefront | Livewire + Blade + Tailwind (separate `shop` frontend, not Filament) | |
| API | Laravel Sanctum + versioned API resources (`/api/v1`) | Documented REST API |
| Tests | Pest | Feature tests per workflow |

> Per CLAUDE.md, every new dependency requires approval before `composer require`.

---

## 3. Filament panels

| Panel | Path | Users | Purpose |
|---|---|---|---|
| `admin` | `/admin` | Owner, Manager, Seller, Inventory, Accountant, CPA | Back-office: all resources, guarded by permissions |
| `pos` | `/pos` | Cashier (and Manager/Owner) | Touch-friendly register: shifts, checkout, order payment |
| `warehouse` | `/warehouse` | Inventory/Warehouse | Handheld/scanner-first pages: receive, put-away, pick, pack, count, transfer |
| `driver` | `/driver` | Driver | Mobile delivery run, POD capture |
| Storefront | `/` | Online customers | Livewire storefront + customer account (Phase 16) |

Each panel has its own `PanelProvider`, `->authGuard('web')`, and `canAccessPanel()` on `User` checks a panel permission (`access_panel_admin`, `access_panel_pos`, …). Online customers use a separate guard `customer` and model `CustomerUser`.

---

## 4. Global conventions

### 4.1 Database
- Primary keys: `id()` (bigint). Public references use a human document number (`PO-2026-000123`), never the id.
- All business tables: `timestamps()`, `softDeletes()` **only for master data** (products, customers, vendors). **Financial and stock documents are never soft-deleted or deleted** — they are voided/reversed.
- Money: `bigInteger('*_cents')`, cast with `MoneyCast` to a `Money` value object (USD only).
- Quantities: `decimal('qty', 18, 4)` stored in **base units (pieces)**. Document lines also store `uom_id` + `uom_qty` (what the user typed) and `qty_base` (converted).
- Percentages: `decimal(7,4)`.
- Foreign keys: `foreignId()->constrained()->restrictOnDelete()` by default; `cascadeOnDelete()` only for pure child lines of a draft document.
- Every document table has: `number` (unique), `status` (string, model-states), `created_by`, `updated_by`, `approved_by`, `approved_at`, `voided_by`, `voided_at`, `void_reason`.
- Enums: PHP backed enums in `app/Enums` (TitleCase keys), stored as strings.
- Time zone: warehouse local time (`America/Los_Angeles`), US formats.

### 4.2 Models
- Traits used widely:
  - `HasDocumentNumber` — assigns `number` from `document_sequences` on `creating`.
  - `LogsActivity` (spatie) — `->logAll()->logOnlyDirty()`; sensitive models log before/after.
  - `HasApprovals` — morph relation to `approval_requests` (Phase 01).
  - `Postable` — morph relation to `journal_entries` (Phase 13).
  - `HasStates` (spatie/model-states) — forward-only transitions.
  - `InteractsWithMedia` — attachments.
- Business logic lives in **Action classes** (`app/Actions/{Module}/...`), not in Filament resources or models. Filament actions call Actions. Actions run inside `DB::transaction()`.
- Domain events (`app/Events`) fire after each workflow step; listeners post to the ledger, send notifications, release backorders.

### 4.3 Filament
- One resource per aggregate root; child lines via **Repeater::relationship()** when edited together with the parent (e.g. PO lines while Draft), and via **Relation Managers** when the children have their own lifecycle (e.g. receipts of a PO, payments of an invoice).
- Resources are grouped in navigation groups: *Catalog, Purchasing, Warehouse, Sales, POS, Accounting, Online Store, Reports, Administration*.
- Workflow transitions are **header/table Actions** (`Approve`, `Send`, `Receive`, `Void`) each guarded by a permission and a `visible(fn ($record) => $record->status->canTransitionTo(...))`.
- Sensitive columns/fields (cost, margin, vendor terms) use `->visible(fn () => auth()->user()->can('view_cost'))` **and** are excluded from exports/API resources via the same gate (field-level security).
- Data scope (own customers, own shift, own warehouse) is applied with `getEloquentQuery()` scopes + Policies.

### 4.4 Permissions naming
- Resource permissions generated by Shield: `view_any_{resource}`, `view_{resource}`, `create_{resource}`, `update_{resource}`, `delete_{resource}`, plus custom: `approve_{resource}`, `void_{resource}`, `export_{resource}`.
- Field/feature permissions (custom, seeded): `view_cost`, `view_margin`, `view_vendor_private`, `override_price`, `override_lot`, `manage_settings`, `manage_users`, …
- Data-scope permissions: `scope_all_customers` vs (default) own; `scope_all_shifts`; `scope_all_warehouses`.
- Every phase lists the permissions it adds; the `RolesAndPermissionsSeeder` is extended per phase.

### 4.5 Roles (seeded in Phase 01)

| Role key | Name | MFA | Panels |
|---|---|---|---|
| `owner` | Owner / Super Admin | Required | all (Gate::before → true) |
| `manager` | Purchasing & Sales Manager | Required | admin, pos, warehouse |
| `seller` | Seller | — | admin |
| `cashier` | Cashier | — (PIN at register) | pos |
| `inventory` | Inventory / Warehouse | — | warehouse, admin (read) |
| `accountant` | Accountant | Required | admin |
| `driver` | Driver (optional) | — | driver |
| `cpa` | Outside CPA | Required | admin (read accounting + YE adjusting entries) |
| *(customer guard)* | Online customer | — | storefront |

### 4.6 Approvals (engine built in Phase 01, used everywhere)
A generic `approval_requests` table (morph to any document) handles: discount over limit, below-minimum price, credit override, refunds, PO over value, stock adjustment over value, count variance, lot override, price below cost, period reopen, bad-debt write-off. Rules: limits configurable per role **and per user**, **no self-approval**, delegation for a period, escalation to Owner after timeout, on-the-spot PIN approval at the register.

### 4.7 Testing
- Each phase ends with Pest feature tests for every numbered workflow step and every exception listed in the Workflow Diagrams.
- Permission tests: each role hits each resource and gets the expected allow/deny, and cost fields are absent for restricted roles (including exports).

---

## 5. Entity index (table → phase)

| Phase | Tables |
|---|---|
| 01 | users, sessions, roles, permissions, model_has_roles, model_has_permissions, role_has_permissions, user_approval_limits, role_approval_limits, approval_rules, approval_delegations, approval_requests, reason_codes, document_sequences, login_attempts, user_devices, activity_log, settings, media |
| 02 | categories, brands, tax_categories, units_of_measure, products, variant_attributes, product_variants, product_units, product_barcodes, price_lists, price_list_items, price_breaks, markdown_rules |
| 03 | payment_terms, vendors, vendor_contacts, distribution_agreements, agreement_brand, agreement_product, vendor_products, vendor_price_breaks, customers, customer_addresses, customer_contacts, resale_certificates, credit_requests, customer_notes |
| 04 | warehouses, zones, locations, lots, pallets, stock_balances, stock_movements, stock_reservations, product_stock_summaries |
| 05 | reorder_suggestions, purchase_orders, purchase_order_lines, purchase_order_charges, purchase_order_revisions, vendor_deposits |
| 06 | receipts, receipt_lines, receipt_line_lots, landed_cost_allocations, putaway_tasks, label_print_jobs |
| 07 | stock_counts, stock_count_assignments, stock_count_lines, stock_adjustments, stock_adjustment_lines, transfers, transfer_lines, unit_conversions, kit_components, kit_builds, kit_build_lines, disposals, disposal_lines, replenishment_tasks, product_abc_classes |
| 08 | lot_stage_histories, lot_markdowns, closeout_reviews, closeout_review_lines, nrv_writedowns, recalls, recall_lots, recall_customers |
| 09 | quotes, quote_lines, sales_orders, sales_order_lines, sales_order_checks, sales_order_revisions, backorders, commission_rules, commissions, promotions *(schema in Phase 16, built here because phone & POS orders apply automatic promotions)* |
| 10 | registers, cashier_shifts, shift_counts, payments, payment_allocations, cash_movements, held_sales, pos_offline_batches |
| 11 | pick_lists, pick_list_orders, pick_list_lines, shipments, shipment_packages, shipment_lines, delivery_zones, delivery_runs, delivery_stops, proofs_of_delivery, invoices, invoice_lines |
| 12 | customer_returns, customer_return_lines, credit_memos, credit_memo_lines, credit_memo_applications, refunds, vendor_returns, vendor_return_lines, vendor_credits, vendor_credit_applications |
| 13 | accounts, fiscal_years, fiscal_periods, posting_rules, journal_entries, journal_lines, account_balances |
| 14 | collection_activities, reminder_schedules, invoice_reminders, payment_plans, payment_plan_invoices, payment_plan_instalments, bad_debt_writeoffs, chargebacks, vendor_bills, vendor_bill_purchase_order, vendor_bill_lines, vendor_payments, vendor_payment_allocations, vendor_deposit_applications, ach_batches, vendor_rebate_accruals, bank_accounts, bank_deposits, bank_deposit_payments, card_settlement_batches, card_settlement_items, bank_statements, bank_statement_lines, bank_rules, reconciliations, reconciliation_items |
| 15 | tax_jurisdictions, tax_rates, tax_transactions, tax_filings, expenses, recurring_entries, fixed_assets, loans, payroll_imports, equity_transactions, period_closes, period_close_tasks, form_1099_totals, saved_financial_reports |
| 16 | customer_users, wholesale_applications, carts, cart_items, saved_carts, coupons, coupon_redemptions, cms_pages, banners, featured_products, back_in_stock_requests, shipping_restrictions, search_logs, redirects, newsletter_subscribers, privacy_requests |
| 17 | notifications, alert_rules, alert_rule_recipients, user_alert_preferences, alert_events, alert_event_actions, message_templates, customer_messages, saved_reports, report_schedules, report_runs, dashboard_preferences |
| 18 | import_mappings, import_batches, import_rows, migration_review_issues, opening_balances, history_sales_orders, history_purchase_orders, history_invoices |

## 6. Build-order notes

- **Posting engine early:** Phase 13 tables, `PostingService` and the default chart of accounts are built at the start of M2 (behind a feature flag) so receipts, adjustments, POS sales and invoices post from day one; the accounting UI follows in M4.
- **Invoices before POS:** Phase 11's `invoices`/`invoice_lines` tables and `InvoiceService` are needed by Phase 10 walk-in sales (a POS sale creates a Paid invoice). Build them first within M3.
- **Promotions in M3:** the `promotions` table (Phase 16 schema) is built with Phase 09.
- **Tax:** Phase 09/10 use `TaxService` with the manual rate provider; Avalara/TaxJar and filing land in Phase 15.
- **Alerts & reports:** the Phase 17 framework (dispatcher, rules, notification center, report base class) is built with Phase 01; each phase then registers its alerts and reports.

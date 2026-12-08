# Phase 16 — Online Store (B2B / B2C)

**Milestone:** M4 – Accounting & E-Commerce
**Depends on:** 02 (catalog, prices), 03 (customers), 04 (availability), 08 (closeout), 09 (sales orders), 10 (payments), 11 (fulfillment, invoices), 12 (returns), 14 (online invoice payment), 15 (tax)
**Replaces:** Squarespace catalog at directsourcedist.com (orders today are by phone)
**Workflow reference:** Workflow 6 — *Online order*; Requirements §6

---

## 1. Goal

A responsive storefront that reads products, prices and stock from the **same database** as counter and warehouse — a web order is an ordinary sales order that arrives already paid (or on account).

- Home, category, brand, product pages; current categories carried over (Close Out Deals, Personal Care, Detergents, Disposables, Cleaning Supplies, Supplements).
- Search by name/brand/SKU/barcode; filters (category, brand, price, availability); sort by price/newest; *no-result* terms logged.
- Stock display: in stock / low / out from shared pool; qty limited to available; back-in-stock notice.
- **Wholesale accounts**: signup with resale permit + ID upload → Manager approval → wholesale prices, carton/pallet quantities and first-order discount visible only after login; several logins per company.
- **Retail**: guest checkout or account; piece/package units; always taxed.
- Customer's own price list, quantity breaks (piece, dozen, carton, pallet), wholesale minimum order value, first-order discount, coupons and timed promotions.
- **Closeout section**: best-by date, qty left, sold-as-is notice, automatic markdowns; leaves the site when sold out or expired.
- Cart: mixed units, saved cart, **quick order** by SKU, reorder from past order, customer PO no., notes.
- Payment: card & ACH via processor (PCI — no card data stored), pay on account (approved wholesale within limit), pay at pickup.
- Delivery: Will Call, local delivery by zone with fee, carrier shipping with live rates; pallet orders quoted for freight before confirmation; shipping restrictions by method/state.
- Order handling: web order = sales order in the same queue, stock reserved; confirmation, ready-for-pickup and shipped (tracking) messages.
- Customer account: order history, invoices & statements download, pay open invoices online, saved addresses, return requests, quote requests.
- CMS: banners, featured products, pages (About, Contact, policies) edited by staff.
- Marketing: SEO-friendly URLs, sitemap, meta tags, social links (TikTok, Facebook, WhatsApp), WhatsApp chat button, email signup, abandoned-cart reminder, visitor analytics.
- HTTPS, privacy policy, cookie notice, **CCPA** requests, **WCAG 2.1 AA**.
- Migration from current site: products, images, domain, **301 redirects** from old URLs.

---

## 2. Workflow (Workflow 6)

### 2.1 Wholesale account approval
1. **Customer** fills the signup form: name, business name, email, phone, address, password; uploads **resale permit** (number, state, expiry) and **valid ID**. Creates `Customer` (type Wholesale, status PendingApproval) + `CustomerUser` (owner login) + `ResaleCertificate` rows (pending).
2. **Manager** gets *New wholesale signup* notification, checks documents in admin (Phase 03 `ApproveAccount`) → approve/reject; permit expiry saved.
3. **System** emails the result. Approved users see wholesale prices, carton/pallet units and the first-order discount banner. The company owner login can invite more logins (several logins per company).

### 2.2 Placing the order
1. **Customer** browses by category, new arrivals or closeout deals. Stock shown is live (`AvailabilityService` with short cache, invalidated on `StockMoved`).
2. Adds items in the units allowed for the account type (`can_sell_retail` for retail/guest; all `can_sell` for wholesale). Wholesale minimum order value enforced at checkout.
3. **System** calculates tax from the ship-to address (`TaxService`; resale-exempt wholesale with valid permit) and shipping (carrier live rates / delivery-zone fee / Will Call free). Pallet-sized carts → *Request freight quote* (order saved as Quote/Draft; Seller replies with freight; customer accepts and pays).
4. **Revalidate before payment**: cart re-priced and re-checked against live availability (stock sold at the counter the same minute → cart updated, customer informed). Shipping restrictions applied (product × method × state).
5. **Customer** pays by card or ACH (Stripe Payment Element / Authorize.net Accept.js — tokenized), or **On account** if approved credit customer and within limit (Phase 09 credit check), or **Pay at pickup** (Will Call; order stays Confirmed awaiting payment at the counter).
6. **System** on successful payment creates a **Confirmed** sales order (`source = Online`, `channel = Online`), reserves stock (FEFO), records the payment & allocation (deposit), state **Paid** → released to warehouse; emails confirmation. *New web order* → Manager, Inventory.
7. **Warehouse** picks, packs, ships or holds for pickup (Phase 11); customer gets tracking / ready-for-pickup email.
8. **System** issues the invoice at shipment; customer sees orders, invoices and statements in their account.

### Exceptions
| Case | Handling |
|---|---|
| Payment declined | No order created, no stock reserved; cart kept |
| Stock sold at counter same minute | Cart updated at checkout before payment |
| Retail visitor | Piece/package at retail prices, no approval, always taxed |
| Expired resale permit | Account stays active but taxed until new permit uploaded (upload from account page → Manager verifies) |
| Quote request | Customer sends product list → arrives to Seller as draft quote (`quotes.requested_via_web`) |
| Pallet order | Freight quote before confirmation |
| Restricted product/state/method | Blocked at checkout with message |

### 2.3 Online invoice payment
Customer account → *Open invoices* → select one or more → pay by card/ACH → `RecordCustomerPayment` (Phase 14) allocates to selected invoices.

### 2.4 Online return request
Customer account → order → *Request return* (lines, qty, reason, photos) → `CustomerReturn` (source online, state Requested) → Phase 12 flow; *Return requested* alert.

### 2.5 Abandoned cart
Cart with email (logged-in or captured at checkout) idle > N hours, not converted → reminder email (once/twice), marketing consent respected.

---

## 3. Architecture

- **Frontend:** Laravel Blade + **Livewire** components + Tailwind; routes in `routes/shop.php`; no Filament on the storefront.
- **Guard:** `customer` (session) with `CustomerUser` provider; password reset, email verification; optional MFA not required.
- **Shared services:** `PriceResolver`, `AvailabilityService`, `OrderPricingService`, `TaxService`, `CarrierGateway`, `PaymentGateway`, `ConfirmSalesOrder`, `CustomerMessenger`.
- **Performance:** product listing via indexed queries + cached facets; Laravel Scout (database driver, or Meilisearch if approved) for search incl. barcode.
- **SEO:** slugs on products/categories/brands, canonical URLs, JSON-LD Product schema, `sitemap.xml` (spatie/laravel-sitemap if approved), `redirects` table middleware for old Squarespace URLs.
- **Analytics:** GA4 / Plausible snippet configured in settings; consent-gated.
- **Accessibility:** WCAG 2.1 AA (semantic HTML, focus states, contrast, alt text from media, keyboard-accessible cart/checkout); axe checks in CI.

---

## 4. Enums

| Enum | Values |
|---|---|
| `CustomerUserRole` | Owner, Buyer, Viewer (company logins) |
| `CartStatus` | Active, Converted, Abandoned, Expired |
| `CouponType` | Percent, Fixed, FreeShipping |
| `PromotionType` | PercentOff, AmountOff, BuyXGetY, QuantityBreakOverride |
| `CmsPageStatus` | Draft, Published |
| `WebStockLabel` | InStock, LowStock, OutOfStock |
| `ShippingRestrictionType` | Method, State, MethodAndState |
| `PrivacyRequestType` | Access, Delete, OptOutSale |

---

## 5. Migrations

```text
customer_users
  id, customer_id -> customers, role (CustomerUserRole), name, email unique, phone nullable,
  password, email_verified_at nullable, last_login_at nullable, is_active boolean, marketing_opt_in boolean,
  remember_token, timestamps

wholesale_applications       (audit trail of signup payload)
  id, customer_id, customer_user_id, payload json, ip, submitted_at, decided_at nullable

carts
  id, uuid unique, customer_id nullable, customer_user_id nullable, guest_email nullable, session_id nullable,
  status (CartStatus), coupon_id nullable, ship_to json nullable, fulfillment_method nullable,
  delivery_zone_id nullable, shipping_quote json nullable, customer_po_number nullable, notes nullable,
  last_activity_at, reminder_sent_count tinyint default 0, converted_sales_order_id nullable, timestamps

cart_items
  id, cart_id cascade, product_id, product_variant_id nullable, product_unit_id, lot_id nullable (closeout lot),
  uom_qty decimal(18,4), unit_price_cents (last computed), added_at

saved_carts / wishlists
  id, customer_user_id, name, items json, timestamps

coupons
  id, code unique, type (CouponType), value (cents or percent), min_order_cents nullable,
  customer_type nullable (wholesale|retail), starts_at, ends_at nullable, usage_limit nullable,
  per_customer_limit nullable, used_count default 0, is_active, timestamps
coupon_redemptions
  id, coupon_id, sales_order_id, customer_id nullable, amount_cents, redeemed_at

promotions                  (built in Phase 09 — also used by phone and POS orders)
  id, name, type (PromotionType), rules json (products/categories/brands, qty, %), channels json (online|pos|phone),
  customer_types json, starts_at, ends_at, priority, is_active, timestamps

cms_pages
  id, title, slug unique, body longText, meta_title, meta_description, status, published_at, sort_order, timestamps
banners
  id, title, subtitle, link_url, position (home_hero|home_strip|category), starts_at, ends_at, sort_order, is_active (image via media)
featured_products
  id, product_id, placement (home|category), category_id nullable, sort_order, starts_at nullable, ends_at nullable

back_in_stock_requests
  id, product_id, product_variant_id nullable, email, customer_user_id nullable, notified_at nullable, created_at

shipping_restrictions
  id, product_id nullable, category_id nullable, type, fulfillment_method nullable, carrier_service nullable,
  states json nullable, message, is_active

search_logs
  id, term, results_count, customer_user_id nullable, created_at

redirects
  id, from_path unique, to_path, status_code default 301, hits integer default 0

newsletter_subscribers
  id, email unique, source, consent_at, unsubscribed_at nullable

privacy_requests
  id, type (PrivacyRequestType), email, customer_user_id nullable, status (open|verified|completed|rejected),
  verified_at nullable, completed_at nullable, handled_by nullable, notes, timestamps

products (add columns)
  web_title nullable, web_description longText nullable, meta_title nullable, meta_description nullable,
  is_new_arrival boolean default false, web_sort integer default 0, legacy_url nullable
```

---

## 6. Models

| Model | Relations |
|---|---|
| `CustomerUser` (Authenticatable) | `customer()`, `carts()`, `savedCarts()`; `can(...)` by role (Owner manages logins, Buyer orders, Viewer reads invoices) |
| `Cart` | `customer()`, `customerUser()`, `items()`, `coupon()`, `deliveryZone()`, `salesOrder()`; methods `reprice()`, `revalidateStock()`, `subtotal()` |
| `CartItem` | `cart()`, `product()`, `variant()`, `unit()`, `lot()` |
| `Coupon` | `redemptions()`; `isApplicableTo(Cart)` |
| `Promotion` | `appliesTo(Product, Customer, channel)` — also used by POS & phone orders |
| `CmsPage`, `Banner` (`InteractsWithMedia`), `FeaturedProduct` (`product()`, `category()`) | |
| `BackInStockRequest` | `product()` |
| `ShippingRestriction` | `product()`, `category()`; static `blocks(Product, method, state)` |
| `SearchLog`, `Redirect`, `NewsletterSubscriber`, `PrivacyRequest`, `WholesaleApplication` | |

`Customer` gains `users(): HasMany<CustomerUser>`, `carts()`.

---

## 7. Services / actions / jobs

| Class | Responsibility |
|---|---|
| `Actions\Shop\RegisterWholesaleCustomer` | Customer + owner login + certificates + application; notify Manager |
| `Actions\Shop\RegisterRetailCustomer` |
| `Actions\Shop\InviteCompanyUser` |
| `Actions\Shop\AddToCart`, `UpdateCartItem`, `ApplyCoupon`, `QuickOrder` (SKU list), `ReorderFromOrder` |
| `Actions\Shop\QuoteShipping` | Zone fee / carrier rates / freight-quote flag |
| `Actions\Shop\Checkout` | Revalidate → tax → payment intent → on success `CreateSalesOrder` + `ConfirmSalesOrder` (online) + payment allocation → messages |
| `Actions\Shop\RequestQuote` | Draft quote to Seller |
| `Actions\Shop\PayInvoicesOnline` |
| `Actions\Shop\RequestReturn` |
| `Jobs\SendAbandonedCartReminders` (hourly), `Jobs\NotifyBackInStock` (on stock arrival), `Jobs\GenerateSitemap` (daily), `Jobs\ExpireCarts` |
| `Webhooks\StripeWebhookController` | payment succeeded/failed, ACH settlement, disputes (chargebacks → Phase 14) |
| `Http\Middleware\HandleLegacyRedirects` |
| `Actions\Privacy\HandlePrivacyRequest` | export / anonymize customer user data (financial records retained) |

---

## 8. Storefront pages (Livewire)

Home (banners, featured, categories, closeout teaser) · Category (filters, sort, pagination) · Brand · Search · Product (gallery, unit selector with price per unit and quantity breaks table, stock label, best-by for closeout lots, add to cart, back-in-stock) · Closeout Deals · Cart · Quick order · Checkout (address, delivery method, shipping rate, payment, PO no., notes) · Order confirmation · Account (dashboard, orders, order detail + reorder + return request, invoices + pay, statements, addresses, company users, documents/permit upload, profile) · Wholesale signup · Login/Register/Reset · CMS pages · Privacy request form · Cookie consent banner · WhatsApp floating button.

---

## 9. Filament (admin panel, group *Online Store*)

- **`CustomerUserResource`** — web logins per customer (also RM on `CustomerResource`): name, email, role, active; actions `ResetPassword`, `Deactivate`.
- **`WholesaleApplication`** — handled through `CustomerResource` *Pending approval* tab (Phase 03) with document preview.
- **`CouponResource`** — code, type, value, limits, dates; RM `RedemptionsRelationManager`.
- **`PromotionResource`** — type, rules builder (**Repeater** of conditions: products/categories/brands/qty), channels, customer types, dates, priority.
- **`CmsPageResource`** — title, slug, RichEditor body, SEO, status.
- **`BannerResource`** — image, text, link, placement, dates, order (reorderable table).
- **`FeaturedProductResource`** — product, placement, order (reorderable).
- **`ShippingRestrictionResource`** — product/category, method, states, message.
- **`DeliveryZoneResource`** (Phase 11) — fee & minimum used by checkout.
- **`RedirectResource`** — from, to, code, hits; import CSV of old Squarespace URLs.
- **`BackInStockRequestResource`**, **`SearchLogResource`** (no-result terms report), **`NewsletterSubscriberResource`** (export), **`PrivacyRequestResource`** (verify, export data, anonymize, complete).
- **`AbandonedCartResource`** (read-only carts with status Abandoned).
- **`StoreSettings` page** — store name, social links (TikTok, Facebook, WhatsApp number), analytics ID, wholesale minimum order, first-order discount %, low-stock threshold label, abandoned-cart delay, cookie text, policies links.
- **`ProductResource` (Phase 02) Web tab** — web enabled, web title/description, SEO, new arrival, sort, legacy URL.

---

## 10. Roles & permissions

### Admin permissions
```
manage_store_content (cms pages, banners, featured)
manage_coupons, manage_promotions, manage_shipping_restrictions, manage_redirects
view_any_customer_user, manage_customer_users
view_store_reports (orders, best sellers, abandoned carts, coupons, search terms, signups)
handle_privacy_requests
manage_store_settings
```

| Permission | owner | manager | seller | cashier | inventory | accountant |
|---|---|---|---|---|---|---|
| online store content / coupons / promotions / settings | ✓ | ✓ | – | – | – | – |
| approve wholesale signup | ✓ | ✓ | – | – | – | – |
| customer web logins | ✓ | ✓ | own customers (view) | – | – | – |
| store reports | ✓ | ✓ | – | – | – | – |
| privacy requests | ✓ | ✓ | – | – | – | – |

### Customer-side abilities (policy on `CustomerUser` role)
| Ability | Owner | Buyer | Viewer |
|---|---|---|---|
| see company prices & stock | ✓ | ✓ | ✓ |
| place orders / pay on account | ✓ | ✓ | – |
| pay invoices online | ✓ | ✓ | – |
| view invoices/statements | ✓ | ✓ | ✓ |
| manage company logins & addresses | ✓ | – | – |
| request returns / quotes | ✓ | ✓ | – |
Customers can never see other customers' data or any back-office screen (separate guard; every query scoped by `customer_id`).

---

## 11. Alerts / messages
- *New web order or wholesale signup* → Manager, Inventory.
- *Return requested* → Manager.
- *Payment failed* (declined, ACH return, chargeback) → Accountant, Seller.
- Customer messages (templates, Phase 17): signup received / approved / rejected, order confirmation, ready for pickup, shipped with tracking, invoice, statement, overdue reminder, back in stock, abandoned cart, quote ready.

---

## 12. Acceptance criteria / tests
- Guest sees retail prices and piece/package units only; wholesale prices visible only after approved login.
- Pending wholesale account can log in but cannot order and sees retail prices (or "awaiting approval" notice — to confirm).
- Customer price list & quantity breaks match back-office `PriceResolver` for the same customer.
- Cart qty limited to available; concurrent counter sale reduces the cart at checkout before payment.
- Declined payment creates no order and no reservation.
- Successful checkout creates a Confirmed + Paid online sales order with reserved stock and channel Online; appears in the same queue as phone orders.
- On-account checkout blocked when over limit or on credit hold.
- Expired resale permit → order taxed.
- Restricted product/state/method blocked at checkout.
- Closeout lot shows best-by, qty left, sold-as-is; disappears when sold out or expired.
- Old Squarespace URLs 301 to new pages; sitemap lists published products/categories/pages.
- Customer A cannot access customer B's orders/invoices by URL manipulation.
- Lighthouse accessibility ≥ 90 and axe reports no WCAG 2.1 AA violations on key pages.

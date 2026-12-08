# Phase 01 — Foundation: Setup, Users, Roles, Security, Approvals & Audit

**Milestone:** M1 – Foundation
**Depends on:** nothing
**Unblocks:** every other phase (permissions, approvals engine, audit, settings, numbering)

---

## 1. Goal

Stand up the application skeleton every later module relies on:

- Filament panels (`admin`, `pos`, `warehouse`, `driver`) with per-panel access.
- Personal user accounts (no shared logins), roles, per-module/per-action permissions, field-level visibility, data scope.
- MFA for Owner/Manager/Accountant/CPA, register PIN for Cashiers, password policy, lockout, session timeout, optional working-hours/location limits.
- Generic **approvals engine** with per-role and per-user limits, no self-approval, delegation, escalation, on-the-spot PIN approval.
- **Audit log** with before/after values, access report, permission-change log.
- Owner-editable **settings** (thresholds, limits, tolerances) without a developer.
- **Document numbering** and **reason codes** shared by all modules.

---

## 2. Workflow

### 2.1 User lifecycle
1. Owner opens *Administration › Users* and creates a user: name, email, phone, roles (one or more), home warehouse, register PIN (cashiers), approval limits (optional, overrides role default), login restrictions.
2. System emails an invitation link; the user sets a password that meets the policy. If any role requires MFA, the user is forced to enrol MFA at first login.
3. On every login: lockout after *N* failed attempts (setting), new-device detection for Owner/Manager/Accountant raises a *Login security* alert, working-hours/location check for Cashier and Inventory if enabled.
4. Idle sessions expire after *X* minutes (setting).
5. Owner can force a password reset at any time.
6. **Deactivation** (never deletion): Owner deactivates a user → all sessions are destroyed immediately, the user cannot log in, and a *Reassign* action moves their open orders and customers to another Seller. History stays attached.

### 2.2 Role & permission management
1. Owner opens *Administration › Roles*. Seeded roles: owner, manager, seller, cashier, inventory, accountant, driver, cpa.
2. Owner toggles permissions per module and per action (view, create, edit, approve, void, export) plus field permissions (`view_cost`, …) and data-scope permissions.
3. Owner can **Duplicate role** to create a new one.
4. Every permission change is written to the activity log (who, when, before/after).
5. *Access report* lists every user with roles, effective permissions and last login; exportable.

### 2.3 Approval request lifecycle (generic)
1. A module action detects a rule breach (e.g. discount > seller limit) and calls `RequestApproval::run($subject, $rule, $context)`.
2. System resolves eligible approvers: users whose role has `approve_{rule}` and whose personal/role limit covers the requested value, **excluding the requester** (separation of duties), plus active delegates of those approvers.
3. Approvers get an *Approval needed* notification linking to the subject record.
4. Approver approves / rejects / approves-with-changes and must enter a reason on reject. Subject document transitions accordingly (listener).
5. If not answered within the rule's `escalate_after_minutes`, the request escalates to the Owner.
6. At the register a Manager can approve instantly by entering their **PIN** in a modal (Phase 10) — same table, `channel = pin`.

### 2.4 Settings
Owner edits grouped settings pages (General, Security, Approvals, Inventory, Sales, POS, Accounting, Notifications). Changes are audited.

---

## 3. Packages to install (approval required)

```
filament/filament
spatie/laravel-permission
bezhansalleh/filament-shield
spatie/laravel-activitylog
spatie/laravel-settings + filament/spatie-laravel-settings-plugin
spatie/laravel-medialibrary + filament/spatie-laravel-media-library-plugin
spatie/laravel-model-states
```

---

## 4. Enums (`app/Enums`)

| Enum | Cases |
|---|---|
| `UserStatus` | Invited, Active, Deactivated |
| `ApprovalStatus` | Pending, Approved, Rejected, Escalated, Cancelled, Expired |
| `ApprovalChannel` | Notification, Pin |
| `ApprovalRuleKey` | DiscountOverLimit, BelowMinimumPrice, PriceBelowCost, CreditLimitOverride, CreditHoldOverride, RefundOverLimit, PurchaseOrderOverValue, StockAdjustmentOverValue, CountVariance, LotOverride, OverReceipt, ReceiptWithoutPo, ShortShelfLifeAcceptance, VoidPaidSale, RegisterVariance, ReturnOutsidePolicy, WriteOff, BadDebtWriteOff, PeriodReopen, WholesaleAccountApproval, CreditTermsGrant |
| `ReasonCodeType` | Adjustment, Return, Void, Refund, Disposal, PriceOverride, PayOut, LotOverride, Rejection |

---

## 5. Migrations

```text
users  (modify default migration)
  id
  name                      string
  email                     string unique
  phone                     string nullable
  password                  string
  status                    string default 'invited'      // UserStatus
  pos_pin                   string nullable               // hashed, 4-6 digits
  home_warehouse_id         foreignId nullable            // FK added in Phase 04
  login_hours_start         time nullable
  login_hours_end           time nullable
  allowed_ip_ranges         json nullable                 // location restriction
  must_reset_password       boolean default false
  last_login_at             timestamp nullable
  last_login_ip             string nullable
  deactivated_at            timestamp nullable
  deactivated_by            foreignId nullable -> users
  app_authentication_secret text nullable (encrypted)      // Filament MFA
  app_authentication_recovery_codes text nullable (encrypted)
  has_email_authentication  boolean default false
  remember_token, timestamps
  // NO softDeletes: users are deactivated, never deleted

permission tables           (spatie publish: roles, permissions, model_has_roles,
                             model_has_permissions, role_has_permissions)
  roles: + description string nullable, + requires_mfa boolean default false,
         + is_system boolean default false (seeded roles can't be deleted)

user_approval_limits
  id
  user_id                   foreignId -> users cascade
  rule_key                  string                        // ApprovalRuleKey
  max_value_cents           bigInteger nullable           // money limits
  max_percent               decimal(7,4) nullable         // discount %
  unique(user_id, rule_key)

role_approval_limits
  id
  role_id                   foreignId -> roles cascade
  rule_key                  string
  max_value_cents           bigInteger nullable
  max_percent               decimal(7,4) nullable
  unique(role_id, rule_key)

approval_rules
  id
  key                       string unique                 // ApprovalRuleKey
  name                      string
  escalate_after_minutes    integer nullable
  escalate_to_role          string default 'owner'
  is_active                 boolean default true

approval_delegations
  id
  delegator_id              foreignId -> users
  delegate_id               foreignId -> users
  starts_at                 datetime
  ends_at                   datetime
  rule_keys                 json nullable                 // null = all
  created_by                foreignId -> users

approval_requests
  id
  approvable_type/id        morphs                        // any document/line
  rule_key                  string
  status                    string                        // ApprovalStatus
  channel                   string default 'notification'
  requested_by              foreignId -> users
  requested_value_cents     bigInteger nullable
  requested_percent         decimal(7,4) nullable
  context                   json                          // snapshot: prices, limits, check results
  decided_by                foreignId nullable -> users
  decided_at                datetime nullable
  decision_reason           text nullable
  escalated_at              datetime nullable
  timestamps
  index(approvable_type, approvable_id, status)

reason_codes
  id
  type                      string                        // ReasonCodeType
  code                      string
  name                      string
  gl_account_id             foreignId nullable            // FK added in Phase 13
  requires_photo            boolean default false
  is_active                 boolean default true
  unique(type, code)

document_sequences
  id
  document_type             string unique                 // 'purchase_order', 'sales_order', ...
  prefix                    string                        // 'PO', 'SO', 'INV'
  next_number               unsignedBigInteger default 1
  padding                   tinyInteger default 6
  reset_yearly              boolean default true
  current_year              smallInteger

login_attempts
  id
  email                     string
  user_id                   foreignId nullable
  ip                        string
  user_agent                string nullable
  succeeded                 boolean
  created_at

user_devices
  id
  user_id                   foreignId -> users cascade
  fingerprint               string
  user_agent                string
  ip                        string
  first_seen_at, last_seen_at datetime

activity_log                (spatie publish; add `batch_uuid`, `event`)
settings                    (spatie publish)
media                       (spatie publish)
sessions                    (database driver — required to kill sessions on deactivation)
```

---

## 6. Models

### `User` (`implements FilamentUser, HasAppAuthentication, HasEmailAuthentication`)
- Traits: `HasRoles`, `LogsActivity`, `Notifiable`.
- Casts: `status => UserStatus`, `allowed_ip_ranges => array`, `last_login_at/deactivated_at => datetime`, `app_authentication_secret => encrypted`, `pos_pin => hashed`.
- Relations:
  - `approvalLimits(): HasMany<UserApprovalLimit>`
  - `delegationsGiven(): HasMany<ApprovalDelegation>` (fk `delegator_id`)
  - `delegationsReceived(): HasMany<ApprovalDelegation>` (fk `delegate_id`)
  - `approvalRequests(): HasMany<ApprovalRequest>` (fk `requested_by`)
  - `decidedApprovals(): HasMany<ApprovalRequest>` (fk `decided_by`)
  - `homeWarehouse(): BelongsTo<Warehouse>` (Phase 04)
  - `devices(): HasMany<UserDevice>`
  - Later phases add: `customers()` (assigned seller), `salesOrders()`, `shifts()`, `deliveryRuns()`.
- Methods: `canAccessPanel(Panel $panel): bool` (status Active + `access_panel_{id}`), `requiresMfa(): bool` (any role `requires_mfa`), `approvalLimitFor(ApprovalRuleKey $rule): ?ApprovalLimit` (user override → max of role limits), `verifyPin(string $pin): bool`, `isActive(): bool`.
- Scopes: `active()`, `withRole(string $role)`.

### `ApprovalRequest`
- Casts: `status => ApprovalStatus`, `rule_key => ApprovalRuleKey`, `context => array`, money cast on `requested_value_cents`.
- Relations: `approvable(): MorphTo`, `requester(): BelongsTo<User>`, `decider(): BelongsTo<User>`.
- Scopes: `pending()`, `forApprover(User $user)` (resolves eligibility incl. delegation, excludes own requests).

### `ApprovalRule`, `UserApprovalLimit`, `RoleApprovalLimit`, `ApprovalDelegation`
- `ApprovalDelegation` scope `active()` (`now()` between `starts_at` and `ends_at`).

### `ReasonCode`
- Casts `type => ReasonCodeType`. Relation `glAccount(): BelongsTo<Account>` (Phase 13). Scope `ofType()`.

### `DocumentSequence`
- Static `next(string $type): string` using `lockForUpdate()` inside a transaction.

### Shared traits (in `app/Models/Concerns`)
- `HasDocumentNumber` — `bootHasDocumentNumber()` sets `number` on creating; requires `protected static string $documentType`.
- `HasApprovals` — `approvalRequests(): MorphMany`, `pendingApproval(): ?ApprovalRequest`, `isAwaitingApproval(): bool`.
- `TracksUserstamps` — fills `created_by`, `updated_by`.

### Settings classes (`app/Settings`)
| Class | Keys (examples) |
|---|---|
| `SecuritySettings` | `max_failed_logins`, `lockout_minutes`, `session_timeout_minutes`, `password_min_length`, `password_requires_symbols`, `mfa_roles` |
| `ApprovalSettings` | `default_escalation_minutes`, `approval_reminder_minutes` |
| `InventorySettings` | `adjustment_approval_value_cents`, `count_tolerance_percent`, `count_tolerance_value_cents`, `receiving_over_tolerance_percent`, `default_min_shelf_life_days`, `costing_method` (fifo / weighted_average, locked after first receipt) |
| `SalesSettings` | `default_seller_discount_percent`, `quote_validity_days`, `uncollected_order_days`, `first_order_discount_percent`, `return_window_days` |
| `PosSettings` | `register_variance_tolerance_cents`, `require_pin_for_discount` |
| `AccountingSettings` | `fiscal_year_start_month`, default GL accounts map (Phase 13) |
| `CompanySettings` | legal name, address, phone, logo, timezone, EIN |

---

## 7. Actions / services

| Class | Responsibility |
|---|---|
| `Actions\Users\InviteUser` | Create user (Invited), assign roles, send invitation |
| `Actions\Users\DeactivateUser` | Set Deactivated, delete rows in `sessions` for user, revoke tokens, log |
| `Actions\Users\ReassignUserRecords` | Move open orders/customers to another user (filled by Phase 03/09) |
| `Actions\Users\ForcePasswordReset` | Flag `must_reset_password`, kill sessions |
| `Actions\Roles\DuplicateRole` | Clone role + permissions + approval limits |
| `Actions\Approvals\RequestApproval` | Create request, resolve approvers, notify |
| `Actions\Approvals\DecideApproval` | Approve/reject; enforces no-self-approval & limit coverage; fires `ApprovalDecided` |
| `Actions\Approvals\ApproveWithPin` | Validate approver PIN + permission + limit, decide instantly |
| `Actions\Approvals\EscalateOverdueApprovals` | Scheduled every 5 min |
| `Services\ApproverResolver` | Eligible approvers incl. delegates |
| Middleware `EnsureLoginWindow` | Working-hours / IP restriction |
| Middleware `ForcePasswordReset` | Redirect when `must_reset_password` |
| Listener `RecordLoginAttempt`, `DetectNewDevice` | Auth events |

Gate: `Gate::before(fn ($user) => $user->hasRole('owner') ? true : null)`.

---

## 8. Filament resources (admin panel, group *Administration*)

### `UserResource`
- **Form**
  - Section *Profile*: name, email, phone, status (read-only badge).
  - Section *Access*: `Select::make('roles')->relationship('roles','name')->multiple()->preload()`; home warehouse; `TextInput pos_pin` (password, write-only, required when role cashier).
  - Section *Login restrictions*: login hours start/end, allowed IP ranges (`TagsInput`).
  - Section *Approval limits*: **Repeater::relationship('approvalLimits')** → `rule_key` (Select of ApprovalRuleKey), `max_value_cents` (money), `max_percent`.
- **Table**: name, email, roles (badges), status, last_login_at, MFA enabled (icon). Filters: role, status.
- **Actions**: Invite (create), Edit, `Deactivate` (confirm + reassign target select), `Reactivate`, `ForcePasswordReset`, `ResetMfa`, `Impersonate` (owner only, logged).
- **Relation managers**: `DelegationsRelationManager` (given), `ActivityRelationManager` (audit entries caused by user), `DevicesRelationManager`, `LoginAttemptsRelationManager`.

### `RoleResource` (Shield)
- Form: name, description, requires_mfa, permission checkboxes grouped by module tab (Shield UI) + extra tab *Field & scope permissions* + *Approval limits* (**Repeater::relationship('approvalLimits')**).
- Header action `Duplicate`.
- System roles cannot be deleted.

### `ApprovalRequestResource` (group *Approvals*, also a nav badge with pending count)
- Table: rule, subject (link to record via `approvable`), requester, value/percent, age, status. Default filter: *awaiting me* (`forApprover(auth()->user())`).
- View page: context snapshot (key-value), subject summary infolist.
- Actions: `Approve`, `Reject` (reason required), `ApproveWithChanges` (subject-specific form, e.g. new discount %).

### `ApprovalRuleResource` — escalation minutes, active.
### `ApprovalDelegationResource` — a user can create their own delegation; Owner sees all.
### `ReasonCodeResource` — CRUD, filter by type.
### `DocumentSequenceResource` — Owner only; edit prefix/padding.
### `ActivityLogResource` (read-only) — filters: user, subject type, event, date; view shows before/after diff.
### Pages
- `AccessReport` (custom page): users × roles × permissions × last login; export.
- Settings pages (one `SettingsPage` per settings class).
- Auth: custom `Login` (records attempts, lockout), `EditProfile` (MFA enrolment, change password).

---

## 9. Roles & permissions (seeded)

### 9.1 Permissions created in this phase
```
access_panel_admin, access_panel_pos, access_panel_warehouse, access_panel_driver
view_any_user, view_user, create_user, update_user, deactivate_user, impersonate_user
view_any_role, view_role, create_role, update_role, delete_role
view_any_approval_request, view_approval_request
approve_{rule_key}           (one per ApprovalRuleKey, e.g. approve_discount_over_limit)
view_any_activity_log, export_activity_log
view_access_report
manage_settings, manage_reason_codes, manage_document_sequences
view_cost, view_margin, view_vendor_private          (field-level; used from Phase 02)
```

### 9.2 Matrix (this phase)

| Permission | owner | manager | seller | cashier | inventory | accountant | driver | cpa |
|---|---|---|---|---|---|---|---|---|
| access_panel_admin | ✓ | ✓ | ✓ | – | ✓ | ✓ | – | ✓ |
| access_panel_pos | ✓ | ✓ | – | ✓ | – | – | – | – |
| access_panel_warehouse | ✓ | ✓ | – | – | ✓ | – | – | – |
| access_panel_driver | ✓ | – | – | – | – | – | ✓ | – |
| users / roles / settings | ✓ | – | – | – | – | – | – | – |
| approval requests (view) | ✓ | ✓ | – | – | – | ✓ | – | – |
| approve_* (operational) | ✓ | ✓ | – | – | – | – | – | – |
| approve_register_variance | ✓ | – | – | – | – | ✓ | – | – |
| approve_bad_debt_write_off, approve_period_reopen, approve_credit_terms_grant | ✓ | – | – | – | – | – | – | – |
| view_cost / view_margin / view_vendor_private | ✓ | ✓ | – | – | – | ✓ | – | ✓ |
| activity log | ✓ | – | – | – | – | – | – | ✓ (read) |

> Manager "cannot change system settings or user permissions (to confirm)" — seeded as *no*; Owner can grant.

---

## 10. Alerts registered (framework detailed in Phase 17)
- *Approval needed* → eligible approvers; escalation → Owner.
- *Login security* → Owner + the user (repeated failures, new device on MFA roles).

---

## 11. Acceptance criteria / tests
- Users cannot be deleted (no delete action, policy denies, DB has no soft delete).
- Deactivating a user kills their active session immediately (next request redirected to login).
- MFA enforced for owner/manager/accountant/cpa on first login.
- Lockout after configured failed attempts; unlock after `lockout_minutes`.
- `RequestApproval` never lists the requester as an approver; approver limit below requested value → not eligible.
- Delegate can approve during the window only.
- Unanswered approval escalates to Owner after timeout.
- Duplicating a role copies permissions and approval limits.
- Every permission change appears in the activity log with before/after.
- A user with multiple roles gets the union of permissions.

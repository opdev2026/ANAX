# Phase 17 — Notifications, Alerts, Reports & Role Dashboards (cross-cutting)

**Milestone:** framework in M1 (built alongside Phase 01), alerts & reports added by each phase, final report pack in M4
**Depends on:** 01; each phase registers its own alerts/reports
**Workflow reference:** Requirements §9 (notifications and reports); Workflow 12 daily step 4 (Owner dashboard)

---

## 1. Goal

### Alerts
- Notification center in every panel (Filament database notifications) + **email** + **SMS**.
- Each role only receives alerts for data it may see (permission + data scope check per recipient).
- Each alert opens the record it refers to.
- Owner configures **thresholds, recipients (roles/users) and channels** per alert without a developer.
- Each user chooses **instant** or **daily digest** per alert.
- Alerts can be **acknowledged, assigned, snoozed**; unanswered approval requests **escalate** to the Owner.
- Full alert history (who received, who acted).
- **Customer message templates** editable by the client (order confirmation, ready for pickup, invoice, overdue reminder, …).

### Reports
- Report framework with: filters (date range, warehouse, channel, user + report-specific), group/sort by any column, click-through to documents, **saved named reports**, **scheduled email** (daily/weekly/monthly), export Excel/CSV/PDF, cost/margin columns only for permitted roles (exports too).
- **Role dashboards**: Owner, Manager, Seller, Cashier, Inventory, Accountant — each user lands on their own.

---

## 2. Alert catalogue (registered by phase)

| Key | Trigger | Default recipients | Phase |
|---|---|---|---|
| `expiry_approaching` | Lot reaches 90/60/30 days (per category) | Manager, Inventory, Owner | 08 |
| `lot_expired` | Expiry date passed; lot blocked | Manager, Inventory | 08 |
| `low_stock` | Available ≤ reorder point | Manager | 05 |
| `out_of_stock` | Available = 0 on active product | Manager, Sellers | 04/09 |
| `slow_moving_stock` | No sales for N days | Manager, Owner | 08 |
| `approval_needed` | Any approval request | eligible approvers; escalation → Owner | 01 |
| `po_overdue` | Expected receipt date passed | Manager, Inventory | 05 |
| `receiving_discrepancy` | Received ≠ PO / damaged / unplanned | Manager, Accountant | 06 |
| `invoice_overdue` | Invoice past due | Accountant, Seller of customer | 14 |
| `bill_due` | Bill due within N days | Accountant | 14 |
| `register_variance` | Shift over/short beyond tolerance | Accountant, Owner | 10 |
| `agreement_expiring` | Distribution agreement or resale certificate near end | Manager, Owner | 03 |
| `new_web_order_or_signup` | Online order paid / wholesale signup | Manager, Inventory | 16 |
| `short_shelf_life_received` | Received below min shelf life | Manager | 06 |
| `closeout_markdown_applied` | Automatic markdown | Manager, Sellers | 08 |
| `vendor_cost_increase` | PO/bill cost > last cost by % | Manager | 05/14 |
| `order_to_pick` | Order paid/credit-approved and released | Inventory | 09/10 |
| `order_delayed` | Confirmed order not paid/picked/collected in time | Manager, Seller of order | 09/11 |
| `backorder_available` | Stock received for backordered product | Seller of order | 06/09 |
| `customer_on_credit_hold` | Credit limit or overdue limit reached | Seller of customer, Accountant | 14 |
| `payment_failed` | Returned check, declined online payment, chargeback | Accountant, Seller of customer | 14/16 |
| `return_requested` | Counter or online return | Manager | 12 |
| `count_variance` | Count closes above tolerance | Manager, Owner | 07 |
| `unusual_activity` | Voids/refunds/overrides/adjustments above daily count/value per user | Owner | 07/09/10/12 |
| `accounting_deadline` | Reconciliation, month-end close, tax filing due | Accountant | 14/15 |
| `login_security` | Repeated failed logins; new device on Owner/Manager/Accountant | Owner, that user | 01 |
| `daily_summary` | End of business day: sales, cash collected, margin, open approvals, stock at risk | Owner, Manager | 17 |

---

## 3. Workflow

### 3.1 Raising an alert
1. Domain code calls `Alert::raise(AlertKey $key, Model $subject, array $context, ?Collection $explicitRecipients)`.
2. `AlertDispatcher` loads `alert_rules` for the key (active? threshold satisfied?), resolves recipients: configured roles/users ∪ contextual (e.g. *Seller of that customer*), then **filters each recipient by policy** (`can('view', $subject)` + data scope) so no one is told about data they can't see.
3. Writes `alert_events` (one per recipient, with status New) and, per recipient's preference:
   - **instant** → Filament database notification (with *Open* action URL to the subject) + mail/SMS if channel enabled;
   - **digest** → queued for the daily digest job.
4. Recipient can **Acknowledge**, **Assign** to another user (who receives it), or **Snooze** until a date/time. Actions logged.
5. Approval alerts: unanswered after `escalate_after_minutes` → escalated to Owner (Phase 01 job), visible in history.

### 3.2 Daily digest & summary
- 18:00 (configurable): digest email per user grouping pending alerts.
- *Daily summary* email to Owner/Manager: today's sales by channel, cash collected, gross margin, open approvals, stock at risk (expiring ≤ 30 days value), overdue receivables.

### 3.3 Customer messages
- Templates (`message_templates`) with placeholders (`{{customer.name}}`, `{{order.number}}`, `{{invoice.pdf_url}}`, `{{tracking_url}}`) for email (Markdown/HTML) and SMS (text, length counter). Client edits in admin; preview with a sample record; send test.

### 3.4 Reports
1. User opens a report page; applies filters; groups/sorts; clicks a figure → filtered document list.
2. *Save as* → named saved report (private or shared to roles).
3. *Schedule* → daily/weekly/monthly email with attachment (Excel/PDF) to self or permitted users; the scheduled run executes **as the owner user** so permission & column masking apply.
4. Export Excel/CSV/PDF — exporter drops cost/margin columns unless `view_cost` / `view_margin`.

---

## 4. Enums

| Enum | Values |
|---|---|
| `AlertKey` | (catalogue keys above) |
| `AlertChannel` | InApp, Email, Sms |
| `AlertDelivery` | Instant, Digest |
| `AlertEventStatus` | New, Read, Acknowledged, Assigned, Snoozed, Resolved, Escalated |
| `ReportScheduleFrequency` | Daily, Weekly, Monthly |
| `ExportFormat` | Xlsx, Csv, Pdf |
| `MessageTemplateKey` | OrderConfirmation, ReadyForPickup, Shipped, Invoice, Statement, OverdueReminderBefore, OverdueReminderDue, OverdueReminderAfter, QuoteSent, WholesaleSignupReceived, WholesaleApproved, WholesaleRejected, BackInStock, AbandonedCart, PaymentReceipt, RefundIssued, RecallNotice, PurchaseOrderToVendor |

---

## 5. Migrations

```text
notifications               (Laravel database notifications — Filament)

alert_rules
  id, key unique (AlertKey), name, description, is_active boolean,
  thresholds json            // {"days":[90,60,30]}, {"percent":5}, {"daily_count":10,"daily_value_cents":50000}
  channels json              // ["in_app","email","sms"]
  default_delivery string    // instant|digest
  escalate_after_minutes nullable
  updated_by, timestamps

alert_rule_recipients
  id, alert_rule_id cascade, recipient_type (role|user|contextual), role_name nullable, user_id nullable,
  contextual_key nullable   // seller_of_customer, seller_of_order, the_user

user_alert_preferences
  id, user_id cascade, alert_key, delivery (instant|digest|off — off only if rule allows), channels json nullable
  unique(user_id, alert_key)

alert_events
  id, alert_key, subject_type/subject_id morphs, recipient_id -> users, context json,
  status (AlertEventStatus), channels_sent json, delivered_at, read_at nullable,
  acknowledged_at nullable, assigned_to nullable -> users, assigned_by nullable,
  snoozed_until nullable, resolved_at nullable, escalated_at nullable, digest_batch_id nullable, created_at
  index(recipient_id, status), index(subject_type, subject_id)

alert_event_actions
  id, alert_event_id cascade, user_id, action (read|acknowledge|assign|snooze|resolve|escalate), note nullable, created_at

message_templates
  id, key (MessageTemplateKey), channel (email|sms), subject nullable, body longText, is_active, updated_by, timestamps
  unique(key, channel)

customer_messages            (outbound log)
  id, template_key, channel, customer_id nullable, to, subject nullable, body_snapshot, related_type/id nullableMorphs,
  status (queued|sent|failed|bounced), provider_id nullable, error nullable, sent_at

saved_reports
  id, report_key, name, owner_id -> users, filters json, columns json, grouping json, sort json,
  shared_with_roles json nullable, timestamps

report_schedules
  id, saved_report_id cascade, frequency, day_of_week nullable, day_of_month nullable, time,
  format (ExportFormat), recipients json (user ids), last_run_at nullable, next_run_at, is_active

report_runs
  id, report_schedule_id nullable, saved_report_id nullable, user_id, format, file_path nullable, row_count, ran_at, error nullable

dashboard_preferences
  id, user_id, dashboard_key, widgets json (order/visibility)
```

---

## 6. Models

`AlertRule` (`recipients()`, `events()`), `AlertRuleRecipient`, `UserAlertPreference`, `AlertEvent` (`subject(): MorphTo`, `recipient()`, `assignee()`, `actions()`; scopes `open()`, `forUser()`), `AlertEventAction`, `MessageTemplate`, `CustomerMessage` (`customer()`, `related(): MorphTo`), `SavedReport` (`owner()`, `schedules()`), `ReportSchedule` (`savedReport()`, `runs()`), `ReportRun`, `DashboardPreference`.

`User` gains `alertPreferences()`, `alertEvents()`, `savedReports()`.

---

## 7. Services

| Class | Responsibility |
|---|---|
| `Services\Alerts\AlertDispatcher` (facade `Alert`) | Rule lookup, threshold check, recipient resolution & permission filter, event creation, channel send |
| `Notifications\AlertNotification` | database/mail/vonage(or Twilio) channels; *Open record* URL via subject's Filament resource |
| `Jobs\SendAlertDigests` (daily), `Jobs\SendDailySummary` (daily), `Jobs\UnsnoozeAlerts` (every 5 min) |
| `Services\Messaging\CustomerMessenger` | Render template (Blade string with safe placeholders), send via mail/SMS provider, log `customer_messages` |
| `Reports\Report` (abstract) | `key()`, `filters()`, `query()`, `columns()` (with `sensitive: 'view_cost'` flag), `drilldown()`; used by a generic `ReportPage` and exporter |
| `Exports\ReportExporter` | Xlsx/Csv/Pdf with column masking by permission |
| `Jobs\RunScheduledReports` (every 15 min) | Runs due schedules as owner user; emails file |

---

## 8. Report catalogue

| Area | Reports |
|---|---|
| **Sales** | By customer / Seller / product / brand / category / channel (counter, phone, online) / stock type; gross margin*; Seller commission; discounts & price overrides; returns by reason; open orders & backorders; quote conversion; top, new and inactive customers; period vs previous period & same period last year |
| **Inventory** | Stock on hand & valuation*; expiry aging; lot trace; movement history; count variances; slow & dead stock; reorder suggestions; stock by status; turnover & days of cover; ABC ranking; shrinkage by reason; closeout recovery (sales vs cost & write-offs)* |
| **Purchasing** | Open POs; purchases by vendor & brand*; vendor price history*; landed cost analysis*; income & margin by product & vendor*; vendor performance; ordered vs received; rebates due*; distribution agreements with end dates |
| **Finance** | Phase 15 statements; AR & AP aging; sales-tax liability; daily cash position; expected receipts & payments; P&L by channel & stock type; card settlements; expenses by category; 1099 totals |
| **POS** | Shift report per cashier & register; sales by payment method; over/short history; voids & refunds |
| **Online store** | Orders & revenue; best sellers; abandoned carts; coupon use; search terms with no result; new wholesale signups |
| **Warehouse ops** | Receiving log; orders picked per user; time from order to handover; short picks; on-time delivery |
| **Control & audit** | User activity log; approvals given & refused; price overrides; changes to prices, costs, credit limits & permissions; access report |

\* cost/margin columns masked without `view_cost` / `view_margin`.

---

## 9. Dashboards (Filament widgets per role; default landing page by highest role)

| Dashboard | Widgets |
|---|---|
| **Owner** | Today's sales (by channel), cash collected, gross margin, stock value, stock at risk of expiry (value by stage), open approvals, overdue receivables, register variances, unusual activity, daily trend chart |
| **Manager** | Approvals awaiting me, open POs & overdue, reorder list count, low/out of stock, short-dated lots, new web orders/signups, orders delayed, today's sales vs target, receiving discrepancies |
| **Seller** | My open orders, awaiting payment, backorders available, my customers overdue/on hold, my sales & commission this month, quick actions (new order, new quote, find customer) |
| **Cashier** | Shift status (open time, sales count — no totals vs expected), orders to collect, held sales, quick actions (sell, collect, close shift) |
| **Inventory** | Orders to pick, put-away queue, receipts expected today, replenishment tasks, counts assigned, expiring ≤ 30 days (qty), transfers in transit |
| **Accountant** | Shifts to approve, bills due, AR aging summary, unmatched bills, posting exceptions, reconciliation status per account, close checklist progress, tax filing due |

---

## 10. Filament

- **Notification bell** (database notifications) in every panel; custom **`AlertCenter` page**: tabs Open / Assigned to me / Snoozed / History; row actions Open, Acknowledge, Assign, Snooze, Resolve.
- **`AlertRuleResource`** (Owner): active, thresholds (KeyValue / dedicated fields per key), channels (CheckboxList), default delivery, escalation minutes, **Repeater::relationship('recipients')** (type, role, user, contextual key).
- **`MyAlertPreferences` page** (every user): per alert key → instant / digest, channels allowed by rule.
- **`AlertEventResource`** (Owner/audit): full history with actions RM.
- **`MessageTemplateResource`**: key, channel, subject, body (Markdown editor), placeholder help, actions `Preview` (pick a sample record), `SendTest`.
- **`CustomerMessageResource`**: outbound log, resend.
- **`ReportPage`** (generic, one route per report key) + report index page grouped by area (only reports the user may see).
- **`SavedReportResource`**: mine + shared; RM `SchedulesRelationManager` (frequency, time, format, recipients); `RunsRelationManager`.
- Dashboard pages per role (`OwnerDashboard`, `ManagerDashboard`, …) registered with `canAccess()`; widgets respect permissions.

---

## 11. Roles & permissions

```
view_alert_center, manage_alert_rules (owner), view_alert_history (owner)
manage_message_templates (owner, manager)
view_report_{area}: view_report_sales, view_report_inventory, view_report_purchasing, view_report_finance,
  view_report_pos, view_report_store, view_report_warehouse, view_report_audit
scope_own_sales_reports (seller), scope_own_shift_reports (cashier)
save_reports, schedule_reports, share_reports
export_reports
view_dashboard_{role}
```

| Permission | owner | manager | seller | cashier | inventory | accountant | cpa |
|---|---|---|---|---|---|---|---|
| sales reports | all | all | own sales & commission | – | – | ✓ | ✓ |
| inventory reports | all | all | – | – | stock reports, no cost | ✓ | ✓ |
| purchasing reports | all | all | – | – | – | ✓ | ✓ |
| finance & tax reports | all | view | – | – | – | ✓ | ✓ |
| POS reports | all | all | – | own shift | – | ✓ | ✓ |
| online store reports | all | all | – | – | – | – | – |
| warehouse ops | all | all | – | – | ✓ | – | – |
| control & audit | all | – | – | – | – | – | view |
| alert rules / templates | ✓ | templates | – | – | – | – | – |
| save / schedule / export | ✓ | ✓ | ✓ | – | ✓ | ✓ | ✓ |

---

## 12. Acceptance criteria / tests
- Alert recipients without permission/scope for the subject are filtered out (e.g. Seller never gets alerts about another Seller's customer).
- Owner can change thresholds/recipients/channels from the UI; change takes effect without deploy.
- Digest users receive one email per day; instant users receive immediately.
- Acknowledge/assign/snooze recorded in history; snoozed alerts reappear at the set time.
- Approval alert escalates to Owner after timeout.
- Each alert "Open" link lands on the subject record.
- Scheduled report runs with the owner's permissions; cost columns masked for roles without `view_cost` in Excel/CSV/PDF.
- Clicking a report figure opens the filtered documents behind it.
- Each role lands on its own dashboard; Cashier dashboard shows no cost, margin or expected drawer totals.

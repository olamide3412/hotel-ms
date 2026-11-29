# Database Design

This is an entity/relationship reference, not exhaustive migration code. Column types are indicative; the agent should finalize exact lengths/nullability during migration writing, consistent with `ARCHITECTURE.md` money/timezone rules.

Conventions:
- All tables: `id` (bigint PK), `created_at`, `updated_at`; `deleted_at` where soft-delete is required (see `requirements.md` §Reliability).
- Money columns: Fixed precision decimal values (`decimal(15, 2)`), representing Nigerian Naira directly without `_kobo` suffixing (e.g. `base_rate`, `unit_price`, `amount`, `total`, `base_salary`, `gross`, `net`).
- All FKs indexed.

---

## Core / Tenancy

**hotels**
`id, name, slug, address, phone, email, tax_id, logo_path, currency_code (default 'NGN'), vat_rate_bps (basis points, e.g. 750 = 7.5%), service_charge_rate_bps, invoice_prefix, reservation_prefix, timezone (default 'Africa/Lagos'), created_at, updated_at`

**users**
`id, name, email, phone, password, current_hotel_id (nullable FK), is_super_admin (bool), created_at, updated_at`

**roles / permissions / model_has_roles / model_has_permissions** — via `spatie/laravel-permission`, scoped by pivoting `hotel_id` where role assignment is per-property (P2 multi-property-per-user).

**audit_logs**
`id, hotel_id, user_id, action (string, e.g. 'folio.void_item'), auditable_type, auditable_id, before (json), after (json), ip_address, created_at`

---

## Front Desk / PMS

**room_types**
`id, hotel_id, name, description, base_rate_kobo, max_occupancy, amenities (json), created_at, updated_at`

**rooms**
`id, hotel_id, room_type_id, room_number, floor, status (enum: available, occupied, dirty, cleaning, out_of_service, maintenance), created_at, updated_at`

**rate_plans** *(P2 for full multi-plan; P1 may use room_types.base_rate directly)*
`id, hotel_id, name, adjustment_type (enum: fixed, percentage), adjustment_value, applies_days_of_week (json), valid_from, valid_to`

**guests**
`id, hotel_id (nullable if guest shared across properties — decide per multi-property model), first_name, last_name, phone, email, id_type (enum: nin, drivers_license, passport, voters_card, other), id_number, address, nationality, notes, created_at, updated_at, deleted_at`

**reservations**
`id, hotel_id, guest_id, room_id (nullable until assigned), room_type_id, status (enum: tentative, confirmed, checked_in, checked_out, no_show, cancelled), source (enum: walk_in, phone, online, agent), arrival_date, departure_date, actual_check_in_at, actual_check_out_at, adults, children, rate_applied_kobo, deposit_required_kobo, reservation_number, created_by (user_id), created_at, updated_at, deleted_at`

**reservation_status_history** *(audit trail of status changes, room moves)*
`id, reservation_id, from_status, to_status, note, changed_by, created_at`

---

## Billing / Folio

**folios**
`id, hotel_id, reservation_id (nullable — folios can exist for non-room POS-only guests too, P2), guest_id, status (enum: open, closed), opened_at, closed_at, created_at, updated_at`

**folio_items**
`id, folio_id, source_type (enum: room_charge, pos, misc, laundry, discount, tax, service_charge), source_reference_type, source_reference_id (polymorphic pointer to e.g. PosOrder), description, quantity, unit_price_kobo, amount_kobo, is_void (bool), voided_by, void_reason, created_at`

**payments**
`id, hotel_id, folio_id, method (enum: cash, card_terminal, bank_transfer, paystack, flutterwave), amount_kobo, reference, gateway_response (json, nullable), received_by (user_id), created_at`

**invoices**
`id, hotel_id, folio_id, invoice_number, pdf_path, issued_at, created_at`

---

## POS

**pos_outlets**
`id, hotel_id, name (e.g. 'Main Restaurant', 'Pool Bar'), type (enum: restaurant, bar, room_service), is_active`

**pos_tables**
`id, pos_outlet_id, label, capacity, status (enum: free, occupied, reserved)`

**menu_categories**
`id, pos_outlet_id, name, sort_order`

**menu_items**
`id, menu_category_id, name, description, price_kobo, is_taxable, is_service_chargeable, is_available, image_path`

**menu_item_modifiers** *(P2)*
`id, menu_item_id, name, price_delta_kobo`

**pos_orders** ("tickets")
`id, hotel_id, pos_outlet_id, pos_table_id (nullable — null for room service/takeaway), reservation_id (nullable — set when billed to room), status (enum: open, sent_to_kitchen, ready, served, settled, voided), opened_by (user_id), opened_at, settled_at, created_at`

**pos_order_items**
`id, pos_order_id, menu_item_id, quantity, unit_price_kobo, notes, status (enum: new, acknowledged, preparing, ready, served, voided), void_reason, created_at`

**pos_settlements**
`id, pos_order_id, method (enum: cash, card_terminal, room_charge, paystack, flutterwave), amount_kobo, folio_item_id (nullable, set if room_charge), created_at`

---

## Kitchen (KDS)

*(KDS largely reads `pos_order_items` filtered by station; if station routing needs its own state machine beyond `pos_order_items.status`, add:)*

**kitchen_stations**
`id, hotel_id, name (e.g. 'Hot Kitchen', 'Bar', 'Grill')`

**menu_item_station** *(pivot: which station prepares which item)*
`id, menu_item_id, kitchen_station_id`

---

## Housekeeping

**housekeeping_tasks**
`id, hotel_id, room_id, type (enum: cleaning, inspection, maintenance), status (enum: pending, in_progress, done, verified), assigned_to (user_id, nullable), priority (enum: normal, high), notes, created_at, completed_at`

---

## Inventory & Procurement

**stock_categories**
`id, hotel_id, name` (e.g. Food, Beverage, Housekeeping Supplies)

**stock_items**
`id, hotel_id, stock_category_id, name, unit (enum: pcs, kg, litre, carton, pack, other), reorder_level, current_quantity (decimal — quantity is not money, decimal is fine here), created_at`

**suppliers**
`id, hotel_id, name, phone, email, address`

**purchase_orders**
`id, hotel_id, supplier_id, status (enum: draft, ordered, received, cancelled), ordered_by, ordered_at, received_at, total_kobo`

**purchase_order_items**
`id, purchase_order_id, stock_item_id, quantity, unit_cost_kobo`

**stock_adjustments**
`id, hotel_id, stock_item_id, type (enum: in, out, wastage, count_correction), quantity, reason, adjusted_by, created_at`

---

## Staff / HR

**departments**
`id, hotel_id, name` (Front Desk, Housekeeping, F&B, Kitchen, Security, Maintenance, Admin, etc.)

**employees**
`id, hotel_id, user_id (nullable — not all staff need system login, e.g. some housekeepers), department_id, first_name, last_name, phone, email, nin (nullable), bank_name, bank_account_number, employment_date, employment_status (enum: active, on_leave, suspended, terminated), job_title, base_salary_kobo`

**shifts**
`id, hotel_id, name (e.g. 'Morning', 'Night'), start_time, end_time`

**shift_assignments**
`id, employee_id, shift_id, date`

**leave_requests**
`id, employee_id, type (enum: annual, sick, casual, unpaid), start_date, end_date, status (enum: pending, approved, rejected), approved_by, reason`

---

## Attendance & Payroll

**attendance_records**
`id, hotel_id, employee_id, date, clock_in_at, clock_out_at, recorded_by (user_id — supervisor entry at P1), status (enum: present, late, absent, on_leave)`

**payroll_settings**
`id, hotel_id, paye_bands (json — configurable tax bands, NOT hardcoded), consolidated_relief_allowance_rule (json), pension_employee_rate_bps, pension_employer_rate_bps, nhf_rate_bps (nullable), effective_from`

**payroll_runs**
`id, hotel_id, period_month, period_year, status (enum: draft, approved, paid), run_by, approved_by, total_gross_kobo, total_deductions_kobo, total_net_kobo, created_at`

**payslips**
`id, payroll_run_id, employee_id, gross_kobo, paye_kobo, pension_employee_kobo, pension_employer_kobo, other_deductions_kobo, net_kobo, pdf_path`

---

## Notifications

**notification_logs**
`id, hotel_id, channel (enum: sms, email), recipient, template, status (enum: queued, sent, failed), payload (json), created_at`

---

## Suggested Indexes (beyond FKs)

- `reservations(hotel_id, status, arrival_date)`
- `rooms(hotel_id, status)`
- `folio_items(folio_id, source_type)`
- `pos_orders(hotel_id, pos_outlet_id, status)`
- `attendance_records(hotel_id, employee_id, date)` — unique constraint on `(employee_id, date)`
- `guests(hotel_id, phone)`, `guests(hotel_id, id_number)`

## Entity Relationship Summary (textual)

```
Hotel 1─* Room ─* Reservation *─1 Guest
Reservation 1─1 Folio 1─* FolioItem
Folio 1─* Payment
Hotel 1─* PosOutlet 1─* PosTable
PosOutlet 1─* MenuCategory 1─* MenuItem
PosOrder *─1 PosOutlet, *─1 PosTable(nullable), *─1 Reservation(nullable)
PosOrder 1─* PosOrderItem *─1 MenuItem
PosOrder 1─* PosSettlement → (optional) FolioItem
Room 1─* HousekeepingTask
Hotel 1─* StockItem *─1 StockCategory
Hotel 1─* PurchaseOrder 1─* PurchaseOrderItem *─1 StockItem
Hotel 1─* Department 1─* Employee *─1 User(nullable)
Employee 1─* AttendanceRecord
Employee 1─* ShiftAssignment *─1 Shift
Hotel 1─* PayrollRun 1─* Payslip *─1 Employee
```

# Nigerian Hotel Management System (HMS) — AI Agent Build Guide

## 0. Purpose of This Document

This README is written **for an AI coding agent** (e.g. Claude Code) that will build this system autonomously or semi-autonomously. It defines scope, stack, conventions, and the order of work. Read this file first, then `requirements.md`, then the other docs in this repo before writing any code.

**Companion documents (read in this order):**
1. `README.md` — this file (overview, stack, conventions, build order)
2. `requirements.md` — full functional & non-functional requirements
3. `ARCHITECTURE.md` — system architecture, module boundaries, folder structure
4. `DATABASE.md` — entity list, schema design, relationships
5. `FEATURES.md` — module-by-module feature breakdown with user stories
6. `NIGERIA_CONTEXT.md` — local business rules (currency, tax, payments, power, SMS)
7. `API_ROUTES.md` — route/controller/Inertia page map
8. `ROADMAP.md` — build phases/milestones with acceptance criteria
9. `TESTING.md` — test strategy and coverage expectations

---

## 1. What We're Building

A **multi-module, multi-property Hotel Management System** for small-to-mid-size Nigerian hotels, guesthouses, and event centers. It must work as **one coherent product**, not bolted-together plugins — shared guest records, shared billing, shared inventory, shared staff directory across all modules.

Core modules:
- **Front Desk / Reservations (PMS)** — bookings, check-in/out, room status, rate management
- **POS** — restaurant, bar, room service, mini-bar billing
- **Kitchen (KDS)** — kitchen display / order routing from POS and room service
- **Housekeeping** — room status board, task assignment, maintenance requests
- **Inventory & Procurement** — stock, suppliers, purchase orders, wastage, bar/kitchen stock deduction
- **Staff / HR** — employee records, roles, shifts, departments
- **Attendance & Payroll** — clock-in/out, leave, payroll computation (PAYE, pension)
- **Billing & Folio** — guest folio, split billing, multi-currency display (NGN primary)
- **Accounting/Reporting** — daily sales, occupancy, revenue reports (RevPAR, ADR), expense tracking
- **Admin/Settings** — multi-property, roles & permissions, tax/service charge config
- **Guest Portal (optional/Phase 2)** — online booking, guest self-service

---

## 2. Tech Stack (Mandatory)

| Layer | Technology |
|---|---|
| Backend framework | Laravel 11+ (PHP 8.3+) |
| Frontend framework | Vue 3 (Composition API, `<script setup>`) |
| Bridge | Inertia.js (no separate REST/SPA split — server-driven routing) |
| Styling | Tailwind CSS 3+ |
| UI components | Headless UI or Radix-Vue + custom component library (`resources/js/Components`) |
| State (client) | Pinia (only for cross-page ephemeral state — e.g. active POS cart, KDS live queue). Inertia props remain source of truth for page data. |
| Database | MySQL 8+ (or MariaDB 10.6+) — required for Nigerian hosting environments (cheap cPanel/VPS compatibility) |
| Queue | Laravel Queue (database driver by default, Redis if available) |
| Realtime | Laravel Reverb or Pusher (for KDS live orders, room-status board, POS-to-kitchen ticket push) |
| Auth | Laravel Breeze (Inertia + Vue starter kit) extended with roles/permissions |
| Roles/permissions | `spatie/laravel-permission` |
| PDF (invoices/receipts) | `barryvdh/laravel-dompdf` or `spatie/laravel-pdf` |
| Excel export | `maatwebsite/excel` |
| Payments | Paystack + Flutterwave (see `NIGERIA_CONTEXT.md`) |
| SMS | Termii or Africa's Talking (see `NIGERIA_CONTEXT.md`) |
| Testing | Pest (PHP), Vitest (Vue components) |
| Deployment target | VPS (Ubuntu) with generator/NEPA-aware offline tolerance — see `NIGERIA_CONTEXT.md` §Power & Connectivity |

**Do not** introduce a separate SPA/REST API layer for the main app — Inertia is the contract. A REST API is only justified for: (a) the guest-facing public booking widget if it must be embeddable externally, and (b) mobile app support in a later phase. Keep those under `routes/api.php` and namespace them clearly (`Api\V1\...`), separate from Inertia controllers.

---

## 3. Non-Negotiable Conventions

### Backend (Laravel)
- Use **Actions** (single-purpose invokable classes, `App\Actions\...`) for business logic that touches more than one model — controllers stay thin (request validation → Action → Inertia response).
- Use **Form Request** classes for all validation (`App\Http\Requests\...`), never inline `$request->validate()` for anything beyond trivial single-field cases.
- Use **Policies** for every authorization check (`App\Policies\...`), wired via `spatie/laravel-permission` roles/permissions, never ad-hoc `if ($user->role === 'admin')` checks.
- Money is **always** stored as integer **kobo** (₦1 = 100 kobo) in the database, never as float/decimal. Format to Naira only at the display layer. See `NIGERIA_CONTEXT.md`.
- Timestamps stored in UTC; displayed in `Africa/Lagos` (WAT, UTC+1, no DST) via a formatting helper — never store local time directly.
- Every module ships with: migrations, factories, seeders, policies, feature tests.
- Multi-property support from day one: every tenant-owned table has a `hotel_id` (or `property_id`) foreign key and a global scope enforcing it. Do not retrofit this later.
- Soft deletes on guest, booking, staff, and financial records — never hard-delete data with audit/legal relevance.

### Frontend (Vue + Inertia)
- Pages live in `resources/js/Pages/{Module}/{Page}.vue`, matching controller namespace.
- Shared UI in `resources/js/Components/`, layouts in `resources/js/Layouts/`.
- Use Inertia `<Link>` and `router.visit/post/put/delete` — no manual `axios` calls for standard CRUD; reserve raw `axios`/`fetch` for POS/KDS live polling or realtime channel bootstrapping only.
- Forms use Inertia's `useForm()` helper for built-in validation-error binding.
- All currency values displayed with a shared `formatNaira()` helper — never inline `₦` string concatenation with raw floats.
- Every list/table page supports search, filter, and pagination via query-string-driven Inertia partial reloads (`only: [...]`) — avoid full-page reloads for table interactions.

### General
- Feature-branch per module; each module PR must include its own tests and a short entry in `ROADMAP.md`'s changelog.
- No module may directly write to another module's tables — cross-module writes go through that module's Action/Service class (e.g., POS "close ticket" calls the Billing module's `PostChargeToFolio` action rather than inserting into `folio_items` directly).

---

## 4. Build Order (High Level — see `ROADMAP.md` for full detail)

1. **Foundation**: auth, roles/permissions, multi-property scaffolding, settings, base layout/nav
2. **Front Desk / PMS core**: rooms, room types, rates, reservations, check-in/out, folio
3. **Billing core**: folio line items, payments, invoices/receipts (PDF), Paystack/Flutterwave integration
4. **POS**: outlets (restaurant/bar), menu, tables, order-taking, ticket printing, folio posting (room charge) and cash/card settlement
5. **Kitchen Display (KDS)**: realtime order routing from POS to kitchen/bar stations
6. **Housekeeping**: room status board, task assignment, linking to front desk room status
7. **Inventory & Procurement**: stock items, suppliers, purchase orders, auto-deduction from POS/kitchen sales
8. **Staff/HR + Attendance**: employee records, shifts, clock-in/out (with optional biometric/QR support hook)
9. **Payroll**: PAYE tax bands, pension, payslip generation
10. **Reporting/Accounting**: daily revenue report, occupancy/ADR/RevPAR, expense tracking, P&L snapshot
11. **Guest Portal (Phase 2, optional)**: public booking page, guest self-service

Each phase must be independently demoable and covered by tests before moving to the next. Do not build Phase 2 features early even if convenient — sequence matters for review checkpoints.

---

## 5. Environment & Local Setup Expectations

The agent should scaffold so that a developer can run:

```bash
composer install
npm install
cp .env.example .env
php artisan key:generate
php artisan migrate --seed
npm run dev
php artisan serve
```

Seeders must produce a realistic demo dataset: one demo hotel property, ~15 rooms across 3 room types, a handful of staff across departments, a sample POS outlet with menu items, and a few sample bookings/reservations spanning past/current/future dates — enough to demo every module without manual data entry.

---

## 6. What "Done" Means for Any Feature

A feature is not complete until:
- [ ] Migration + model + factory exist
- [ ] Policy enforces correct role access
- [ ] Feature test covers the happy path and at least one authorization/validation failure
- [ ] Inertia page renders with empty-state, loading, and populated states
- [ ] Money values use kobo storage + `formatNaira()` display
- [ ] Action is documented with a one-line docblock explaining what module(s) it touches
- [ ] Entry added to `ROADMAP.md` changelog

---

## 7. Out of Scope (Unless Explicitly Requested Later)

- Native mobile apps (web-responsive only for now)
- Channel manager integration with OTAs (Booking.com, Expedia) — flagged as a future integration point only
- Multi-currency *pricing* (display conversion is fine; all pricing/accounting is NGN-denominated)
- Offline-first PWA behavior beyond basic resilience notes in `NIGERIA_CONTEXT.md`

---

Read `requirements.md` next.

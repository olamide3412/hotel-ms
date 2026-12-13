---
description: Project-wide architecture, UX, currency, RBAC, and scheduling conventions for hotel-ms
---

# Hotel-MS Workspace Guidelines

## 1. Centralized Automation & Scheduling (`routes/console.php`)
- Register **all** scheduled Artisan commands and background jobs in `routes/console.php` so a single server cron (`* * * * * php artisan schedule:run`) runs every automation.
- Always include `->timezone('Africa/Lagos')`, `->withoutOverlapping()`, and `->onFailure(...)` logging on scheduled commands.
- Keep `Schedule::command('queue:work --stop-when-empty --tries=3')->everyMinute()->withoutOverlapping()` active in `routes/console.php`.

## 2. Currency: Naira Only (Never Kobo)
- Store, validate, bind, and display all monetary values directly in **Naira (`₦`)** (e.g., `base_rate`, `amount`, `price`).
- Never introduce `*_kobo` form fields, props, labels, or `/ 100` UI conversions in Vue pages.

## 3. Notifications & Toasts (Single Source of Truth)
- Let Laravel flash messages (`success`, `error`, `message`) + `FlashMessages.vue` be the **single source of truth** for Inertia notifications and validation errors.
- Do **not** call `toast.success(...)` or `toast.error(...)` inside Inertia `onSuccess`/`onError` callbacks (only use `toast` for direct `axios` JSON requests or client-side-only UX notices).

## 4. Permission-Based RBAC (Frontend + Backend)
- Define new module capabilities in `app/Support/PermissionCatalog.php` and seed via `RolePermissionSeeder`.
- Enforce granular `permission:...` middleware on every backend route in `routes/web.php` (never rely on frontend hiding alone).
- Gate sidebar items (`AdminLayout.vue`) and page action buttons with `usePermissions()` (`can` / `canAny`).
- Exclude sensitive override permissions (such as `rooms.override_status`) from normal staff default role templates.

## 5. Image Uploads & Modal UX
- Any room, room-type, or media uploader must include the client-side WebP optimizer (`resources/js/Utils/imageOptimizer.js`) with an **Auto-Optimize** toggle (on by default), manual **Optimize Images** button, `< 2 MB` size limit (`max:2048` KB on backend), and expandable full-size Lightbox preview.
- Keep create/edit modals compact and scrollable (`max-h-[82vh] flex flex-col overflow-hidden`) with fixed header and fixed footer.

## 6. Booking Conflict Protection & Activity Audit Diffs
- Wrap room availability checks and reservation creation in `DB::transaction()` with `lockForUpdate()` and `Reservation::occupyingInventory()` so Online Booking and Front Desk cannot double-book.
- Log Room and Room Type changes with structured Previous → New diffs via `build_change_diff()` and `log_new($msg, $changes)`.

## 7. Branding & Environment
- Never include external reference brand names (e.g., `WhiteBay`) in UI copy, theme presets, or comments.
- Keep **Skynet Purple** (`#7B00FF` / `#FBA43D`) as the first/default Color Theme preset.
- Workspace runs on Windows PowerShell 5.1: use `;` and `if ($LASTEXITCODE -eq 0)` instead of `&&` / `||`.

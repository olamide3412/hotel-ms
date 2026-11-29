# Architecture

## 1. High-Level Shape

```
Browser (Vue 3 + Inertia pages)
        │  Inertia XHR (JSON over HTTP, same-origin)
        ▼
Laravel App (routes → controllers → Form Requests → Actions/Services → Models)
        │
        ├── MySQL (primary datastore)
        ├── Queue (DB or Redis) → Jobs (SMS, PDF, payroll batch, report export)
        ├── Broadcast (Reverb/Pusher, optional) → KDS / room-status live updates
        └── External: Paystack, Flutterwave, Termii/Africa's Talking
```

There is **one Laravel app**, module-organized internally. Do not split modules into separate services/repos — this is a modular monolith, not microservices. Nigerian hosting realities (cheap VPS, small dev teams) make a monolith the right call.

---

## 2. Folder Structure

```
app/
  Actions/
    Booking/
      CreateReservationAction.php
      CheckInGuestAction.php
      CheckOutGuestAction.php
      PostFolioChargeAction.php
    Pos/
      OpenTicketAction.php
      FireOrderToKitchenAction.php
      SettleTicketAction.php
    Inventory/
      ReceivePurchaseOrderAction.php
      AdjustStockAction.php
    Payroll/
      RunPayrollAction.php
    ...
  Models/
    Hotel.php
    Room.php
    RoomType.php
    Reservation.php
    Guest.php
    Folio.php
    FolioItem.php
    Payment.php
    PosOutlet.php
    MenuItem.php
    PosOrder.php
    PosOrderItem.php
    KitchenTicket.php
    HousekeepingTask.php
    StockItem.php
    Supplier.php
    PurchaseOrder.php
    Employee.php
    Department.php
    Shift.php
    AttendanceRecord.php
    LeaveRequest.php
    PayrollRun.php
    Payslip.php
    AuditLog.php
    ...
  Policies/
    (one per model requiring authorization)
  Http/
    Controllers/
      FrontDesk/
      Billing/
      Pos/
      Kitchen/
      Housekeeping/
      Inventory/
      Hr/
      Payroll/
      Reports/
      Admin/
    Requests/
      (mirrors Controllers structure)
    Middleware/
      EnsureActiveHotelSelected.php
  Services/
    PaymentGateway/
      PaystackService.php
      FlutterwaveService.php
      PaymentGatewayInterface.php
    Sms/
      TermiiService.php
      SmsProviderInterface.php
    Printing/
      PrinterService.php
    Money/
      Money.php   (kobo-safe value object)
  Support/
    Naira.php  (formatting helpers)

resources/js/
  Pages/
    FrontDesk/
    Billing/
    Pos/
    Kitchen/
    Housekeeping/
    Inventory/
    Hr/
    Payroll/
    Reports/
    Admin/
    Auth/
    Dashboard.vue
  Components/
    ui/            (buttons, inputs, modals — design system primitives)
    RoomStatusBadge.vue
    MoneyDisplay.vue
    DataTable.vue
    ...
  Layouts/
    AuthenticatedLayout.vue
    PosLayout.vue       (fullscreen, touch-optimized)
    KitchenLayout.vue   (fullscreen, kiosk-mode)
    GuestLayout.vue     (P2 guest portal)
  Composables/
    useNaira.ts
    useRealtime.ts   (wraps Echo, falls back to polling)
  stores/            (Pinia — only ephemeral cross-page state)
    posCart.ts
    kdsQueue.ts
```

## 3. Module Boundary Rule

A module (e.g., POS) may **read** another module's data via that module's public Action/Service or a dedicated read-model/query class, but must never write directly to another module's tables. Example:

- ✅ POS's `SettleTicketAction` calls `Billing\PostFolioChargeAction::execute($booking, $amount, 'POS Charge')`.
- ❌ POS's `SettleTicketAction` does `FolioItem::create([...])` directly.

This keeps business rules (VAT, service charge, audit logging) centralized in Billing regardless of which module triggers a charge.

## 4. Multi-Property Data Isolation

- `Hotel` is the tenant root. Every tenant-scoped model has `hotel_id`.
- A global scope (`BelongsToHotel` trait + `HotelScope`) auto-filters queries by the "active hotel" resolved from the authenticated user's session/current context.
- `EnsureActiveHotelSelected` middleware guarantees a hotel context exists before any tenant-scoped controller runs; Super Admin gets a property switcher in the nav.

## 5. Realtime Strategy

- Use Laravel Broadcasting (Reverb preferred for self-hosted Nigerian deployments — no third-party dependency/cost; Pusher as a drop-in alternative if the hotel prefers a managed service).
- Channels: `hotel.{hotelId}.kitchen`, `hotel.{hotelId}.room-status`.
- **Resilience requirement**: `useRealtime.ts` composable wraps Echo subscription and falls back to a 10-second polling interval if the socket connection fails or drops — this is a hard requirement given unreliable local networks in many Nigerian hotel properties, not optional polish.

## 6. Money Handling

- All monetary columns: `bigint` storing **kobo** (smallest unit). No `decimal`/`float` for money, anywhere, ever.
- `App\Services\Money\Money` value object wraps kobo integers, exposes `->toNaira()`, `->add()`, `->multiply()`, `->format()` — arithmetic never happens on raw floats.
- Frontend receives kobo integers from the backend; `useNaira.ts` composable / `MoneyDisplay.vue` component formats for display (`₦12,500.00`). Never do currency math in JS on values used for anything beyond display.

## 7. Printing (Receipts/Tickets)

- Abstracted behind `PrinterService` interface with two initial implementations:
  - `BrowserPrintDriver` — renders a print-friendly HTML view, triggers `window.print()` (works with any printer, zero hardware integration, correct P1 default).
  - `EscPosNetworkDriver` — stub/interface for thermal network printers, implemented as a P2 enhancement once a specific printer model is targeted.
- Do not hard-code print logic into POS controllers — go through the interface so hardware integration can be swapped later without touching business logic.

## 8. Background Jobs

Queued (not synchronous) for: SMS sending, PDF invoice/receipt/payslip generation, payroll batch runs, Excel report exports, low-stock alert notifications. This keeps request/response fast on shared/low-spec hosting and tolerates transient network failure to third-party APIs (SMS gateway, payment gateway webhooks) via Laravel's retry/backoff.

## 9. Authentication & Session Notes

- Standard Laravel session auth for staff (cookie-based, works well with Inertia).
- POS/KDS kiosk terminals: full login once per shift, optionally layered with a lightweight PIN re-auth for switching cashier identity on a shared terminal without a full logout/login cycle (P2 — `QuickPinAuth` mechanism, still resolves to a real authenticated user underneath, never a separate weaker auth path).

## 10. Why Not X

- **Why not a SPA + separate API?** Inertia gives server-side routing/validation/authorization for free and avoids duplicating logic across an API layer and a frontend — the right tradeoff for a team-sized build like this.
- **Why not microservices?** Operational overhead is wrong for typical Nigerian hotel hosting budgets and team size; a well-modularized monolith is deployable on a single VPS.
- **Why kobo integers, not decimal columns?** Avoids floating-point/rounding bugs in tax and split-bill calculations, which are a real source of till discrepancies in POS systems.

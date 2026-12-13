# Public Hotel Storefront & Online Booking Portal — Design & Implementation Plan

Inspired by **White Bay Resort (`whitebay.org`)** and architected directly on top of your existing Laravel 12 + Inertia + Vue 3 `hotel-ms` backend (Rooms, Reservations, Folios, POS Outlets/Menu, Paystack/Flutterwave, SMS, and Per-Hotel Feature Toggles).

---

## 1. Key Takeaways from `whitebay.org` Adapted for `hotel-ms`

| WhiteBay Pattern | How We Adapt It to `hotel-ms` |
|---|---|
| **Main URL (`/`) is the Guest Storefront** | `/` renders the public hotel storefront (rooms, services, featured menu items, contact). Staff login moves cleanly to `/login` (with a subtle *"Staff Portal"* link in the footer). |
| **Dark Obsidian + Light Mode Toggle** | Sleek dark-first hospitality theme (`#0b0a12` surface, subtle card borders, rich brand accent color, emerald status indicators) with instant Dark/Light toggle. |
| **Hero Card with Cover Carousel & Quick Actions** | Hero banner carousel + hotel logo, address + Google Maps *Directions* button, tagline, **View Menu**, **Book A Room**, one-tap **Call / WhatsApp / Share**, and live search bar. |
| **Available Rooms Grid (`#rooms`)** | Live cards pulled from `room_types` & available `rooms` — in-card photo carousel, max occupancy, amenities pills, Naira nightly rate (`formatNaira()`), plus an optional Check-in / Check-out / Guests availability filter bar and **Book This Room** CTA. |
| **Single-Sheet 4-Step Booking Modal** | `Rooms → Dates → Details → Pay` inside one fast modal: supports selecting one or more room types, interactive availability calendar (marking booked dates in red), guest details (`+234` default), optional **Refundable Caution Fee + 10-digit NUBAN Refund Account**, live Naira + Nigerian tax breakdown, and Paystack / Flutterwave / Pay-at-Hotel checkout. |
| **Our Services & Live Menu (`/menu`)** | Department showcase cards (**Restaurant, Bar, Lounge, Room Service, Hotel Services**) linking to `/menu`, which pulls live `MenuCategory` & `MenuItem` records from your POS (automatically showing `SOLD OUT` / `86'd` badges when unavailable in POS!). |
| **Unified Cart (F&B + Services)** | Guests can add menu items/services to a floating cart drawer and submit a Room Service (linked to room #) or Walk-in order straight into your existing `PosOrder` + KDS pipeline! |
| **Zero-Login Self-Service Lookup** | Top navbar shortcuts for **My Reservation** (lookup by Booking Reference + Phone/Email to view status, stay details, and live Folio balance) and **Find Receipt** (lookup by email to view/download PDF invoice). |
| **Per-Hotel Feature Toggle Control** | Controlled via your existing Admin Settings **Feature Toggles** (`online_booking`, `online_menu_ordering`, `caution_fee`) so any branch can turn public booking or online F&B ordering ON/OFF at any time. |

---

## 2. Public URL, Multi-Branch & Routing Architecture

Currently `/` redirects to `/login` or `/dashboard` in [routes/web.php](file:///c:/Projects/Laravel/hotel-ms/routes/web.php#L36-L38). We will transform `/` into the public storefront while supporting multiple hotel branches seamlessly:

### Multi-Branch Storefront Behavior
* **Main URL (`/`)**: Automatically loads the flagship/default active hotel branch so guests see rooms and can book in 1 click.
* **Sleek Location Switcher Pill**: Whenever **2 or more active branches** exist, a location switcher pill (e.g., `📍 Lagos Luxury Suites ▾`) appears in the navbar & hero card to switch branches live. When only **1 active branch** exists, the switcher hides automatically.
* **Direct Shareable Branch URLs (`/h/{slug}` & `/h/{slug}/menu`)**: Every branch gets a permanent direct URL using its existing `hotels.slug` (ideal for Google Maps, Instagram bio, WhatsApp links, and table QR codes).
* **Strict Branch Isolation**: Switching branches scopes Rooms & Naira Rates, Cover Photos, Address/WhatsApp/Directions, POS Menu & 86'd Items, Tax Rates, Caution Fee, Paystack/Flutterwave Keys, SMS Sender ID, and Feature Toggles strictly to that branch. All bookings and F&B orders flow directly into that branch's Reservations, Folio, POS Terminal, and KDS.

| Route | Controller / Action | Purpose |
|---|---|---|
| `GET /` | `PublicStorefrontController@home` | Main hotel website (default/flagship active branch + Location Switcher pill when 2+ branches exist). |
| `GET /h/{hotel:slug}` | `PublicStorefrontController@home` | Direct shareable storefront URL for a specific hotel branch. |
| `GET /menu` | `PublicStorefrontController@menu` | Full Dining, Bar & Services storefront for the active/default branch (`SOLD OUT` / 86'd badges, category pills, search, cart). |
| `GET /h/{hotel:slug}/menu` | `PublicStorefrontController@menu` | Direct shareable Dining, Bar & Services menu URL for a specific branch (ideal for table QR codes). |
| `GET /api/public/{hotel:slug}/availability` | `PublicBookingController@checkAvailability` | Returns booked dates per `RoomType` for the interactive calendar and real-time room count for any date range. |
| `POST /api/public/{hotel:slug}/bookings` | `PublicBookingController@store` | Validates availability (no double-booking), creates `Guest` + `Reservation` (`source = online`) + `Folio` (with optional Caution Fee & refund NUBAN), and returns Paystack/Flutterwave `authorization_url` or confirms pay-at-hotel booking. |
| `POST /api/public/{hotel:slug}/lookup/reservation` | `PublicBookingController@lookupReservation` | Zero-login lookup by `reservation_number` + `phone` or `email` → returns stay status, dates, folio charges/payments/balance, and PDF invoice link. |
| `POST /api/public/{hotel:slug}/lookup/receipts` | `PublicBookingController@lookupReceipts` | Lookup past invoices/receipts by guest `email` → returns list with downloadable PDF links. |
| `POST /api/public/{hotel:slug}/orders` | `PublicOrderController@store` | Converts public `/menu` cart into a live `PosOrder` (Room Service or Walk-in) that appears immediately on that branch's POS Terminal & KDS. |

---

## 3. Database & Model Additions (Minimal & Clean)

1. **New Migration `add_storefront_fields_to_hotels_and_room_types`**:
   * On `hotels`:
     * `tagline` (string, nullable) — hero italic tagline
     * `cover_images` (json, nullable) — up to 3 hero carousel images
     * `caution_fee_amount` (decimal 12,2, default `0`) — configurable refundable caution fee per property (0 = disabled)
     * `social_links` (json, nullable) — Instagram, TikTok, WhatsApp, Google Maps directions URL
   * On `room_types`:
     * `images` (json, nullable) — multiple room photos for the in-card swipeable carousel
   * On `reservations`:
     * `caution_fee_amount` (decimal 12,2, default `0`)
     * `refund_bank_name` (string, nullable)
     * `refund_account_number` (string(20), nullable)
     * `refund_account_name` (string, nullable)
2. **Feature Flags in [HotelFeatureEnum.php](file:///c:/Projects/Laravel/hotel-ms/app/Enums/HotelFeatureEnum.php)**:
   * `online_booking` — *Public Website & Online Room Booking* (toggles `/` storefront vs redirecting to `/login`, and gates `/api/public/bookings`)
   * `online_menu_ordering` — *Public Menu & Online F&B Ordering* (toggles `/menu` & cart ordering)
3. **Admin Management Hooks**:
   * **Room Types & Rates** ([RoomTypes/Index.vue](file:///c:/Projects/Laravel/hotel-ms/resources/js/Pages/FrontDesk/RoomTypes/Index.vue)): Add multi-photo upload for each room type so photos appear automatically in the homepage room carousels.
   * **Hotel Settings** ([Admin/Settings/Index.vue](file:///c:/Projects/Laravel/hotel-ms/resources/js/Pages/Admin/Settings/Index.vue)): Add Storefront tab/fields for hero cover photos, tagline, caution fee amount (₦), Google Maps link, and social handles.

---

## 4. UI Components & Pages to Build

```text
resources/js/
├── Layouts/
│   └── PublicLayout.vue              # Sticky obsidian/light navbar (View Menu, Book A Room, Receipts, Reservation, Theme Toggle), Footer Visit grid, Floating Cart FAB
└── Pages/Public/
    ├── Home.vue                      # Hero Carousel Card, Availability Filter + Available Rooms Grid (in-card photo carousels), Services Showcase, Featured Menu Items, Booking Modal, Lookup Modals
    ├── Menu.vue                      # Full F&B & Services Storefront (/menu) with category pills, search, SOLD OUT badges, quick-view modal, Unified Cart drawer
    └── Components/
        ├── BookingModal.vue          # 4-step modal (Rooms → Dates Calendar → Details + Caution Fee NUBAN → Live Summary & Paystack/Flutterwave/Pay-at-Hotel)
        ├── ReservationLookupModal.vue # My Reservation lookup (Ref + Email/Phone → live folio & status)
        ├── ReceiptLookupModal.vue    # Find My Receipt lookup (Email → PDF invoice downloads)
        └── CartDrawer.vue            # Unified F&B/Service cart drawer with Room Service / Walk-in checkout
```

---

## 5. Booking & Payment Flow (End-to-End)

```mermaid
flowchart LR
    A["Guest visits /"] --> B["Clicks Book This Room"]
    B --> C["BookingModal: Select Room(s) & Dates"]
    C --> D["Enter Guest Info + Optional Caution Fee NUBAN"]
    D --> E{"Payment Choice"}
    E -->|Paystack / Flutterwave| F["Create Tentative Reservation + Folio → Redirect to Gateway"]
    F --> G["Webhook Verifies & Records Payment → Flip Status to Confirmed + Send SMS"]
    E -->|Pay at Hotel| H["Create Tentative Reservation + Folio → Show Booking Ref + Send SMS"]
```

* Reuses your existing [CreateReservationAction.php](file:///c:/Projects/Laravel/hotel-ms/app/Actions/Booking/CreateReservationAction.php), [PaystackService.php](file:///c:/Projects/Laravel/hotel-ms/app/Services/Payments/PaystackService.php), [FlutterwaveService.php](file:///c:/Projects/Laravel/hotel-ms/app/Services/Payments/FlutterwaveService.php), and [SmsService.php](file:///c:/Projects/Laravel/hotel-ms/app/Services/Notifications/SmsService.php) — zero duplicated billing or tax logic!
* Online bookings automatically appear on the Front Desk **Reservations** list and **Room Board** immediately.

---

## 6. Phased Implementation Plan

1. **Phase A — Schema, Feature Toggles & Admin Uploads**:
   * Migration for hotel storefront metadata, room type photo gallery, and reservation caution fee + refund bank fields.
   * Add `online_booking` & `online_menu_ordering` to `HotelFeatureEnum`.
   * Add Room Type image upload & Hotel Storefront settings fields.
2. **Phase B — Public Backend APIs & Controllers**:
   * `PublicStorefrontController` (`/` and `/menu`), `PublicBookingController` (availability calendar, booking creation + Paystack/Flutterwave init, reservation & receipt lookup), and `PublicOrderController` (online F&B/room-service order into POS/KDS).
   * Update Paystack/Flutterwave webhooks to also flip `tentative` online reservations to `confirmed` upon payment + dispatch confirmation SMS.
3. **Phase C — Storefront UI (`whitebay.org`-inspired)**:
   * Build `PublicLayout.vue`, `Public/Home.vue`, `Public/Menu.vue`, `BookingModal.vue`, `ReservationLookupModal.vue`, `ReceiptLookupModal.vue`, and `CartDrawer.vue`.
   * Ensure mobile-first responsiveness, Dark/Light mode toggle, and pure Naira (`₦`) formatting throughout.
4. **Phase D — Verification & Tests**:
   * Add Pest feature tests (`PublicBookingAndStorefrontTest.php`) covering storefront rendering, availability overlap checks, online booking + caution fee, reservation/receipt lookup, online menu order into POS, and feature toggle gating.
   * Run full `php artisan test` and `npm run build`.

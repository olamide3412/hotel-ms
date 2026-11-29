# Nigeria-Specific Context

This document captures the local business rules and environmental realities the system must accommodate. **The agent must not skip this file** — it's the difference between a generic hotel system and one that actually works for a Nigerian property.

## 1. Currency

- All amounts in **Naira (₦)**, stored as **kobo integers** (₦1 = 100 kobo) — see `ARCHITECTURE.md` §6.
- Display format: `₦12,500.00` (comma thousand-separator, 2 decimal places). Some hotels round POS pricing to whole naira — make decimal display configurable per hotel, but storage is always kobo-precise regardless.
- No multi-currency pricing in P1. If a hotel wants to show USD/GBP equivalents for foreign guests, that's a **display-only conversion** using a manually-configured rate — never used for actual accounting.

## 2. Tax & Service Charge

- **VAT**: currently 7.5% in Nigeria. Store as `vat_rate_bps` (basis points) on `hotels` table — **do not hardcode 750** in business logic, since rates have changed before (5% → 7.5% in 2020) and may change again.
- **Service Charge**: commonly 10% in Nigerian hotels/restaurants, but it is a **business policy choice**, not a government tax — some properties don't charge it. Must be configurable per hotel, and configurable per POS outlet if needed (e.g., bar charges it, room service doesn't).
- **Consumption Tax**: some states (notably Lagos, under the Lagos Hotel Occupancy and Restaurant Consumption Law) levy an additional consumption tax (currently 5% in Lagos) on hotel/restaurant bills, **separate from and in addition to federal VAT** — and this has caused real double-taxation disputes between Lagos State and FIRS. Build the tax engine to support **multiple named tax lines per bill** (VAT, Service Charge, State Consumption Tax), each independently configurable per hotel by state, rather than assuming a single flat tax rate. Do not assume Lagos rules apply to a hotel in another state.
- Display each tax/charge line separately on the invoice, not bundled — this is both a legal expectation and what guests expect to see itemized.

## 3. Payments

- **Paystack** and **Flutterwave** are the two dominant Nigerian payment gateway providers — support both via the `PaymentGatewayInterface` abstraction in `ARCHITECTURE.md` §6, so a hotel can pick either (or both).
- Common in-person payment methods to support explicitly (not just "card"): **Cash**, **POS card terminal** (guest pays via a physical bank POS device the front desk/cashier holds — this is *not* the same as this software's own "POS module"; terminology collision is intentional in the Nigerian market and the UI should label it clearly as "Card (POS Terminal)" to avoid confusion with the restaurant/bar POS module), **Bank Transfer** (guest transfers directly, staff manually confirms and enters a reference — extremely common in Nigeria, do not treat as a lesser/legacy option), **Paystack/Flutterwave** (for online deposits/guest portal).
- Bank transfer confirmation is manual by default (staff marks as received with a reference number) since real-time bank transfer webhook confirmation isn't universally available to small hotels — but the architecture should allow a P2 upgrade path to automated reconciliation (e.g., via Paystack/Flutterwave's virtual account/dedicated NUBAN products) without a redesign.

## 4. Power & Connectivity ("NEPA Awareness")

Nigerian hotels — especially outside major cities — experience frequent power outages ("NEPA" is the old national power authority name still used colloquially) and run on generator/inverter backup, plus unreliable/intermittent internet. This has concrete engineering implications, not just a UX nicety:

- **No data loss on abrupt disconnect**: POS order-taking and front-desk forms must autosave or clearly warn before navigation with unsaved input; never rely on a long-running unsaved form surviving a sudden power/connectivity cut.
- **Realtime degrades gracefully**: as specified in `ARCHITECTURE.md` §5, KDS/room-status realtime channels must fall back to polling — a kitchen cannot stop receiving orders because a websocket dropped.
- **Idempotent critical actions**: check-in, check-out, and payment recording actions must be safe to retry (e.g., using idempotency keys or checking existing state before re-applying) since a user may hit "submit" again after an ambiguous timeout caused by a network blip.
- **Lightweight frontend**: minimize bundle size and avoid unnecessary polling/chatty requests to keep the app usable on 3G/4G with data-cost-conscious users (data is relatively expensive in Nigeria; staff may be on personal hotspots at smaller properties).
- **Print resilience**: the `BrowserPrintDriver` default (see `ARCHITECTURE.md` §7) avoids dependency on network-connected thermal printers, which are a common point of failure; a network printer integration is opt-in, not required.
- Queue workers (`php artisan queue:work`) must be configured with retry/backoff so SMS/payment webhook processing recovers automatically once connectivity returns, rather than silently failing.

## 5. SMS & Notifications

- **Termii** and **Africa's Talking** are the most viable SMS providers for Nigerian phone numbers (better delivery rates than generic global providers like Twilio for local routes). Abstract via `SmsProviderInterface` so either can be plugged in.
- Phone number format: store and validate Nigerian numbers in **E.164 format** (`+234XXXXXXXXXX`), but accept common local input formats (`080...`, `070...`, `081...`, `090...`, `091...`) and normalize on save.
- SMS use cases: booking confirmation, check-in reminder, low-stock alert (internal), leave approval (internal). Keep SMS templates short (cost-per-SMS matters) and configurable per hotel.

## 6. Staff Identity & Payroll

- **NIN** (National Identification Number) is the standard national ID reference to optionally capture for staff records and guest ID capture (`id_type: nin`), alongside driver's license, international passport, and voter's card, since NIN is not yet universally used for all guest-facing ID capture in practice.
- **PAYE (Pay As You Earn)** income tax and **pension** (typically 8% employee / 10% employer of gross under the Pension Reform Act, though this is configurable, not assumed fixed) are the two mandatory statutory payroll deductions to model. **NHF (National Housing Fund, 2.5%)** is common but not universal — make it an optional toggle.
- **PAYE bands change periodically** (the Nigeria Tax Act reforms taking effect around 2026 in particular). Per `requirements.md` §9, tax bands must live in a `payroll_settings` config table, never hardcoded percentages in PHP logic, and the system should display a visible reminder to the accountant/HR officer to verify current FIRS-published bands before running payroll, especially around the transition period. **Do not silently assume your training-data tax bands are still correct — flag this as a "verify before go-live" item in the UI, not just this doc.**

## 7. Dates, Time, Addressing

- Timezone: single timezone, **Africa/Lagos (WAT, UTC+1, no DST)** — Nigeria has one timezone nationwide, this is simpler than most countries, don't over-engineer multi-timezone support.
- Date display: `DD/MM/YYYY` (Nigerian/British convention), not `MM/DD/YYYY`.
- Addresses: no postal-code-centric validation — Nigerian addresses commonly omit postal codes; address field should be free-text plus separate State/LGA (Local Government Area) selects where useful for guest records, not a rigid postal-code-required format.

## 8. Business Realities to Design Around

- Many small-to-mid Nigerian hotels run **cash-heavy** operations — the system must treat cash as a fully first-class payment method with proper shift-based cash reconciliation (§3 in `requirements.md`), not an afterthought behind card/online payments.
- Guesthouses/hotels frequently host **short-stay/day-use bookings** in addition to overnight stays — consider whether "nights" as the sole billing unit is sufficient, or whether an hourly/day-use rate option is worth flagging to the hotel owner as a configuration question during setup (P2 if requested).
- Generator fuel is a real recurring operating expense — the Inventory/Expense module's expense categories should include a sensible default list relevant to Nigerian hotel operations (generator diesel, water/borehole maintenance, security, waste disposal) rather than a generic Western expense-category seed list.

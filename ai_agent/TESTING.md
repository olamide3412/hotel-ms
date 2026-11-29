# Testing Strategy

## 1. Tools

- **Pest** for PHP (feature + unit tests), built on PHPUnit.
- **Vitest** + **@vue/test-utils** for Vue component unit tests.
- Laravel's built-in `RefreshDatabase` trait (SQLite in-memory for speed, or MySQL if in-memory diverges from production behavior — prefer MySQL for tests given this app's MySQL-specific requirement, unless CI speed becomes a real problem).

## 2. What Must Be Tested (Minimum Bar)

Per `README.md` §6 "Definition of Done", **every feature** needs at minimum:
1. A feature test for the happy path (as the correct role, action succeeds, expected side effects occur — e.g., folio balance updates, stock decrements, audit log entry created).
2. A feature test for at least one authorization failure (wrong role gets 403).
3. A feature test for at least one validation failure (bad input gets 422 with expected error keys).

## 3. Priority Areas Requiring Extra Test Depth

These areas have real financial/legal/operational consequences if wrong — test them more thoroughly than the minimum bar:

- **Money/tax calculations**: kobo arithmetic, VAT/service charge/state tax stacking, split-bill rounding (ensure split amounts sum exactly to the original total — a classic rounding bug).
- **Reservation overlap prevention**: concurrent booking attempts for the same room/date range must not both succeed (test with overlapping and edge-touching date ranges — same-day checkout/checkin on one room is *allowed*, actual overlap is *not*).
- **Multi-property data isolation**: a user scoped to Hotel A must never be able to read/write Hotel B's data via any route, including by guessing IDs — test this explicitly per module, not just once globally.
- **Folio consistency**: sum of folio items + payments always reconciles to the displayed balance; void/refund actions never leave the folio in an inconsistent state.
- **Payroll computation**: PAYE/pension computed against the seeded `payroll_settings` bands must match hand-calculated expected values for a handful of representative salary levels (test fixtures with known correct output, not just "it runs without error").
- **Idempotency**: retrying check-in, check-out, or payment-recording requests (simulating the "guest hit submit twice after a network blip" scenario from `NIGERIA_CONTEXT.md`) must not double-charge or double-process.

## 4. Realtime / KDS Testing

- Test the broadcast event is dispatched with correct payload when an order is fired to kitchen.
- Test the **polling fallback** path independently of the websocket path — this is a resilience requirement, not optional, per `NIGERIA_CONTEXT.md` §4, and must have its own test coverage, not just be "assumed to work" because the websocket path is tested.

## 5. Vue Component Tests (Vitest)

Required for:
- `MoneyDisplay.vue` — correct formatting from kobo input across edge cases (zero, negative/refund, large numbers).
- `RoomStatusBadge.vue` — correct color/label per status enum.
- `useNaira.ts` composable — formatting logic in isolation.
- POS cart/order-builder logic (Pinia store) — adding/removing items, total recalculation.

Full page-level Vue components rely primarily on backend feature tests (via Inertia's testable JSON responses) rather than exhaustive component-level UI tests, to avoid duplicate low-value coverage — but any page with non-trivial client-side computation (POS cart totals, KDS timer display) should have targeted unit tests for that logic.

## 6. Test Data / Factories

- Every model has a factory (`database/factories/`) producing realistic Nigerian-context data (Nigerian names, `+234` phone numbers, Naira-scale prices) — avoid generic Faker defaults like `$word` for names/descriptions where it would look obviously wrong in a demo.
- Shared factory states for common scenarios: `Reservation::factory()->checkedIn()`, `PosOrder::factory()->settled()`, etc.

## 7. CI Expectations

- Full test suite must pass before merging any module PR (per `README.md` §3 conventions).
- Run `php artisan test` (Pest) and `npm run test` (Vitest) in CI.
- Static analysis: PHPStan/Larastan at a reasonable level (level 5+) is recommended to catch type issues early, especially around the `Money` value object usage — misuse of raw floats for money should ideally be caught statically, not just at test time.

## 8. Manual QA Checklist (Pre-Release, per Phase)

In addition to automated tests, before marking a Roadmap phase complete, manually verify:
- [ ] Works on a tablet-width viewport (front desk/POS are commonly tablet-operated)
- [ ] Killing network mid-action doesn't corrupt data (per `NIGERIA_CONTEXT.md`)
- [ ] Every currency value on screen matches expected formatting (no stray floats, no missing ₦ symbol)
- [ ] Role-based nav hides modules the logged-in role shouldn't see

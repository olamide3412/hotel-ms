<?php

use App\Actions\Reports\GenerateDailyRevenueReportAction;
use App\Actions\Reports\GenerateOccupancyReportAction;
use App\Enums\ExpenseCategoryEnum;
use App\Enums\FolioItemSourceEnum;
use App\Enums\PaymentMethodEnum;
use App\Enums\ReservationStatusEnum;
use App\Models\Expense;
use App\Models\Folio;
use App\Models\FolioItem;
use App\Models\Guest;
use App\Models\Hotel;
use App\Models\Log;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\ExpenseSeeder;
use Database\Seeders\HotelSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(HotelSeeder::class);
    $this->seed(ExpenseSeeder::class);
});

test('generates daily revenue report reconciling room stays, f&b, taxes, and payments', function () {
    $hotel = Hotel::first();
    $today = Carbon::today()->toDateString();

    $guest = Guest::firstOrCreate(
        ['email' => 'testguest@example.com'],
        ['first_name' => 'Emeka', 'last_name' => 'Okafor', 'phone' => '08012345678', 'hotel_id' => $hotel->id]
    );

    $folio = Folio::create([
        'hotel_id' => $hotel->id,
        'guest_id' => $guest->id,
        'folio_number' => 'FOL-TEST-001',
        'status' => 'open',
        'opened_at' => Carbon::now(),
    ]);

    // Billed items
    FolioItem::create([
        'folio_id' => $folio->id,
        'source_type' => FolioItemSourceEnum::RoomCharge,
        'description' => 'Deluxe Room Stay',
        'quantity' => 1,
        'unit_price' => 50000.00,
        'amount' => 50000.00, // ₦50,000
        'is_void' => false,
        'created_at' => Carbon::now(),
    ]);

    FolioItem::create([
        'folio_id' => $folio->id,
        'source_type' => FolioItemSourceEnum::Pos,
        'description' => 'Restaurant Dining: Jollof & Asun',
        'quantity' => 1,
        'unit_price' => 15000.00,
        'amount' => 15000.00, // ₦15,000
        'is_void' => false,
        'created_at' => Carbon::now(),
    ]);

    FolioItem::create([
        'folio_id' => $folio->id,
        'source_type' => FolioItemSourceEnum::Tax,
        'description' => 'VAT (7.5%) & Consumption Tax (5%)',
        'quantity' => 1,
        'unit_price' => 8125.00,
        'amount' => 8125.00, // ₦8,125
        'is_void' => false,
        'created_at' => Carbon::now(),
    ]);

    // Payment collected
    Payment::create([
        'hotel_id' => $hotel->id,
        'folio_id' => $folio->id,
        'payment_number' => 'PAY-TEST-001',
        'amount' => 73125.00, // ₦73,125
        'method' => PaymentMethodEnum::CardTerminal,
        'received_at' => Carbon::now(),
    ]);

    $action = app(GenerateDailyRevenueReportAction::class);
    $data = $action->execute($hotel, $today);

    expect($data['streams']['room_charges_kobo'])->toBe(5000000);
    expect($data['streams']['pos_charges_kobo'])->toBe(1500000);
    expect($data['streams']['tax_kobo'])->toBe(812500);
    expect($data['summary']['total_billed_kobo'])->toBe(7312500);
    expect($data['summary']['total_collected_kobo'])->toBe(7312500);
    expect($data['summary']['variance_kobo'])->toBe(0);
});

test('computes occupancy percentage, adr, and revpar correctly over date window', function () {
    $hotel = Hotel::first();
    $roomType = RoomType::where('hotel_id', $hotel->id)->first();
    $room = Room::where('hotel_id', $hotel->id)->where('room_type_id', $roomType->id)->first();
    $guest = Guest::first();

    $startDate = Carbon::today()->startOfMonth()->toDateString();
    $endDate = Carbon::today()->toDateString();

    // Create reservation in this month
    $res = Reservation::create([
        'hotel_id' => $hotel->id,
        'guest_id' => $guest->id,
        'room_id' => $room->id,
        'room_type_id' => $roomType->id,
        'reservation_number' => 'RSV-TEST-9901',
        'arrival_date' => Carbon::today()->subDays(2)->toDateString(),
        'departure_date' => Carbon::today()->toDateString(),
        'status' => ReservationStatusEnum::CheckedIn,
        'rate_applied' => 100000.00,
    ]);

    $folio = Folio::create([
        'hotel_id' => $hotel->id,
        'reservation_id' => $res->id,
        'guest_id' => $guest->id,
        'folio_number' => 'FOL-TEST-002',
        'status' => 'open',
        'opened_at' => Carbon::now(),
    ]);

    FolioItem::create([
        'folio_id' => $folio->id,
        'source_type' => FolioItemSourceEnum::RoomCharge,
        'description' => 'Room Nights',
        'quantity' => 1,
        'unit_price' => 100000.00,
        'amount' => 100000.00,
        'is_void' => false,
        'created_at' => Carbon::today()->subDay(),
    ]);

    $action = app(GenerateOccupancyReportAction::class);
    $report = $action->execute($hotel, $startDate, $endDate);

    expect($report['kpis']['occupied_nights'])->toBeGreaterThanOrEqual(2);
    expect($report['kpis']['occupancy_rate'])->toBeGreaterThan(0);
    expect($report['kpis']['adr_kobo'])->toBeGreaterThan(0);
    expect($report['kpis']['revpar_kobo'])->toBeGreaterThan(0);
});

test('records operational expenses with accurate naira to kobo conversion and category', function () {
    $admin = User::where('email', 'admin@hotelms.com')->first();
    $hotel = Hotel::first();

    $response = $this->actingAs($admin)
        ->post(route('reports.expenses.store'), [
            'category' => 'generator_diesel',
            'title' => 'Emergency 300L Diesel for Night Run',
            'amount' => 375000.00, // ₦375,000
            'date' => Carbon::today()->toDateString(),
            'payment_method' => 'bank_transfer',
            'vendor' => 'Mobil Service Station Victoria Island',
            'receipt_reference' => 'MOB-VI-99201',
            'notes' => 'Urgent replenishment during grid power outage.',
        ]);

    $response->assertRedirect();
    $response->assertSessionHas('success');

    $this->assertDatabaseHas('expenses', [
        'hotel_id' => $hotel->id,
        'category' => 'generator_diesel',
        'title' => 'Emergency 300L Diesel for Night Run',
        'amount' => 375000.00,
        'payment_method' => 'bank_transfer',
        'vendor' => 'Mobil Service Station Victoria Island',
        'receipt_reference' => 'MOB-VI-99201',
    ]);
});

test('loads expenses ledger and calculates pnl operational margin', function () {
    $admin = User::where('email', 'admin@hotelms.com')->first();

    $response = $this->actingAs($admin)
        ->get(route('reports.expenses'));

    $response->assertOk();
    $response->assertInertia(fn ($page) =>
        $page->component('Reports/Expenses')
            ->has('expenses.data')
            ->has('categorySummary')
            ->has('pnl.total_revenue_kobo')
            ->has('pnl.total_expenses_kobo')
            ->has('pnl.operating_profit_kobo')
    );
});

test('exports daily revenue and expenses reports to csv format', function () {
    $admin = User::where('email', 'admin@hotelms.com')->first();

    $expenseExport = $this->actingAs($admin)
        ->get(route('reports.export', ['report' => 'expenses']));

    $expenseExport->assertOk();
    expect($expenseExport->headers->get('content-type'))->toContain('text/csv');

    $revenueExport = $this->actingAs($admin)
        ->get(route('reports.export', ['report' => 'daily-revenue']));

    $revenueExport->assertOk();
    expect($revenueExport->headers->get('content-type'))->toContain('text/csv');
});

test('renders audit logs and filters by activity text', function () {
    $admin = User::where('email', 'admin@hotelms.com')->first();

    Log::create([
        'log' => 'User Admin performed guest checkout for Room 204',
        'user_id' => $admin->id,
    ]);

    $response = $this->actingAs($admin)
        ->get(route('reports.auditLog', ['search' => 'Room 204']));

    $response->assertOk();
    $response->assertInertia(fn ($page) =>
        $page->component('Reports/AuditLog')
            ->has('logs.data', 1)
    );
});

test('filters daily revenue and settlement report by staff member', function () {
    $hotel = Hotel::first();
    $admin = User::where('email', 'admin@hotelms.com')->first();
    $cashierA = User::factory()->create(['name' => 'Cashier Ada', 'role' => 'front desk', 'current_hotel_id' => $hotel->id, 'status' => 'enable']);
    $cashierB = User::factory()->create(['name' => 'Cashier Musa', 'role' => 'front desk', 'current_hotel_id' => $hotel->id, 'status' => 'enable']);

    $guest = Guest::first();
    $folio = Folio::create([
        'hotel_id' => $hotel->id,
        'guest_id' => $guest->id,
        'folio_number' => 'FOL-STAFF-TEST',
        'status' => 'open',
        'opened_at' => now(),
    ]);

    Payment::create([
        'hotel_id' => $hotel->id,
        'folio_id' => $folio->id,
        'payment_number' => 'PAY-STAFF-A',
        'method' => 'cash',
        'amount' => 30000,
        'received_by' => $cashierA->id,
        'received_at' => now(),
    ]);

    Payment::create([
        'hotel_id' => $hotel->id,
        'folio_id' => $folio->id,
        'payment_number' => 'PAY-STAFF-B',
        'method' => 'bank_transfer',
        'amount' => 45000,
        'received_by' => $cashierB->id,
        'received_at' => now(),
    ]);

    $today = Carbon::today()->toDateString();

    // Filtered to Cashier Ada -> only 30,000 collected
    $this->actingAs($admin)
        ->get(route('reports.dailyRevenue', ['date' => $today, 'staff_id' => $cashierA->id]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('selectedStaffId', $cashierA->id)
            ->where('report.summary.total_collected', '30000.00')
            ->has('staffMembers')
        );
});

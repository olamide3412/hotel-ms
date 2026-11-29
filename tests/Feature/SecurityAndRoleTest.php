<?php

use App\Actions\Billing\RecordPaymentAction;
use App\Enums\FolioStatusEnum;
use App\Enums\PaymentMethodEnum;
use App\Enums\RoleEnums;
use App\Models\Folio;
use App\Models\Guest;
use App\Models\Hotel;
use App\Models\Payment;
use App\Models\User;
use Database\Seeders\HotelSeeder;
use Database\Seeders\HrSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(HotelSeeder::class);
    $this->seed(HrSeeder::class);
});

test('enforces Nigerian timezone Africa/Lagos in application configuration', function () {
    expect(config('app.timezone'))->toBe('Africa/Lagos');
});

test('restricts housekeeper from accessing payroll and financial reports', function () {
    $hotel = Hotel::first();

    $housekeeper = User::create([
        'name' => 'Chioma Housekeeper',
        'email' => 'chioma@hotelms.com',
        'password' => bcrypt('password'),
        'role' => RoleEnums::Housekeeper->value,
        'current_hotel_id' => $hotel->id,
    ]);

    // Attempt to access Payroll
    $response = $this->actingAs($housekeeper)->get(route('payroll.runs.index'));
    $response->assertRedirect(route('dashboard'));
    $response->assertSessionHas('error');

    // Attempt to access Daily Revenue report
    $reportResponse = $this->actingAs($housekeeper)->get(route('reports.dailyRevenue'));
    $reportResponse->assertRedirect(route('dashboard'));
    $reportResponse->assertSessionHas('error');

    // Attempt to access Inventory purchase orders
    $poResponse = $this->actingAs($housekeeper)->get(route('inventory.po.index'));
    $poResponse->assertRedirect(route('dashboard'));
    $poResponse->assertSessionHas('error');

    // But housekeeper CAN access housekeeping board and my tasks
    $hkResponse = $this->actingAs($housekeeper)->get(route('housekeeping.board'));
    $hkResponse->assertOk();

    $tasksResponse = $this->actingAs($housekeeper)->get(route('housekeeping.myTasks'));
    $tasksResponse->assertOk();
});

test('restricts kitchen staff from accessing guest front desk and hr modules', function () {
    $hotel = Hotel::first();

    $kitchenChef = User::create([
        'name' => 'Chef Tunde',
        'email' => 'tunde@hotelms.com',
        'password' => bcrypt('password'),
        'role' => RoleEnums::KitchenStaff->value,
        'current_hotel_id' => $hotel->id,
    ]);

    // Attempt to access front desk room board
    $fdResponse = $this->actingAs($kitchenChef)->get(route('frontdesk.rooms.index'));
    $fdResponse->assertRedirect(route('dashboard'));
    $fdResponse->assertSessionHas('error');

    // Attempt to access HR staff records
    $hrResponse = $this->actingAs($kitchenChef)->get(route('hr.employees.index'));
    $hrResponse->assertRedirect(route('dashboard'));
    $hrResponse->assertSessionHas('error');

    // But kitchen staff CAN access KDS
    $kdsResponse = $this->actingAs($kitchenChef)->get(route('kitchen.index'));
    $kdsResponse->assertOk();
});

test('restricts pos cashier from accessing hr and payroll', function () {
    $hotel = Hotel::first();

    $cashier = User::create([
        'name' => 'Bayo Cashier',
        'email' => 'bayo@hotelms.com',
        'password' => bcrypt('password'),
        'role' => RoleEnums::PosCashier->value,
        'current_hotel_id' => $hotel->id,
    ]);

    // Cashier blocked from HR
    $hrResponse = $this->actingAs($cashier)->get(route('hr.employees.index'));
    $hrResponse->assertRedirect(route('dashboard'));
    $hrResponse->assertSessionHas('error');

    // Cashier blocked from Payroll
    $payResponse = $this->actingAs($cashier)->get(route('payroll.runs.index'));
    $payResponse->assertRedirect(route('dashboard'));
    $payResponse->assertSessionHas('error');

    // Cashier CAN access POS
    $posResponse = $this->actingAs($cashier)->get(route('pos.index'));
    $posResponse->assertOk();
});

test('allows accountant to access payroll and financial reports but blocks front desk', function () {
    $hotel = Hotel::first();

    $accountant = User::create([
        'name' => 'Ngozi Accountant',
        'email' => 'ngozi@hotelms.com',
        'password' => bcrypt('password'),
        'role' => RoleEnums::Accountant->value,
        'current_hotel_id' => $hotel->id,
    ]);

    // Accountant CAN access Payroll & Reports
    $this->actingAs($accountant)->get(route('payroll.runs.index'))->assertOk();
    $this->actingAs($accountant)->get(route('reports.dailyRevenue'))->assertOk();
    $this->actingAs($accountant)->get(route('reports.expenses'))->assertOk();

    // Accountant blocked from Front Desk Room Board
    $this->actingAs($accountant)->get(route('frontdesk.rooms.index'))
        ->assertRedirect(route('dashboard'))
        ->assertSessionHas('error');
});

test('grants hotel manager and super administrator universal access across all modules', function () {
    $hotel = Hotel::first();

    $manager = User::create([
        'name' => 'General Manager',
        'email' => 'gm@hotelms.com',
        'password' => bcrypt('password'),
        'role' => RoleEnums::HotelManager->value,
        'current_hotel_id' => $hotel->id,
    ]);

    $this->actingAs($manager);

    // Front Desk
    $this->get(route('frontdesk.rooms.index'))->assertOk();
    // POS
    $this->get(route('pos.index'))->assertOk();
    // KDS
    $this->get(route('kitchen.index'))->assertOk();
    // Housekeeping
    $this->get(route('housekeeping.board'))->assertOk();
    // Inventory
    $this->get(route('inventory.stock.index'))->assertOk();
    // HR
    $this->get(route('hr.employees.index'))->assertOk();
    // Payroll
    $this->get(route('payroll.runs.index'))->assertOk();
    // Reports
    $this->get(route('reports.dailyRevenue'))->assertOk();
});

test('guarantees payment idempotency against duplicate submissions on network timeouts', function () {
    $hotel = Hotel::first();
    $admin = User::first();

    $guest = Guest::firstOrCreate(
        ['email' => 'idemtest@example.com'],
        ['first_name' => 'Idempotent', 'last_name' => 'Guest', 'phone' => '08099887766', 'hotel_id' => $hotel->id]
    );

    $folio = Folio::create([
        'hotel_id' => $hotel->id,
        'guest_id' => $guest->id,
        'folio_number' => 'FOL-IDEM-001',
        'status' => FolioStatusEnum::Open,
        'opened_at' => now(),
    ]);

    $action = app(RecordPaymentAction::class);

    $data = [
        'amount' => '50000.00',
        'method' => PaymentMethodEnum::CardTerminal,
        'reference' => 'STANBIC-POS-REF-9021',
        'received_by' => $admin->id,
    ];

    // First payment execution
    $payment1 = $action->execute($folio, $data);

    // Duplicate submission within 30 seconds (e.g. double click or connection retry)
    $payment2 = $action->execute($folio, $data);

    expect($payment1->id)->toBe($payment2->id);
    expect(Payment::where('folio_id', $folio->id)->count())->toBe(1);
});

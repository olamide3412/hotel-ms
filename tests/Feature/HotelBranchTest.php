<?php

use App\Enums\RoleEnums;
use App\Models\Hotel;
use App\Models\User;
use Database\Seeders\HotelSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(HotelSeeder::class);
});

test('restricts non-super-admins from accessing branch management', function () {
    $hotel = Hotel::first();

    $frontDesk = User::create([
        'name' => 'Tola FrontDesk',
        'email' => 'tola.fd@hotelms.com',
        'password' => bcrypt('password'),
        'role' => RoleEnums::FrontDesk->value,
        'current_hotel_id' => $hotel->id,
        'is_super_admin' => false,
    ]);

    $response = $this->actingAs($frontDesk)->get(route('admin.hotels.index'));
    $response->assertRedirect(route('dashboard'));
    $response->assertSessionHas('error');
});

test('allows super administrator to view branches list', function () {
    $superAdmin = User::where('email', 'admin@hotelms.com')->first();

    $response = $this->actingAs($superAdmin)->get(route('admin.hotels.index'));
    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->component('Admin/Hotels/Index')
        ->has('hotels.data')
        ->has('stats.total_branches')
    );
});

test('super administrator can register a new branch with Nigerian statutory taxes', function () {
    $superAdmin = User::where('email', 'admin@hotelms.com')->first();

    $payload = [
        'name' => 'Abuja Grand Suites & Resort',
        'slug' => 'abuja-grand-suites',
        'address' => 'Plot 555, Shehu Shagari Way, Central Area, Abuja',
        'phone' => '+234 9 461 2000',
        'email' => 'reservations.abj@hotelms.com',
        'tax_id' => 'TIN-90817263-0002',
        'currency_code' => 'NGN',
        'vat_rate_percent' => 7.5,
        'service_charge_rate_percent' => 10.0,
        'consumption_tax_rate_percent' => 0.0, // FCT has no consumption tax
        'invoice_prefix' => 'ABJ-INV-',
        'reservation_prefix' => 'ABJ-RES-',
        'timezone' => 'Africa/Lagos',
        'is_active' => true,
    ];

    $response = $this->actingAs($superAdmin)->post(route('admin.hotels.store'), $payload);

    $response->assertRedirect(route('admin.hotels.index'));
    $response->assertSessionHas('success');

    $this->assertDatabaseHas('hotels', [
        'name' => 'Abuja Grand Suites & Resort',
        'slug' => 'abuja-grand-suites',
        'vat_rate_bps' => 750,
        'service_charge_rate_bps' => 1000,
        'consumption_tax_rate_bps' => 0,
        'invoice_prefix' => 'ABJ-INV-',
        'reservation_prefix' => 'ABJ-RES-',
        'is_active' => true,
    ]);
});

test('super administrator can update branch details and tax rates', function () {
    $superAdmin = User::where('email', 'admin@hotelms.com')->first();
    $hotel = Hotel::first();

    $updatePayload = [
        'name' => 'Eko Grand Hotel & Ultra Suites',
        'slug' => 'eko-grand-hotel',
        'address' => 'Plot 1415, Adetokunbo Ademola Street, VI, Lagos',
        'phone' => '+234 1 277 8000',
        'email' => 'reservations@ekograndhotel.com',
        'tax_id' => 'TIN-10492837-0001',
        'currency_code' => 'NGN',
        'vat_rate_percent' => 7.5,
        'service_charge_rate_percent' => 10.0,
        'consumption_tax_rate_percent' => 5.0,
        'invoice_prefix' => 'EKO-INV-',
        'reservation_prefix' => 'EKO-RES-',
        'timezone' => 'Africa/Lagos',
        'is_active' => true,
    ];

    $response = $this->actingAs($superAdmin)->put(route('admin.hotels.update', $hotel->id), $updatePayload);

    $response->assertRedirect(route('admin.hotels.index'));
    $response->assertSessionHas('success');

    $hotel->refresh();
    expect($hotel->name)->toBe('Eko Grand Hotel & Ultra Suites');
});

test('super administrator can toggle active status of a branch', function () {
    $superAdmin = User::where('email', 'admin@hotelms.com')->first();

    $newHotel = Hotel::create([
        'name' => 'Port Harcourt Royal Hotel',
        'slug' => 'port-harcourt-royal',
        'vat_rate_bps' => 750,
        'service_charge_rate_bps' => 1000,
        'consumption_tax_rate_bps' => 0,
        'is_active' => true,
    ]);

    $response = $this->actingAs($superAdmin)->patch(route('admin.hotels.toggle-status', $newHotel->id));
    $response->assertRedirect();
    $response->assertSessionHas('success');

    $newHotel->refresh();
    expect($newHotel->is_active)->toBeFalse();
});

test('super administrator can switch active branch context', function () {
    $superAdmin = User::where('email', 'admin@hotelms.com')->first();

    $branch2 = Hotel::create([
        'name' => 'Calabar Marina Suites',
        'slug' => 'calabar-marina-suites',
        'vat_rate_bps' => 750,
        'service_charge_rate_bps' => 1000,
        'consumption_tax_rate_bps' => 0,
        'is_active' => true,
    ]);

    $response = $this->actingAs($superAdmin)->post(route('hotel.switch'), [
        'hotel_id' => $branch2->id,
    ]);

    $response->assertRedirect();
    $response->assertSessionHas('message');

    $superAdmin->refresh();
    expect($superAdmin->current_hotel_id)->toBe($branch2->id);
});

use App\Models\Department;
use App\Models\Employee;

test('creating a new branch auto-provisions default hospitality departments and payroll settings', function () {
    $superAdmin = User::where('email', 'admin@hotelms.com')->first();

    $payload = [
        'name' => 'Kano Royal Palace Hotel',
        'slug' => 'kano-royal-palace',
        'address' => 'Bompai Road, Kano',
        'phone' => '+234 64 630 100',
        'email' => 'kano@hotelms.com',
        'tax_id' => 'TIN-48291049-0003',
        'currency_code' => 'NGN',
        'vat_rate_percent' => 7.5,
        'service_charge_rate_percent' => 10.0,
        'consumption_tax_rate_percent' => 5.0,
        'invoice_prefix' => 'KAN-INV-',
        'reservation_prefix' => 'KAN-RES-',
        'timezone' => 'Africa/Lagos',
        'is_active' => true,
    ];

    $response = $this->actingAs($superAdmin)->post(route('admin.hotels.store'), $payload);
    $response->assertRedirect(route('admin.hotels.index'));

    $newHotel = Hotel::where('slug', 'kano-royal-palace')->first();
    expect($newHotel)->not->toBeNull();

    // Verify departments were auto-provisioned
    $departments = Department::withoutGlobalScope('hotel')->where('hotel_id', $newHotel->id)->get();
    expect($departments->count())->toBeGreaterThanOrEqual(6);
    expect($departments->pluck('name')->toArray())->toContain('Front Office', 'Food & Beverage', 'Housekeeping & Laundry');
});

test('super administrator can create and update a user staff account assigned to a branch', function () {
    $superAdmin = User::where('email', 'admin@hotelms.com')->first();
    $hotel = Hotel::create([
        'name' => 'Ibadan Heritage Inn',
        'slug' => 'ibadan-heritage-inn',
        'vat_rate_bps' => 750,
        'service_charge_rate_bps' => 1000,
        'consumption_tax_rate_bps' => 500,
        'is_active' => true,
    ]);

    // Create user assigned to branch
    $response = $this->actingAs($superAdmin)->post(route('admin.users.store'), [
        'name' => 'Amaka Johnson',
        'email' => 'amaka.j@hotelms.com',
        'password' => 'SecurePass123!',
        'password_confirmation' => 'SecurePass123!',
        'role' => RoleEnums::FrontDesk->value,
        'current_hotel_id' => $hotel->id,
        'status' => \App\Enums\StatusEnums::Enable->value,
    ]);

    $response->assertRedirect(route('admin.users.index'));

    $user = User::where('email', 'amaka.j@hotelms.com')->first();
    expect($user)->not->toBeNull();
    expect($user->current_hotel_id)->toBe($hotel->id);

    // Reassign user to another branch or central
    $secondHotel = Hotel::create([
        'name' => 'Enugu Coal City Hotel',
        'slug' => 'enugu-coal-city',
        'vat_rate_bps' => 750,
        'service_charge_rate_bps' => 1000,
        'consumption_tax_rate_bps' => 0,
        'is_active' => true,
    ]);

    $updateResponse = $this->actingAs($superAdmin)->put(route('admin.users.update', $user->id), [
        'name' => 'Amaka Johnson',
        'email' => 'amaka.j@hotelms.com',
        'role' => RoleEnums::FrontDesk->value,
        'current_hotel_id' => $secondHotel->id,
        'status' => \App\Enums\StatusEnums::Enable->value,
    ]);

    $updateResponse->assertRedirect(route('admin.users.index'));
    $user->refresh();
    expect($user->current_hotel_id)->toBe($secondHotel->id);
});

test('super administrator can onboard and reassign employee to a specific hotel branch', function () {
    $superAdmin = User::where('email', 'admin@hotelms.com')->first();
    $hotel = Hotel::create([
        'name' => 'Asaba Palm Resort',
        'slug' => 'asaba-palm-resort',
        'vat_rate_bps' => 750,
        'service_charge_rate_bps' => 1000,
        'consumption_tax_rate_bps' => 0,
        'is_active' => true,
    ]);

    $department = Department::withoutGlobalScope('hotel')->create([
        'hotel_id' => $hotel->id,
        'name' => 'Front Office',
    ]);

    // Onboard employee to branch
    $response = $this->actingAs($superAdmin)->post(route('hr.employees.store'), [
        'hotel_id' => $hotel->id,
        'department_id' => $department->id,
        'first_name' => 'Chinedu',
        'last_name' => 'Okafor',
        'phone' => '+234 803 123 4567',
        'email' => 'chinedu.o@asabapalm.com',
        'nin' => '12345678901',
        'bank_name' => 'Access Bank',
        'bank_account_number' => '0123456789',
        'employment_date' => '2026-02-01',
        'employment_status' => 'active',
        'job_title' => 'Concierge Specialist',
        'base_salary' => '175000.00',
    ]);

    $response->assertRedirect(route('hr.employees.index'));

    $employee = Employee::withoutGlobalScope('hotel')->where('email', 'chinedu.o@asabapalm.com')->first();
    expect($employee)->not->toBeNull();
    expect($employee->hotel_id)->toBe($hotel->id);
    expect($employee->department_id)->toBe($department->id);
    expect((string) $employee->base_salary)->toBe('175000.00');

    // Transfer/reassign employee to another branch
    $newBranch = Hotel::create([
        'name' => 'Warri Delta Suites',
        'slug' => 'warri-delta-suites',
        'vat_rate_bps' => 750,
        'service_charge_rate_bps' => 1000,
        'consumption_tax_rate_bps' => 0,
        'is_active' => true,
    ]);

    $newDept = Department::withoutGlobalScope('hotel')->create([
        'hotel_id' => $newBranch->id,
        'name' => 'Customer Care',
    ]);

    $updateResponse = $this->actingAs($superAdmin)->put(route('hr.employees.update', $employee->id), [
        'hotel_id' => $newBranch->id,
        'department_id' => $newDept->id,
        'first_name' => 'Chinedu',
        'last_name' => 'Okafor',
        'phone' => '+234 803 123 4567',
        'email' => 'chinedu.o@asabapalm.com',
        'nin' => '12345678901',
        'bank_name' => 'Access Bank',
        'bank_account_number' => '0123456789',
        'employment_date' => '2026-02-01',
        'employment_status' => 'active',
        'job_title' => 'Senior Concierge Specialist',
        'base_salary' => '195000.00',
    ]);

    $updateResponse->assertSessionHas('success');
    $employee->refresh();
    expect($employee->hotel_id)->toBe($newBranch->id);
    expect($employee->department_id)->toBe($newDept->id);
    expect((string) $employee->base_salary)->toBe('195000.00');
});

<?php

use App\Enums\ReservationSourceEnum;
use App\Enums\ReservationStatusEnum;
use App\Models\Guest;
use App\Models\Hotel;
use App\Models\Log;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\PosOrder;
use App\Models\PosOutlet;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('strictly isolates rooms, reservations, logs, dashboard metrics, staff users, and POS items between Branch A and Branch B', function () {
    (new RolePermissionSeeder())->run();

    // Grant admin.users to the 'administrator' role to prove even branch admins with user-management permission stay isolated to their own branch
    $adminRole = \App\Models\Role::where('slug', 'administrator')->firstOrFail();
    $usersPerm = \App\Models\Permission::where('name', 'admin.users')->firstOrFail();
    $adminRole->permissions()->syncWithoutDetaching([$usersPerm->id]);

    $branchA = Hotel::create([
        'name' => 'Lagos Branch',
        'slug' => 'lagos-branch',
        'is_active' => true,
    ]);

    $branchB = Hotel::create([
        'name' => 'Abuja Branch',
        'slug' => 'abuja-branch',
        'is_active' => true,
    ]);

    // Staff for each branch
    $adminA = User::factory()->create(['role' => 'administrator', 'current_hotel_id' => $branchA->id, 'status' => 'enable']);
    $staffA2 = User::factory()->create(['role' => 'front desk', 'current_hotel_id' => $branchA->id, 'status' => 'enable']);
    $adminB = User::factory()->create(['role' => 'administrator', 'current_hotel_id' => $branchB->id, 'status' => 'enable']);
    $superAdmin = User::factory()->create(['role' => 'super administrator', 'current_hotel_id' => $branchA->id, 'status' => 'enable']);

    // Rooms & Reservations in Branch A
    $rtA = RoomType::create(['hotel_id' => $branchA->id, 'name' => 'Lagos Deluxe', 'slug' => 'lagos-deluxe', 'base_rate' => 50000, 'max_occupancy' => 2, 'is_active' => true]);
    $roomA = Room::create(['hotel_id' => $branchA->id, 'room_type_id' => $rtA->id, 'room_number' => 'A101', 'floor' => '1', 'status' => 'available']);
    $guestA = Guest::create(['hotel_id' => $branchA->id, 'first_name' => 'Lagos', 'last_name' => 'Guest', 'email' => 'lagos@example.com', 'phone' => '+2348011110000']);
    $resA = Reservation::create([
        'hotel_id' => $branchA->id,
        'guest_id' => $guestA->id,
        'room_type_id' => $rtA->id,
        'room_id' => $roomA->id,
        'reservation_number' => 'RES-LAGOS-01',
        'arrival_date' => Carbon::today()->toDateString(),
        'departure_date' => Carbon::today()->addDays(2)->toDateString(),
        'adults' => 1,
        'children' => 0,
        'status' => ReservationStatusEnum::Confirmed->value,
        'source' => ReservationSourceEnum::WalkIn->value,
        'rate_applied' => 50000,
    ]);

    // Rooms in Branch B
    $rtB = RoomType::create(['hotel_id' => $branchB->id, 'name' => 'Abuja Suite', 'slug' => 'abuja-suite', 'base_rate' => 80000, 'max_occupancy' => 2, 'is_active' => true]);
    $roomB = Room::create(['hotel_id' => $branchB->id, 'room_type_id' => $rtB->id, 'room_number' => 'B201', 'floor' => '2', 'status' => 'available']);

    // Activity Logs for each branch
    Log::create(['hotel_id' => $branchA->id, 'user_id' => $adminA->id, 'log' => 'SECRET_LAGOS_ACTIVITY']);
    Log::create(['hotel_id' => $branchB->id, 'user_id' => $adminB->id, 'log' => 'ABUJA_ONLY_ACTIVITY']);

    // POS Outlets & Menu Items for each branch
    $outletA = PosOutlet::create(['hotel_id' => $branchA->id, 'name' => 'Lagos Bar', 'type' => 'bar', 'is_active' => true]);
    $catA = MenuCategory::create(['pos_outlet_id' => $outletA->id, 'name' => 'Lagos Drinks', 'is_active' => true]);
    $itemA = MenuItem::create(['menu_category_id' => $catA->id, 'name' => 'Lagos Chapman', 'price' => 3000, 'is_available' => true]);

    $outletB = PosOutlet::create(['hotel_id' => $branchB->id, 'name' => 'Abuja Lounge', 'type' => 'restaurant', 'is_active' => true]);
    $orderB = PosOrder::create([
        'hotel_id' => $branchB->id,
        'pos_outlet_id' => $outletB->id,
        'order_number' => 'POS-ABJ-001',
        'status' => 'open',
        'opened_by' => $adminB->id,
        'opened_at' => now(),
    ]);

    // 1. Branch B Dashboard only sees Branch B rooms (1), Branch B staff (1), and Branch B logs (1)
    $this->actingAs($adminB)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('metrics.totalRooms', 1)
            ->where('metrics.totalStaff', 1)
            ->has('recentLogs', 1)
            ->where('recentLogs.0.log', 'ABUJA_ONLY_ACTIVITY')
            ->has('recentReservations', 0)
        );

    // 2. Branch B Activity Logs never leak Branch A logs
    $this->actingAs($adminB)
        ->get('/logs')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('logs.data', 1)
            ->where('logs.data.0.log', 'ABUJA_ONLY_ACTIVITY')
        );

    // 3. Branch B Admin on /admin/users sees ONLY Branch B staff (1) and gets 403 trying to delete Branch A staff
    $this->actingAs($adminB)
        ->get(route('admin.users.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('stats.total', 1)
            ->has('users.data', 1)
        );

    $this->actingAs($adminB)
        ->delete(route('admin.users.destroy', $staffA2->id))
        ->assertForbidden();

    // 4. Branch B Admin trying to open Branch A's reservation gets 404
    $this->actingAs($adminB)
        ->get(route('frontdesk.reservations.show', $resA->id))
        ->assertNotFound();

    // 5. Branch B POS trying to add Branch A's menu item to a Branch B order gets 404
    $this->actingAs($adminB)
        ->post(route('pos.orders.items.add', $orderB->id), [
            'menu_item_id' => $itemA->id,
            'quantity' => 1,
        ])
        ->assertNotFound();

    // 6. Super Admin still sees all branches' users on /admin/users (4 users total)
    $this->actingAs($superAdmin)
        ->get(route('admin.users.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('stats.total', 4)
        );
});

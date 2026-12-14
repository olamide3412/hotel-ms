<?php

use App\Models\Hotel;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->hotel = Hotel::create([
        'name' => 'RBAC Test Hotel',
        'slug' => 'rbac-test-hotel',
        'currency_code' => 'NGN',
        'is_active' => true,
    ]);
});

test('super admin can view, create, customize, and delete custom roles', function () {
    $admin = User::factory()->create([
        'role' => 'super administrator',
        'is_super_admin' => true,
        'current_hotel_id' => $this->hotel->id,
    ]);

    // 1. View Roles & Permissions page
    $this->actingAs($admin)
        ->get(route('admin.roles.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Roles/Index')
            ->has('roles')
            ->has('permissionModules')
            ->has('defaultRoleTemplates')
        );

    // 2. Create custom role 'Night Auditor'
    $this->actingAs($admin)
        ->post(route('admin.roles.store'), [
            'name' => 'Night Auditor',
            'description' => 'Handles nightly revenue verification.',
            'permissions' => ['dashboard.view', 'reports.daily_revenue'],
        ])
        ->assertRedirect()
        ->assertSessionHas('success');

    $nightAuditorRole = Role::where('slug', 'night auditor')->first();
    expect($nightAuditorRole)->not->toBeNull();
    expect($nightAuditorRole->permissions()->pluck('name')->all())
        ->toEqualCanonicalizing(['dashboard.view', 'reports.daily_revenue']);

    // 3. Assign Night Auditor to a staff user and verify live permission enforcement
    $auditor = User::factory()->create([
        'role' => 'night auditor',
        'is_super_admin' => false,
        'current_hotel_id' => $this->hotel->id,
    ]);

    expect($auditor->hasPermission('reports.daily_revenue'))->toBeTrue();
    expect($auditor->hasPermission('inventory.stock'))->toBeFalse();

    // Allowed route
    $this->actingAs($auditor)
        ->get(route('reports.dailyRevenue'))
        ->assertOk();

    // Denied route (redirects to dashboard with error)
    $this->actingAs($auditor)
        ->get(route('inventory.stock.index'))
        ->assertRedirect(route('dashboard'))
        ->assertSessionHas('error');

    // 4. Cannot delete role while staff member holds it
    $this->actingAs($admin)
        ->delete(route('admin.roles.destroy', $nightAuditorRole))
        ->assertRedirect()
        ->assertSessionHas('error');

    // Reassign staff, then delete succeeds
    $auditor->update(['role' => 'staff']);
    $this->actingAs($admin)
        ->delete(route('admin.roles.destroy', $nightAuditorRole))
        ->assertRedirect()
        ->assertSessionHas('success');

    expect(Role::where('slug', 'night auditor')->exists())->toBeFalse();
});

test('customizing an existing role immediately updates its backend access', function () {
    $admin = User::factory()->create([
        'role' => 'super administrator',
        'is_super_admin' => true,
        'current_hotel_id' => $this->hotel->id,
    ]);

    $frontDeskUser = User::factory()->create([
        'role' => 'front desk',
        'is_super_admin' => false,
        'current_hotel_id' => $this->hotel->id,
    ]);

    $frontDeskRole = Role::where('slug', 'front desk')->firstOrFail();

    // Initially front desk cannot access daily revenue reports
    $this->actingAs($frontDeskUser)
        ->get(route('reports.dailyRevenue'))
        ->assertRedirect(route('dashboard'));

    // Grant reports.daily_revenue and remove pos.access from Front Desk
    $this->actingAs($admin)
        ->put(route('admin.roles.update', $frontDeskRole), [
            'name' => 'Front Desk',
            'permissions' => ['dashboard.view', 'frontdesk.room_board', 'reports.daily_revenue'],
        ])
        ->assertRedirect()
        ->assertSessionHas('success');

    // Now Front Desk CAN view Daily Revenue and CANNOT access POS
    $this->actingAs($frontDeskUser)
        ->get(route('reports.dailyRevenue'))
        ->assertOk();

    $this->actingAs($frontDeskUser)
        ->get(route('pos.index'))
        ->assertRedirect(route('dashboard'))
        ->assertSessionHas('error');
});

test('staff without admin.roles permission cannot access roles management', function () {
    $staff = User::factory()->create([
        'role' => 'front desk',
        'is_super_admin' => false,
        'current_hotel_id' => $this->hotel->id,
    ]);

    $this->actingAs($staff)
        ->get(route('admin.roles.index'))
        ->assertRedirect(route('dashboard'))
        ->assertSessionHas('error');
});

test('granular per-route permissions isolate sub-modules within the same department', function () {
    $guestOnlyRole = Role::create([
        'name' => 'Guest Clerk',
        'slug' => 'guest clerk',
        'is_system' => false,
    ]);
    $guestOnlyRole->syncPermissions(['dashboard.view', 'guests.manage', 'pos.access']);

    $clerk = User::factory()->create([
        'role' => 'guest clerk',
        'is_super_admin' => false,
        'current_hotel_id' => $this->hotel->id,
    ]);

    // Granted sub-modules work
    $this->actingAs($clerk)->get(route('frontdesk.guests.index'))->assertOk();
    $this->actingAs($clerk)->get(route('pos.index'))->assertOk();

    // Unchecked sibling sub-modules in the same department are blocked
    $this->actingAs($clerk)->get(route('frontdesk.rooms.index'))->assertRedirect(route('dashboard'));
    $this->actingAs($clerk)->get(route('frontdesk.room-types.index'))->assertRedirect(route('dashboard'));
    $this->actingAs($clerk)->get(route('pos.menu.index'))->assertRedirect(route('dashboard'));
    $this->actingAs($clerk)->get(route('log.index'))->assertRedirect(route('dashboard'));
    $this->actingAs($clerk)->get(route('admin.settings.index'))->assertRedirect(route('dashboard'));
});

test('rooms.override_status permission restricts occupied and out_of_service manual overrides', function () {
    $roomType = \App\Models\RoomType::create([
        'hotel_id' => $this->hotel->id,
        'name' => 'Standard',
        'slug' => 'standard-override',
        'base_rate' => 30000,
        'max_occupancy' => 2,
        'is_active' => true,
    ]);

    $availableRoom = \App\Models\Room::create([
        'hotel_id' => $this->hotel->id,
        'room_type_id' => $roomType->id,
        'room_number' => '501',
        'floor' => '5',
        'status' => 'available',
    ]);

    $occupiedRoom = \App\Models\Room::create([
        'hotel_id' => $this->hotel->id,
        'room_type_id' => $roomType->id,
        'room_number' => '502',
        'floor' => '5',
        'status' => 'occupied',
    ]);

    $frontDesk = User::factory()->create([
        'role' => 'front desk',
        'is_super_admin' => false,
        'current_hotel_id' => $this->hotel->id,
    ]);

    // Front Desk can set cleaning/dirty/maintenance/available
    $this->actingAs($frontDesk)
        ->patch(route('frontdesk.rooms.update-status', $availableRoom), ['status' => 'cleaning'])
        ->assertRedirect()
        ->assertSessionHas('message');
    expect($availableRoom->fresh()->status->value)->toBe('cleaning');

    // Front Desk CANNOT manually set occupied or out_of_service
    $this->actingAs($frontDesk)
        ->patch(route('frontdesk.rooms.update-status', $availableRoom), ['status' => 'out_of_service'])
        ->assertRedirect()
        ->assertSessionHas('error');
    expect($availableRoom->fresh()->status->value)->toBe('cleaning');

    // Front Desk CANNOT manually override an occupied room
    $this->actingAs($frontDesk)
        ->patch(route('frontdesk.rooms.update-status', $occupiedRoom), ['status' => 'available'])
        ->assertRedirect()
        ->assertSessionHas('error');
    expect($occupiedRoom->fresh()->status->value)->toBe('occupied');

    // Grant rooms.override_status to Front Desk -> now both overrides succeed
    $frontDeskRole = Role::where('slug', 'front desk')->firstOrFail();
    $perms = $frontDeskRole->permissions()->pluck('name')->all();
    $perms[] = 'rooms.override_status';
    $frontDeskRole->syncPermissions($perms);

    $this->actingAs($frontDesk)
        ->patch(route('frontdesk.rooms.update-status', $availableRoom), ['status' => 'out_of_service'])
        ->assertRedirect()
        ->assertSessionHas('message');
    expect($availableRoom->fresh()->status->value)->toBe('out_of_service');

    $this->actingAs($frontDesk)
        ->patch(route('frontdesk.rooms.update-status', $occupiedRoom), ['status' => 'available'])
        ->assertRedirect()
        ->assertSessionHas('message');
    expect($occupiedRoom->fresh()->status->value)->toBe('available');
});

test('front desk has read-only access to room types and standard rates by default', function () {
    $roomType = \App\Models\RoomType::create([
        'hotel_id' => $this->hotel->id,
        'name' => 'Deluxe Room',
        'slug' => 'deluxe-readonly-test',
        'base_rate' => 55000,
        'max_occupancy' => 2,
        'is_active' => true,
    ]);

    $frontDesk = User::factory()->create([
        'role' => 'front desk',
        'is_super_admin' => false,
        'current_hotel_id' => $this->hotel->id,
    ]);

    // Front Desk CAN view Room Types & Standard Rates
    $this->actingAs($frontDesk)
        ->get(route('frontdesk.room-types.index'))
        ->assertStatus(200);

    // Front Desk CANNOT create a Room Type
    $this->actingAs($frontDesk)
        ->post(route('frontdesk.room-types.store'), [
            'name' => 'Unauthorized Suite',
            'base_rate' => 10000,
            'max_occupancy' => 2,
        ])
        ->assertRedirect(route('dashboard'))
        ->assertSessionHas('error');

    expect(\App\Models\RoomType::where('name', 'Unauthorized Suite')->exists())->toBeFalse();

    // Front Desk CANNOT edit an existing Room Type's rate
    $this->actingAs($frontDesk)
        ->put(route('frontdesk.room-types.update', $roomType), [
            'name' => 'Deluxe Room',
            'base_rate' => 1000,
            'max_occupancy' => 2,
        ])
        ->assertRedirect(route('dashboard'))
        ->assertSessionHas('error');

    expect((float) $roomType->fresh()->base_rate)->toBe(55000.0);
});

test('front desk cannot void folio charges without folio.void_charges permission', function () {
    $guest = \App\Models\Guest::create([
        'hotel_id' => $this->hotel->id,
        'first_name' => 'Void',
        'last_name' => 'Test',
        'phone' => '+2348099988877',
    ]);

    $folio = \App\Models\Folio::create([
        'hotel_id' => $this->hotel->id,
        'guest_id' => $guest->id,
        'folio_number' => 'FOL-VOID-TEST',
        'status' => 'open',
        'opened_at' => now(),
    ]);

    $item = \App\Models\FolioItem::create([
        'folio_id' => $folio->id,
        'source_type' => 'misc',
        'description' => 'Laundry Charge',
        'quantity' => 1,
        'unit_price' => 5000,
        'amount' => 5000,
        'is_void' => false,
    ]);

    $frontDesk = User::factory()->create([
        'role' => 'front desk',
        'is_super_admin' => false,
        'current_hotel_id' => $this->hotel->id,
    ]);

    // Front Desk is blocked by default
    $this->actingAs($frontDesk)
        ->post(route('billing.folios.items.void', [$folio->id, $item->id]), [
            'reason' => 'Trying to void without permission',
        ])
        ->assertRedirect(route('dashboard'))
        ->assertSessionHas('error');

    expect($item->fresh()->is_void)->toBeFalse();

    // Grant folio.void_charges -> now succeeds
    $frontDeskRole = Role::where('slug', 'front desk')->firstOrFail();
    $perms = $frontDeskRole->permissions()->pluck('name')->all();
    $perms[] = 'folio.void_charges';
    $frontDeskRole->syncPermissions($perms);

    $this->actingAs($frontDesk)
        ->post(route('billing.folios.items.void', [$folio->id, $item->id]), [
            'reason' => 'Authorized void',
        ])
        ->assertRedirect();

    expect($item->fresh()->is_void)->toBeTrue();
});

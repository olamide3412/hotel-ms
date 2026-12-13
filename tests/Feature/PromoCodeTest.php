<?php

use App\Models\Hotel;
use App\Models\PromoCode;
use App\Models\RoomType;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

test('admin can manage promo codes with 10-per-page pagination, room-type scope, and on/off status toggle', function () {
    $this->seed(RolePermissionSeeder::class);

    $hotel = Hotel::create([
        'name' => 'Promo Test Hotel',
        'slug' => 'promo-test-hotel',
        'currency_code' => 'NGN',
        'is_active' => true,
    ]);

    $roomType = RoomType::create([
        'hotel_id' => $hotel->id,
        'name' => 'Royal Suite',
        'slug' => 'royal-suite',
        'base_rate' => 90000,
        'max_occupancy' => 2,
        'is_active' => true,
    ]);

    $admin = User::factory()->create([
        'role' => 'super administrator',
        'is_super_admin' => true,
        'current_hotel_id' => $hotel->id,
    ]);

    // Seed 12 promo codes to test 10-per-page pagination
    for ($i = 1; $i <= 12; $i++) {
        PromoCode::create([
            'hotel_id' => $hotel->id,
            'code' => "CODE{$i}",
            'discount_type' => 'percent',
            'discount_value' => 10,
            'min_order_amount' => 0,
            'is_active' => true,
        ]);
    }

    $this->actingAs($admin)
        ->get(route('admin.promo-codes.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Admin/PromoCodes/Index')
            ->has('promoCodes.data', 10)
            ->where('promoCodes.per_page', 10)
            ->where('stats.total', 12)
        );

    // Create a room-type-specific promo code
    $this->actingAs($admin)
        ->post(route('admin.promo-codes.store'), [
            'code' => 'ROYAL15',
            'room_type_id' => $roomType->id,
            'discount_type' => 'percent',
            'discount_value' => 15,
            'min_order_amount' => 50000,
            'is_active' => true,
        ])
        ->assertRedirect()
        ->assertSessionHas('success');

    $promo = PromoCode::where('code', 'ROYAL15')->firstOrFail();
    expect($promo->room_type_id)->toBe($roomType->id);
    expect($promo->is_active)->toBeTrue();

    // Toggle status OFF
    $this->actingAs($admin)
        ->patch(route('admin.promo-codes.toggle-status', $promo))
        ->assertRedirect()
        ->assertSessionHas('success');

    expect($promo->fresh()->is_active)->toBeFalse();

    // Toggle status back ON
    $this->actingAs($admin)
        ->patch(route('admin.promo-codes.toggle-status', $promo))
        ->assertRedirect();

    expect($promo->fresh()->is_active)->toBeTrue();

    // Delete promo code
    $this->actingAs($admin)
        ->delete(route('admin.promo-codes.destroy', $promo))
        ->assertRedirect()
        ->assertSessionHas('success');

    expect(PromoCode::where('code', 'ROYAL15')->exists())->toBeFalse();
});

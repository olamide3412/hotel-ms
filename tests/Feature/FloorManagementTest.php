<?php

use App\Enums\RoomStatusEnum;
use App\Models\Floor;
use App\Models\Hotel;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('manages branch-scoped floors, links rooms via floor_id, syncs renames, and blocks deleting occupied floors', function () {
    (new RolePermissionSeeder())->run();

    $hotel = Hotel::create([
        'name' => 'Floor Test Hotel',
        'slug' => 'floor-test-hotel',
        'is_active' => true,
    ]);

    $otherHotel = Hotel::create([
        'name' => 'Other Branch Hotel',
        'slug' => 'other-branch-hotel',
        'is_active' => true,
    ]);

    $manager = User::factory()->create([
        'role' => 'hotel manager',
        'current_hotel_id' => $hotel->id,
        'status' => 'active',
    ]);

    $roomType = RoomType::create([
        'hotel_id' => $hotel->id,
        'name' => 'Standard Room',
        'slug' => 'standard-room',
        'base_rate' => 45000,
        'max_occupancy' => 2,
        'is_active' => true,
    ]);

    // 1. Create a floor
    $this->actingAs($manager)
        ->post(route('frontdesk.floors.store'), [
            'name' => 'Ground Floor',
            'sort_order' => 0,
        ])
        ->assertRedirect()
        ->assertSessionHas('message');

    $floor = Floor::withoutGlobalScopes()->where('hotel_id', $hotel->id)->where('name', 'Ground Floor')->firstOrFail();

    // 2. Create a room selecting that floor_id -> rooms.floor stays synced
    $this->actingAs($manager)
        ->post(route('frontdesk.rooms.store'), [
            'room_type_id' => $roomType->id,
            'room_number' => 'G01',
            'floor_id' => $floor->id,
            'status' => RoomStatusEnum::Available->value,
        ])
        ->assertRedirect()
        ->assertSessionHas('message');

    $room = Room::withoutGlobalScopes()->where('hotel_id', $hotel->id)->where('room_number', 'G01')->firstOrFail();
    expect($room->floor_id)->toBe($floor->id);
    expect($room->floor)->toBe('Ground Floor');

    // 3. Rename the floor -> assigned rooms.floor automatically updates
    $this->actingAs($manager)
        ->put(route('frontdesk.floors.update', $floor->id), [
            'name' => 'Ground Wing',
            'sort_order' => 0,
        ])
        ->assertRedirect()
        ->assertSessionHas('message');

    expect($room->fresh()->floor)->toBe('Ground Wing');

    // 4. Deleting a floor with assigned rooms is blocked
    $this->actingAs($manager)
        ->delete(route('frontdesk.floors.destroy', $floor->id))
        ->assertSessionHas('error');

    expect(Floor::withoutGlobalScopes()->where('id', $floor->id)->exists())->toBeTrue();

    // 5. Creating an empty floor and deleting it succeeds
    $emptyFloor = Floor::create([
        'hotel_id' => $hotel->id,
        'name' => 'Rooftop Wing',
        'sort_order' => 9,
        'is_active' => true,
    ]);

    $this->actingAs($manager)
        ->delete(route('frontdesk.floors.destroy', $emptyFloor->id))
        ->assertSessionHas('message');

    expect(Floor::withoutGlobalScopes()->where('id', $emptyFloor->id)->exists())->toBeFalse();

    // 6. Cross-branch floor_id is rejected by validation
    $otherFloor = Floor::create([
        'hotel_id' => $otherHotel->id,
        'name' => 'Other Branch Floor',
        'sort_order' => 1,
        'is_active' => true,
    ]);

    $this->actingAs($manager)
        ->post(route('frontdesk.rooms.store'), [
            'room_type_id' => $roomType->id,
            'room_number' => 'G02',
            'floor_id' => $otherFloor->id,
            'status' => RoomStatusEnum::Available->value,
        ])
        ->assertSessionHasErrors('floor_id');
});

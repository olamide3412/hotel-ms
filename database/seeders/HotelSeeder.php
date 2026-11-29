<?php

namespace Database\Seeders;

use App\Enums\GuestIdTypeEnum;
use App\Enums\HousekeepingPriorityEnum;
use App\Enums\HousekeepingTaskStatusEnum;
use App\Enums\HousekeepingTaskTypeEnum;
use App\Enums\ReservationSourceEnum;
use App\Enums\ReservationStatusEnum;
use App\Enums\RoleEnums;
use App\Enums\RoomStatusEnum;
use App\Enums\StatusEnums;
use App\Models\Guest;
use App\Models\Hotel;
use App\Models\HousekeepingTask;
use App\Models\Reservation;
use App\Models\ReservationStatusHistory;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class HotelSeeder extends Seeder
{
    public function run(): void
    {
        // 1. Create Demo Hotel
        $hotel = Hotel::firstOrCreate(
            ['slug' => 'eko-grand-hotel'],
            [
                'name' => 'Eko Grand Hotel & Suites',
                'address' => 'Plot 1415, Adetokunbo Ademola Street, Victoria Island, Lagos, Nigeria',
                'phone' => '+234 1 277 8000',
                'email' => 'reservations@ekograndhotel.com',
                'tax_id' => 'TIN-10492837-0001',
                'currency_code' => 'NGN',
                'vat_rate_bps' => 750, // 7.5%
                'service_charge_rate_bps' => 1000, // 10%
                'consumption_tax_rate_bps' => 500, // 5% Lagos State Consumption Tax
                'invoice_prefix' => 'EKO-INV-',
                'reservation_prefix' => 'EKO-RES-',
                'timezone' => 'Africa/Lagos',
                'is_active' => true,
            ]
        );

        // 2. Create Users
        $superAdmin = User::firstOrCreate(
            ['email' => 'admin@hotelms.com'],
            [
                'name' => 'Oluwafemi Admin',
                'phone' => '+2348030001111',
                'password' => Hash::make('password'),
                'role' => RoleEnums::SuperAdministrator->value,
                'status' => StatusEnums::Enable->value,
                'current_hotel_id' => $hotel->id,
                'is_super_admin' => true,
            ]
        );
        $superAdmin->update(['current_hotel_id' => $hotel->id, 'is_super_admin' => true]);

        User::firstOrCreate(
            ['email' => 'frontdesk@ekograndhotel.com'],
            [
                'name' => 'Chioma Eze',
                'phone' => '+2348020002222',
                'password' => Hash::make('password'),
                'role' => RoleEnums::FrontDesk->value,
                'status' => StatusEnums::Enable->value,
                'current_hotel_id' => $hotel->id,
                'is_super_admin' => false,
            ]
        );

        $housekeeper = User::firstOrCreate(
            ['email' => 'housekeeper@ekograndhotel.com'],
            [
                'name' => 'Blessing Okon',
                'phone' => '+2348020003333',
                'password' => Hash::make('password'),
                'role' => RoleEnums::Housekeeper->value,
                'status' => StatusEnums::Enable->value,
                'current_hotel_id' => $hotel->id,
                'is_super_admin' => false,
            ]
        );

        // 3. Create Room Types
        $standard = RoomType::firstOrCreate(
            ['hotel_id' => $hotel->id, 'slug' => 'standard-room'],
            [
                'name' => 'Standard Room',
                'description' => 'Comfortable and elegantly appointed room with modern amenities for business and leisure travelers.',
                'base_rate' => 35000.00, // ₦35,000
                'max_occupancy' => 2,
                'amenities' => ['Air Conditioning', 'High-Speed Wi-Fi', 'Flat Screen TV', 'Ensuite Bathroom', 'Work Desk'],
                'is_active' => true,
            ]
        );

        $deluxe = RoomType::firstOrCreate(
            ['hotel_id' => $hotel->id, 'slug' => 'deluxe-room'],
            [
                'name' => 'Deluxe Room',
                'description' => 'Spacious room featuring a plush king-size bed, private city view balcony, and complimentary breakfast.',
                'base_rate' => 55000.00, // ₦55,000
                'max_occupancy' => 2,
                'amenities' => ['King Size Bed', 'Air Conditioning', 'Free Breakfast', 'Smart TV', 'Mini Bar', 'City View Balcony'],
                'is_active' => true,
            ]
        );

        $suite = RoomType::firstOrCreate(
            ['hotel_id' => $hotel->id, 'slug' => 'executive-suite'],
            [
                'name' => 'Executive Suite',
                'description' => 'Lavish suite featuring a separate living parlor, master bedroom, jacuzzi bath, and executive lounge access.',
                'base_rate' => 95000.00, // ₦95,000
                'max_occupancy' => 3,
                'amenities' => ['Separate Living Room', 'King Bed', 'Jacuzzi Bath', 'Espresso Machine', 'Executive Lounge Access'],
                'is_active' => true,
            ]
        );

        $presidential = RoomType::firstOrCreate(
            ['hotel_id' => $hotel->id, 'slug' => 'presidential-suite'],
            [
                'name' => 'Presidential Penthouse Suite',
                'description' => 'Ultimate opulence with panoramic Atlantic Ocean views, private boardroom, dining for 8, and dedicated butler.',
                'base_rate' => 250000.00, // ₦250,000
                'max_occupancy' => 4,
                'amenities' => ['Panoramic Ocean View', 'Private Butler Service', 'Dining Room', 'Boardroom Table', 'Master Jacuzzi'],
                'is_active' => true,
            ]
        );

        // 4. Create Rooms
        $roomList = [
            // Floor 1
            ['room_number' => '101', 'floor' => '1', 'type' => $standard, 'status' => RoomStatusEnum::Available],
            ['room_number' => '102', 'floor' => '1', 'type' => $standard, 'status' => RoomStatusEnum::Dirty],
            ['room_number' => '103', 'floor' => '1', 'type' => $standard, 'status' => RoomStatusEnum::Available],
            ['room_number' => '104', 'floor' => '1', 'type' => $deluxe,   'status' => RoomStatusEnum::Occupied],
            ['room_number' => '105', 'floor' => '1', 'type' => $deluxe,   'status' => RoomStatusEnum::Available],

            // Floor 2
            ['room_number' => '201', 'floor' => '2', 'type' => $standard, 'status' => RoomStatusEnum::Available],
            ['room_number' => '202', 'floor' => '2', 'type' => $standard, 'status' => RoomStatusEnum::Cleaning],
            ['room_number' => '203', 'floor' => '2', 'type' => $deluxe,   'status' => RoomStatusEnum::Available],
            ['room_number' => '204', 'floor' => '2', 'type' => $deluxe,   'status' => RoomStatusEnum::Available],
            ['room_number' => '205', 'floor' => '2', 'type' => $suite,    'status' => RoomStatusEnum::Available],

            // Floor 3
            ['room_number' => '301', 'floor' => '3', 'type' => $deluxe,   'status' => RoomStatusEnum::Available],
            ['room_number' => '302', 'floor' => '3', 'type' => $deluxe,   'status' => RoomStatusEnum::Maintenance],
            ['room_number' => '303', 'floor' => '3', 'type' => $suite,    'status' => RoomStatusEnum::Available],
            ['room_number' => '304', 'floor' => '3', 'type' => $suite,    'status' => RoomStatusEnum::Available],
            ['room_number' => '305', 'floor' => '3', 'type' => $presidential, 'status' => RoomStatusEnum::Available],

            // Floor 4
            ['room_number' => '401', 'floor' => '4', 'type' => $suite,    'status' => RoomStatusEnum::Available],
            ['room_number' => '402', 'floor' => '4', 'type' => $presidential, 'status' => RoomStatusEnum::Available],
        ];

        $createdRooms = [];
        foreach ($roomList as $r) {
            $createdRooms[$r['room_number']] = Room::firstOrCreate(
                ['hotel_id' => $hotel->id, 'room_number' => $r['room_number']],
                [
                    'room_type_id' => $r['type']->id,
                    'floor' => $r['floor'],
                    'status' => $r['status']->value,
                    'notes' => $r['status'] === RoomStatusEnum::Maintenance ? 'AC servicing scheduled' : null,
                ]
            );
        }

        // 5. Create Guests
        $guest1 = Guest::firstOrCreate(
            ['hotel_id' => $hotel->id, 'phone' => '+2348031234567'],
            [
                'first_name' => 'Babatunde',
                'last_name' => 'Fashola',
                'email' => 'tunde.fashola@example.ng',
                'id_type' => GuestIdTypeEnum::NIN->value,
                'id_number' => '10293847561',
                'address' => 'Surulere, Lagos',
                'nationality' => 'Nigerian',
                'state_of_origin' => 'Lagos',
                'notes' => 'VIP corporate executive. Prefers top floor rooms.',
            ]
        );

        $guest2 = Guest::firstOrCreate(
            ['hotel_id' => $hotel->id, 'phone' => '+2348029876543'],
            [
                'first_name' => 'Ngozi',
                'last_name' => 'Okonjo',
                'email' => 'ngozi.okonjo@example.ng',
                'id_type' => GuestIdTypeEnum::Passport->value,
                'id_number' => 'A10928374',
                'address' => 'Maitama, Abuja',
                'nationality' => 'Nigerian',
                'state_of_origin' => 'Delta',
            ]
        );

        $guest3 = Guest::firstOrCreate(
            ['hotel_id' => $hotel->id, 'phone' => '+2348055551234'],
            [
                'first_name' => 'Emeka',
                'last_name' => 'Okafor',
                'email' => 'emeka.okafor@example.ng',
                'id_type' => GuestIdTypeEnum::DriversLicense->value,
                'id_number' => 'DL-90812-LG',
                'address' => 'Lekki Phase 1, Lagos',
                'nationality' => 'Nigerian',
                'state_of_origin' => 'Anambra',
            ]
        );

        // 6. Create Seed Reservations
        // Checked In Reservation for Room 104
        $res1 = Reservation::firstOrCreate(
            ['reservation_number' => 'EKO-RES-DEMO-001'],
            [
                'hotel_id' => $hotel->id,
                'guest_id' => $guest1->id,
                'room_type_id' => $deluxe->id,
                'room_id' => $createdRooms['104']->id,
                'status' => ReservationStatusEnum::CheckedIn->value,
                'source' => ReservationSourceEnum::WalkIn->value,
                'arrival_date' => Carbon::today()->format('Y-m-d'),
                'departure_date' => Carbon::tomorrow()->addDays(2)->format('Y-m-d'),
                'actual_check_in_at' => Carbon::now()->subHours(3),
                'adults' => 2,
                'children' => 0,
                'rate_applied' => $deluxe->base_rate,
                'deposit_required' => 55000.00,
                'special_requests' => 'Late checkout requested.',
                'created_by' => $superAdmin->id,
            ]
        );

        ReservationStatusHistory::firstOrCreate(
            ['reservation_id' => $res1->id, 'to_status' => ReservationStatusEnum::CheckedIn->value],
            [
                'from_status' => ReservationStatusEnum::Confirmed->value,
                'note' => 'Guest checked in at front desk.',
                'changed_by' => $superAdmin->id,
            ]
        );

        // Confirmed Future Reservation for Room 203
        $res2 = Reservation::firstOrCreate(
            ['reservation_number' => 'EKO-RES-DEMO-002'],
            [
                'hotel_id' => $hotel->id,
                'guest_id' => $guest2->id,
                'room_type_id' => $deluxe->id,
                'room_id' => $createdRooms['203']->id,
                'status' => ReservationStatusEnum::Confirmed->value,
                'source' => ReservationSourceEnum::Online->value,
                'arrival_date' => Carbon::tomorrow()->format('Y-m-d'),
                'departure_date' => Carbon::tomorrow()->addDays(4)->format('Y-m-d'),
                'adults' => 1,
                'children' => 0,
                'rate_applied' => $deluxe->base_rate,
                'deposit_required' => 100000.00,
                'created_by' => $superAdmin->id,
            ]
        );

        ReservationStatusHistory::firstOrCreate(
            ['reservation_id' => $res2->id, 'to_status' => ReservationStatusEnum::Confirmed->value],
            [
                'from_status' => null,
                'note' => 'Online reservation booked and confirmed.',
                'changed_by' => $superAdmin->id,
            ]
        );

        // 7. Create Seed Housekeeping Tasks
        // Room 102 (Dirty -> Pending Cleaning)
        if (isset($createdRooms['102'])) {
            HousekeepingTask::firstOrCreate(
                ['room_id' => $createdRooms['102']->id, 'status' => HousekeepingTaskStatusEnum::Pending->value],
                [
                    'hotel_id' => $hotel->id,
                    'type' => HousekeepingTaskTypeEnum::Cleaning->value,
                    'assigned_to' => $housekeeper->id,
                    'priority' => HousekeepingPriorityEnum::High->value,
                    'notes' => 'Guest checked out earlier. Full turnaround cleaning required.',
                ]
            );
        }

        // Room 202 (Cleaning -> In Progress)
        if (isset($createdRooms['202'])) {
            HousekeepingTask::firstOrCreate(
                ['room_id' => $createdRooms['202']->id, 'status' => HousekeepingTaskStatusEnum::InProgress->value],
                [
                    'hotel_id' => $hotel->id,
                    'type' => HousekeepingTaskTypeEnum::Cleaning->value,
                    'assigned_to' => $housekeeper->id,
                    'priority' => HousekeepingPriorityEnum::Normal->value,
                    'notes' => 'Routine linen change and sanitization in progress.',
                ]
            );
        }

        // Room 302 (Maintenance -> Pending)
        if (isset($createdRooms['302'])) {
            HousekeepingTask::firstOrCreate(
                ['room_id' => $createdRooms['302']->id, 'status' => HousekeepingTaskStatusEnum::Pending->value],
                [
                    'hotel_id' => $hotel->id,
                    'type' => HousekeepingTaskTypeEnum::Maintenance->value,
                    'priority' => HousekeepingPriorityEnum::High->value,
                    'notes' => 'AC unit is dripping water on the bedside table. Maintenance team notified.',
                ]
            );
        }

        // Room 101 (Verified -> Inspection History)
        if (isset($createdRooms['101'])) {
            HousekeepingTask::firstOrCreate(
                ['room_id' => $createdRooms['101']->id, 'status' => HousekeepingTaskStatusEnum::Verified->value],
                [
                    'hotel_id' => $hotel->id,
                    'type' => HousekeepingTaskTypeEnum::Cleaning->value,
                    'assigned_to' => $housekeeper->id,
                    'priority' => HousekeepingPriorityEnum::Normal->value,
                    'notes' => 'All amenities restocked, fresh towels placed, floor vacuumed.',
                    'completed_at' => Carbon::now()->subHours(5),
                    'verified_by' => $superAdmin->id,
                    'verified_at' => Carbon::now()->subHours(4),
                ]
            );
        }
    }
}

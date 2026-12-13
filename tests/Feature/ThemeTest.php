<?php

use App\Models\Hotel;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

test('super admin can view and update color theme settings', function () {
    $hotel = Hotel::create([
        'name' => 'Test Grand Hotel',
        'slug' => 'test-grand-hotel',
        'currency_code' => 'NGN',
        'is_active' => true,
    ]);

    $admin = User::factory()->create([
        'role' => 'super administrator',
        'is_super_admin' => true,
        'current_hotel_id' => $hotel->id,
    ]);

    $this->actingAs($admin)
        ->get(route('admin.themes.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Themes/Index')
            ->has('theme_settings.theme_primary_color')
            ->has('theme_settings.theme_secondary_color')
        );

    $this->actingAs($admin)
        ->put(route('admin.themes.update'), [
            'theme_preset' => 'emerald',
            'theme_primary_color' => '#059669',
            'theme_secondary_color' => '#84CC16',
            'theme_dark_mode_preset' => 'tint',
            'theme_dark_mode_text_color' => '#6EE7B7',
            'theme_dark_mode_tint_color' => '#6EE7B7',
        ])
        ->assertRedirect()
        ->assertSessionHas('success');

    expect(Setting::getValue('theme_preset'))->toBe('emerald');
    expect(Setting::getValue('theme_primary_color'))->toBe('#059669');
    expect(Setting::getValue('theme_secondary_color'))->toBe('#84CC16');
    expect(Setting::getValue('theme_dark_mode_text_color'))->toBe('#6EE7B7');

    // Shared globally via HandleInertiaRequests
    $this->actingAs($admin)
        ->get(route('admin.themes.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('theme_settings.theme_primary_color', '#059669')
            ->where('theme_settings.theme_secondary_color', '#84CC16')
        );
});

test('theme update validates hex color format', function () {
    $admin = User::factory()->create([
        'role' => 'hotel manager',
        'is_super_admin' => false,
    ]);

    $this->actingAs($admin)
        ->put(route('admin.themes.update'), [
            'theme_preset' => 'custom',
            'theme_primary_color' => 'not-a-hex',
            'theme_secondary_color' => '#123',
            'theme_dark_mode_preset' => 'white',
            'theme_dark_mode_text_color' => '#FFFFFF',
        ])
        ->assertSessionHasErrors(['theme_primary_color', 'theme_secondary_color']);
});

test('non-manager staff cannot access or update color themes', function () {
    $staff = User::factory()->create([
        'role' => 'front desk',
        'is_super_admin' => false,
    ]);

    $this->actingAs($staff)
        ->get(route('admin.themes.index'))
        ->assertRedirect(route('dashboard'))
        ->assertSessionHas('error');

    $this->actingAs($staff)
        ->put(route('admin.themes.update'), [
            'theme_preset' => 'ocean',
            'theme_primary_color' => '#0284C7',
            'theme_secondary_color' => '#38BDF8',
            'theme_dark_mode_preset' => 'white',
            'theme_dark_mode_text_color' => '#FFFFFF',
        ])
        ->assertRedirect(route('dashboard'))
        ->assertSessionHas('error');
});

<?php

namespace App\Http\Controllers;

use App\Models\Hotel;
use App\Models\Log;
use App\Models\Role;
use App\Models\User;
use App\Enums\RoleEnums;
use App\Enums\StatusEnums;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;

class UserController extends Controller
{
    public function index(Request $request)
    {
        $actor = auth()->user();
        $isSuperAdmin = $actor?->isSuperAdmin() ?? false;
        $actorHotelId = $actor?->current_hotel_id;

        $baseQuery = User::query();
        if (! $isSuperAdmin && $actorHotelId) {
            $baseQuery->where('current_hotel_id', $actorHotelId);
        }

        $query = (clone $baseQuery)->with('currentHotel');

        // Search filter
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('email', 'like', "%{$search}%");
            });
        }

        // Branch filter (Super Admins only)
        if ($isSuperAdmin && $request->filled('hotel_id')) {
            if ($request->hotel_id === 'central') {
                $query->whereNull('current_hotel_id');
            } else {
                $query->where('current_hotel_id', $request->hotel_id);
            }
        }

        // Role filter
        if ($request->filled('role')) {
            $query->where('role', $request->role);
        }

        // Status filter
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        $users = $query->latest()->paginate(12)->withQueryString();

        $hotelsQuery = Hotel::where('is_active', true)->orderBy('name');
        if (! $isSuperAdmin && $actorHotelId) {
            $hotelsQuery->where('id', $actorHotelId);
        }
        $hotels = $hotelsQuery->get(['id', 'name', 'slug', 'is_active']);

        // Stats calculation (scoped to branch for non-Super-Admins)
        $stats = [
            'total' => (clone $baseQuery)->count(),
            'active' => (clone $baseQuery)->where('status', StatusEnums::Enable->value)->count(),
            'disabled' => (clone $baseQuery)->where('status', StatusEnums::Disable->value)->count(),
            'admins' => (clone $baseQuery)->whereIn('role', [RoleEnums::Administrator->value, RoleEnums::SuperAdministrator->value])->count(),
        ];

        $dynamicRoles = Role::orderBy('name')->pluck('slug')->all();
        $enumRoles = array_map(fn($r) => $r->value, RoleEnums::cases());
        $availableRoles = array_values(array_unique(array_merge($enumRoles, $dynamicRoles)));

        return Inertia::render('Admin/Users/Index', [
            'users' => $users,
            'hotels' => $hotels,
            'filters' => $request->only(['search', 'role', 'status', 'hotel_id']),
            'stats' => $stats,
            'roles' => $availableRoles,
            'statuses' => array_map(fn($s) => $s->value, StatusEnums::cases()),
        ]);
    }

    private function allowedRoleSlugs(): array
    {
        $dynamicRoles = Role::pluck('slug')->all();
        $enumRoles = array_map(fn($r) => $r->value, RoleEnums::cases());
        $all = array_values(array_unique(array_merge($enumRoles, $dynamicRoles)));

        if (! (auth()->user()?->isSuperAdmin() ?? false)) {
            $all = array_values(array_filter($all, fn ($r) => $r !== RoleEnums::SuperAdministrator->value));
        }

        return $all;
    }

    private function ensureSameBranchOrSuperAdmin(User $target): void
    {
        $actor = auth()->user();
        if (! $actor || $actor->isSuperAdmin()) {
            return;
        }

        if ((int) $target->current_hotel_id !== (int) $actor->current_hotel_id) {
            abort(403, 'You can only manage staff accounts belonging to your own hotel branch.');
        }
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'confirmed', Password::defaults()],
            'role' => ['required', Rule::in($this->allowedRoleSlugs())],
            'status' => ['nullable', Rule::in(array_map(fn($s) => $s->value, StatusEnums::cases()))],
            'current_hotel_id' => ['nullable', 'exists:hotels,id'],
        ]);

        $validated['status'] = $validated['status'] ?? StatusEnums::Enable->value;
        $validated['password'] = Hash::make($validated['password']);
        if (! (auth()->user()?->isSuperAdmin() ?? false)) {
            $validated['current_hotel_id'] = auth()->user()?->current_hotel_id;
        } elseif (!array_key_exists('current_hotel_id', $validated) || $validated['current_hotel_id'] === '') {
            $validated['current_hotel_id'] = auth()->user()?->current_hotel_id ?: Hotel::first()?->id;
        }

        $user = User::create($validated);

        Log::create([
            'user_id' => auth()->id(),
            'log' => 'Created user account: "' . $user->name . '" (' . $user->email . ') assigned to branch: ' . ($user->currentHotel?->name ?? 'Central')
        ]);

        return redirect()->route('admin.users.index')->with('message', 'User account created successfully.');
    }

    public function update(Request $request, User $user)
    {
        $this->ensureSameBranchOrSuperAdmin($user);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', Rule::unique('users')->ignore($user->id)],
            'role' => ['required', Rule::in($this->allowedRoleSlugs())],
            'status' => ['required', Rule::in(array_map(fn($s) => $s->value, StatusEnums::cases()))],
            'current_hotel_id' => ['nullable', 'exists:hotels,id'],
        ]);

        $targetHotelId = (auth()->user()?->isSuperAdmin() ?? false)
            ? (!empty($validated['current_hotel_id']) ? $validated['current_hotel_id'] : null)
            : auth()->user()?->current_hotel_id;

        $user->update([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'role' => $validated['role'],
            'status' => $validated['status'],
            'current_hotel_id' => $targetHotelId,
        ]);

        Log::create([
            'user_id' => auth()->id(),
            'log' => 'Updated user account: "' . $user->name . '" (' . $user->email . ')'
        ]);

        return redirect()->route('admin.users.index')->with('message', 'User account updated successfully.');
    }

    public function toggleStatus(Request $request, User $user)
    {
        $this->ensureSameBranchOrSuperAdmin($user);

        if ($user->id === auth()->id()) {
            return back()->withErrors(['error' => 'You cannot disable your own active account.']);
        }

        $newStatus = $user->status === StatusEnums::Enable->value 
            ? StatusEnums::Disable->value 
            : StatusEnums::Enable->value;

        $user->update(['status' => $newStatus]);

        Log::create([
            'user_id' => auth()->id(),
            'log' => 'Toggled status for user: "' . $user->name . '" (' . $user->email . ') to ' . $newStatus
        ]);

        return back()->with('message', "User status updated to {$newStatus}.");
    }

    public function resetPassword(Request $request, User $user)
    {
        $this->ensureSameBranchOrSuperAdmin($user);

        $validated = $request->validate([
            'password' => ['required', 'confirmed', Password::defaults()],
        ]);

        $user->update([
            'password' => Hash::make($validated['password']),
        ]);

        Log::create([
            'user_id' => auth()->id(),
            'log' => 'Reset password for user: "' . $user->name . '" (' . $user->email . ')'
        ]);

        return back()->with('message', "Password for {$user->name} reset successfully.");
    }

    public function destroy(User $user)
    {
        $this->ensureSameBranchOrSuperAdmin($user);

        if ($user->id === auth()->id()) {
            return back()->withErrors(['error' => 'You cannot delete your own account.']);
        }

        $name = $user->name;
        $email = $user->email;

        $user->delete();

        Log::create([
            'user_id' => auth()->id(),
            'log' => 'Deleted user account: "' . $name . '" (' . $email . ')'
        ]);

        return back()->with('message', 'User account deleted successfully.');
    }
}

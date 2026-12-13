<?php

namespace App\Http\Controllers;

use App\Models\Log;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Support\PermissionCatalog;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class RoleController extends Controller
{
    private function ensureCatalogSynced(): void
    {
        if (Permission::count() < count(PermissionCatalog::allPermissionNames())) {
            foreach (PermissionCatalog::MODULES as $module => $perms) {
                foreach ($perms as $permName => $label) {
                    Permission::updateOrCreate(
                        ['name' => $permName],
                        ['module' => $module, 'label' => $label]
                    );
                }
            }
        }
    }

    /**
     * Display all roles, templates, and available permissions.
     */
    public function index()
    {
        $this->ensureCatalogSynced();

        $roles = Role::with('permissions:id,name')
            ->withCount('users')
            ->orderByDesc('is_system')
            ->orderBy('name')
            ->get();

        // Prepare templates with resolved permission lists for the frontend
        $templates = [];
        foreach (PermissionCatalog::DEFAULT_ROLES as $name => $tpl) {
            $templates[$name] = [
                'description' => $tpl['description'],
                'permissions' => $tpl['permissions'] === '__ALL__'
                    ? PermissionCatalog::allPermissionNames()
                    : $tpl['permissions'],
            ];
        }

        return Inertia::render('Admin/Roles/Index', [
            'roles'                => $roles,
            'permissionModules'    => PermissionCatalog::MODULES,
            'defaultRoleTemplates' => $templates,
        ]);
    }

    /**
     * Create a new custom role.
     */
    public function store(Request $request)
    {
        $this->ensureCatalogSynced();

        $data = $request->validate([
            'name'          => 'required|string|max:80|unique:roles,name',
            'description'   => 'nullable|string|max:255',
            'permissions'   => 'nullable|array',
            'permissions.*' => 'string|exists:permissions,name',
        ]);

        $slug = strtolower(trim($data['name']));

        if (Role::where('slug', $slug)->exists()) {
            return back()->withErrors(['name' => 'A role with this name already exists.']);
        }

        $role = Role::create([
            'name'        => trim($data['name']),
            'slug'        => $slug,
            'description' => $data['description'] ?? null,
            'is_system'   => false,
        ]);

        $role->syncPermissions($data['permissions'] ?? []);

        Log::create([
            'user_id' => auth()->id(),
            'log'     => "Created custom role '{$role->name}' with " . count($data['permissions'] ?? []) . ' permissions.',
        ]);

        return back()->with('success', "Role '{$role->name}' created successfully.");
    }

    /**
     * Update an existing role's name, description, and permissions.
     */
    public function update(Request $request, Role $role)
    {
        $this->ensureCatalogSynced();

        if ($role->slug === 'super administrator') {
            return back()->with('error', 'Super Administrator always holds all system permissions and cannot be restricted.');
        }

        $data = $request->validate([
            'name'          => ['required', 'string', 'max:80', Rule::unique('roles', 'name')->ignore($role->id)],
            'description'   => 'nullable|string|max:255',
            'permissions'   => 'nullable|array',
            'permissions.*' => 'string|exists:permissions,name',
        ]);

        $oldSlug = $role->slug;
        $newName = $role->is_system ? $role->name : trim($data['name']);
        $newSlug = $role->is_system ? $role->slug : strtolower($newName);

        if ($newSlug !== $oldSlug && Role::where('slug', $newSlug)->where('id', '!=', $role->id)->exists()) {
            return back()->withErrors(['name' => 'A role with this name already exists.']);
        }

        $role->update([
            'name'        => $newName,
            'slug'        => $newSlug,
            'description' => $data['description'] ?? $role->description,
        ]);

        // Keep users.role synced if a custom role was renamed
        if ($newSlug !== $oldSlug) {
            User::where('role', $oldSlug)->update(['role' => $newSlug]);
        }

        $role->syncPermissions($data['permissions'] ?? []);

        Log::create([
            'user_id' => auth()->id(),
            'log'     => "Updated role '{$role->name}' (" . count($data['permissions'] ?? []) . ' permissions enabled).',
        ]);

        return back()->with('success', "Role '{$role->name}' updated successfully.");
    }

    /**
     * Delete a custom role.
     */
    public function destroy(Role $role)
    {
        if ($role->is_system || in_array($role->slug, ['super administrator', 'administrator', 'hotel manager'], true)) {
            return back()->with('error', "Cannot delete core system role '{$role->name}'.");
        }

        $usersCount = $role->users()->count();
        if ($usersCount > 0) {
            return back()->with('error', "Cannot delete role '{$role->name}' because {$usersCount} staff member(s) currently hold it. Reassign them first.");
        }

        $name = $role->name;
        $role->delete();

        Log::create([
            'user_id' => auth()->id(),
            'log'     => "Deleted custom role '{$name}'.",
        ]);

        return back()->with('success', "Role '{$name}' deleted successfully.");
    }
}

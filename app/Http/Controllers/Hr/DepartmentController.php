<?php

namespace App\Http\Controllers\Hr;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\Hotel;
use Illuminate\Http\Request;
use Inertia\Inertia;

class DepartmentController extends Controller
{
    public function index()
    {
        $hotel = auth()->user()?->currentHotel ?: Hotel::first();

        $departments = Department::where('hotel_id', $hotel->id)
            ->withCount('employees')
            ->orderBy('name')
            ->get();

        return Inertia::render('Hr/Departments/Index', [
            'departments' => $departments,
        ]);
    }

    public function store(Request $request)
    {
        $hotel = auth()->user()?->currentHotel ?: Hotel::first();

        $validated = $request->validate([
            'name' => 'required|string|max:150',
            'description' => 'nullable|string|max:500',
        ]);

        $dept = Department::create([
            'hotel_id' => $hotel->id,
            'name' => $validated['name'],
            'description' => $validated['description'] ?? null,
        ]);

        return back()->with('success', "Department '{$dept->name}' created.");
    }

    public function update(Department $department, Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:150',
            'description' => 'nullable|string|max:500',
        ]);

        $department->update($validated);

        return back()->with('success', "Department '{$department->name}' updated.");
    }
}

<?php

namespace App\Http\Middleware;

use App\Enums\RoleEnums;
use App\Enums\StatusEnums;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Illuminate\Support\Facades\Auth;

class RequireRoleMiddleware
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     * @param  string  ...$roles
     */
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = Auth::user();

        if (! $user) {
            return $this->unauthorizedResponse($request, 'Unauthenticated');
        }

        if ($user->status === StatusEnums::Disable->value) {
            Auth::logout();
            return redirect(route('login'))->with('error', 'Profile Disabled');
        }

        if ($user->status === StatusEnums::Suspendened->value) {
            Auth::logout();
            return redirect(route('login'))->with('error', 'Profile Suspended');
        }

        // Super Administrators have universal access
        if ($user->isSuperAdmin()) {
            return $next($request);
        }

        // Hotel Manager has universal access across property modules
        if ($user->role === RoleEnums::HotelManager->value) {
            return $next($request);
        }

        // Check if user's role matches any of the required roles
        $userRole = strtolower(trim((string) $user->role));
        $allowedRoles = array_map(fn ($r) => strtolower(trim($r)), $roles);

        if (in_array($userRole, $allowedRoles, true)) {
            return $next($request);
        }

        return $this->unauthorizedResponse($request, 'Access Denied: You do not have permission to access this department or module.');
    }

    private function unauthorizedResponse(Request $request, string $message): Response | RedirectResponse | JsonResponse
    {
        if ($request->expectsJson()) {
            return response()->json(['error' => $message], 403);
        }

        return redirect()->route('dashboard')->with('error', $message);
    }
}

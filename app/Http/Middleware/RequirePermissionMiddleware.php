<?php

namespace App\Http\Middleware;

use App\Enums\StatusEnums;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class RequirePermissionMiddleware
{
    /**
     * Handle an incoming request.
     *
     * @param  string  ...$permissions  Allowed permission names (OR logic)
     */
    public function handle(Request $request, Closure $next, string ...$permissions): Response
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

        if ($user->isSuperAdmin() || $user->hasAnyPermission($permissions)) {
            return $next($request);
        }

        return $this->unauthorizedResponse(
            $request,
            'Access Denied: Your role does not have permission to perform this action.'
        );
    }

    private function unauthorizedResponse(Request $request, string $message): Response|RedirectResponse|JsonResponse
    {
        if ($request->expectsJson()) {
            return response()->json(['error' => $message], 403);
        }

        return redirect()->route('dashboard')->with('error', $message);
    }
}

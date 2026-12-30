<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserIsAdmin
{
    /**
     * Usage: ->middleware('admin')  or  ->middleware('admin:super_admin')
     */
    public function handle(Request $request, Closure $next, string $role = 'admin'): Response
    {
        $user = $request->user();

        if (! $user) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        $allowed = $role === 'super_admin'
            ? $user->isSuperAdmin()
            : $user->isAdmin();

        if (! $allowed) {
            return response()->json([
                'message' => 'Akses ditolak. Halaman ini hanya untuk admin.',
            ], 403);
        }

        return $next($request);
    }
}

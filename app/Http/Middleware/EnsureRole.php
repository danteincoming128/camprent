<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Pemakaian: ->middleware('role:PETUGAS') atau 'role:PETUGAS,PEMILIK'.
 */
class EnsureRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if (! $user || ! in_array($user->role->value, $roles, true)) {
            abort(403, 'Halaman ini hanya untuk '.implode(' / ', array_map('ucfirst', array_map('strtolower', $roles))).'.');
        }

        return $next($request);
    }
}

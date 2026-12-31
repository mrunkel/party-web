<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;

class EnsureGuest
{
    public function handle(Request $request, Closure $next)
    {
        if ($request->session()->has('guest_id')) {
            return $next($request);
        }
        abort_if($request->expectsJson(), 403, 'Please scan the QR code on the TV again.');

        return Inertia::render('Locked', ['name' => config('party.name')])->toResponse($request)->setStatusCode(403);
    }
}

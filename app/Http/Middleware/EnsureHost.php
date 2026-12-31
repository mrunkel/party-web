<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class EnsureHost
{
    public function handle(Request $request, Closure $next)
    {
        abort_unless($request->session()->get('host') === true, 403);

        return $next($request);
    }
}

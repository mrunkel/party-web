<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class EnsureTv
{
    public function handle(Request $request, Closure $next)
    {
        $token = (string) config('party.tv_token');
        abort_unless($token !== '' && hash_equals($token, (string) $request->bearerToken()), 403);

        return $next($request);
    }
}

<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Lets only the outreach routine through. An unset token locks everyone out. */
class OutreachToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $token = (string) config('services.outreach.token');

        abort_if($token === '' || ! hash_equals($token, (string) $request->bearerToken()), 401);

        return $next($request);
    }
}

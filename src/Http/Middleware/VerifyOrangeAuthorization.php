<?php

namespace Tmoh\OrangeMoney\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class VerifyOrangeAuthorization
{
    public function handle(Request $request, Closure $next): Response
    {
        $expected = config('orange-money.callback.auth_header');

        if (! is_string($expected) || $expected === '') {
            logger()->critical('Orange Money callback: no authorization header configured.');

            return response()->json(['error' => 'Server configuration error'], 500);
        }

        if (! hash_equals($expected, (string) $request->header('Authorization', ''))) {
            return response()->json(['error' => 'Unauthorized'], 401);
        }

        return $next($request);
    }
}

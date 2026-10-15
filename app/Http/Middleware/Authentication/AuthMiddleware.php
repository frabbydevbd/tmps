<?php

namespace App\Http\Middleware\Authentication;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AuthMiddleware
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if(!auth('api')->check()) {
            return response()->json(['error' => 'Unauthenticated'], 403);
        }

        $user = auth('api')->user();
        if(!$user->is_active){
            auth('api')->user()->token()->revoke();
            return response()->json(['error' => 'Unauthorized'], 403);
        }

        return $next($request);
    }
}

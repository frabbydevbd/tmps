<?php

namespace App\Http\Middleware\Authorization;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class PermissionMiddleware
{
    /**
     * Handle an incoming request.
     *
     * A module name (`permission:task`) derives the action from the HTTP method;
     * a full slug (`permission:task.edit`) is checked as given.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next, $permission)
    {
        if (str_contains($permission, '.')) {
            if (! auth('api')->user()->check($permission)) {
                return $this->errorMessage();
            }

            return $next($request);
        }

        $method = $request->method();
        switch ($method) {
            case 'GET':
                $permission .= '.access';
                break;
            case 'POST':
                $permission .= '.create';
                break;
            case 'PUT':
            case 'PATCH':
                $permission .= '.edit';
                break;
            case 'DELETE':
                $permission .= '.destroy';
                break;
            default:
                return $this->errorMessage();
        }

        if (! auth('api')->user()->check($permission)) {
            return $this->errorMessage();
        }

        return $next($request);
    }

    public function errorMessage()
    {
        return response()->json([
            'error' => 'Authorization failed!',
        ], 403);
    }
}

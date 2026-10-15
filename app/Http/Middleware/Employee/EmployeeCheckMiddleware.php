<?php

namespace App\Http\Middleware\Employee;

use Carbon\Carbon;
use Closure;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EmployeeCheckMiddleware
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! is_string($request->token) || $request->token === '') {
            return $this->errorMessage('Access token is required', 403);
        }

        try {
            $data = decrypt($request->token);
        } catch (DecryptException) {
            return $this->errorMessage('Invalid access token', 403);
        }

        if (! is_array($data) || ! isset($data['uid'], $data['ti'], $data['id'])) {
            return $this->errorMessage('Invalid access token', 403);
        }

        $userId = auth('api')->id();
        if ($data['uid'] !== $userId) {
            return $this->errorMessage('Unauthorized', 403);
        }

        if ($data['ti'] < Carbon::now()->subHours(10)->timestamp) {
            return $this->errorMessage('Token expired', 403);
        }

        $employee = request()->route('employee');
        $employeeId = is_numeric($employee) ? $employee : $employee->id;

        if ($employeeId != $data['id']) {
            return $this->errorMessage('Invalid employee', 403);
        }

        return $next($request);
    }

    public function errorMessage($message = 'Authorization failed!', $statusCode = 403)
    {
        return response()->json([
            'error' => $message,
        ], $statusCode);
    }
}

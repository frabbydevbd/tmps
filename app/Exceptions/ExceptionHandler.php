<?php

namespace App\Exceptions;

use Sentry\Laravel\Integration;
use Sentry\State\Scope;
use Throwable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Validation\ValidationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class ExceptionHandler
{
   public static function handle(Throwable $exception, Request $request)
   {
      if ($exception instanceof ApiException) {
         return errorResponse($exception->getMessage(), $exception->getStatus());
      }

      if ($exception instanceof ValidationException) {
         return errorResponse($exception->getMessage(), 422, ['errors' => $exception->errors()]);
      }

      if ($exception instanceof ModelNotFoundException) {
         return errorResponse("Data not found.", 404);
      }

      if ($exception instanceof NotFoundHttpException) {
         return errorResponse("Resource not found.", 404);
      }

      if ($exception instanceof AuthenticationException) {
         return errorResponse("Unauthenticated", 401);
      }

      $data['exception'] = get_class($exception);
      $data['message'] = $exception->getMessage();
      $data['line'] = $exception->getLine();
      $data['file'] = $exception->getFile();
      $data['code'] = $exception->getCode();
      $data['trace'] = $exception->getTrace();

      if (config('app.debug')) {
         return errorResponse($exception->getMessage(), 500, $data);
      }

      // --- Sentry: report with user & request context ---
      if (app()->bound('sentry')) {
         \Sentry\withScope(function (Scope $scope) use ($exception, $request): void {
            $user = Auth::user();
            if ($user) {
               $scope->setUser([
                  'id'    => $user->id,
                  'email' => $user->email,
                  'name'  => $user->name ?? null,
               ]);
            }

            $scope->setContext('request', [
               'url'    => $request->fullUrl(),
               'method' => $request->method(),
               'ip'     => $request->ip(),
               'input'  => $request->except(['password', 'password_confirmation', 'token', 'authorization']),
            ]);

            Integration::captureUnhandledException($exception);
         });
      }

      // --- Slack: enriched message with user & URL ---
      $user    = Auth::user();
      $userStr = $user ? "#{$user->id} {$user->email}" : 'Unauthenticated';

      $formatted = sprintf(
         "*🔴 Server Error — %s*\n" .
            "*Message:* %s\n" .
            "*File:* `%s:%d`\n" .
            "*User:* %s\n" .
            "*URL:* `%s %s`\n" .
            "*IP:* %s\n" .
            "*Env:* %s",
         $data['exception'],
         $data['message'],
         $data['file'],
         $data['line'],
         $userStr,
         $request->method(),
         $request->fullUrl(),
         $request->ip(),
         config('app.env'),
      );

      Log::channel('slack')->error($formatted);
      return errorResponse('Something went wrong', 500);
   }
}

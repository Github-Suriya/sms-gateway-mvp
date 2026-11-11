<?php

use App\Exceptions\ProtocolException;
use App\Http\Middleware\DeviceAuthenticate;
use App\Http\Middleware\RequireAdmin;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->trimStrings(except: ['body']);
        $middleware->append(SecurityHeaders::class);
        $middleware->alias(['device' => DeviceAuthenticate::class, 'admin' => RequireAdmin::class]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // Never let exception messages / SQL bindings / request payloads enter operational logs.
        $exceptions->report(function (Throwable $e) {
            Log::error('Application exception', ['type' => get_class($e), 'file' => basename($e->getFile()), 'line' => $e->getLine()]);

            return false;
        });
        $exceptions->respond(function ($response) {
            $response->headers->set('Cache-Control', 'no-store, private');

            return $response;
        });
        $exceptions->dontFlash(['password', 'password_confirmation', 'body', 'consent_reference', 'pairing_code', 'device_token']);
        $exceptions->dontReport([ProtocolException::class]);
        $exceptions->render(function (Throwable $e, Request $r) {
            if ($e instanceof ProtocolException && ! $r->is('api/*') && ! $r->expectsJson()) {
                return response()->view('admin.error', ['message' => $e->getMessage()], $e->httpStatus);
            }
            if (! $r->is('api/*') && ! $r->expectsJson()) {
                return null;
            }
            $status = match (true) {
                $e instanceof ProtocolException => $e->httpStatus,
                $e instanceof ValidationException => 422,
                $e instanceof AuthenticationException => 401,
                $e instanceof HttpExceptionInterface => $e->getStatusCode(),
                default => 500,
            };
            $code = $e instanceof ProtocolException ? $e->errorCode : match ($status) {
                401 => 'UNAUTHORIZED',403 => 'FORBIDDEN',404 => 'NOT_FOUND',419 => 'CSRF_MISMATCH',422 => 'VALIDATION_ERROR',429 => 'RATE_LIMITED',503 => 'MAINTENANCE',default => 'SERVER_ERROR'
            };
            $message = $e instanceof ProtocolException ? $e->getMessage() : ($status === 422 ? 'Request validation failed.' : ($status >= 500 ? 'Server unavailable.' : 'Request rejected.'));
            $headers = $e instanceof HttpExceptionInterface ? $e->getHeaders() : [];
            if ($status === 429 && ! isset($headers['Retry-After'])) {
                $headers['Retry-After'] = '60';
            }

            return response()->json(['error' => ['code' => $code, 'message' => $message, 'details' => $e instanceof ValidationException ? $e->errors() : (object) []], 'request_id' => (string) Str::uuid()], $status, $headers);
        });
    })->create();

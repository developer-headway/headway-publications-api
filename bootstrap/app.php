<?php

use App\Http\Middleware\AuthenticateSession;
use App\Http\Middleware\EnforceCsrfAndOrigin;
use App\Http\Middleware\EnsureActiveDevice;
use App\Http\Middleware\EnsureAdmin;
use App\Http\Middleware\EnsureMasterAdmin;
use App\Http\Middleware\EnsureVerifiedMember;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        apiPrefix: 'api',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->prepend(SecurityHeaders::class);

        $middleware->api(prepend: [
            AuthenticateSession::class,
        ]);

        $middleware->alias([
            'headway.auth' => AuthenticateSession::class,
            'headway.csrf' => EnforceCsrfAndOrigin::class,
            'headway.verified' => EnsureVerifiedMember::class,
            'headway.device' => EnsureActiveDevice::class,
            'headway.admin' => EnsureAdmin::class,
            'headway.master' => EnsureMasterAdmin::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->render(function (Throwable $e, Request $request) {
            if ($request->is('api/*')) {
                $status = $e instanceof HttpExceptionInterface
                    ? $e->getStatusCode()
                    : ($e instanceof \App\Exceptions\HeadwayException ? $e->status : 500);

                $message = ($status < 500 || config('app.debug'))
                    ? $e->getMessage()
                    : 'સેવામાં તકલીફ છે. ફરી પ્રયાસ કરો.';

                return response()->json(['error' => $message], $status);
            }
        });
    })
    ->create();


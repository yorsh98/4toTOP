<?php

use App\Http\Middleware\EnsureAccountIsActive;
use App\Http\Middleware\PublicBackButtonCache;
use App\Http\Middleware\RustPublicReads;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\ValidateOrigin;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->prepend(PublicBackButtonCache::class);
        $middleware->web(prepend: [ValidateOrigin::class], append: [
            EnsureAccountIsActive::class,
            SecurityHeaders::class,
            RustPublicReads::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })->create();

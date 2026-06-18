<?php

use App\Http\Middleware\LogContext;
use App\Http\Middleware\ResolveWorkspaceFromHeader;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetLocale;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    // Token-auth SPA: the broadcast auth endpoint lives under /api and is
    // guarded by Sanctum (not the default web/session guard). The 'api'
    // group also binds current_workspace before the channel callback runs.
    ->withBroadcasting(
        __DIR__.'/../routes/channels.php',
        attributes: ['prefix' => 'api', 'middleware' => ['api', 'auth:sanctum']],
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Resolve tenant from X-Workspace header (mobile/native) before anything
        // that needs current_workspace bound.
        $middleware->prependToGroup('api', ResolveWorkspaceFromHeader::class);
        $middleware->appendToGroup('api', SetLocale::class);
        $middleware->appendToGroup('api', LogContext::class);
        $middleware->appendToGroup('api', SecurityHeaders::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();

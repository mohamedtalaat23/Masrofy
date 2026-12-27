<?php
use Illuminate\Foundation\Application;
use Illuminate\Routing\Exceptions\InvalidSignatureException;
return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(web: __DIR__.'/../routes/web.php',commands: __DIR__.'/../routes/console.php')
    ->withMiddleware(function ($middleware) { $middleware->encryptCookies(except:['masrofy_lang']); $middleware->web(append:[\App\StudentDay::class]); })
    ->withExceptions(function ($exceptions) {
        $exceptions->render(function (InvalidSignatureException $error, $request) {
            if ($request->routeIs('verification.verify') && !$request->expectsJson()) {
                return response()->view('verify-error', [], 403)->header('Cache-Control','no-store');
            }
        });
    })
    ->create();

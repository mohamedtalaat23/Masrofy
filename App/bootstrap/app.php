<?php
use Illuminate\Foundation\Application;
use Illuminate\Routing\Exceptions\InvalidSignatureException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(web: __DIR__.'/../routes/web.php',commands: __DIR__.'/../routes/console.php')
    ->withMiddleware(function ($middleware) {
        $middleware->encryptCookies(except:['masrofy_lang']);
        $middleware->web(append:[\App\Http\FormRecovery::class,\App\StudentDay::class]);
    })
    ->withExceptions(function ($exceptions) {
        $exceptions->render(function (InvalidSignatureException $error, $request) {
            if ($request->routeIs('verification.verify') && !$request->expectsJson()) {
                return response()->view('verify-error', [], 403)->header('Cache-Control','no-store');
            }
        });
        $exceptions->render(function (HttpExceptionInterface $error, $request) {
            $status = $error->getStatusCode();
            $submitted = $request->isMethod('POST');
            if ($request->route() && !$request->expectsJson() && $request->acceptsHtml()
                && ($status===404 || ($submitted && $status===419))) {
                return response()->view('request-error', compact('status','submitted'), $status)->header('Cache-Control','no-store');
            }
        });
    })
    ->create();

<?php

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
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->redirectGuestsTo(fn () => null);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->render(function (\Throwable $e, \Illuminate\Http\Request $request) {
            if ($request->is('api/*')) {
                return match(true) {
                    $e instanceof \Illuminate\Validation\ValidationException => response()->json([
                        'message' => 'Ошибка валидации полей',
                        'errors' => $e->errors(),
                    ], 422),
                    $e instanceof \Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException => response()->json([
                        'message' => 'У вас нет прав редактировать этот ресурс',
                    ], 403),
                    $e instanceof \Illuminate\Auth\AuthenticationException => response()->json([
                        'message' => 'Необходима авторизация, передайте валидный токен',
                    ], 401),
                    $e instanceof \Illuminate\Database\Eloquent\ModelNotFoundException,
                    $e instanceof \Symfony\Component\HttpKernel\Exception\NotFoundHttpException => response()->json([
                        'message' => 'Запрашиваемый ресурс не найден',
                    ], 404),
                    default => response()->json([
                        'message' => 'Внутренняя ошибка сервера: ' . $e->getMessage(),
                    ], 500),
                };
            }
        });
    })->create();

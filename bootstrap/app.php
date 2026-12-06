<?php

use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

// ============================================================
// OPTIMISATIONS POUR LARAVEL CLOUD / PRODUCTION
// ============================================================

if (isset($_ENV['APP_ENV']) && $_ENV['APP_ENV'] === 'production') {
    putenv('DEBUGBAR_ENABLED=false');
}

putenv('VIEW_COMPILED_PATH=/tmp/storage/framework/views');
putenv('LOG_STREAM_PATH=/tmp/storage/logs/laravel.log');

if (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https') {
    if (isset($_SERVER['HTTP_HOST'])) {
        putenv('APP_URL=https://' . $_SERVER['HTTP_HOST']);
    }
    $_SERVER['HTTPS'] = 'on';
}

// ============================================================
// CONFIGURATION DE L'APPLICATION
// ============================================================

return Application::configure(basePath: dirname(__DIR__))
    
    // ✅ ROUTING
    ->withRouting(
        web: __DIR__ . '/../routes/web.php',
        api: __DIR__ . '/../routes/api.php',
        commands: __DIR__ . '/../routes/console.php',
        health: '/up',
    )
    
    // ✅ MIDDLEWARES
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->alias([
            'admin' => \App\Http\Middleware\AdminMiddleware::class,
            'json' => \App\Http\Middleware\ForceJsonResponse::class,
            'api.auth' => \App\Http\Middleware\ApiAuthenticate::class,
            'active' => \App\Http\Middleware\EnsureUserActive::class,
            'kyc.verified' => \App\Http\Middleware\EnsureKycVerified::class,
            'webhook.verify' => \App\Http\Middleware\VerifyWebhookSignature::class,
            'webhook.binance' => \App\Http\Middleware\VerifyBinancePaySignature::class,
            'webhook.optgateway' => \App\Http\Middleware\VerifyOptGatewaySignature::class,
            'role' => \Spatie\Permission\Middleware\RoleMiddleware::class,
            'supervision' => \App\Http\Middleware\EnsureSupervisionAccess::class,
        ]);

        // Flash success/error → notification cloche (admin / caissier / membre)
        $middleware->appendToGroup('web', \App\Http\Middleware\ConvertFlashToNotification::class);

        // Headers sécurité (X-Frame-Options SAMEORIGIN pour aperçu PDF same-origin)
        $middleware->append(\App\Http\Middleware\SecurityHeaders::class);
        
        $middleware->validateCsrfTokens(except: [
            'webhook/*',
            'webhook/optgateway',
            'webhook/crypto',
            'webhook/binancepay',
            'webhook/mobile-money',
            'webhook/payment',
            'webhook/stripe',
            'webhook/coinbase',
        ]);
    })
    
    // ✅ EXCEPTIONS
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->shouldRenderJsonWhen(function (Request $request, Throwable $e) {
            return $request->is('api/*') || $request->expectsJson() || $request->ajax();
        });
        
        $exceptions->render(function (Throwable $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                if ($e instanceof AuthenticationException) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Unauthenticated.',
                        'error' => 'AuthenticationException',
                    ], 401);
                }

                if ($e instanceof ValidationException) {
                    return response()->json([
                        'success' => false,
                        'data' => null,
                        'message' => $e->getMessage(),
                        'errors' => $e->errors(),
                    ], $e->status);
                }

                $statusCode = method_exists($e, 'getStatusCode') ? $e->getStatusCode() : 500;
                $message = app()->environment('production')
                    ? 'Une erreur est survenue'
                    : ($e->getMessage() ?: 'Une erreur est survenue');
                $error = app()->environment('production')
                    ? null
                    : class_basename($e);

                return response()->json([
                    'success' => false,
                    'message' => $message,
                    'error' => $error,
                ], $statusCode);
            }
            return null;
        });
    })
    
    // ✅ ENREGISTRER LES SERVICE PROVIDERS
    ->withProviders([
        \App\Providers\TimezoneServiceProvider::class,
        \Barryvdh\DomPDF\ServiceProvider::class, // ✅ AJOUT POUR DOMPDF
    ])
    
    // ✅ CRÉER L'APPLICATION
    ->create();
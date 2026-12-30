<?php

use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\HasPermission;
use App\Http\Middleware\HasRole;
use App\Http\Middleware\IsSuperAdmin;
use App\Http\Middleware\SetTenantSchema;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trustProxies(at: '*');

        $middleware->encryptCookies(except: ['appearance', 'sidebar_state']);
        $middleware->prependToPriorityList(\Illuminate\Routing\Middleware\SubstituteBindings::class, SetTenantSchema::class);
        $middleware->prependToPriorityList(\Illuminate\Routing\Middleware\SubstituteBindings::class, \App\Http\Middleware\AtomicOperationalMutation::class);
        $middleware->prependToPriorityList(SetTenantSchema::class, \App\Http\Middleware\AuthenticateApiToken::class);
        $middleware->prependToPriorityList(\App\Http\Middleware\AtomicOperationalMutation::class, \App\Http\Middleware\UseOrganizationContext::class);
        $middleware->prependToPriorityList(SetTenantSchema::class, HandleInertiaRequests::class);

        $middleware->web(append: [
            HandleAppearance::class,
            HandleInertiaRequests::class,
            SetTenantSchema::class,
            \App\Http\Middleware\UseOrganizationContext::class,
            \App\Http\Middleware\AtomicOperationalMutation::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);

        // Register route middleware aliases
        $middleware->alias([
            'permission' => HasPermission::class,
            'role' => HasRole::class,
            'super.admin' => IsSuperAdmin::class,
            'auth.api' => \App\Http\Middleware\AuthenticateApiToken::class,
            'tenant.schema' => SetTenantSchema::class,
            'operational.atomic' => \App\Http\Middleware\AtomicOperationalMutation::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(function (\App\Exceptions\OperationalConflict $exception, Request $request) {
            if ($request->is('api/*')) {
                return response()->json(['success' => false, 'message' => $exception->getMessage(), 'error_code' => 'CONFLICT', 'errors' => []], 409);
            }

            return redirect()->back()->with('error', $exception->getMessage());
        });
        $exceptions->render(function (ValidationException $exception, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            return response()->json([
                'success' => false,
                'message' => 'Data yang diberikan tidak valid.',
                'error_code' => 'VALIDATION_ERROR',
                'errors' => $exception->errors(),
            ], 422);
        });

        $exceptions->render(function (ModelNotFoundException $exception, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            return response()->json([
                'success' => false,
                'message' => 'Resource tidak ditemukan.',
                'error_code' => 'NOT_FOUND',
                'errors' => [],
            ], 404);
        });

        $exceptions->render(function (NotFoundHttpException $exception, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            return response()->json([
                'success' => false,
                'message' => 'Resource tidak ditemukan.',
                'error_code' => 'NOT_FOUND',
                'errors' => [],
            ], 404);
        });

        $exceptions->render(function (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $exception, Request $request) {
            if ($exception->getStatusCode() !== 403 || $request->is('api/*') || ! $request->header('X-Inertia')) {
                return null;
            }

            return \Inertia\Inertia::render('AccessChanged')
                ->toResponse($request)
                ->setStatusCode(403);
        });

        $exceptions->render(function (AuthenticationException $exception, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            return response()->json([
                'success' => false,
                'message' => 'Autentikasi dibutuhkan untuk mengakses resource ini.',
                'error_code' => 'UNAUTHENTICATED',
                'errors' => [],
            ], 401);
        });
    })->create();

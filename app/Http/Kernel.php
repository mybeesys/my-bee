<?php

namespace App\Http;

use App\Http\Middleware\ConvertArabicDigitsToEnglishMiddleware;
use Illuminate\Foundation\Http\Kernel as HttpKernel;

class Kernel extends HttpKernel
{
    /**
     * The application's global HTTP middleware stack.
     *
     * These middleware are run during every request to your application.
     *
     * @var array<int, class-string|string>
     */
    protected $middleware = [
        // \App\Http\Middleware\TrustHosts::class,
        \App\Http\Middleware\TrustProxies::class,
        \Illuminate\Http\Middleware\HandleCors::class,
        \App\Http\Middleware\PreventRequestsDuringMaintenance::class,
        \Illuminate\Foundation\Http\Middleware\ValidatePostSize::class,
        \App\Http\Middleware\TrimStrings::class,
        \Illuminate\Foundation\Http\Middleware\ConvertEmptyStringsToNull::class,
    ];

    /**
     * The application's route middleware groups.
     *
     * @var array<string, array<int, class-string|string>>
     */
    protected $middlewareGroups = [
        'web' => [
            \App\Http\Middleware\EncryptCookies::class,
            \Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse::class,
            \Illuminate\Session\Middleware\StartSession::class,
            \Illuminate\View\Middleware\ShareErrorsFromSession::class,
            \App\Http\Middleware\VerifyCsrfToken::class,
            \Illuminate\Routing\Middleware\SubstituteBindings::class,
            \App\Http\Middleware\CaptureReferralQuery::class,
        ],

        'api' => [
            // \Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful::class,
            \App\Http\Middleware\ForceJsonResponse::class,
            \Illuminate\Routing\Middleware\ThrottleRequests::class.':api',
            \Illuminate\Routing\Middleware\SubstituteBindings::class,
            ConvertArabicDigitsToEnglishMiddleware::class,
            \App\Http\Middleware\PersistFcmToken::class,
        ],
    ];

    /**
     * The application's middleware aliases.
     *
     * Aliases may be used instead of class names to conveniently assign middleware to routes and groups.
     *
     * @var array<string, class-string|string>
     */
    protected $middlewareAliases = [
        'auth' => \App\Http\Middleware\Authenticate::class,
        'auth.basic' => \Illuminate\Auth\Middleware\AuthenticateWithBasicAuth::class,
        'auth.session' => \Illuminate\Session\Middleware\AuthenticateSession::class,
        'cache.headers' => \Illuminate\Http\Middleware\SetCacheHeaders::class,
        'can' => \Illuminate\Auth\Middleware\Authorize::class,
        'guest' => \App\Http\Middleware\RedirectIfAuthenticated::class,
        'password.confirm' => \Illuminate\Auth\Middleware\RequirePassword::class,
        'precognitive' => \Illuminate\Foundation\Http\Middleware\HandlePrecognitiveRequests::class,
        'signed' => \App\Http\Middleware\ValidateSignature::class,
        'throttle' => \Illuminate\Routing\Middleware\ThrottleRequests::class,
        'verified' => \Illuminate\Auth\Middleware\EnsureEmailIsVerified::class,
        'verified.phone' => \App\Http\Middleware\EnsurePhoneIsVerified::class,
        'localization' => \App\Http\Middleware\Localization::class,
        'restrict_requests_by_cors' => \App\Http\Middleware\RestrictRequestsByCors::class,
        'restrict_requests_by_roles' => \App\Http\Middleware\RestrictRequestsByRoles::class,
        'force_json_response' => \App\Http\Middleware\ForceJsonResponse::class,
        'ensure_tenant_id_in_header' => \App\Http\Middleware\EnsureTenantIdInHeader::class,
        'ensure_user_can_access_tenant' => \App\Http\Middleware\EnsureUserCanAccessTenant::class,
        'apply_api_tenant_scopes' => \App\Http\Middleware\ApplyApiTenantScopes::class,
        'ensure_tenant_slug_in_header' => \App\Http\Middleware\EnsureTenantSlugInHeader::class,
        'ensure_store_uuid_in_header' => \App\Http\Middleware\EnsureStoreUUIDInHeader::class,
        'ensure_tenant_store_enabled' => \App\Http\Middleware\EnsureTenantStoreEnabled::class,
        'ensure_client_subscription_active' => \App\Http\Middleware\EnsureClientSubscriptionActive::class,
        'ensure_client_subscription_active_api' => \App\Http\Middleware\EnsureClientSubscriptionActiveApi::class,
    ];
}

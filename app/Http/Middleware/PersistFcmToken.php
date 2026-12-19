<?php

namespace App\Http\Middleware;

use App\Services\DevicePushTokenPersister;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class PersistFcmToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $user = $request->user('sanctum') ?? $request->user();

        if ($user) {
            app(DevicePushTokenPersister::class)->persist($user, $request);
        }

        return $response;
    }
}

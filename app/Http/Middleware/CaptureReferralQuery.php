<?php

namespace App\Http\Middleware;

use App\Models\ReferralLink;
use App\Services\ReferralService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CaptureReferralQuery
{
    public function handle(Request $request, Closure $next): Response
    {
        $code = $request->query('ref') ?? $request->query('code');

        if (is_string($code) && trim($code) !== '') {
            $link = ReferralLink::query()->where('code', trim($code))->where('is_active', true)->first();

            if ($link) {
                app(ReferralService::class)->persistAttribution($link, $request);
            }
        }

        return $next($request);
    }
}

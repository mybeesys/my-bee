<?php

namespace Tests\Unit;

use App\Services\ReferralService;
use Illuminate\Http\Request;
use Tests\TestCase;

class ReferralServiceLogicTest extends TestCase
{
    public function test_detects_bot_user_agents(): void
    {
        $service = app(ReferralService::class);

        $this->assertTrue($service->isBot(Request::create('/r/abc', 'GET', [], [], [], ['HTTP_USER_AGENT' => 'Googlebot/2.1'])));
        $this->assertTrue($service->isBot(Request::create('/r/abc', 'GET', [], [], [], ['HTTP_USER_AGENT' => ''])));
        $this->assertFalse($service->isBot(Request::create('/r/abc', 'GET', [], [], [], ['HTTP_USER_AGENT' => 'Mozilla/5.0 (Linux; Android 13)'])));
    }

    public function test_collects_utm_and_ref_query(): void
    {
        $service = app(ReferralService::class);
        $request = Request::create('/r/abc', 'GET', [
            'ref' => 'hello',
            'utm_source' => 'whatsapp',
            'utm_campaign' => 'launch',
            'foo' => 'ignore',
        ]);

        $this->assertSame([
            'ref' => 'hello',
            'utm_source' => 'whatsapp',
            'utm_campaign' => 'launch',
        ], $service->utmParams($request));
    }
}

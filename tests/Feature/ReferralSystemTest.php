<?php

namespace Tests\Feature;

use App\Models\PointTransaction;
use App\Models\ReferralEvent;
use App\Models\ReferralLink;
use App\Models\User;
use App\Services\ReferralService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class ReferralSystemTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite' => [
                'driver' => 'sqlite',
                'database' => ':memory:',
                'prefix' => '',
                'foreign_key_constraints' => true,
            ],
            'referrals.hash_salt' => 'test-salt',
            'referrals.require_verification_for_signup_points' => true,
            'referrals.auto_claim_by_verified_phone' => true,
        ]);

        $this->app['db']->purge('sqlite');
        $this->app['db']->reconnect('sqlite');
        $this->buildSchema();
    }

    public function test_landing_page_sets_cookie_and_keeps_utm(): void
    {
        $link = $this->makeLink();

        $response = $this->get('/r/'.$link->code.'?utm_source=wa&utm_campaign=q1');

        $response->assertOk();
        $response->assertSee($link->owner_name, false);
        $response->assertSee('utm_source=wa', false);
        $response->assertCookie(config('referrals.cookie_name'));
        $this->assertSame($link->code, session('ref_code'));
    }

    public function test_duplicate_visit_does_not_double_reward(): void
    {
        $link = $this->makeLink(['share_points_reward' => 2, 'daily_share_cap' => 10]);
        $service = app(ReferralService::class);
        $request = $this->browserRequest();

        $first = $service->recordVisitAndReward($link, $request);
        $second = $service->recordVisitAndReward($link->fresh(), $request);

        $this->assertTrue($first['rewarded']);
        $this->assertFalse($second['rewarded']);
        $this->assertSame(2, (int) $link->fresh()->points_balance);
        $this->assertSame(1, PointTransaction::query()->where('entry_type', PointTransaction::TYPE_SHARE_REWARD)->count());
    }

    public function test_daily_share_cap_blocks_extra_rewards(): void
    {
        $link = $this->makeLink(['share_points_reward' => 1, 'daily_share_cap' => 1]);
        $service = app(ReferralService::class);

        $service->recordVisitAndReward($link, $this->browserRequest('10.0.0.1'));
        $capped = $service->recordVisitAndReward($link->fresh(), $this->browserRequest('10.0.0.2'));

        $this->assertTrue($capped['recorded']);
        $this->assertFalse($capped['rewarded']);
        $this->assertSame('cap', $capped['reason']);
        $this->assertSame(1, (int) $link->fresh()->points_balance);
    }

    public function test_bots_are_not_rewarded(): void
    {
        $link = $this->makeLink();
        $request = Request::create('/r/'.$link->code, 'GET', [], [], [], [
            'REMOTE_ADDR' => '1.1.1.1',
            'HTTP_USER_AGENT' => 'curl/8.0',
        ]);
        $request->setLaravelSession($this->app['session']->driver());

        $result = app(ReferralService::class)->recordVisitAndReward($link, $request);

        $this->assertFalse($result['rewarded']);
        $this->assertSame('bot', $result['reason']);
        $this->assertSame(0, (int) $link->fresh()->points_balance);
    }

    public function test_start_now_url_keeps_ref_and_utm(): void
    {
        $link = $this->makeLink();
        $request = Request::create('/r/'.$link->code, 'GET', ['utm_source' => 'ig']);
        $url = app(ReferralService::class)->registrationUrl($link, $request);

        $this->assertStringContainsString('/join', $url);
        $this->assertStringContainsString('ref='.$link->code, $url);
        $this->assertStringContainsString('utm_source=ig', $url);
    }

    public function test_verified_signup_credits_once(): void
    {
        $link = $this->makeLink(['signup_points_reward' => 25]);
        $user = $this->makeUser(['phone' => '966500000099', 'email' => 'new@example.com']);
        $request = $this->browserRequest();
        $request->query->set('ref', $link->code);

        $event = app(ReferralService::class)->attributeSignup($user, $link->code, $request);
        $this->assertNotNull($event);
        $this->assertSame(ReferralEvent::STATUS_PENDING, $event->status);
        $this->assertSame(0, (int) $link->fresh()->points_balance);

        $user->markPhoneAsVerified();

        $this->assertSame(ReferralEvent::STATUS_APPROVED, $event->fresh()->status);
        $this->assertSame(25, (int) $link->fresh()->points_balance);

        app(ReferralService::class)->approveSignupEvent($event->fresh());
        $this->assertSame(25, (int) $link->fresh()->points_balance);
        $this->assertSame(1, PointTransaction::query()->where('entry_type', PointTransaction::TYPE_SIGNUP_REWARD)->count());
    }

    public function test_self_referral_by_phone_is_blocked(): void
    {
        $owner = $this->makeUser(['phone' => '966511111111', 'email' => 'owner@example.com']);
        $link = app(ReferralService::class)->createForUser($owner);
        $clone = $this->makeUser(['phone' => '0511111111', 'email' => 'clone@example.com']);

        $event = app(ReferralService::class)->attributeSignup($clone, $link->code, $this->browserRequest());

        $this->assertNull($event);
        $this->assertNull($clone->fresh()->referred_by_link_id);
    }

    public function test_admin_guest_link_approval_reversal_and_recalculate(): void
    {
        $admin = $this->makeUser(['email' => 'admin@example.com', 'phone' => '966522222222']);
        $link = app(ReferralService::class)->createGuestLink('Promoter', '966533333333', 'promo01', [
            'signup_points_reward' => 40,
        ]);
        $this->assertNull($link->user_id);
        $this->assertSame('promo01', $link->code);

        $user = $this->makeUser(['email' => 'guestref@example.com', 'phone' => '966544444444']);
        $event = app(ReferralService::class)->attributeSignup($user, $link->code, $this->browserRequest());
        app(ReferralService::class)->approveSignupEvent($event, $admin);
        $this->assertSame(40, (int) $link->fresh()->points_balance);

        app(ReferralService::class)->rejectOrReverseEvent($event->fresh(), 'fraud', $admin);
        $this->assertSame(0, (int) $link->fresh()->points_balance);
        $this->assertSame(ReferralEvent::STATUS_REJECTED, $event->fresh()->status);

        $link->update(['points_balance' => 99]);
        app(ReferralService::class)->recalculateBalances($link->fresh());
        $this->assertSame(0, (int) $link->fresh()->points_balance);
    }

    protected function buildSchema(): void
    {
        Schema::create('tenants', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->timestamps();
        });
        Schema::create('tenant_user', function (Blueprint $table) {
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('user_id');
        });
        Schema::create('clients', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->timestamps();
        });
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('uuid')->nullable();
            $table->string('email')->nullable();
            $table->string('phone')->nullable();
            $table->string('password')->nullable();
            $table->string('first_name')->nullable();
            $table->string('second_name')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamp('phone_verified_at')->nullable();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('referral_code')->nullable();
            $table->unsignedBigInteger('referred_by_link_id')->nullable();
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::create('referral_links', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('owner_name');
            $table->string('phone')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('share_points_reward')->nullable();
            $table->unsignedInteger('signup_points_reward')->nullable();
            $table->unsignedInteger('daily_share_cap')->nullable();
            $table->unsignedBigInteger('total_shares')->default(0);
            $table->unsignedBigInteger('total_signups')->default(0);
            $table->bigInteger('points_balance')->default(0);
            $table->json('metadata')->nullable();
            $table->timestamps();
        });

        Schema::create('referral_events', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('referral_link_id');
            $table->string('event_type');
            $table->unsignedBigInteger('referred_user_id')->nullable();
            $table->string('visitor_hash');
            $table->string('ip_hash')->nullable();
            $table->string('user_agent_hash')->nullable();
            $table->string('status')->default('pending');
            $table->string('rejection_reason')->nullable();
            $table->json('utm_params')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();
        });

        Schema::create('point_transactions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('referral_link_id');
            $table->unsignedBigInteger('referral_event_id')->nullable();
            $table->bigInteger('points');
            $table->string('entry_type');
            $table->string('idempotency_key')->unique();
            $table->unsignedBigInteger('actor_user_id')->nullable();
            $table->string('note')->nullable();
            $table->timestamps();
        });
    }

    protected function makeLink(array $overrides = []): ReferralLink
    {
        return ReferralLink::query()->create(array_merge([
            'code' => Str::lower(Str::random(8)),
            'owner_name' => 'Karam',
            'phone' => '966599405618',
            'is_active' => true,
            'share_points_reward' => 1,
            'signup_points_reward' => 25,
            'daily_share_cap' => 10,
        ], $overrides));
    }

    protected function makeUser(array $overrides = []): User
    {
        return User::query()->create(array_merge([
            'uuid' => (string) Str::uuid(),
            'first_name' => 'Test',
            'second_name' => 'User',
            'email' => Str::uuid().'@example.com',
            'phone' => '9665'.random_int(10000000, 99999999),
            'password' => bcrypt('password'),
            'active' => 1,
        ], $overrides));
    }

    protected function browserRequest(string $ip = '203.0.113.10'): Request
    {
        $request = Request::create('/r/test', 'GET', [], [], [], [
            'REMOTE_ADDR' => $ip,
            'HTTP_USER_AGENT' => 'Mozilla/5.0 (Linux; Android 14) AppleWebKit/537.36 Chrome/120.0.0.0',
        ]);
        $request->setLaravelSession($this->app['session']->driver());

        return $request;
    }
}

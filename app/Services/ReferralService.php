<?php

namespace App\Services;

use App\Models\PointTransaction;
use App\Models\ReferralEvent;
use App\Models\ReferralLink;
use App\Models\User;
use App\Support\StorePhone;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class ReferralService
{
    public function createForUser(User $user, array $overrides = []): ReferralLink
    {
        $existing = ReferralLink::query()->where('user_id', $user->id)->orderBy('id')->first();

        if ($existing) {
            return $existing;
        }

        $phone = StorePhone::normalize($user->phone);

        return ReferralLink::query()->create(array_merge([
            'code' => $this->uniqueCode($user->getAttributes()['referral_code'] ?? null),
            'user_id' => $user->id,
            'owner_name' => $user->full_name ?: (string) $user->phone,
            'phone' => $phone,
            'is_active' => true,
        ], $this->sanitizeOverrides($overrides)));
    }

    public function createGuestLink(string $ownerName, string $phone, ?string $customCode = null, array $overrides = []): ReferralLink
    {
        $ownerName = trim($ownerName);
        $normalizedPhone = StorePhone::normalize($phone);

        if ($ownerName === '') {
            throw new RuntimeException(__('referrals.owner_name_required'));
        }

        return ReferralLink::query()->create(array_merge([
            'code' => $this->uniqueCode($customCode),
            'user_id' => null,
            'owner_name' => $ownerName,
            'phone' => $normalizedPhone,
            'is_active' => true,
        ], $this->sanitizeOverrides($overrides)));
    }

    /**
     * @return array{recorded: bool, rewarded: bool, reason: ?string}
     */
    public function recordVisitAndReward(ReferralLink $link, Request $request): array
    {
        if (! $link->is_active) {
            return ['recorded' => false, 'rewarded' => false, 'reason' => 'inactive'];
        }

        $this->persistAttribution($link, $request);

        if ($this->isBot($request)) {
            return ['recorded' => false, 'rewarded' => false, 'reason' => 'bot'];
        }

        $visitorHash = $this->visitorHash($request);
        $today = now()->toDateString();

        $alreadyToday = ReferralEvent::query()
            ->where('referral_link_id', $link->id)
            ->where('event_type', ReferralEvent::TYPE_SHARE_VISIT)
            ->where('visitor_hash', $visitorHash)
            ->whereDate('created_at', $today)
            ->exists();

        if ($alreadyToday) {
            return ['recorded' => false, 'rewarded' => false, 'reason' => 'duplicate'];
        }

        if ($this->isSelfVisit($link, $request, $visitorHash)) {
            ReferralEvent::query()->create([
                'referral_link_id' => $link->id,
                'event_type' => ReferralEvent::TYPE_SHARE_VISIT,
                'visitor_hash' => $visitorHash,
                'ip_hash' => $this->hashValue($request->ip()),
                'user_agent_hash' => $this->hashValue((string) $request->userAgent()),
                'status' => ReferralEvent::STATUS_REJECTED,
                'rejection_reason' => 'self_visit',
                'utm_params' => $this->utmParams($request),
            ]);

            return ['recorded' => true, 'rewarded' => false, 'reason' => 'self'];
        }

        return DB::transaction(function () use ($link, $request, $visitorHash, $today) {
            $locked = ReferralLink::query()->whereKey($link->id)->lockForUpdate()->firstOrFail();

            $event = ReferralEvent::query()->create([
                'referral_link_id' => $locked->id,
                'event_type' => ReferralEvent::TYPE_SHARE_VISIT,
                'visitor_hash' => $visitorHash,
                'ip_hash' => $this->hashValue($request->ip()),
                'user_agent_hash' => $this->hashValue((string) $request->userAgent()),
                'status' => ReferralEvent::STATUS_APPROVED,
                'utm_params' => $this->utmParams($request),
            ]);

            $locked->increment('total_shares');

            $rewardedToday = PointTransaction::query()
                ->where('referral_link_id', $locked->id)
                ->where('entry_type', PointTransaction::TYPE_SHARE_REWARD)
                ->whereDate('created_at', $today)
                ->count();

            if ($rewardedToday >= $locked->dailyShareCap()) {
                return ['recorded' => true, 'rewarded' => false, 'reason' => 'cap'];
            }

            $points = $locked->shareReward();

            if ($points <= 0) {
                return ['recorded' => true, 'rewarded' => false, 'reason' => 'zero_reward'];
            }

            $credited = $this->creditLedger(
                $locked,
                $points,
                PointTransaction::TYPE_SHARE_REWARD,
                'share:'.$locked->id.':'.$visitorHash.':'.$today,
                $event->id,
                null,
                'share_visit',
            );

            return ['recorded' => true, 'rewarded' => $credited, 'reason' => $credited ? null : 'idempotent'];
        });
    }

    public function attributeSignup(User $user, ?string $refCode, Request $request): ?ReferralEvent
    {
        if (filled($user->referred_by_link_id)) {
            return ReferralEvent::query()
                ->where('referred_user_id', $user->id)
                ->where('event_type', ReferralEvent::TYPE_SIGNUP)
                ->latest('id')
                ->first();
        }

        $code = $this->resolveRefCode($refCode, $request);

        if (! filled($code)) {
            return null;
        }

        $link = ReferralLink::query()->where('code', $code)->where('is_active', true)->first();

        if (! $link) {
            return null;
        }

        if ($this->isSelfReferral($link, $user, $request)) {
            return null;
        }

        return DB::transaction(function () use ($link, $user, $request) {
            $freshUser = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();

            if (filled($freshUser->referred_by_link_id)) {
                return ReferralEvent::query()
                    ->where('referred_user_id', $freshUser->id)
                    ->where('event_type', ReferralEvent::TYPE_SIGNUP)
                    ->latest('id')
                    ->first();
            }

            $locked = ReferralLink::query()->whereKey($link->id)->lockForUpdate()->firstOrFail();

            $event = ReferralEvent::query()->create([
                'referral_link_id' => $locked->id,
                'event_type' => ReferralEvent::TYPE_SIGNUP,
                'referred_user_id' => $freshUser->id,
                'visitor_hash' => $this->visitorHash($request),
                'ip_hash' => $this->hashValue($request->ip()),
                'user_agent_hash' => $this->hashValue((string) $request->userAgent()),
                'status' => ReferralEvent::STATUS_PENDING,
                'utm_params' => $this->utmParams($request),
            ]);

            $freshUser->forceFill(['referred_by_link_id' => $locked->id])->save();
            $locked->increment('total_signups');

            $shouldApprove = ! config('referrals.require_verification_for_signup_points')
                || $freshUser->hasVerifiedPhone()
                || filled($freshUser->email_verified_at);

            if ($shouldApprove) {
                $this->approveSignupEvent($event->fresh(), null);
            }

            return $event->fresh();
        });
    }

    public function approveSignupEvent(ReferralEvent $event, ?User $actor = null): void
    {
        if ($event->event_type !== ReferralEvent::TYPE_SIGNUP) {
            return;
        }

        DB::transaction(function () use ($event, $actor) {
            $lockedEvent = ReferralEvent::query()->whereKey($event->id)->lockForUpdate()->firstOrFail();

            if ($lockedEvent->status === ReferralEvent::STATUS_APPROVED) {
                return;
            }

            if ($lockedEvent->status === ReferralEvent::STATUS_REJECTED) {
                return;
            }

            $link = ReferralLink::query()->whereKey($lockedEvent->referral_link_id)->lockForUpdate()->firstOrFail();
            $points = $link->signupReward();

            $lockedEvent->update([
                'status' => ReferralEvent::STATUS_APPROVED,
                'rejection_reason' => null,
            ]);

            if ($points > 0) {
                $this->creditLedger(
                    $link,
                    $points,
                    PointTransaction::TYPE_SIGNUP_REWARD,
                    'signup:'.$lockedEvent->id,
                    $lockedEvent->id,
                    $actor?->id,
                    'signup_approved',
                );
            }
        });
    }

    public function rejectOrReverseEvent(ReferralEvent $event, string $reason, ?User $actor = null): void
    {
        DB::transaction(function () use ($event, $reason, $actor) {
            $lockedEvent = ReferralEvent::query()->whereKey($event->id)->lockForUpdate()->firstOrFail();
            $link = ReferralLink::query()->whereKey($lockedEvent->referral_link_id)->lockForUpdate()->firstOrFail();
            $wasApproved = $lockedEvent->status === ReferralEvent::STATUS_APPROVED;

            $lockedEvent->update([
                'status' => ReferralEvent::STATUS_REJECTED,
                'rejection_reason' => $reason,
            ]);

            if (! $wasApproved) {
                return;
            }

            $credited = PointTransaction::query()
                ->where('referral_event_id', $lockedEvent->id)
                ->whereIn('entry_type', [PointTransaction::TYPE_SHARE_REWARD, PointTransaction::TYPE_SIGNUP_REWARD])
                ->sum('points');

            $alreadyReversed = PointTransaction::query()
                ->where('referral_event_id', $lockedEvent->id)
                ->where('entry_type', PointTransaction::TYPE_REVERSAL)
                ->exists();

            if ($credited == 0 || $alreadyReversed) {
                return;
            }

            $this->creditLedger(
                $link,
                -1 * (int) $credited,
                PointTransaction::TYPE_REVERSAL,
                'reversal:'.$lockedEvent->id,
                $lockedEvent->id,
                $actor?->id,
                $reason,
            );

            if ($lockedEvent->event_type === ReferralEvent::TYPE_SIGNUP && $link->total_signups > 0) {
                $link->decrement('total_signups');
            }
        });
    }

    public function claimGuestLinksForVerifiedUser(User $user): int
    {
        if (! config('referrals.auto_claim_by_verified_phone')) {
            return 0;
        }

        if (! $user->hasVerifiedPhone() && blank($user->email_verified_at)) {
            return 0;
        }

        $variants = StorePhone::variants($user->phone);

        if ($variants === []) {
            return 0;
        }

        $claimed = 0;

        ReferralLink::query()
            ->whereNull('user_id')
            ->whereIn('phone', $variants)
            ->orderBy('id')
            ->each(function (ReferralLink $link) use ($user, &$claimed) {
                $link->update([
                    'user_id' => $user->id,
                    'owner_name' => $user->full_name ?: $link->owner_name,
                ]);
                $claimed++;
            });

        return $claimed;
    }

    public function onUserVerified(User $user): void
    {
        $this->claimGuestLinksForVerifiedUser($user);

        ReferralEvent::query()
            ->where('referred_user_id', $user->id)
            ->where('event_type', ReferralEvent::TYPE_SIGNUP)
            ->where('status', ReferralEvent::STATUS_PENDING)
            ->each(fn (ReferralEvent $event) => $this->approveSignupEvent($event, $user));
    }

    public function recalculateBalances(?ReferralLink $link = null): void
    {
        $query = ReferralLink::query()->when($link, fn ($builder) => $builder->whereKey($link->id));

        $query->orderBy('id')->each(function (ReferralLink $item) {
            $sum = (int) PointTransaction::query()->where('referral_link_id', $item->id)->sum('points');
            $item->update(['points_balance' => $sum]);
        });
    }

    public function adjustPoints(ReferralLink $link, int $points, ?User $actor = null, ?string $note = null): void
    {
        if ($points === 0) {
            return;
        }

        DB::transaction(function () use ($link, $points, $actor, $note) {
            $locked = ReferralLink::query()->whereKey($link->id)->lockForUpdate()->firstOrFail();
            $this->creditLedger(
                $locked,
                $points,
                PointTransaction::TYPE_ADMIN_ADJUSTMENT,
                'admin:'.$locked->id.':'.Str::uuid()->toString(),
                null,
                $actor?->id,
                $note,
            );
        });
    }

    public function rememberOwnerFingerprint(ReferralLink $link, Request $request): void
    {
        $hash = $this->visitorHash($request);
        $meta = $link->metadata ?? [];
        $hashes = collect($meta['owner_visitor_hashes'] ?? [])->push($hash)->unique()->take(20)->values()->all();
        $meta['owner_visitor_hashes'] = $hashes;
        $link->update(['metadata' => $meta]);
    }

    public function persistAttribution(ReferralLink $link, Request $request): void
    {
        $minutes = config('referrals.cookie_ttl_days', 30) * 1440;
        $name = config('referrals.cookie_name');

        $request->session()->put('ref_code', $link->code);
        $request->session()->put('ref_utm', $this->utmParams($request));

        Cookie::queue(
            cookie($name, $link->code, $minutes, '/', null, $request->isSecure(), true, false, 'lax')
        );
    }

    public function resolveRefCode(?string $explicit, Request $request): ?string
    {
        foreach ([$explicit, $request->query('ref'), $request->query('code'), $request->session()->get('ref_code'), $request->cookie(config('referrals.cookie_name'))] as $candidate) {
            if (is_string($candidate) && trim($candidate) !== '') {
                return trim($candidate);
            }
        }

        return null;
    }

    public function visitorHash(Request $request): string
    {
        return $this->hashValue(implode('|', [
            $request->ip(),
            strtolower((string) $request->userAgent()),
        ]));
    }

    public function isBot(Request $request): bool
    {
        $agent = strtolower((string) $request->userAgent());

        if ($agent === '') {
            return true;
        }

        foreach (config('referrals.bot_user_agent_patterns', []) as $pattern) {
            if ($pattern !== '' && str_contains($agent, strtolower((string) $pattern))) {
                return true;
            }
        }

        return false;
    }

    public function utmParams(Request $request): array
    {
        $params = [];

        foreach ($request->query() as $key => $value) {
            if (! is_string($key)) {
                continue;
            }

            if ($key === 'ref' || $key === 'code' || str_starts_with($key, 'utm_')) {
                if (is_scalar($value)) {
                    $params[$key] = (string) $value;
                }
            }
        }

        return $params;
    }

    public function displayInviterName(?string $name): string
    {
        $name = trim(preg_replace('/\s+/u', ' ', (string) $name));

        if ($name === '') {
            return '';
        }

        $parts = preg_split('/\s+/u', $name) ?: [];

        if ($parts === []) {
            return $name;
        }

        $normalized = array_map(static fn (string $part): string => mb_strtolower($part), $parts);

        if (count($parts) > 1 && count(array_unique($normalized)) === 1) {
            return $parts[0];
        }

        $collapsed = [];

        foreach ($parts as $index => $part) {
            if ($index === 0 || mb_strtolower($part) !== mb_strtolower($parts[$index - 1])) {
                $collapsed[] = $part;
            }
        }

        return implode(' ', $collapsed);
    }

    public function registrationUrl(ReferralLink $link, Request $request): string
    {
        $query = array_merge($this->utmParams($request), ['ref' => $link->code]);

        return url('/join?'.http_build_query($query));
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    protected function sanitizeOverrides(array $overrides): array
    {
        return collect($overrides)
            ->only(['share_points_reward', 'signup_points_reward', 'daily_share_cap', 'is_active', 'metadata', 'code'])
            ->all();
    }

    protected function uniqueCode(?string $preferred = null): string
    {
        $preferred = $preferred ? Str::lower(preg_replace('/[^a-zA-Z0-9]/', '', $preferred) ?? '') : '';

        if ($preferred !== '' && ! ReferralLink::query()->where('code', $preferred)->exists()) {
            return $preferred;
        }

        $length = (int) config('referrals.code_length', 8);

        do {
            $code = Str::lower(Str::random($length));
        } while (ReferralLink::query()->where('code', $code)->exists());

        return $code;
    }

    protected function hashValue(?string $value): string
    {
        return hash('sha256', config('referrals.hash_salt').'|'.(string) $value);
    }

    protected function isSelfVisit(ReferralLink $link, Request $request, string $visitorHash): bool
    {
        $user = $request->user();

        if ($user && (int) $user->id === (int) $link->user_id) {
            return true;
        }

        $ownerHashes = $link->metadata['owner_visitor_hashes'] ?? [];

        return in_array($visitorHash, $ownerHashes, true);
    }

    protected function isSelfReferral(ReferralLink $link, User $user, Request $request): bool
    {
        if ($link->user_id && (int) $link->user_id === (int) $user->id) {
            return true;
        }

        $userPhone = StorePhone::normalize($user->phone);
        $linkPhones = StorePhone::variants($link->phone);
        $owner = $link->owner;

        if ($userPhone && in_array($userPhone, $linkPhones, true)) {
            return true;
        }

        if ($owner) {
            $ownerPhones = StorePhone::variants($owner->phone);

            if ($userPhone && in_array($userPhone, $ownerPhones, true)) {
                return true;
            }

            if (filled($user->email) && filled($owner->email) && strcasecmp((string) $user->email, (string) $owner->email) === 0) {
                return true;
            }
        }

        $visitorHash = $this->visitorHash($request);
        $ownerHashes = $link->metadata['owner_visitor_hashes'] ?? [];

        if (in_array($visitorHash, $ownerHashes, true)) {
            return true;
        }

        return false;
    }

    protected function creditLedger(
        ReferralLink $lockedLink,
        int $points,
        string $entryType,
        string $idempotencyKey,
        ?int $eventId,
        ?int $actorId,
        ?string $note,
    ): bool {
        try {
            PointTransaction::query()->create([
                'referral_link_id' => $lockedLink->id,
                'referral_event_id' => $eventId,
                'points' => $points,
                'entry_type' => $entryType,
                'idempotency_key' => $idempotencyKey,
                'actor_user_id' => $actorId,
                'note' => $note,
            ]);
        } catch (QueryException $exception) {
            if ($this->isUniqueIdempotencyFailure($exception)) {
                return false;
            }

            throw $exception;
        }

        $lockedLink->increment('points_balance', $points);

        return true;
    }

    protected function isUniqueIdempotencyFailure(QueryException $exception): bool
    {
        $sqlState = (string) ($exception->errorInfo[0] ?? '');
        $message = strtolower($exception->getMessage());

        return $sqlState === '23000' || str_contains($message, 'idempotency_key') || str_contains($message, 'unique');
    }
}

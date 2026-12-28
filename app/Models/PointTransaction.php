<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PointTransaction extends Model
{
    public const TYPE_SHARE_REWARD = 'share_reward';

    public const TYPE_SIGNUP_REWARD = 'signup_reward';

    public const TYPE_ADMIN_ADJUSTMENT = 'admin_adjustment';

    public const TYPE_REVERSAL = 'reversal';

    protected $guarded = [];

    protected $casts = [
        'points' => 'integer',
    ];

    public function link(): BelongsTo
    {
        return $this->belongsTo(ReferralLink::class, 'referral_link_id');
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(ReferralEvent::class, 'referral_event_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }
}

<?php

namespace App\Filament\Admin\Resources\ReferralLinkResource\Pages;

use App\Filament\Admin\Resources\ReferralLinkResource;
use App\Services\ReferralService;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateReferralLink extends CreateRecord
{
    protected static string $resource = ReferralLinkResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        return app(ReferralService::class)->createGuestLink(
            (string) ($data['owner_name'] ?? ''),
            (string) ($data['phone'] ?? ''),
            $data['code'] ?? null,
            [
                'share_points_reward' => $data['share_points_reward'] ?? null,
                'signup_points_reward' => $data['signup_points_reward'] ?? null,
                'daily_share_cap' => $data['daily_share_cap'] ?? null,
                'is_active' => $data['is_active'] ?? true,
            ],
        );
    }
}

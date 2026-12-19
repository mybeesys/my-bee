<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\Request;

class DevicePushTokenPersister
{
    public function persist(?User $user, Request $request): bool
    {
        if (! $user) {
            return false;
        }

        $updates = [];
        $token = $this->extractToken($request);

        if (is_string($token) && $token !== '') {
            $updates['fcm_token'] = $token;
        }

        $deviceId = $request->input('device_id')
            ?? $request->input('deviceId')
            ?? $request->header('Device-Id')
            ?? $request->header('X-Device-Id');

        if (is_string($deviceId) && trim($deviceId) !== '') {
            $updates['device_id'] = trim($deviceId);
        }

        if ($updates === []) {
            return false;
        }

        $user->forceFill($updates)->save();

        return isset($updates['fcm_token']);
    }

    public function extractToken(Request $request): ?string
    {
        $candidates = [
            $request->input('fcm_token'),
            $request->input('firebase_token'),
            $request->input('device_token'),
            $request->input('push_token'),
            $request->input('registration_id'),
            $request->input('fcmToken'),
            $request->input('firebaseToken'),
            $request->input('deviceToken'),
            $request->input('pushToken'),
            $request->input('data.fcm_token'),
            $request->input('data.fcmToken'),
            $request->input('user.fcm_token'),
            $request->query('fcm_token'),
            $request->query('fcmToken'),
            $request->header('Fcm-Token'),
            $request->header('X-Fcm-Token'),
            $request->header('Firebase-Token'),
            $request->header('Device-Token'),
        ];

        foreach ($candidates as $candidate) {
            if (is_string($candidate) && trim($candidate) !== '') {
                return trim($candidate);
            }
        }

        $maybeToken = $request->input('token');

        if (is_string($maybeToken) && strlen(trim($maybeToken)) >= 80) {
            return trim($maybeToken);
        }

        return null;
    }
}

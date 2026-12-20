<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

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

        $deviceId = $this->extractDeviceId($request);

        if (is_string($deviceId) && $deviceId !== '') {
            $updates['device_id'] = $deviceId;
        }

        if ($updates === []) {
            if ($this->shouldLogMissingToken($request)) {
                Log::info('fcm.token_missing', [
                    'user_id' => $user->id,
                    'path' => $request->path(),
                    'method' => $request->method(),
                    'input_keys' => $this->inputKeys($request->all()),
                    'header_keys' => array_keys($request->headers->all()),
                ]);
            }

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
            $request->input('notification_token'),
            $request->input('fcmToken'),
            $request->input('firebaseToken'),
            $request->input('deviceToken'),
            $request->input('pushToken'),
            $request->input('fcmtoken'),
            $request->input('data.fcm_token'),
            $request->input('data.fcmToken'),
            $request->input('user.fcm_token'),
            $request->query('fcm_token'),
            $request->query('fcmToken'),
            $request->header('Fcm-Token'),
            $request->header('X-Fcm-Token'),
            $request->header('Firebase-Token'),
            $request->header('Device-Token'),
            $request->header('X-Device-Token'),
            $request->header('X-Push-Token'),
        ];

        foreach ($candidates as $candidate) {
            $normalized = $this->normalizeToken($candidate);
            if ($normalized) {
                return $normalized;
            }
        }

        foreach ($this->walk($request->all()) as [$key, $value]) {
            if (! $this->keySuggestsToken((string) $key)) {
                continue;
            }

            $normalized = $this->normalizeToken($value);
            if ($normalized) {
                return $normalized;
            }
        }

        foreach ($this->walk($request->all()) as [, $value]) {
            if ($this->looksLikeFcmToken($value)) {
                return trim((string) $value);
            }
        }

        return $this->normalizeToken($request->input('token'));
    }

    protected function extractDeviceId(Request $request): ?string
    {
        $candidates = [
            $request->input('device_id'),
            $request->input('deviceId'),
            $request->header('Device-Id'),
            $request->header('X-Device-Id'),
        ];

        foreach ($candidates as $candidate) {
            if (is_string($candidate) && trim($candidate) !== '') {
                return trim($candidate);
            }
        }

        return null;
    }

    protected function normalizeToken(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $token = trim($value);

        if ($token === '') {
            return null;
        }

        if ($this->looksLikeFcmToken($token) || strlen($token) >= 80) {
            return $token;
        }

        return null;
    }

    protected function looksLikeFcmToken(mixed $value): bool
    {
        if (! is_string($value)) {
            return false;
        }

        $token = trim($value);

        if (str_contains($token, ':APA91')) {
            return true;
        }

        return strlen($token) >= 100 && (bool) preg_match('/^[A-Za-z0-9_\-:]+$/', $token);
    }

    protected function keySuggestsToken(string $key): bool
    {
        $key = strtolower($key);

        return str_contains($key, 'fcm')
            || str_contains($key, 'firebase')
            || str_contains($key, 'push')
            || str_contains($key, 'device_token')
            || str_contains($key, 'devicetoken')
            || str_contains($key, 'registration')
            || $key === 'token';
    }

    /**
     * @return list<array{0: string, 1: mixed}>
     */
    protected function walk(mixed $data, string $prefix = ''): array
    {
        if (! is_array($data)) {
            return $prefix === '' ? [] : [[$prefix, $data]];
        }

        $items = [];

        foreach ($data as $key => $value) {
            $path = $prefix === '' ? (string) $key : $prefix.'.'.$key;

            if (is_array($value)) {
                $items = array_merge($items, $this->walk($value, $path));
            } else {
                $items[] = [$path, $value];
            }
        }

        return $items;
    }

    /**
     * @param  array<mixed, mixed>  $input
     * @return list<string>
     */
    protected function inputKeys(array $input): array
    {
        return array_values(array_map(fn ($pair) => $pair[0], $this->walk($input)));
    }

    protected function shouldLogMissingToken(Request $request): bool
    {
        $path = $request->path();

        return str_contains($path, 'login')
            || str_contains($path, 'register')
            || str_contains($path, 'fcm')
            || str_contains($path, 'firebase')
            || str_contains($path, 'device-token')
            || str_contains($path, 'me');
    }
}

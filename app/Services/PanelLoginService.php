<?php

namespace App\Services;

use App\Models\User;
use Filament\Facades\Filament;
use Filament\Models\Contracts\FilamentUser;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use InvalidArgumentException;

class PanelLoginService
{
    public const ERROR_FAILED = 'failed';

    public const ERROR_NO_ROLE = 'no_role';

    public const ERROR_INACTIVE = 'inactive';

    public const ERROR_NO_TENANTS = 'no_tenants';

    public static function instance(): self
    {
        return new self();
    }

    public function login(string $identifier, string $password, bool $remember = false, ?Request $request = null): User
    {
        $request ??= request();
        $this->bindPanelFromRequest($request);

        $identifier = trim($identifier);

        if ($identifier === '' || $password === '') {
            throw new InvalidArgumentException(self::ERROR_FAILED);
        }

        $user = User::findForLoginIdentifier($identifier, ['roles', 'tenants']);

        if (! $user) {
            throw new InvalidArgumentException(self::ERROR_FAILED);
        }

        if ($user->roles->isEmpty()) {
            throw new InvalidArgumentException(self::ERROR_NO_ROLE);
        }

        if (! Hash::check($password, $user->password)) {
            throw new InvalidArgumentException(self::ERROR_FAILED);
        }

        if (! $user->active) {
            throw new InvalidArgumentException(self::ERROR_INACTIVE);
        }

        if (! $user->hasRole(User::ROLE_CLIENT) && $user->tenants->isEmpty()) {
            throw new InvalidArgumentException(self::ERROR_NO_TENANTS);
        }

        $panel = Filament::getCurrentPanel();

        if (
            $user instanceof FilamentUser
            && $panel
            && ! $user->canAccessPanel($panel)
        ) {
            throw new InvalidArgumentException(self::ERROR_FAILED);
        }

        $guard = Filament::auth();
        $guard->login($user, $remember);

        $request->session()->regenerate();
        $request->session()->put(
            'password_hash_'.Filament::getAuthGuard(),
            $user->getAuthPassword(),
        );
        $this->forgetLoginIntended();

        return $guard->user();
    }

    public function bindPanelFromRequest(?Request $request = null): void
    {
        $request ??= request();
        $host = strtolower((string) ($request?->getHost() ?: ''));
        $panelId = str_starts_with($host, 'admin.') ? 'admin' : 'tenant';

        Filament::setCurrentPanel(Filament::getPanel($panelId));
    }

    public function identifierFromRequest(Request $request): string
    {
        $data = $request->input('data');

        if (is_array($data)) {
            foreach (['email_or_phone', 'email'] as $key) {
                if (! empty($data[$key])) {
                    return trim((string) $data[$key]);
                }
            }
        }

        foreach (['email_or_phone', 'email', 'data.email_or_phone', 'data.email'] as $key) {
            $value = $request->input($key);

            if (is_string($value) && trim($value) !== '') {
                return trim($value);
            }
        }

        return '';
    }

    public function passwordFromRequest(Request $request): string
    {
        $data = $request->input('data');

        if (is_array($data) && isset($data['password']) && is_string($data['password']) && $data['password'] !== '') {
            return $data['password'];
        }

        foreach (['password', 'data.password'] as $key) {
            $value = $request->input($key);

            if (is_string($value) && $value !== '') {
                return $value;
            }
        }

        return '';
    }

    public function rememberFromRequest(Request $request): bool
    {
        $data = $request->input('data');

        if (is_array($data) && array_key_exists('remember', $data)) {
            return (bool) $data['remember'];
        }

        return $request->boolean('remember');
    }

    public function errorMessage(string $code): string
    {
        return match ($code) {
            self::ERROR_NO_ROLE => 'This account does not have any role configuration, please contact your administrator',
            self::ERROR_INACTIVE => 'Account inactive, please contact support.',
            self::ERROR_NO_TENANTS => 'You don`t have access to any activities, please contact your administrator.',
            default => __('filament-panels::pages/auth/login.messages.failed'),
        };
    }

    protected function forgetLoginIntended(): void
    {
        $intended = session('url.intended');

        if (! is_string($intended) || filament_url_is_login($intended)) {
            session()->forget('url.intended');
        }
    }
}

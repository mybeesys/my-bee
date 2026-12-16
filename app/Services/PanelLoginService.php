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

        if (! Filament::auth()->attempt($user->loginCredentialsForIdentifier($identifier, $password), $remember)) {
            throw new InvalidArgumentException(self::ERROR_FAILED);
        }

        $authUser = Filament::auth()->user();

        if (
            $authUser instanceof FilamentUser
            && Filament::getCurrentPanel()
            && ! $authUser->canAccessPanel(Filament::getCurrentPanel())
        ) {
            Filament::auth()->logout();

            throw new InvalidArgumentException(self::ERROR_FAILED);
        }

        session()->regenerate();
        $this->forgetLoginIntended();

        return $authUser;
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

        if (is_array($data) && array_key_exists('email_or_phone', $data)) {
            return trim((string) $data['email_or_phone']);
        }

        return trim((string) (
            $request->input('email_or_phone')
            ?: $request->input('email')
            ?: $request->input('data.email_or_phone')
            ?: $request->input('data.email')
            ?: ''
        ));
    }

    public function passwordFromRequest(Request $request): string
    {
        $data = $request->input('data');

        if (is_array($data) && array_key_exists('password', $data)) {
            return (string) $data['password'];
        }

        return (string) (
            $request->input('password')
            ?: $request->input('data.password')
            ?: ''
        );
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

        if (! is_string($intended) || $intended === '') {
            return;
        }

        $path = trim((string) (parse_url($intended, PHP_URL_PATH) ?: ''), '/');

        if (in_array($path, ['login', 'auth/login'], true) || str_ends_with($path, '/login')) {
            session()->forget('url.intended');
        }
    }
}

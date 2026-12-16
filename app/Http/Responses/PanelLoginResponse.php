<?php

namespace App\Http\Responses;

use Filament\Http\Responses\Auth\Contracts\LoginResponse as LoginResponseContract;
use Illuminate\Http\RedirectResponse;
use Livewire\Features\SupportRedirects\Redirector;

class PanelLoginResponse implements LoginResponseContract
{
    public function toResponse($request): RedirectResponse|Redirector
    {
        $this->forgetLoginIntended();

        return redirect()->intended(filament_panel_home_url());
    }

    protected function forgetLoginIntended(): void
    {
        $intended = session('url.intended');

        if (! is_string($intended) || $intended === '') {
            return;
        }

        if ($this->isLoginUrl($intended)) {
            session()->forget('url.intended');
        }
    }

    protected function isLoginUrl(string $url): bool
    {
        $path = trim((string) (parse_url($url, PHP_URL_PATH) ?: ''), '/');

        return $path === 'login'
            || $path === 'auth/login'
            || str_ends_with($path, '/login');
    }
}

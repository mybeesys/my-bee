<?php

namespace App\Http\Responses;

use Filament\Http\Responses\Auth\Contracts\LoginResponse as LoginResponseContract;
use Illuminate\Http\RedirectResponse;
use Livewire\Features\SupportRedirects\Redirector;

class PanelLoginResponse implements LoginResponseContract
{
    public function toResponse($request): RedirectResponse|Redirector
    {
        $intended = session('url.intended');

        if (is_string($intended) && filament_url_is_login($intended)) {
            session()->forget('url.intended');
        }

        return redirect()->to(filament_panel_home_url());
    }
}

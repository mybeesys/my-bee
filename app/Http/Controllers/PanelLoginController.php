<?php

namespace App\Http\Controllers;

use App\Services\PanelLoginService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

class PanelLoginController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        if ($request->hasHeader('X-Livewire') || is_array($request->input('components'))) {
            return redirect()->to(panel_login_url(), 303);
        }

        $service = PanelLoginService::instance();

        try {
            $service->login(
                $service->identifierFromRequest($request),
                $service->passwordFromRequest($request),
                $service->rememberFromRequest($request),
                $request,
            );
        } catch (InvalidArgumentException $exception) {
            return redirect()
                ->to(panel_login_url())
                ->withInput($request->only('email_or_phone'))
                ->withErrors([
                    'email_or_phone' => $service->errorMessage($exception->getMessage()),
                ]);
        }

        return redirect()->intended(filament_panel_home_url());
    }
}

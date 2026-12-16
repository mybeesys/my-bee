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
        $service = PanelLoginService::instance();

        try {
            $service->login(
                $service->identifierFromRequest($request),
                $service->passwordFromRequest($request),
                $service->rememberFromRequest($request),
                $request,
            );
        } catch (InvalidArgumentException $exception) {
            $message = $service->errorMessage($exception->getMessage());

            return redirect()
                ->to(panel_login_url(), 303)
                ->withInput($request->only(['email_or_phone', 'email']))
                ->withErrors([
                    'data.email_or_phone' => $message,
                    'email_or_phone' => $message,
                ]);
        }

        return redirect()->to(filament_panel_home_url(), 303);
    }
}

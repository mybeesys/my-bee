<?php

namespace App\Exceptions;

use App\Http\Controllers\PanelLoginController;
use App\Traits\HttpResponses;
use Filament\Facades\Filament;
use Illuminate\Foundation\Exceptions\Handler as ExceptionHandler;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Pipeline\Pipeline;
use Illuminate\Session\TokenMismatchException;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Throwable;

class Handler extends ExceptionHandler
{
    use HttpResponses;
    /**
     * The list of the inputs that are never flashed to the session on validation exceptions.
     *
     * @var array<int, string>
     */
    protected $dontFlash = [
        'current_password',
        'password',
        'password_confirmation',
    ];

    /**
     * Register the exception handling callbacks for the application.
     */
    public function register(): void
    {
        $this->reportable(function (Throwable $e) {
            //
        });
    }

    public function render($request, Throwable $e)
    {
        if ($this->isLivewireRequest($request)) {
            return parent::render($request, $e);
        }

        if ($request->is('api/*') && $request->expectsJson()) {
            try {
                parent::report($e);
            } catch (Throwable) {
                //
            }

            if ($e->getCode() !== 400) {
                return $this->error($e)->respond();
            }
        }

        if ($e instanceof MethodNotAllowedHttpException && $this->isNativePanelLoginPost($request)) {
            return $this->handleNativePanelLoginPost($request);
        }

        if ($e instanceof TokenMismatchException && $this->shouldRedirectExpiredSessionToLogin($request)) {
            return redirect()->guest($this->resolveLoginUrl());
        }

        return parent::render($request, $e);
    }

    protected function isLivewireRequest($request): bool
    {
        return $request->hasHeader('X-Livewire')
            || $request->is('livewire/*')
            || is_array($request->input('components'));
    }

    protected function isNativePanelLoginPost($request): bool
    {
        if (! $request->isMethod('POST') || $request->is('api/*') || $request->is('livewire/*')) {
            return false;
        }

        $path = trim((string) $request->path(), '/');
        $routeName = (string) ($request->route()?->getName() ?? '');

        return $path === 'login' || $routeName === 'login';
    }

    protected function handleNativePanelLoginPost($request)
    {
        try {
            return app(Pipeline::class)
                ->send($request)
                ->through([
                    \App\Http\Middleware\EncryptCookies::class,
                    \Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse::class,
                    \Illuminate\Session\Middleware\StartSession::class,
                    \Illuminate\View\Middleware\ShareErrorsFromSession::class,
                    \App\Http\Middleware\VerifyCsrfToken::class,
                ])
                ->then(fn ($request) => app(PanelLoginController::class)->store($request));
        } catch (TokenMismatchException) {
            return redirect()->guest($this->resolveLoginUrl());
        } catch (HttpResponseException $exception) {
            return $exception->getResponse();
        }
    }

    protected function shouldRedirectExpiredSessionToLogin($request): bool
    {
        if ($request->is('api/*') || $request->is('livewire/*')) {
            return false;
        }

        $routeName = (string) ($request->route()?->getName() ?? '');
        $path = trim((string) $request->path(), '/');

        return str_starts_with($routeName, 'filament.')
            || $path === 'login'
            || $routeName === 'login'
            || $routeName === 'login.store';
    }

    protected function resolveLoginUrl(): string
    {
        try {
            return Filament::getLoginUrl() ?: panel_login_url();
        } catch (Throwable) {
            return panel_login_url();
        }
    }
}

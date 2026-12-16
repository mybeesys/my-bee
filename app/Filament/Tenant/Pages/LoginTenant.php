<?php

namespace App\Filament\Tenant\Pages;

use App\Models\TenantUser;
use App\Rules\InternationalPhoneRule;
use App\Services\PanelLoginService;
use DanHarrin\LivewireRateLimiting\Exceptions\TooManyRequestsException;
use DanHarrin\LivewireRateLimiting\WithRateLimiting;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Facades\Filament;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Component;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\View;
use Filament\Forms\Form;
use Filament\Http\Responses\Auth\Contracts\LoginResponse;
use Filament\Notifications\Notification;
use Filament\Pages\Concerns\InteractsWithFormActions;
use Filament\Pages\SimplePage;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;


class LoginTenant extends SimplePage
{
    use InteractsWithFormActions;
    use WithRateLimiting;

    /**
     * @var view-string
     */
    protected static string $view = 'filament.tenant.pages.auth.login';

    protected static string $layout = 'filament.tenant.layout.login';

    protected static ?string $slug = 'login';

    /**
     * @var array<string, mixed> | null
     */
    public ?array $data = [];

    public function mount(): void
    {
        if ($lang = request()->query('lang')) {
            $supported = config('system.supported_languages', ['ar', 'en']);

            if (in_array($lang, $supported, true)) {
                session(['locale' => $lang]);
                app()->setLocale($lang);
            }
        }

        if (Filament::auth()->check()) {
            $this->redirect(filament_panel_home_url(), navigate: false);

            return;
        }

        $this->form->fill();
    }

    public function hasLogo(): bool
    {
        return false;
    }

    protected bool $hasTopbar = false;

    public function authenticate(): ?LoginResponse
    {
        try {
            $this->rateLimit(5);
        } catch (TooManyRequestsException $exception) {
            Notification::make()
                ->title(__('filament-panels::pages/auth/login.notifications.throttled.title', [
                    'seconds' => $exception->secondsUntilAvailable,
                    'minutes' => ceil($exception->secondsUntilAvailable / 60),
                ]))
                ->body(array_key_exists('body', __('filament-panels::pages/auth/login.notifications.throttled') ?: []) ? __('filament-panels::pages/auth/login.notifications.throttled.body', [
                    'seconds' => $exception->secondsUntilAvailable,
                    'minutes' => ceil($exception->secondsUntilAvailable / 60),
                ]) : null)
                ->danger()
                ->send();

            return null;
        }

        $data = $this->form->getState();
        $service = PanelLoginService::instance();

        try {
            $service->login(
                trim((string) $data['email_or_phone']),
                (string) $data['password'],
                (bool) ($data['remember'] ?? false),
            );
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (\InvalidArgumentException $exception) {
            if ($exception->getMessage() === PanelLoginService::ERROR_NO_TENANTS) {
                Notification::make()
                    ->title('Information')
                    ->body($service->errorMessage(PanelLoginService::ERROR_NO_TENANTS))
                    ->warning()
                    ->seconds(10)
                    ->send();

                return null;
            }

            if ($exception->getMessage() === PanelLoginService::ERROR_FAILED) {
                $this->throwFailureValidationException();
            }

            $this->throwCustomFailureValidationException($service->errorMessage($exception->getMessage()));
        } catch (\Throwable $exception) {
            try {
                report($exception);
            } catch (\Throwable) {
                //
            }
            $this->throwCustomFailureValidationException(__('filament-panels::pages/auth/login.messages.failed'));
        }

        return app(LoginResponse::class);
    }

    protected function throwFailureValidationException(): never
    {
        throw ValidationException::withMessages([
            'data.email_or_phone' => __('filament-panels::pages/auth/login.messages.failed'),
        ]);
    }

    protected function throwCustomFailureValidationException($message): never
    {
        throw ValidationException::withMessages([
            'data.email_or_phone' => $message,
        ]);
    }

    public function form(Form $form): Form
    {
        return $form;
    }

    /**
     * @return array<int | string, string | Form>
     */
    protected function getForms(): array
    {
        return [
            'form' => $this->form(
                $this->makeForm()
                    ->schema([
                        $this->getEmailFormComponent(),
                        $this->getPasswordFormComponent(),
                        $this->getRememberFormComponent(),
                        View::make('components.loading'),
                    ])
                    ->statePath('data'),
            ),
        ];
    }

    protected function getEmailFormComponent(): Component
    {
        return TextInput::make('email_or_phone')
            ->label(__('fields.login_email_or_username'))
            ->placeholder('admin@admin.com')
            ->required()
            ->autocomplete('username')
            ->autofocus()
            ->extraInputAttributes([
                'tabindex' => 1,
                'class' => 'tenant-login-input',
                'name' => 'email_or_phone',
            ]);
    }

    protected function getPasswordFormComponent(): Component
    {
        return TextInput::make('password')
            ->label(__('fields.password'))
            ->password()
            ->revealable()
            ->autocomplete('current-password')
            ->required()
            ->extraInputAttributes([
                'tabindex' => 2,
                'class' => 'tenant-login-input',
                'name' => 'password',
            ]);
    }

    protected function getRememberFormComponent(): Component
    {
        return Checkbox::make('remember')
            ->label(__('filament-panels::pages/auth/login.form.remember.label'))
            ->extraAttributes(['class' => 'tenant-login-remember'])
            ->extraInputAttributes(['name' => 'remember']);
    }

    public function getTitle(): string|Htmlable
    {
        return '';
    }

    public function getHeading(): string|Htmlable
    {
        return '';
    }

    /**
     * @return array<Action | ActionGroup>
     */
    protected function getFormActions(): array
    {
        return [
            $this->getAuthenticateFormAction(),
        ];
    }

    protected function getAuthenticateFormAction(): Action
    {
        return Action::make('authenticate')
            ->label(__('fields.login_submit'))
            ->color('primary')
            ->submit('authenticate')
            ->extraAttributes(['class' => 'tenant-login-submit-btn']);
    }

    protected function hasFullWidthFormActions(): bool
    {
        return true;
    }
}

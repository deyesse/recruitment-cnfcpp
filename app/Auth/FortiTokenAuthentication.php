<?php

namespace App\Auth;

use App\Support\SecurityAudit;
use Closure;
use Filament\Actions\Action;
use Filament\Auth\MultiFactor\App\Actions\RegenerateAppAuthenticationRecoveryCodesAction;
use Filament\Auth\MultiFactor\App\Actions\SetUpAppAuthenticationAction;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthentication;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthenticationRecovery;
use Filament\Facades\Filament;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;

class FortiTokenAuthentication extends AppAuthentication
{
    /**
     * Strict RFC 6238 tolerance (±2 steps = ±60s) for FortiToken Mobile.
     */
    protected int $codeWindow = 2;

    public function verifyCode(string $code, ?string $secret = null, bool $shouldPreventCodeReuse = false): bool
    {
        $normalized = preg_replace('/\s+/', '', trim($code)) ?? trim($code);
        /** @var HasAppAuthentication|null $user */
        $user = Filament::auth()->user();
        $resolvedSecret = $secret ?? ($user ? $this->getSecret($user) : null);

        if (blank($resolvedSecret)) {
            return false;
        }

        if ((bool) $this->google2FA->verifyKey($resolvedSecret, $normalized, $this->getCodeWindow())) {
            if ($shouldPreventCodeReuse && $user instanceof Authenticatable) {
                $replayKey = 'fortitoken_replay:' . $user->getAuthIdentifier() . ':' . hash('sha256', $normalized);
                if (! Cache::add($replayKey, true, 90)) {
                    return false;
                }
            }

            return true;
        }

        // Detect server/client clock drift (±15 minutes) for security log diagnostics without weakening verification
        if ((bool) $this->google2FA->verifyKey($resolvedSecret, $normalized, 30)) {
            SecurityAudit::log('fortitoken_clock_drift_detected', [
                'server_utc' => now()->utc()->toIso8601String(),
            ], $user instanceof Authenticatable ? $user : null);
        }

        return false;
    }

    /**
     * Do not allow self-service disabling of mandatory 2FA from the user profile.
     * Only Super Admin (via UsersTable or CLI `admin:reset-2fa`) can reset a user's FortiToken.
     *
     * @return array<Action>
     */
    public function getActions(): array
    {
        $user = Filament::auth()->user();

        return [
            SetUpAppAuthenticationAction::make($this)
                ->hidden(fn (): bool => $this->isEnabled($user)),
            RegenerateAppAuthenticationRecoveryCodesAction::make($this)
                ->visible(fn (): bool => $this->isEnabled($user) && $this->isRecoverable() && $this->canRegenerateRecoveryCodes()),
        ];
    }

    /**
     * Verify a recovery code and immediately consume it (single-use per OWASP ASVS V2.8.5).
     */
    public function verifyAndConsumeRecoveryCode(string $recoveryCode, ?HasAppAuthenticationRecovery $user = null): bool
    {
        $user ??= Filament::auth()->user();

        if (! ($user instanceof HasAppAuthenticationRecovery)) {
            return false;
        }

        $codes = $this->getRecoveryCodes($user);

        foreach ($codes as $index => $hashedRecoveryCode) {
            if (Hash::check($recoveryCode, $hashedRecoveryCode)) {
                unset($codes[$index]);
                $user->saveAppAuthenticationRecoveryCodes(array_values($codes));

                SecurityAudit::log('fortitoken_recovery_code_used', [
                    'target_user_id' => method_exists($user, 'getAuthIdentifier') ? $user->getAuthIdentifier() : null,
                    'remaining_codes' => count($codes),
                ], $user instanceof Authenticatable ? $user : null);

                return true;
            }
        }

        return false;
    }

    /**
     * @param  Authenticatable&HasAppAuthentication&HasAppAuthenticationRecovery  $user
     */
    public function getChallengeFormComponents(Authenticatable $user): array
    {
        $isRecoverable = $this->isRecoverable();

        return [
            TextInput::make('code')
                ->label(__('filament-panels::auth/multi-factor/app/provider.login_form.code.label'))
                ->placeholder('000000')
                ->autocomplete('one-time-code')
                ->autofocus()
                ->extraInputAttributes([
                    'inputmode' => 'numeric',
                    'maxlength' => '6',
                    'pattern' => '[0-9]{6}',
                    'dir' => 'ltr',
                    'style' => 'text-align:center;font-size:1.5rem;letter-spacing:0.5rem;font-family:monospace;font-weight:700;',
                ])
                ->belowContent(fn (Get $get): Action => Action::make('useRecoveryCode')
                    ->label(__('filament-panels::auth/multi-factor/app/provider.login_form.code.actions.use_recovery_code.label'))
                    ->link()
                    ->action(fn (Set $set) => $set('useRecoveryCode', true))
                    ->visible(fn (): bool => $isRecoverable && (! $get('useRecoveryCode'))))
                ->validationAttribute(__('filament-panels::auth/multi-factor/app/provider.login_form.code.validation_attribute'))
                ->required(fn (Get $get): bool => (! $isRecoverable) || blank($get('recoveryCode')))
                ->rule(function () use ($user): Closure {
                    return function (string $attribute, $value, Closure $fail) use ($user): void {
                        $normalized = trim((string) $value);
                        if ($normalized === '') {
                            return;
                        }

                        if (! $this->verifyCode($normalized, $this->getSecret($user))) {
                            $fail(__('filament-panels::auth/multi-factor/app/provider.login_form.code.messages.invalid'));

                            return;
                        }

                        // Anti-replay protection: a TOTP code can only be used once within the 90s window
                        $replayKey = 'fortitoken_replay:' . $user->getAuthIdentifier() . ':' . hash('sha256', $normalized);
                        if (! Cache::add($replayKey, true, 90)) {
                            $fail('تم استعمال هذا الرمز مسبقاً. يرجى انتظار الرمز الجديد في تطبيق FortiToken Mobile.');
                        }
                    };
                }),
            TextInput::make('recoveryCode')
                ->label(__('filament-panels::auth/multi-factor/app/provider.login_form.recovery_code.label'))
                ->validationAttribute(__('filament-panels::auth/multi-factor/app/provider.login_form.recovery_code.validation_attribute'))
                ->password()
                ->revealable(Filament::arePasswordsRevealable())
                ->rule(function () use ($user): Closure {
                    return function (string $attribute, mixed $value, Closure $fail) use ($user): void {
                        if (blank($value)) {
                            return;
                        }

                        if (is_string($value) && $this->verifyAndConsumeRecoveryCode($value, $user)) {
                            return;
                        }

                        $fail(__('filament-panels::auth/multi-factor/app/provider.login_form.recovery_code.messages.invalid'));
                    };
                })
                ->visible(fn (Get $get): bool => $isRecoverable && $get('useRecoveryCode')),
        ];
    }
}

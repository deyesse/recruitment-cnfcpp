<?php

namespace App\Filament\Resources\Users\Schemas;

use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;
use Illuminate\Validation\Rules\Password;

class UserForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->label('الاسم')
                    ->maxLength(255)
                    ->required(),

                Select::make('role')
                    ->label('الدور / الصلاحية')
                    ->options(function ($record) {
                        $authUser = auth()->user();
                        if ($authUser?->isSuperAdmin()) {
                            return [
                                'super_admin' => 'مدير فائق (Super Admin)',
                                'admin' => 'مدير (Admin)',
                                'gestionnaire' => 'متصرف (Gestionnaire)',
                            ];
                        }

                        if ($record && $record->id === $authUser?->id) {
                            return [
                                'admin' => 'مدير (Admin)',
                            ];
                        }

                        return [
                            'gestionnaire' => 'متصرف (Gestionnaire)',
                        ];
                    })
                    ->default('gestionnaire')
                    ->disabled(fn ($record) => $record && $record->id === auth()->id() && ! auth()->user()?->isSuperAdmin())
                    ->required(),

                TextInput::make('email')
                    ->label('البريد الإلكتروني')
                    ->email()
                    ->maxLength(255)
                    ->unique(ignoreRecord: true)
                    ->required(),

                DateTimePicker::make('email_verified_at')
                    ->native(false)
                    ->seconds(false)
                    ->displayFormat('d/m/Y H:i')
                    ->label('تاريخ التحقق من البريد الإلكتروني')
                    ->visible(fn () => (bool) auth()->user()?->isSuperAdmin()),

                TextInput::make('password')
                    ->label('كلمة المرور')
                    ->password()
                    ->revealable()
                    ->rule(Password::min(12)->mixedCase()->numbers()->symbols())
                    ->helperText('يجب أن تتكون كلمة المرور من 12 حرفاً على الأقل وتحتوي على حروف كبيرة وصغيرة وأرقام ورموز.')
                    ->required(fn (string $operation): bool => $operation === 'create')
                    ->dehydrated(fn (?string $state) => filled($state)),
            ]);
    }
}

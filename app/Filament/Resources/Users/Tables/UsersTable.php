<?php

namespace App\Filament\Resources\Users\Tables;

use App\Support\SecurityAudit;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class UsersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label('الاسم')
                    ->searchable(),

                TextColumn::make('role')
                    ->label('الدور / الصلاحية')
                    ->badge()
                    ->formatStateUsing(fn (?string $state) => match ($state) {
                        'super_admin' => 'مدير فائق (Super Admin)',
                        'admin' => 'مدير (Admin)',
                        'gestionnaire' => 'متصرف (Gestionnaire)',
                        default => $state ?? 'غير محدد',
                    })
                    ->color(fn (?string $state) => match ($state) {
                        'super_admin' => 'danger',
                        'admin' => 'warning',
                        'gestionnaire' => 'success',
                        default => 'gray',
                    }),

                TextColumn::make('email')
                    ->label('البريد الإلكتروني')
                    ->searchable(),

                TextColumn::make('fortitoken_status')
                    ->label('FortiToken (2FA)')
                    ->badge()
                    ->state(fn ($record) => $record->hasFortiTokenEnabled() ? 'مفعّل' : 'غير مفعّل (إلزامي عند الدخول)')
                    ->color(fn ($record) => $record->hasFortiTokenEnabled() ? 'success' : 'warning'),

                TextColumn::make('email_verified_at')
                    ->label('تم التحقق في')
                    ->dateTime()
                    ->sortable(),

                TextColumn::make('created_at')
                    ->label('تاريخ الإنشاء')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                //
            ])
            ->recordActions([
                EditAction::make()->label('تعديل'),
                Action::make('resetFortiToken')
                    ->label('إعادة تعيين FortiToken')
                    ->icon('heroicon-o-shield-exclamation')
                    ->color('danger')
                    ->visible(fn ($record) => (bool) auth()->user()?->isSuperAdmin() && $record->hasFortiTokenEnabled())
                    ->requiresConfirmation()
                    ->modalHeading('تأكيد إعادة تعيين المصادقة الثنائية (FortiToken)')
                    ->modalDescription('سيتم إلغاء مفتاح FortiToken الحالي ورموز الاسترداد الخاصة بهذا المستخدم، وسيُطلب منه مسح رمز QR جديد عبر FortiToken Mobile عند تسجيل الدخول القادم.')
                    ->modalSubmitActionLabel('نعم، إعادة التعيين')
                    ->action(function ($record) {
                        $record->resetFortiToken();

                        SecurityAudit::log('fortitoken_reset_by_super_admin', [
                            'target_user_id' => $record->id,
                            'target_email' => $record->email,
                        ]);

                        Notification::make()
                            ->title('تمت إعادة تعيين FortiToken بنجاح')
                            ->body("سيُطلب من المستخدم ({$record->email}) إعداد FortiToken Mobile من جديد عند الدخول القادم.")
                            ->success()
                            ->send();
                    }),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()
                        ->label('حذف المحدد')
                        ->visible(fn () => (bool) auth()->user()?->isSuperAdmin())
                        ->authorizeIndividualRecords('delete'),
                ]),
            ]);
    }
}

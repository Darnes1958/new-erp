<?php

namespace App\Filament\Admin\Resources\Users\Tables;

use App\Filament\Admin\Resources\Users\UserResource;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class UsersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(function (Builder $query): Builder {
                return $query
                    ->with(['roles', 'permissions'])
                    ->where('company', Auth::user()?->company)
                    ->where('is_prog', false);
            })
            ->columns([
                TextColumn::make('id')
                    ->label('الرقم')
                    ->sortable(),
                ImageColumn::make('avatar_path')
                    ->label('الصورة')
                    ->disk('public')
                    ->circular()
                    ->imageSize(40)
                    ->checkFileExistence(false),
                TextColumn::make('name')
                    ->label('الاسم')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('email')
                    ->label('البريد')
                    ->searchable(),
                TextColumn::make('city')
                    ->label('المدينة')
                    ->searchable()
                    ->placeholder(\App\Models\User::DEFAULT_CITY),
                TextColumn::make('roles.name')
                    ->label('الأدوار')
                    ->badge()
                    ->limitList(2)
                    ->expandableLimitedList(),
                TextColumn::make('permissions.name')
                    ->label('الصلاحيات')
                    ->badge()
                    ->limitList(3)
                    ->expandableLimitedList(),
                IconColumn::make('status')
                    ->label('الحالة')
                    ->boolean(),
                TextColumn::make('warehouse_id')
                    ->label('المخزن')
                    ->formatStateUsing(function (?int $state, User $record): ?string {
                        if (! $state || ! $record->company) {
                            return null;
                        }

                        return DB::connection($record->company)
                            ->table('warehouses')
                            ->where('id', $state)
                            ->value('name');
                    }),
                TextColumn::make('company')
                    ->label('الشركة')
                    ->visible(fn (): bool => (bool) Auth::user()?->is_prog),
            ])
            ->recordActions([
                EditAction::make()->iconButton(),
                Action::make('changePassword')
                    ->label('تغيير كلمة المرور')
                    ->icon('heroicon-o-key')
                    ->iconButton()
                    ->color('warning')
                    ->modalHeading('تغيير كلمة المرور')
                    ->modalSubmitActionLabel('حفظ')
                    ->visible(fn (): bool => (bool) Auth::user()?->is_prog)
                    ->schema([
                        TextInput::make('password')
                            ->label('كلمة المرور الجديدة')
                            ->password()
                            ->revealable()
                            ->required()
                            ->minLength(8)
                            ->confirmed(),
                        TextInput::make('password_confirmation')
                            ->label('تأكيد كلمة المرور')
                            ->password()
                            ->revealable()
                            ->required()
                            ->minLength(8),
                    ])
                    ->action(function (User $record, array $data): void {
                        $record->update([
                            'password' => $data['password'],
                        ]);

                        Notification::make()
                            ->title('تم تغيير كلمة المرور')
                            ->success()
                            ->send();
                    }),
                DeleteAction::make()->iconButton(),
            ])
            ->toolbarActions([
                BulkAction::make('editCity')
                    ->label('تعديل المدينة')
                    ->icon('heroicon-o-map-pin')
                    ->modalHeading('تعديل مدينة المستخدمين المحددين')
                    ->modalSubmitActionLabel('حفظ')
                    ->deselectRecordsAfterCompletion()
                    ->visible(fn (): bool => UserResource::canAccess())
                    ->schema([
                        TextInput::make('city')
                            ->label('المدينة')
                            ->default(User::DEFAULT_CITY)
                            ->placeholder(User::DEFAULT_CITY)
                            ->helperText('إذا تُرك الحقل فارغاً، سيتم تعيين المدينة إلى «درنه».')
                            ->string()
                            ->maxLength(100),
                    ])
                    ->action(function (Collection $records, array $data): void {
                        $actor = Auth::user();
                        abort_unless(
                            $actor instanceof User
                            && (int) $actor->status !== 0
                            && UserResource::canAccess(),
                            403,
                        );

                        $city = trim((string) ($data['city'] ?? ''));
                        if ($city === '') {
                            $city = User::DEFAULT_CITY;
                        }

                        $ids = $records->pluck('id')->unique()->values();
                        $connection = (new User)->getConnectionName();

                        DB::connection($connection)->transaction(function () use ($ids, $actor, $city): void {
                            $users = User::query()
                                ->whereKey($ids->all())
                                ->where('company', $actor->company)
                                ->where('is_prog', false)
                                ->lockForUpdate()
                                ->get();

                            abort_unless($users->count() === $ids->count(), 403);

                            foreach ($users as $user) {
                                abort_unless(UserResource::canEdit($user), 403);
                                $user->update(['city' => $city]);
                            }
                        });

                        Notification::make()
                            ->title('تم تعديل مدينة المستخدمين المحددين')
                            ->success()
                            ->send();
                    }),
            ]);
    }
}

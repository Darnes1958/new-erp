<?php

namespace App\Filament\Pages\Auth;

use Filament\Schemas\Schema;
use Filament\Forms\Components\TextInput;

class EditProfile extends \Filament\Auth\Pages\EditProfile
{
  public function form(Schema $schema): Schema
  {
    return $schema
      ->components([

        $this->getNameFormComponent(),
        TextInput::make('city')
            ->label('المدينة')
            ->helperText('تُستخدم لعرض أحوال الطقس. تُعطى الأولوية للمدن الليبية، ويمكنك تحديد الدولة بكتابة اسم المدينة ثم فاصلة ثم الدولة.')
            ->default(\App\Models\User::DEFAULT_CITY)
            ->afterStateHydrated(function (TextInput $component, mixed $state): void {
                if (trim((string) $state) === '') {
                    $component->state(\App\Models\User::DEFAULT_CITY);
                }
            })
            ->maxLength(100)
            ->dehydrateStateUsing(fn (?string $state): string => filled($state) && trim($state) !== '' ? trim($state) : \App\Models\User::DEFAULT_CITY),
        $this->getPasswordFormComponent(),
        $this->getPasswordConfirmationFormComponent(),
      ]);
  }
}

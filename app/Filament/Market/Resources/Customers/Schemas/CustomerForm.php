<?php

namespace App\Filament\Market\Resources\Customers\Schemas;

use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Auth;

class CustomerForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('بيانات الزبون')
                ->id('customer-form-keyboard')
                ->schema([
                    TextInput::make('name')
                        ->id('name')
                        ->label('الاسم')
                        ->required()
                        ->autofocus()
                        ->maxLength(255),
                    Select::make('customer_type_id')
                        ->id('customer_type_id')
                        ->label('التصنيف')
                        ->relationship('customerType', 'name')
                        ->searchable()
                        ->preload()
                        ->required()
                        ->default(1)
                        ->createOptionForm([
                            TextInput::make('name')
                                ->label('الاسم')
                                ->required()
                                ->maxLength(255),
                        ]),
                    TextInput::make('address')
                        ->id('address')
                        ->label('العنوان')
                        ->maxLength(255),
                    TextInput::make('mdar')
                        ->id('mdar')
                        ->label('مدار')
                        ->maxLength(255),
                    TextInput::make('libyana')
                        ->id('libyana')
                        ->label('لبيانا')
                        ->maxLength(255),
                    TextInput::make('card_no')
                        ->id('card_no')
                        ->label('رقم البطاقة')
                        ->maxLength(255),
                    Hidden::make('created_by')
                        ->default(fn () => Auth::id()),
                    View::make('filament.market.forms.customer-keyboard')
                        ->columnSpanFull(),
                ])->columns(2),
        ]);
    }
}

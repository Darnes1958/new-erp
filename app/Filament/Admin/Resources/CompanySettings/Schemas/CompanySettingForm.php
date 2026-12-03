<?php

namespace App\Filament\Admin\Resources\CompanySettings\Schemas;

use App\Models\CompanySetting;
use App\Support\FilamentSidebarStyle;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class CompanySettingForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('الشركة')->schema([
                TextInput::make('company')
                    ->label('اتصال قاعدة البيانات')
                    ->disabled()
                    ->dehydrated(false),
                Placeholder::make('company_name')
                    ->label('اسم الشركة')
                    ->content(fn (?CompanySetting $record): string => $record?->ourCompany?->display_name ?: '—'),
            ])->columns(2),
            Section::make('خصائص التشغيل')->schema([
                Toggle::make('has_expiry_dates')
                    ->label('تواريخ الصلاحية'),
                Toggle::make('has_dual_unit')
                    ->label('وحدة مزدوجة'),
                Toggle::make('multi_warehouse')
                    ->label('تعدد المخازن'),
                Toggle::make('wholesale_retail')
                    ->label('جملة وتجزئة'),
                Toggle::make('barcode_enabled')
                    ->label('الباركود'),
                Toggle::make('auto_price_update')
                    ->label('تحديث السعر تلقائياً'),
                Toggle::make('link_sales_to_installments')
                    ->label('ربط المبيعات بالأقساط'),
                Toggle::make('installment_by_payroll_bank')
                    ->label('الخصم حسب المصرف التجميعي')
                    ->helperText('عند الإيقاف يُسجَّل الخصم على فرع واحد.'),
                Toggle::make('aggregate_bank_ledger')
                    ->label('ترصيد الحساب التجميعي')
                    ->helperText('عند التفعيل يبدأ دفتر التجميعي والحساب الجاري من تاريخ ورصيد منقول، وتُتجاهل الحركات الأقدم في الرصيد.'),
            ])->columns(2),
            Section::make('رسائل الصفحة الرئيسية')->schema([
                Textarea::make('user_message')
                    ->label('رسالة النظام')
                    ->rows(4)
                    ->columnSpanFull(),
                Textarea::make('alert_message')
                    ->label('تنبيه مهم')
                    ->rows(3)
                    ->columnSpanFull(),
            ]),
            Section::make('القائمة الجانبية')->schema([
                TextInput::make('sidebar_group_gap_px')
                    ->label('المسافة بين المجموعات (px)')
                    ->numeric()
                    ->minValue(0)
                    ->maxValue(32)
                    ->default(FilamentSidebarStyle::DEFAULT_GROUP_GAP_PX)
                    ->required(),
                TextInput::make('sidebar_item_gap_px')
                    ->label('المسافة بين عناصر القائمة (px)')
                    ->numeric()
                    ->minValue(0)
                    ->maxValue(16)
                    ->default(FilamentSidebarStyle::DEFAULT_ITEM_GAP_PX)
                    ->required(),
                TextInput::make('sidebar_item_padding_y_px')
                    ->label('ارتفاع عنصر القائمة (px)')
                    ->numeric()
                    ->minValue(2)
                    ->maxValue(16)
                    ->default(FilamentSidebarStyle::DEFAULT_ITEM_PADDING_Y_PX)
                    ->required(),
            ])->columns(3),
            Section::make('الجداول')->schema([
                TextInput::make('table_cell_padding_y_px')
                    ->label('ارتفاع صف الجدول (px)')
                    ->numeric()
                    ->minValue(1)
                    ->maxValue(16)
                    ->default(FilamentSidebarStyle::DEFAULT_TABLE_CELL_PADDING_Y_PX)
                    ->required(),
                TextInput::make('table_header_padding_y_px')
                    ->label('ارتفاع رأس الجدول (px)')
                    ->numeric()
                    ->minValue(1)
                    ->maxValue(20)
                    ->default(FilamentSidebarStyle::DEFAULT_TABLE_HEADER_PADDING_Y_PX)
                    ->required(),
                TextInput::make('table_font_size_px')
                    ->label('حجم خط السطر (px)')
                    ->numeric()
                    ->minValue(10)
                    ->maxValue(18)
                    ->default(FilamentSidebarStyle::DEFAULT_TABLE_FONT_SIZE_PX)
                    ->required(),
                TextInput::make('table_header_font_size_px')
                    ->label('حجم خط العنوان (px)')
                    ->numeric()
                    ->minValue(10)
                    ->maxValue(18)
                    ->default(FilamentSidebarStyle::DEFAULT_TABLE_HEADER_FONT_SIZE_PX)
                    ->required(),
            ])->columns(2),
        ]);
    }
}

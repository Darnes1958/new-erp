<?php

namespace App\Filament\Admin\Resources\CompanySettings\Tables;

use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class CompanySettingsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('company')
                    ->label('الاتصال')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('ourCompany.display_name')
                    ->label('اسم الشركة')
                    ->searchable()
                    ->sortable(),
                IconColumn::make('multi_warehouse')
                    ->label('مخازن')
                    ->boolean(),
                IconColumn::make('has_dual_unit')
                    ->label('وحدتان')
                    ->boolean(),
                IconColumn::make('has_expiry_dates')
                    ->label('صلاحية')
                    ->boolean(),
                IconColumn::make('barcode_enabled')
                    ->label('باركود')
                    ->boolean(),
                IconColumn::make('wholesale_retail')
                    ->label('جملة')
                    ->boolean()
                    ->toggleable(isToggledHiddenByDefault: true),
                IconColumn::make('auto_price_update')
                    ->label('سعر تلقائي')
                    ->boolean()
                    ->toggleable(isToggledHiddenByDefault: true),
                IconColumn::make('link_sales_to_installments')
                    ->label('أقساط')
                    ->boolean(),
                IconColumn::make('installment_by_payroll_bank')
                    ->label('تجميعي')
                    ->boolean(),
                IconColumn::make('aggregate_bank_ledger')
                    ->label('ترصيد تجميعي')
                    ->boolean(),
            ])
            ->defaultSort('company')
            ->striped()
            ->recordActions([
                EditAction::make()->iconButton(),
            ]);
    }
}

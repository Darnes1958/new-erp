<?php

namespace App\Filament\Admin\Resources\CompanySettings\Pages;

use App\Filament\Admin\Resources\CompanySettings\CompanySettingResource;
use App\Support\FilamentSidebarStyle;
use Filament\Resources\Pages\EditRecord;

class EditCompanySetting extends EditRecord
{
    protected static string $resource = CompanySettingResource::class;

    protected function getHeaderActions(): array
    {
        return [];
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        $data['user_message'] = filled($data['user_message'] ?? null) ? $data['user_message'] : null;
        $data['alert_message'] = filled($data['alert_message'] ?? null) ? $data['alert_message'] : null;
        $data['sidebar_group_gap_px'] = FilamentSidebarStyle::normalizePx(
            $data['sidebar_group_gap_px'] ?? null,
            FilamentSidebarStyle::DEFAULT_GROUP_GAP_PX,
            0,
            32,
        );
        $data['sidebar_item_gap_px'] = FilamentSidebarStyle::normalizePx(
            $data['sidebar_item_gap_px'] ?? null,
            FilamentSidebarStyle::DEFAULT_ITEM_GAP_PX,
            0,
            16,
        );
        $data['sidebar_item_padding_y_px'] = FilamentSidebarStyle::normalizePx(
            $data['sidebar_item_padding_y_px'] ?? null,
            FilamentSidebarStyle::DEFAULT_ITEM_PADDING_Y_PX,
            2,
            16,
        );
        $data['table_cell_padding_y_px'] = FilamentSidebarStyle::normalizePx(
            $data['table_cell_padding_y_px'] ?? null,
            FilamentSidebarStyle::DEFAULT_TABLE_CELL_PADDING_Y_PX,
            1,
            16,
        );
        $data['table_header_padding_y_px'] = FilamentSidebarStyle::normalizePx(
            $data['table_header_padding_y_px'] ?? null,
            FilamentSidebarStyle::DEFAULT_TABLE_HEADER_PADDING_Y_PX,
            1,
            20,
        );
        $data['table_font_size_px'] = FilamentSidebarStyle::normalizePx(
            $data['table_font_size_px'] ?? null,
            FilamentSidebarStyle::DEFAULT_TABLE_FONT_SIZE_PX,
            10,
            18,
        );
        $data['table_header_font_size_px'] = FilamentSidebarStyle::normalizePx(
            $data['table_header_font_size_px'] ?? null,
            FilamentSidebarStyle::DEFAULT_TABLE_HEADER_FONT_SIZE_PX,
            10,
            18,
        );

        return $data;
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }
}

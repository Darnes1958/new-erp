<?php

namespace App\Filament\Market\Resources\StockDamages\Pages;

use App\Enums\StockDamageReason;
use App\Filament\Market\Resources\StockDamages\Schemas\StockDamageHeaderForm;
use App\Filament\Market\Resources\StockDamages\Schemas\StockDamageLineForm;
use App\Filament\Market\Resources\StockDamages\StockDamageResource;
use App\Models\Item;
use App\Models\ItemBarcode;
use App\Services\Inventory\InventoryCountLock;
use App\Services\Inventory\SalesInventoryService;
use App\Services\Inventory\StockDamageService;
use App\Support\ProgrammingError;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Support\Collection;
use RuntimeException;
use Throwable;

class CreateStockDamage extends Page implements HasSchemas, HasTable
{
    use InteractsWithSchemas;
    use InteractsWithTable;

    protected static string $resource = StockDamageResource::class;

    protected string $view = 'filament.market.pages.stock-damage-entry';

    protected ?string $heading = '';

    public ?int $warehouseId = null;

    /** @var array<string, mixed> */
    public array $headerData = [];

    /** @var array<string, mixed> */
    public array $lineData = [];

    /** @var array<int, array<string, mixed>> */
    public array $tableData = [];

    public function mount(): void
    {
        $this->headerData = [
            'damage_date' => now()->toDateString(),
            'reason' => StockDamageReason::Damaged->value,
            'notes' => null,
        ];

        $this->headerForm->fill($this->headerData);
        $this->lineForm->fill([]);
        $this->dispatch('focus-field', field: 'damage_date');
    }

    public function headerForm(Schema $schema): Schema
    {
        return StockDamageHeaderForm::configure($schema, $this);
    }

    public function lineForm(Schema $schema): Schema
    {
        return StockDamageLineForm::configure($schema, $this);
    }

    public function warehouseChanged(mixed $warehouseId): void
    {
        $warehouseId = filled($warehouseId) ? (int) $warehouseId : null;

        if ($this->warehouseId === $warehouseId) {
            return;
        }

        $this->warehouseId = $warehouseId;
        $this->headerData['warehouse_id'] = $warehouseId;

        if ($this->tableData === []) {
            return;
        }

        $this->tableData = [];
        $this->lineForm->fill([]);
        $this->resetTable();

        Notification::make()
            ->title('تغيّر المخزن، وتم إفراغ الأصناف')
            ->warning()
            ->send();
    }

    public function checkBarcode(?string $barcode): void
    {
        if (! filled($barcode)) {
            return;
        }

        $itemBarcode = ItemBarcode::query()
            ->where('barcode', $barcode)
            ->when(ctype_digit($barcode), fn ($query) => $query->orWhere('id', $barcode))
            ->first();

        if ($itemBarcode) {
            $this->checkItem((int) $itemBarcode->item_id);

            return;
        }

        $item = Item::query()->where('barcode', $barcode)->first();

        if ($item) {
            $this->checkItem((int) $item->id);

            return;
        }

        Notification::make()->title('الباركود غير موجود')->warning()->send();
    }

    public function checkItem(mixed $itemId): void
    {
        if (blank($itemId)) {
            return;
        }

        if (! $this->warehouseId) {
            Notification::make()->title('يجب اختيار المخزن')->warning()->send();
            $this->dispatch('focus-field', field: 'warehouse_id');

            return;
        }

        $item = Item::query()->find($itemId);

        if (! $item) {
            return;
        }

        $stock = app(SalesInventoryService::class)->warehouseStockQty((int) $item->id, $this->warehouseId);

        if ($stock <= 0.0001) {
            Notification::make()->title('لا يوجد رصيد لهذا الصنف في المخزن')->warning()->send();

            return;
        }

        $existing = collect($this->tableData)->first(
            fn (array $row): bool => (int) ($row['item_id'] ?? 0) === (int) $item->id,
        );

        $this->lineForm->fill([
            'barcode' => $item->barcode,
            'item_id' => $item->id,
            'qty_primary' => $existing['qty_primary'] ?? null,
            'stock_display' => $stock,
        ]);

        $this->dispatch('focus-field', field: 'qty_primary');
    }

    public function addLine(): void
    {
        if (! $this->warehouseId) {
            Notification::make()->title('يجب اختيار المخزن')->warning()->send();
            $this->dispatch('focus-field', field: 'warehouse_id');

            return;
        }

        $this->lineForm->validate();
        $data = $this->lineForm->getState();
        $itemId = (int) ($data['item_id'] ?? 0);
        $qty = (float) ($data['qty_primary'] ?? 0);

        try {
            app(InventoryCountLock::class)->assertMovable($itemId, $this->warehouseId);
            app(SalesInventoryService::class)->assertWarehouseStock($itemId, $this->warehouseId, $qty);
        } catch (RuntimeException $exception) {
            Notification::make()->title($exception->getMessage())->warning()->send();

            return;
        }

        $item = Item::query()->find($itemId);
        $record = [
            'item_id' => $itemId,
            'barcode' => $item?->barcode,
            'name' => $item?->name,
            'qty_primary' => $qty,
        ];

        $index = collect($this->tableData)->search(
            fn (array $row): bool => (int) ($row['item_id'] ?? 0) === $itemId,
        );

        if ($index !== false) {
            $this->tableData[$index] = $record;
        } else {
            $this->tableData[] = $record;
        }

        $this->lineData = [];
        $this->lineForm->fill([]);
        $this->resetTable();
        $this->dispatch('focus-field', field: 'barcode');
    }

    public function storeDamage(): void
    {
        if ($this->tableData === []) {
            Notification::make()->title('لم يتم إدخال أصناف')->warning()->send();

            return;
        }

        $header = $this->headerForm->getState();

        try {
            app(StockDamageService::class)->store([
                'damage_date' => $header['damage_date'],
                'warehouse_id' => $header['warehouse_id'],
                'reason' => $header['reason'],
                'notes' => $header['notes'] ?? null,
                'lines' => collect($this->tableData)->map(fn (array $row): array => [
                    'item_id' => (int) $row['item_id'],
                    'qty_primary' => (float) $row['qty_primary'],
                ])->all(),
            ]);
        } catch (RuntimeException $exception) {
            Notification::make()->title($exception->getMessage())->warning()->send();

            return;
        } catch (Throwable $exception) {
            ProgrammingError::notify($exception);

            return;
        }

        Notification::make()->title('تم تخزين الوثيقة')->success()->send();

        $this->tableData = [];
        $this->lineData = [];
        $this->lineForm->fill([]);
        $this->resetTable();
        $this->dispatch('focus-field', field: 'damage_date');
    }

    public function table(Table $table): Table
    {
        return $table
            ->records(fn (): Collection => collect($this->tableData))
            ->columns([
                TextColumn::make('item_id')->label('رقم الصنف'),
                TextColumn::make('barcode')->label('الباركود'),
                TextColumn::make('name')->label('اسم الصنف'),
                TextColumn::make('qty_primary')->label('الكمية'),
            ])
            ->recordActions([
                Action::make('edit')
                    ->iconButton()
                    ->icon(Heroicon::Pencil)
                    ->color('info')
                    ->action(function (array $record): void {
                        $this->checkItem((int) $record['item_id']);
                    }),
                Action::make('delete')
                    ->iconButton()
                    ->icon(Heroicon::XMark)
                    ->color('danger')
                    ->action(function (array $record): void {
                        unset($this->tableData[$record['__key']]);
                        $this->tableData = array_values($this->tableData);
                        $this->resetTable();
                    }),
            ])
            ->paginated(false)
            ->emptyStateHeading('لم تُضف أصناف')
            ->modelLabel('صنف')
            ->pluralModelLabel('الأصناف');
    }
}

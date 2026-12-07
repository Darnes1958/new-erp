<x-filament-panels::page>
    <div id="stock-damage-keyboard" style="display: flex; flex-direction: column; gap: 1rem;">
        {{ $this->headerForm }}

        <x-filament::section>
            <div
                style="display: grid; grid-template-columns: minmax(240px, 4fr) minmax(0, 8fr); gap: 1rem; direction: rtl; width: 100%;"
            >
                <div style="width: 100%; max-width: 420px; min-width: 0;">
                    {{ $this->lineForm }}
                </div>

                <div style="min-width: 0; overflow-x: auto;">
                    {{ $this->table }}
                </div>
            </div>
        </x-filament::section>
    </div>

    @script
    <script>
        @include('filament.partials.keyboard-entry', [
            'keyboardEntry' => [
                'rootId' => 'stock-damage-keyboard',
                'fieldIds' => [
                    'damage_date',
                    'warehouse_id',
                    'reason',
                    'notes',
                    'barcode',
                    'item_id',
                    'qty_primary',
                    'store_damage',
                ],
                'commitWhenFilled' => ['barcode', 'qty_primary'],
                'commitAlways' => [],
                'stayOnOpenSelect' => ['item_id'],
            ],
        ])
    </script>
    @endscript
</x-filament-panels::page>

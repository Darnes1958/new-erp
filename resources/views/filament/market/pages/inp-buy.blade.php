<x-filament-panels::page>
    <div id="inp-buy-keyboard" style="display: flex; flex-direction: column; gap: 1rem;">
        {{ $this->headerForm }}

        <x-filament::section>
            <div
                class="inp-buy-lines-layout"
                style="display: grid; grid-template-columns: minmax(240px, 4fr) minmax(0, 8fr); gap: 1rem; direction: rtl; width: 100%;"
            >
                <div style="width: 100%; max-width: 380px; min-width: 0;">
                    {{ $this->lineForm }}

                    <div style="padding-top: 0.75rem; width: 100%;">
                        {{ $this->storeForm }}
                    </div>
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
                'rootId' => 'inp-buy-keyboard',
                'fieldIds' => [
                    'invoice_date',
                    'invoice_number',
                    'supplier_id',
                    'warehouse_id',
                    'payment_method_id',
                    'discount',
                    'amount_paid',
                    'notes',
                    'barcode',
                    'item_id',
                    'expiry_date',
                    'unit_cost_primary',
                    'qty_primary',
                    'price_nakdy',
                    'price_takseet',
                    'bank_account_id',
                    'cash_box_id',
                    'store_invoice',
                ],
                'commitWhenFilled' => ['barcode', 'qty_primary', 'price_nakdy', 'price_takseet'],
                'commitAlways' => ['expiry_date', 'unit_cost_primary', 'price_takseet'],
                'stayOnOpenSelect' => ['item_id'],
            ],
        ])
    </script>
    @endscript
</x-filament-panels::page>

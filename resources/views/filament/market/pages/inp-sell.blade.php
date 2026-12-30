<x-filament-panels::page>
    <div id="inp-sell-keyboard" style="display: flex; flex-direction: column; gap: 1rem;">
        {{ $this->headerForm }}

        <x-filament::section>
            <div
                class="inp-sell-lines-layout"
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
                'rootId' => 'inp-sell-keyboard',
                'fieldIds' => [
                    'invoice_date',
                    'invoice_number',
                    'customer_id',
                    'warehouse_id',
                    'payment_method_id',
                    'is_retail',
                    'extra_cost',
                    'rate_markup',
                    'discount',
                    'amount_paid',
                    'notes',
                    'barcode',
                    'item_id',
                    'unit_price_primary',
                    'qty_primary',
                    'bank_account_id',
                    'cash_box_id',
                    'print_after_store',
                    'store_invoice',
                ],
                'commitWhenFilled' => ['barcode', 'qty_primary'],
                'commitAlways' => ['unit_price_primary'],
                'stayOnOpenSelect' => ['item_id'],
            ],
        ])
    </script>
    @endscript
</x-filament-panels::page>

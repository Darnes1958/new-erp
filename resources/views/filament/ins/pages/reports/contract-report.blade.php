<x-filament-panels::page>
    <div style="direction: rtl; display: flex; flex-direction: column; gap: 1.5rem;">
        <div>
            {{ $this->contractSearchForm }}
        </div>

        @if ($contract)
            <div style="display: flex; flex-wrap: wrap; gap: 1.5rem; align-items: flex-start;">
                <div style="flex: 1 1 420px; min-width: 0;">
                    {{ $this->contractInfolist }}

                    @if ($customerOtherActiveContractsCount > 0)
                        <div class="ins-contract-customer-hint ins-contract-customer-hint--active">
                            لدى هذا الزبون عقود أخرى قائمة وعددها
                            <button
                                type="button"
                                class="ins-contract-customer-hint__link"
                                wire:click="mountAction('viewActiveContracts')"
                            >
                                <strong>{{ number_format($customerOtherActiveContractsCount) }}</strong>
                            </button>
                        </div>
                    @endif

                    @if ($customerArchiveContractsCount > 0)
                        <div class="ins-contract-customer-hint ins-contract-customer-hint--archive">
                            لدى هذا الزبون عقود في الأرشيف وعددها
                            <button
                                type="button"
                                class="ins-contract-customer-hint__link"
                                wire:click="mountAction('viewArchiveContracts')"
                            >
                                <strong>{{ number_format($customerArchiveContractsCount) }}</strong>
                            </button>
                        </div>
                    @endif

                    @if ($contract->salesInvoice?->warehouse?->name)
                        <div style="margin-top: 1rem; font-weight: 700;">
                            صدرت من {{ $contract->salesInvoice->warehouse->name }}
                        </div>
                    @endif

                    @if ($contract->salesInvoice?->lines?->isNotEmpty())
                        <div style="margin-top: 2.25rem; font-size: 0.8rem; line-height: 1.35;">
                            <div class="text-primary-600 dark:text-primary-400" style="margin-bottom: 0.35rem; font-size: 0.85rem; font-weight: 700;">
                                أصناف الفاتورة {{ $contract->salesInvoice?->invoice_number }}
                            </div>
                            <table style="width: 100%; border-collapse: collapse; font-size: 0.78rem;">
                                <thead>
                                    <tr>
                                        <th style="text-align: right; padding: 0.2rem 0.35rem; border-bottom: 1px solid #d1d5db;">الاسم</th>
                                        <th style="text-align: left; padding: 0.2rem 0.35rem; border-bottom: 1px solid #d1d5db; width: 4.5rem;">الكمية</th>
                                        <th style="text-align: left; padding: 0.2rem 0.35rem; border-bottom: 1px solid #d1d5db; width: 5.5rem;">السعر</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($contract->salesInvoice->lines as $line)
                                        <tr>
                                            <td style="text-align: right; padding: 0.15rem 0.35rem; border-bottom: 1px solid #e5e7eb;">{{ $line->item?->name }}</td>
                                            <td style="text-align: left; padding: 0.15rem 0.35rem; border-bottom: 1px solid #e5e7eb;">{{ \App\Support\ErpNumber::quantity($line->qty_primary) }}</td>
                                            <td style="text-align: left; padding: 0.15rem 0.35rem; border-bottom: 1px solid #e5e7eb;">{{ \App\Support\ErpNumber::money($line->unit_price_primary) }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>

                <div style="flex: 1 1 420px; min-width: 0;">
                    {{ $this->table }}
                </div>
            </div>
        @endif
    </div>
</x-filament-panels::page>

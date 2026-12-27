<div style="display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 0.75rem; padding: 0.75rem 1.5rem; direction: rtl;">
    <div style="display: flex; flex-wrap: wrap; align-items: center; gap: 1.25rem;">
        <div role="group" aria-label="تصفية المبيعات حسب طريقة الدفع" data-sales-payment-filters style="display: flex; flex-wrap: wrap; gap: 0.5rem;">
            @foreach (\App\Support\SalesPaymentFilter::OPTIONS as $value => $label)
                <x-filament::button
                    type="button"
                    size="sm"
                    :color="$salesPaymentFilter === $value ? 'primary' : 'gray'"
                    :outlined="$salesPaymentFilter !== $value"
                    wire:click="setSalesPaymentFilter('{{ $value }}')"
                    wire:loading.attr="disabled"
                    wire:target="setSalesPaymentFilter"
                    :aria-pressed="$salesPaymentFilter === $value ? 'true' : 'false'"
                    data-sales-payment-filter="{{ $value }}"
                    wire:key="sales-payment-filter-{{ $value }}"
                >
                    {{ $label }}
                </x-filament::button>
            @endforeach
        </div>

        @if (! empty($salesPrintAction))
            <x-filament::button
                type="button"
                size="sm"
                color="info"
                icon="heroicon-o-printer"
                wire:click="{{ $salesPrintAction }}"
                wire:loading.attr="disabled"
                wire:target="{{ $salesPrintAction }}, setSalesPaymentFilter"
                data-sales-print
            >
                طباعة PDF
            </x-filament::button>
        @endif
    </div>

    <div data-sales-payment-totals style="display: flex; flex-wrap: wrap; gap: 0.5rem 1.25rem; font-size: 0.875rem;">
        <span>عدد الفواتير: <strong data-total="count">{{ number_format($totals['count']) }}</strong></span>
        <span>الإجمالي: <strong data-total="total">{{ number_format($totals['total'], 3, '.', ',') }}</strong></span>
        <span>المدفوع: <strong data-total="paid">{{ number_format($totals['paid'], 3, '.', ',') }}</strong></span>
        <span>المتبقي: <strong data-total="balance">{{ number_format($totals['balance'], 3, '.', ',') }}</strong></span>
    </div>

    @if (($salesPrintAction ?? null) === 'printSalesDetailPdf')
        @include('filament.market.widgets.sales-detail-column-widths')

        <style>
            .fi-ta-table.sales-detail-adjusted {
                table-layout: fixed;
            }

            .fi-ta-table.sales-detail-adjusted > tbody > tr > td,
            .fi-ta-table.sales-detail-adjusted > thead > tr > th {
                overflow-wrap: anywhere;
            }
        </style>

        <div hidden wire:ignore data-sales-detail-columns-controller
             x-data="{
                widget: null,
                mutations: null,
                resize: null,
                frame: null,
                lastWidth: null,
                init() {
                    this.widget = this.$el.closest('.fi-wi-table');
                    if (! this.widget) return;

                    if (! window.adjustSalesDetailColumns) {
                        const source = this.$el.parentElement.querySelector('script[data-sales-detail-column-script]');
                        if (source) {
                            const script = document.createElement('script');
                            script.textContent = source.textContent;
                            document.head.appendChild(script);
                            script.remove();
                        }
                    }

                    this.mutations = new MutationObserver(records => {
                        const changed = records.some(record => {
                            const target = record.target.nodeType === 1 ? record.target : record.target.parentElement;
                            return target && (target.closest('table.fi-ta-table') ||
                                Array.from(record.addedNodes).some(node => node.nodeType === 1 &&
                                    (node.matches('table.fi-ta-table') || node.querySelector('table.fi-ta-table'))));
                        });
                        if (changed) this.schedule();
                    });
                    this.mutations.observe(this.widget, { childList: true, subtree: true, characterData: true });

                    this.resize = new ResizeObserver(entries => {
                        const width = entries[0].contentRect.width;
                        if (width !== this.lastWidth) {
                            this.lastWidth = width;
                            this.schedule();
                        }
                    });
                    this.resize.observe(this.widget);

                    this.onFonts = () => this.schedule();
                    document.fonts.ready.then(this.onFonts);
                    document.fonts.addEventListener('loadingdone', this.onFonts);
                    this.schedule();
                },
                schedule() {
                    if (this.frame) return;
                    this.frame = requestAnimationFrame(() => {
                        this.frame = null;
                        if (! this.$el.isConnected) {
                            this.destroy();
                            return;
                        }
                        const table = this.widget.querySelector('table.fi-ta-table');
                        if (table && window.adjustSalesDetailColumns) {
                            window.adjustSalesDetailColumns(table, true);
                            this.mutations.takeRecords();
                        }
                    });
                },
                destroy() {
                    if (this.frame) cancelAnimationFrame(this.frame);
                    this.frame = null;
                    this.mutations?.disconnect();
                    this.resize?.disconnect();
                    if (this.onFonts) document.fonts.removeEventListener('loadingdone', this.onFonts);
                }
             }">
        </div>
    @endif
</div>

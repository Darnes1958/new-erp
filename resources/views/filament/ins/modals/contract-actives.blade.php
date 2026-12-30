@php
    /** @var \Illuminate\Support\Collection<int, \App\Models\InstallmentContract> $contracts */
    /** @var \App\Models\Customer|null $customer */
    /** @var \App\Models\InstallmentContract|null $selectedContract */
    $totalValue = (float) $contracts->sum('contract_total');
@endphp

<div class="ins-contract-modal ins-contract-actives-modal">
    @include('filament.ins.modals.partials.contract-modal-styles')

    <style>
        .ins-contract-actives-modal__intro {
            margin-bottom: 1rem;
            color: rgb(75 85 99);
            font-size: 0.925rem;
            line-height: 1.6;
        }

        .ins-contract-actives-modal__table tbody tr {
            cursor: pointer;
        }

        .ins-contract-actives-modal__table tbody tr.is-selected {
            background: rgb(209 250 229) !important;
            outline: 2px solid rgb(16 185 129);
            outline-offset: -2px;
        }

        .ins-contract-actives-modal__details {
            margin-top: 1.25rem;
            border: 1px solid rgb(209 213 219);
            border-radius: 0.75rem;
            background: rgb(249 250 251);
            padding: 1rem 1.1rem;
        }

        .ins-contract-actives-modal__details-title {
            margin-bottom: 0.85rem;
            color: rgb(4 120 87);
            font-size: 1rem;
            font-weight: 700;
        }

        .ins-contract-actives-modal__details-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 0.75rem 1rem;
        }

        .ins-contract-actives-modal__detail {
            display: flex;
            flex-direction: column;
            gap: 0.2rem;
        }

        .ins-contract-actives-modal__detail-label {
            color: rgb(107 114 128);
            font-size: 0.82rem;
        }

        .ins-contract-actives-modal__detail-value {
            color: rgb(17 24 39);
            font-size: 0.95rem;
            font-weight: 600;
            line-height: 1.5;
        }

        .ins-contract-actives-modal__detail-value--amount {
            font-variant-numeric: tabular-nums;
        }

        .ins-contract-actives-modal__details-note {
            margin-top: 0.85rem;
            padding-top: 0.85rem;
            border-top: 1px dashed rgb(209 213 219);
            color: rgb(55 65 81);
            font-size: 0.925rem;
            line-height: 1.6;
        }

        .ins-contract-actives-modal__statements {
            display: flex;
            flex-direction: row-reverse;
            gap: 1rem;
            align-items: flex-start;
            margin-top: 1.25rem;
        }

        .ins-contract-actives-modal__statement {
            flex: 1 1 0;
            min-width: 0;
        }

        .ins-contract-actives-modal__statement-title {
            margin-bottom: 0.45rem;
            color: rgb(4 120 87);
            font-size: 0.92rem;
            font-weight: 700;
        }

        .ins-contract-actives-modal__statement-empty {
            color: rgb(107 114 128);
            font-size: 0.82rem;
        }

        .ins-contract-actives-modal__statement-wrap {
            overflow: auto;
            max-height: 16rem;
            border: 1px solid rgb(209 213 219);
            border-radius: 0.5rem;
        }

        .ins-contract-actives-modal__statement-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 0.82rem;
        }

        .ins-contract-actives-modal__statement-table--items {
            font-size: 0.75rem;
        }

        .ins-contract-actives-modal__statement-table th,
        .ins-contract-actives-modal__statement-table td {
            padding: 0.28rem 0.4rem;
            border-bottom: 1px solid rgb(229 231 235);
            text-align: center;
        }

        .ins-contract-actives-modal__statement-table th {
            position: sticky;
            top: 0;
            background: #9dc1d3;
            font-weight: 700;
        }

        .dark .ins-contract-actives-modal__intro {
            color: rgb(156 163 175);
        }

        .dark .ins-contract-actives-modal__table tbody tr.is-selected {
            background: rgb(6 78 59) !important;
            outline-color: rgb(52 211 153);
        }

        .dark .ins-contract-actives-modal__details {
            border-color: rgb(75 85 99);
            background: rgb(31 41 55);
        }

        .dark .ins-contract-actives-modal__details-title {
            color: rgb(110 231 183);
        }

        .dark .ins-contract-actives-modal__detail-label {
            color: rgb(156 163 175);
        }

        .dark .ins-contract-actives-modal__detail-value {
            color: rgb(243 244 246);
        }

        .dark .ins-contract-actives-modal__details-note {
            border-top-color: rgb(75 85 99);
            color: rgb(209 213 219);
        }

        .dark .ins-contract-actives-modal__statement-title {
            color: rgb(110 231 183);
        }

        .dark .ins-contract-actives-modal__statement-empty {
            color: rgb(156 163 175);
        }

        .dark .ins-contract-actives-modal__statement-wrap {
            border-color: rgb(75 85 99);
        }

        .dark .ins-contract-actives-modal__statement-table th,
        .dark .ins-contract-actives-modal__statement-table td {
            border-bottom-color: rgb(55 65 81);
            color: rgb(243 244 246);
        }
    </style>

    @if ($customer?->name)
        <div class="ins-contract-actives-modal__intro">
            الزبون: <strong>{{ \App\Support\Utf8Text::clean($customer->name) }}</strong>
        </div>
    @endif

    @if ($contracts->isEmpty())
        <div class="ins-contract-modal__empty">لا توجد عقود قائمة أخرى لهذا الزبون.</div>
    @else
        <div class="ins-contract-modal__summary">
            <div class="ins-contract-modal__summary-card">
                <span class="ins-contract-modal__summary-label">عدد العقود</span>
                <strong class="ins-contract-modal__summary-value">{{ $contracts->count() }}</strong>
            </div>
            <div class="ins-contract-modal__summary-card">
                <span class="ins-contract-modal__summary-label">إجمالي القيم</span>
                <strong class="ins-contract-modal__summary-value ins-contract-modal__amount">{{ number_format($totalValue, 3, '.', ',') }}</strong>
            </div>
        </div>

        <div class="ins-contract-modal__table-wrap">
            <table class="ins-contract-modal__table ins-contract-actives-modal__table">
                <thead>
                <tr>
                    <th style="width: 12%;">م</th>
                    <th style="width: 28%;">رقم العقد</th>
                    <th style="width: 30%;">تاريخ العقد</th>
                    <th style="width: 30%;">قيمة العقد</th>
                </tr>
                </thead>
                <tbody>
                @foreach ($contracts as $index => $contract)
                    <tr
                        wire:key="active-contract-{{ $contract->id }}"
                        wire:click="selectActiveContract({{ $contract->id }})"
                        class="@if ((int) $selectedActiveContractId === (int) $contract->id) is-selected @endif"
                    >
                        <td>{{ $index + 1 }}</td>
                        <td>{{ $contract->id }}</td>
                        <td>{{ $contract->contract_start?->format('Y-m-d') ?? '—' }}</td>
                        <td class="ins-contract-modal__amount">{{ number_format((float) $contract->contract_total, 3, '.', ',') }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>

        @if ($selectedContract)
            <div class="ins-contract-actives-modal__details">
                <div class="ins-contract-actives-modal__details-title">
                    بيانات العقد القائم رقم {{ $selectedContract->id }}
                </div>

                <div class="ins-contract-actives-modal__details-grid">
                    <div class="ins-contract-actives-modal__detail">
                        <span class="ins-contract-actives-modal__detail-label">تاريخ العقد</span>
                        <span class="ins-contract-actives-modal__detail-value">{{ $selectedContract->contract_start?->format('Y-m-d') ?? '—' }}</span>
                    </div>
                    <div class="ins-contract-actives-modal__detail">
                        <span class="ins-contract-actives-modal__detail-label">تاريخ الانتهاء</span>
                        <span class="ins-contract-actives-modal__detail-value">{{ $selectedContract->contract_end?->format('Y-m-d') ?? '—' }}</span>
                    </div>
                    <div class="ins-contract-actives-modal__detail">
                        <span class="ins-contract-actives-modal__detail-label">قيمة العقد</span>
                        <span class="ins-contract-actives-modal__detail-value ins-contract-actives-modal__detail-value--amount">{{ number_format((float) $selectedContract->contract_total, 3, '.', ',') }}</span>
                    </div>
                    @if ($selectedContract->mergedFromPreviousLabel())
                        <div class="ins-contract-actives-modal__detail">
                            <span class="ins-contract-actives-modal__detail-label">مدمج من عقد سابق</span>
                            <span class="ins-contract-actives-modal__detail-value ins-contract-actives-modal__detail-value--amount">{{ $selectedContract->mergedFromPreviousLabel() }}</span>
                        </div>
                    @endif
                    <div class="ins-contract-actives-modal__detail">
                        <span class="ins-contract-actives-modal__detail-label">عدد الأقساط</span>
                        <span class="ins-contract-actives-modal__detail-value">{{ $selectedContract->installment_count ?? '—' }}</span>
                    </div>
                    <div class="ins-contract-actives-modal__detail">
                        <span class="ins-contract-actives-modal__detail-label">القسط</span>
                        <span class="ins-contract-actives-modal__detail-value ins-contract-actives-modal__detail-value--amount">{{ number_format((float) $selectedContract->installment_amount, 3, '.', ',') }}</span>
                    </div>
                    @if ((int) $selectedContract->cheques_in > 0)
                        <div class="ins-contract-actives-modal__detail">
                            <span class="ins-contract-actives-modal__detail-label">عدد الصكوك المستلمة</span>
                            <span class="ins-contract-actives-modal__detail-value">{{ (int) $selectedContract->cheques_in }}</span>
                        </div>
                    @endif
                    <div class="ins-contract-actives-modal__detail">
                        <span class="ins-contract-actives-modal__detail-label">المدفوع</span>
                        <span class="ins-contract-actives-modal__detail-value ins-contract-actives-modal__detail-value--amount">{{ number_format((float) $selectedContract->total_paid, 3, '.', ',') }}</span>
                    </div>
                    <div class="ins-contract-actives-modal__detail">
                        <span class="ins-contract-actives-modal__detail-label">المتبقي</span>
                        <span class="ins-contract-actives-modal__detail-value ins-contract-actives-modal__detail-value--amount">{{ number_format((float) $selectedContract->balance, 3, '.', ',') }}</span>
                    </div>
                    @if (filled($selectedContract->last_deduction_month))
                        <div class="ins-contract-actives-modal__detail">
                            <span class="ins-contract-actives-modal__detail-label">تاريخ آخر خصم</span>
                            <span class="ins-contract-actives-modal__detail-value">{{ $selectedContract->last_deduction_month?->format('Y-m-d') }}</span>
                        </div>
                    @endif
                </div>

                @if (filled($selectedContract->notes))
                    <div class="ins-contract-actives-modal__details-note">
                        <strong>ملاحظات:</strong> {{ \App\Support\Utf8Text::clean($selectedContract->notes) }}
                    </div>
                @endif

                <div class="ins-contract-actives-modal__statements">
                    <div class="ins-contract-actives-modal__statement">
                        <div class="ins-contract-actives-modal__statement-title">كشف الأقساط</div>
                        @if ($selectedContract->deductions->isEmpty())
                            <div class="ins-contract-actives-modal__statement-empty">لا توجد أقساط لهذا العقد.</div>
                        @else
                            <div class="ins-contract-actives-modal__statement-wrap">
                                <table class="ins-contract-actives-modal__statement-table">
                                    <thead>
                                    <tr>
                                        <th>ت</th>
                                        <th>تاريخ الخصم</th>
                                        <th>الخصم</th>
                                    </tr>
                                    </thead>
                                    <tbody>
                                    @foreach ($selectedContract->deductions as $deduction)
                                        <tr>
                                            <td>{{ $deduction->sequence }}</td>
                                            <td>{{ $deduction->deduction_date?->format('Y-m-d') ?? '—' }}</td>
                                            <td>{{ \App\Support\ErpNumber::money($deduction->deducted_amount) }}</td>
                                        </tr>
                                    @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @endif
                    </div>

                    <div class="ins-contract-actives-modal__statement">
                        <div class="ins-contract-actives-modal__statement-title">
                            أصناف الفاتورة @if ($selectedContract->sales_invoice_id) {{ $selectedContract->salesInvoice?->invoice_number }} @endif
                        </div>
                        @if ($selectedContract->salesInvoice?->lines?->isEmpty() ?? true)
                            <div class="ins-contract-actives-modal__statement-empty">لا توجد أصناف مرتبطة بهذا العقد.</div>
                        @else
                            <div class="ins-contract-actives-modal__statement-wrap">
                                <table class="ins-contract-actives-modal__statement-table ins-contract-actives-modal__statement-table--items">
                                    <thead>
                                    <tr>
                                        <th>الاسم</th>
                                        <th>الكمية</th>
                                        <th>السعر</th>
                                    </tr>
                                    </thead>
                                    <tbody>
                                    @foreach ($selectedContract->salesInvoice->lines as $line)
                                        <tr>
                                            <td style="text-align: right;">{{ $line->item?->name }}</td>
                                            <td>{{ \App\Support\ErpNumber::quantity($line->qty_primary) }}</td>
                                            <td>{{ \App\Support\ErpNumber::money($line->unit_price_primary) }}</td>
                                        </tr>
                                    @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @endif
                    </div>
                </div>
            </div>
        @endif
    @endif
</div>

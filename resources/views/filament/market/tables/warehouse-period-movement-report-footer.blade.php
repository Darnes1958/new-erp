@php
    $totalColumns = [
        'purchases',
        'sales_cash',
        'sales_installment',
        'sales_total',
        'deferred_cash',
        'deferred_installment',
        'collections',
        'payments',
        'installment_collections',
    ];
    $recordCollection = collect($records);
@endphp

@foreach ($columns as $column)
    <td class="fi-ta-cell">
        <div class="fi-ta-col">
            @if ($column->getName() === 'warehouse_name')
                <div class="fi-ta-text fi-ta-text-item fi-size-sm" style="color:#000000;font-weight:900;">الإجمالي</div>
            @elseif (in_array($column->getName(), $totalColumns, true))
                <div class="fi-ta-text fi-ta-text-item fi-size-sm fi-numeric" style="color:#000000;font-weight:900;">
                    {{ number_format($recordCollection->sum($column->getName()), 0, '', ',') }}
                </div>
            @endif
        </div>
    </td>
@endforeach

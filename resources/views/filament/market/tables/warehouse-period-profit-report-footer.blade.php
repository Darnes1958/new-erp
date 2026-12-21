@php
    $totalColumns = [
        'sales_cash',
        'rebh_cash',
        'sales_installment',
        'rebh_installment',
        'sales_total',
        'rebh',
        'masr',
        'sal',
        'rent',
        'ksm',
        'safi',
    ];
    $recordCollection = collect($records);
@endphp

@foreach ($columns as $column)
    @php
        $isNegativeSafi = $column->getName() === 'safi'
            && $recordCollection->sum($column->getName()) < 0;
        $footerStyle = $isNegativeSafi
            ? 'color:#7f1d1d;font-weight:900;'
            : 'color:#000000;font-weight:900;';
    @endphp
    <td class="fi-ta-cell">
        <div class="fi-ta-col">
            @if ($column->getName() === 'warehouse_name')
                <div class="fi-ta-text fi-ta-text-item fi-size-sm" style="{{ $footerStyle }}">الإجمالي</div>
            @elseif (in_array($column->getName(), $totalColumns, true))
                <div class="fi-ta-text fi-ta-text-item fi-size-sm fi-numeric" style="{{ $footerStyle }}">
                    {{ number_format($recordCollection->sum($column->getName()), 0, '', ',') }}
                </div>
            @endif
        </div>
    </td>
@endforeach

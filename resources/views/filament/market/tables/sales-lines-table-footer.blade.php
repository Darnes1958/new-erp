@php
    $footerStyle = 'color:#000000;font-weight:900;';
    $actionsBefore = $actionsBefore ?? false;
    $actionsAfter = $actionsAfter ?? false;
    $totalColumn = $totalColumn ?? 'line_total';
@endphp

@if ($actionsBefore)
    <td class="fi-ta-cell"></td>
@endif

@foreach ($columns as $column)
    <td class="fi-ta-cell">
        <div class="fi-ta-col">
            @if ($column->getName() === 'item_id')
                <div class="fi-ta-text fi-ta-text-item fi-size-sm" style="{{ $footerStyle }}">الإجمالي</div>
            @elseif ($column->getName() === $totalColumn)
                <div class="fi-ta-text fi-ta-text-item fi-size-sm fi-numeric" style="{{ $footerStyle }}">
                    {{ number_format((float) $total, 3, '.', ',') }}
                </div>
            @endif
        </div>
    </td>
@endforeach

@if ($actionsAfter)
    <td class="fi-ta-cell"></td>
@endif

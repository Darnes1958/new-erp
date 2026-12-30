<div>
    @include('pdf.partials.company-header', [
        'company' => $company,
        'nameSize' => '22pt',
        'suffixSize' => '11pt',
        'addressSize' => '11pt',
        'phoneSize' => '11pt',
        'asideLines' => [
            $dispatchTitle ?? ('إذن صرف بضاعة للفاتورة رقم : '.$invoice->invoice_number),
            'بتاريخ: '.$invoice->invoice_date?->format('Y-m-d'),
        ],
    ])

    <div>
        <label style="margin-right: 12px;">اسم الزبون:</label>
        <label>{{ $invoice->customer?->name }}</label>
    </div>
    <div>
        <label style="margin-right: 12px;">صرف من:</label>
        <label>{{ $invoice->warehouse?->name }}</label>
    </div>
    <br>

    <table width="100%" align="right" style="border: none;">
        <thead>
        <tr style="background: #9dc1d3;">
            <th width="12%">رقم الصنف</th>
            <th>اسم الصنف</th>
            <th width="14%">الكمية</th>
            @if ($hasDualUnit)
                <th width="14%">الكمية 2</th>
            @endif
        </tr>
        </thead>
        <tbody>
        @foreach ($invoice->lines as $line)
            <tr>
                <td style="color: #0c63e4; text-align: center;">{{ $line->item_id }}</td>
                <td style="text-align: right;">{{ $line->item?->name }}</td>
                <td style="text-align: center;">{{ number_format((float) $line->qty_primary, 0) }}</td>
                @if ($hasDualUnit)
                    <td style="text-align: center;">{{ number_format((float) $line->qty_secondary, 0) }}</td>
                @endif
            </tr>
        @endforeach
        <tr style="font-weight: bold;">
            <td colspan="2" style="text-align: center;">إجمالي الكمية</td>
            <td style="text-align: center; background: lightgray;">{{ number_format((float) $invoice->lines->sum('qty_primary'), 0) }}</td>
            @if ($hasDualUnit)
                <td style="text-align: center; background: lightgray;">{{ number_format((float) $invoice->lines->sum('qty_secondary'), 0) }}</td>
            @endif
        </tr>
        </tbody>
    </table>
</div>

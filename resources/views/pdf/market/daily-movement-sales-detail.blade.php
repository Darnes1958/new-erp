<!doctype html>
<html lang="ar" dir="rtl">
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
    <link href="https://fonts.googleapis.com/css2?family=Amiri&display=swap" rel="stylesheet"/>
    <style>
        body {
            direction: rtl;
            font-family: Amiri, serif;
        }

        h2 {
            text-align: center;
            font-size: 18pt;
            margin: 16px 0;
        }

        .meta {
            margin-bottom: 16px;
            font-size: 13px;
            line-height: 24px;
        }

        table {
            width: 100%;
            font-size: 12px;
            border-collapse: collapse;
            margin-bottom: 16px;
        }

        th, td {
            text-align: center;
            border: 1pt solid gray;
            padding: 4px 5px;
            overflow-wrap: anywhere;
        }

        th {
            background: lightgray;
        }

        thead {
            display: table-header-group;
        }

        tfoot {
            display: table-row-group;
        }

        tfoot td {
            font-weight: bold;
            background: #eeeeee;
        }

        tr {
            break-inside: avoid;
        }

        #sales-detail-table.sales-detail-adjusted {
            table-layout: fixed;
        }

        #sales-detail-table.sales-detail-adjusted > thead > tr > th:nth-child(-n+4),
        #sales-detail-table.sales-detail-adjusted > thead > tr > th:nth-child(6),
        #sales-detail-table.sales-detail-adjusted > tbody > tr > td:nth-child(-n+4),
        #sales-detail-table.sales-detail-adjusted > tbody > tr > td:nth-child(6),
        #sales-detail-table.sales-detail-adjusted > tfoot > tr > td:nth-child(2),
        #sales-detail-table.sales-detail-adjusted > tfoot > tr > td:nth-child(4) {
            padding-left: 2px;
            padding-right: 2px;
        }
    </style>
</head>
<body>
    @include('pdf.partials.company-header', [
        'company' => $company,
        'nameSize' => '24pt',
        'suffixSize' => '18pt',
        'addressSize' => '18pt',
    ])

    <h2>فواتير المبيعات</h2>

    <div class="meta">
        <div>من تاريخ: <bdi dir="ltr">{{ filled($dateFrom) ? $dateFrom : 'غير محدد' }}</bdi> &nbsp;&nbsp; إلى تاريخ: <bdi dir="ltr">{{ filled($dateTo) ? $dateTo : 'غير محدد' }}</bdi></div>
        <div>المخزن: {{ $warehouseName }}</div>
        <div>نوع المبيعات: {{ $filterLabel }}</div>
        <div>عدد الفواتير: {{ number_format($totals['count']) }}</div>
    </div>

    <table id="sales-detail-table">
        <thead>
            <tr>
                <th>رقم الفاتورة</th>
                <th>التاريخ</th>
                <th>الزبون</th>
                <th>الإجمالي</th>
                <th>المدفوع</th>
                <th>المتبقي</th>
                <th>ملاحظات</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($rows as $row)
                <tr>
                    <td>{{ $row->invoice_number }}</td>
                    <td dir="ltr">{{ optional($row->invoice_date)->format('Y-m-d') }}</td>
                    <td>{{ $row->customer?->name }}</td>
                    <td dir="ltr">{{ number_format((float) $row->grand_total, 3, '.', ',') }}</td>
                    <td dir="ltr">{{ number_format((float) $row->amount_paid, 3, '.', ',') }}</td>
                    <td dir="ltr">{{ number_format((float) $row->balance, 3, '.', ',') }}</td>
                    <td>{{ $row->notes }}</td>
                </tr>
            @empty
                <tr><td colspan="7">لا توجد بيانات</td></tr>
            @endforelse
        </tbody>
        <tfoot>
            <tr>
                <td colspan="3">الإجمالي الكلي</td>
                <td dir="ltr">{{ number_format($totals['total'], 3, '.', ',') }}</td>
                <td dir="ltr">{{ number_format($totals['paid'], 3, '.', ',') }}</td>
                <td dir="ltr">{{ number_format($totals['balance'], 3, '.', ',') }}</td>
                <td></td>
            </tr>
        </tfoot>
    </table>

    @include('filament.market.widgets.sales-detail-column-widths')
    <script>
        (function () {
            const table = document.getElementById('sales-detail-table');
            const adjust = () => window.adjustSalesDetailColumns(table);

            adjust();
            window.addEventListener('beforeprint', adjust);
        })();
    </script>
</body>
</html>

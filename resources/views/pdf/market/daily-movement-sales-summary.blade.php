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
            font-size: 13px;
            border-collapse: collapse;
            margin-bottom: 16px;
        }

        th, td {
            text-align: center;
            border: 1pt solid gray;
            padding: 6px 8px;
        }

        th {
            background: lightgray;
        }

        tfoot td {
            font-weight: bold;
            background: #eeeeee;
        }

        tr {
            break-inside: avoid;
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

    <h2>خلاصة المبيعات</h2>

    <div class="meta">
        <div>من تاريخ: <bdi dir="ltr">{{ filled($dateFrom) ? $dateFrom : 'غير محدد' }}</bdi> &nbsp;&nbsp; إلى تاريخ: <bdi dir="ltr">{{ filled($dateTo) ? $dateTo : 'غير محدد' }}</bdi></div>
        <div>المخزن: {{ $warehouseName }}</div>
        <div>نوع المبيعات: {{ $filterLabel }}</div>
        <div>عدد الفواتير: {{ number_format($totals['count']) }}</div>
    </div>

    <table>
        <thead>
            <tr>
                <th>نقطة البيع</th>
                <th>الإجمالي</th>
                <th>المدفوع</th>
                <th>الباقي</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($rows as $row)
                <tr>
                    <td>{{ $row->warehouse_name }}</td>
                    <td dir="ltr">{{ number_format((float) $row->total_amount, 3, '.', ',') }}</td>
                    <td dir="ltr">{{ number_format((float) $row->paid_amount, 3, '.', ',') }}</td>
                    <td dir="ltr">{{ number_format((float) $row->balance_amount, 3, '.', ',') }}</td>
                </tr>
            @empty
                <tr><td colspan="4">لا توجد بيانات</td></tr>
            @endforelse
        </tbody>
        <tfoot>
            <tr>
                <td>الإجمالي الكلي</td>
                <td dir="ltr">{{ number_format($totals['total'], 3, '.', ',') }}</td>
                <td dir="ltr">{{ number_format($totals['paid'], 3, '.', ',') }}</td>
                <td dir="ltr">{{ number_format($totals['balance'], 3, '.', ',') }}</td>
            </tr>
        </tfoot>
    </table>
</body>
</html>

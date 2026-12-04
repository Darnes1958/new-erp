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

        table {
            width: 96%;
            font-size: 14px;
            border-collapse: collapse;
        }

        tr {
            line-height: 22px;
            border: 1pt solid gray;
        }

        th, td {
            text-align: center;
            border: 1pt solid gray;
            padding: 2px 6px;
        }

        td.place {
            text-align: right;
        }
    </style>
</head>
<body>
<div>
    @include('pdf.partials.company-header', [
        'company' => $company,
        'nameSize' => '24pt',
        'suffixSize' => '18pt',
        'addressSize' => '18pt',
    ])
    <br>
    <div style="text-align: center;">
        <label style="font-size: 14pt; margin-right: 12px;">تكلفة المخزون</label>
        <label>بتاريخ: {{ $repDate }}</label>
    </div>
    <br>

    <table align="right">
        <thead>
            <tr style="background: lightgray;">
                <th>المخزن / الصالة</th>
                <th style="width: 18%;">سعر الشراء</th>
                <th style="width: 18%;">سعر التكلفة</th>
                <th style="width: 18%;">سعر البيع نقداً</th>
                <th style="width: 18%;">سعر البيع تقسيط</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($rows as $row)
                <tr>
                    <td class="place">{{ \App\Support\Utf8Text::clean($row->name) }}</td>
                    <td>{{ number_format((float) $row->buy_total, 2) }}</td>
                    <td>{{ number_format((float) $row->cost_total, 2) }}</td>
                    <td>{{ number_format((float) $row->cash_sell_total, 2) }}</td>
                    <td>{{ number_format((float) $row->installment_sell_total, 2) }}</td>
                </tr>
            @endforeach
            <tr style="font-weight: bold; background: #eef3f8;">
                <td class="place">الإجمالي</td>
                <td>{{ number_format((float) $summary['buy_total'], 2) }}</td>
                <td>{{ number_format((float) $summary['cost_total'], 2) }}</td>
                <td>{{ number_format((float) $summary['cash_sell_total'], 2) }}</td>
                <td>{{ number_format((float) $summary['installment_sell_total'], 2) }}</td>
            </tr>
        </tbody>
    </table>
</div>
</body>
</html>

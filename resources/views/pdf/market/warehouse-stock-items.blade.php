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

        th {
            text-align: center;
            font-size: 14px;
            height: 30px;
            border: 1pt solid gray;
        }

        td {
            text-align: right;
            border: 1pt solid gray;
            padding: 2px 8px;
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
        <label style="font-size: 14pt; margin-right: 12px;">كشف بالأصناف</label>
        <label>بتاريخ: {{ $repDate }}</label>
    </div>
    @if ($warehouseName)
        <div>
            <label style="font-size: 14pt; margin-right: 12px;">المكان:</label>
            <label style="font-size: 12pt; font-weight: bolder;">{{ $warehouseName }}</label>
        </div>
    @endif
    @if (! empty($itemTypeName))
        <div>
            <label style="font-size: 14pt; margin-right: 12px;">التصنيف:</label>
            <label style="font-size: 12pt; font-weight: bolder;">{{ $itemTypeName }}</label>
        </div>
    @endif
    @if ($includeZero)
        <div>
            <label style="font-size: 14pt; margin-right: 12px;">الأرصدة الصفرية:</label>
            <label style="font-size: 12pt; font-weight: bolder;">ظاهرة</label>
        </div>
    @endif
    <br>

    <table align="right">
        <thead>
            <tr style="background: lightgray;">
                <th style="width: 8%;">ت</th>
                <th style="width: 18%;">الباركود</th>
                <th style="width: 14%;">الرقم الآلي</th>
                <th>الاسم</th>
                <th style="width: 14%;">الرصيد</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($rows as $row)
                @php
                    $qty = ($placeSelected ?? false)
                        ? $row->warehouse_qty_primary
                        : $row->total_qty_primary;
                @endphp
                <tr>
                    <td style="text-align: center;">{{ $loop->iteration }}</td>
                    <td style="text-align: center;">{{ $row->item_barcode ?: '—' }}</td>
                    <td style="text-align: center;">{{ $row->item_id }}</td>
                    <td>{{ $row->item_name }}</td>
                    <td style="text-align: center;">{{ rtrim(rtrim(number_format((float) $qty, 3, '.', ''), '0'), '.') }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
</body>
</html>

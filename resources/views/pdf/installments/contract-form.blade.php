<!doctype html>
<html lang="ar" dir="rtl">
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
    <link href="https://fonts.googleapis.com/css2?family=Amiri&display=swap" rel="stylesheet"/>
    <style>
        @page {
            size: A4;
            margin: 28px 36px;
        }

        html,
        body {
            margin: 0;
            padding: 0;
            background: #fff;
        }

        * {
            box-sizing: border-box;
        }

        .sheet {
            width: 100%;
            height: 281mm;
            padding: 8px 14px 88px;
            direction: rtl;
            font-family: Amiri, serif;
            font-size: 11pt;
            color: #111;
            border: 2px solid #bf800c;
            position: relative;
        }

        table {
            width: 100%;
            border-collapse: collapse;
        }

        .header td {
            border: none;
            vertical-align: top;
            padding: 0;
            line-height: 1.35;
            font-size: 11pt;
        }

        .company-name {
            text-align: center;
            font-size: 14pt;
            font-weight: 700;
        }

        .company-suffix {
            text-align: center;
            font-size: 14pt;
            margin: 2px 0 2px;
        }

        .doc-title {
            text-align: center;
            font-size: 16pt;
            font-weight: 700;
            margin: 2px 0 6px;
        }

        .section-title {
            color: #bf800c;
            font-size: 14pt;
            font-weight: 700;
            margin: 12px 0 5px;
            text-align: right;
        }

        table.form {
            width: 100%;
            margin: 0;
        }

        table.form td {
            border: none;
            padding: 8px 3px 6px;
            vertical-align: bottom;
            font-size: 11pt;
            line-height: 1.5;
            white-space: nowrap;
        }

        table.form td.lbl {
            width: 1%;
            white-space: nowrap;
            padding-left: 6px;
            padding-right: 2px;
        }

        table.form td.val {
            border-bottom: 1px dotted #333;
            text-align: center;
            font-weight: 700;
            padding-bottom: 1px;
        }

        .plain {
            text-align: right;
            font-size: 11pt;
            line-height: 1.6;
            padding: 8px 2px 6px;
        }

        .signatures {
            position: absolute;
            left: 28px;
            right: 28px;
            bottom: 18px;
            width: calc(100% - 56px);
            border-collapse: collapse;
        }

        .signatures td {
            border: none;
            width: 50%;
            vertical-align: bottom;
            color: #bf800c;
            font-size: 14pt;
            font-weight: 700;
            white-space: nowrap;
        }

        .sign-bank {
            text-align: right;
        }

        .sign-company {
            text-align: left;
        }

        .sign-line {
            display: inline-block;
            width: 200px;
            border-bottom: 1px dotted #333;
            height: 14px;
            margin: 0 10px;
            vertical-align: bottom;
        }
    </style>
</head>
<body>
@php
    $clean = fn ($value) => \App\Support\Utf8Text::clean($value);
    $money = fn ($value) => number_format((float) $value, 3, '.', '');
@endphp

<div class="sheet">
<table class="header">
    <tr>
        <td style="width: 32%; text-align: right;">
            رقم العقد
            <strong style="padding-right: 8px;">{{ $contract->id }}</strong>
        </td>
        <td style="width: 36%;" class="company-name">
            {{ $clean($company?->display_name) }}
        </td>
        <td style="width: 32%; text-align: left;">
            <strong dir="ltr">{{ $contract->contract_start?->format('Y-m-d') }}</strong>
            تاريخ العقد
        </td>
    </tr>
</table>

@if ($company?->display_name_suffix)
    <div class="company-suffix">{{ $clean($company->display_name_suffix) }}</div>
@endif

<div class="doc-title">عقد بيع لأجل</div>

<div class="section-title">أولا بيانات تعبأ من قبل المحل</div>

<table class="form">
    <tr>
        <td class="lbl">الإخوة مصرف /</td>
        <td class="val">{{ $clean($payrollBankName) }}</td>
        <td class="lbl">نرجو منكم إستقطاع الأقساط الشهرية المترتبة علي</td>
    </tr>
</table>
<table class="form">
    <tr>
        <td class="lbl">الأخ /</td>
        <td class="val" style="width: 28%;">{{ $clean($contract->customer?->name) }}</td>
        <td class="lbl">لصالح هذه الشركة علماً بان القيمة الإجمالية المترتبة علي هذه الاقساط</td>
        <td class="val" style="width: 14%;">{{ $money($contract->contract_total) }}</td>
        <td class="lbl">دينار ليبي</td>
    </tr>
</table>
<table class="form">
    <tr>
        <td class="lbl">علي أن يبدا الإستقطاع من شهر</td>
        <td class="val" style="width: 12%;">{{ $periodFrom }}</td>
        <td class="lbl">إلي شهر</td>
        <td class="val" style="width: 12%;">{{ $periodTo }}</td>
        <td class="lbl">عدد الاشهر</td>
        <td class="val" style="width: 8%;">{{ $contract->installment_count }}</td>
        <td class="lbl">و قيمة الإستقطاع الشهري</td>
        <td class="val" style="width: 13%;">{{ $money($contract->installment_amount) }}</td>
    </tr>
</table>
<table class="form">
    <tr>
        <td class="lbl">وذلك لحساب الشركة التجميعي رقم</td>
        <td class="val" style="width: 28%;">{{ $clean($payrollAccountNumber) }}</td>
        <td class="lbl">مصرف</td>
        <td class="val">{{ $clean($payrollBankName) }}</td>
    </tr>
</table>
<div class="plain">علي أن يتحمل الزبون أتعاب المصرف</div>

<div class="section-title">ثانياً بيانات تعبأ من قبل الزبون</div>

<table class="form">
    <tr>
        <td class="lbl">انا الموقع أدناه</td>
        <td class="val" style="width: 38%;">{{ $clean($contract->customer?->name) }}</td>
        <td class="lbl">بطاقة شخصية رقم</td>
        <td class="val">{{ $clean($personalCard) }}</td>
    </tr>
</table>
<table class="form">
    <tr>
        <td class="lbl">اخول مصرف</td>
        <td class="val">{{ $clean($payrollBankName) }}</td>
        <td class="lbl">باستقطاع مبلغ وقدره</td>
        <td class="val" style="width: 18%;">{{ $money($contract->installment_amount) }}</td>
    </tr>
</table>
<table class="form">
    <tr>
        <td class="lbl">من حسابي رقم</td>
        <td class="val" style="width: 32%;">{{ $clean($contract->bank_account_number) }}</td>
        <td class="lbl">لصالح الحساب الخاص بالشركة رقم</td>
        <td class="val">{{ $clean($payrollAccountNumber) }}</td>
    </tr>
</table>
<table class="form">
    <tr>
        <td class="lbl">وذلك باستقطاع المبلغ المذكور من حسابي طرفكم شهرياً علي أن يبدا الإستقطاع من شهر</td>
        <td class="val" style="width: 16%;">{{ $periodFrom }}</td>
    </tr>
</table>
<table class="form">
    <tr>
        <td class="lbl">إلي أن تصل قيمة الإستقطاع مبلغ وقدره</td>
        <td class="val">{{ $money($contract->contract_total) }}</td>
    </tr>
</table>
<div class="plain">وأن أتحمل أتعاب الخدمات المصرفية ولا يحق لي إيقاف الإستقطاع إلا بموافقة خطية من الشركة وذلك إقرار مني بذلك</div>
<table class="form">
    <tr>
        <td class="lbl">الإسم</td>
        <td class="val" style="width: 42%;">{{ $clean($contract->customer?->name) }}</td>
        <td class="lbl">التوقيع</td>
        <td class="val">&nbsp;</td>
    </tr>
</table>
<table class="form">
    <tr>
        <td class="lbl">لبيانا</td>
        <td class="val">{{ $clean($contract->customer?->libyana) }}</td>
        <td class="lbl">مدار</td>
        <td class="val">{{ $clean($contract->customer?->mdar) }}</td>
    </tr>
</table>
<table class="form">
    <tr>
        <td class="lbl">جهة العمل</td>
        <td class="val">{{ $clean($workplaceName) }}</td>
    </tr>
</table>
<table class="form">
    <tr>
        <td class="lbl">ملاحظات /</td>
        <td class="val">&nbsp;</td>
    </tr>
</table>

<div class="section-title">ثالثاً بيانات تعبأ من قبل المصرف</div>

<table class="form">
    <tr>
        <td class="lbl">يفيد مصرف</td>
        <td class="val">&nbsp;</td>
        <td class="lbl">فرع</td>
        <td class="val" style="width: 16%;">&nbsp;</td>
        <td class="lbl">بالموافقة علي خصم الأقساط الشهرية من حساب</td>
    </tr>
</table>
<table class="form">
    <tr>
        <td class="lbl">الاخ</td>
        <td class="val">&nbsp;</td>
        <td class="lbl">رقم</td>
        <td class="val">&nbsp;</td>
        <td class="lbl">في حال توفر الرصيد أو ورود</td>
    </tr>
</table>
<div class="plain">المرتبات او السحب علي المكشوف بعد خصم الإستقطاعات والإلتزامات الخاصة بالمصرف وقيدها إلي حساب</div>
<table class="form">
    <tr>
        <td class="lbl">الشركة رقم</td>
        <td class="val">&nbsp;</td>
        <td class="lbl">طرف مصرف</td>
        <td class="val">&nbsp;</td>
        <td class="lbl">فرع</td>
        <td class="val" style="width: 16%;">&nbsp;</td>
    </tr>
</table>

<table class="signatures">
    <tr>
        <td class="sign-bank">
            إعتماد المصرف
            <span class="sign-line"></span>
        </td>
        <td class="sign-company">
            <span class="sign-line"></span>
            إعتماد الشركة
        </td>
    </tr>
</table>
</div>
</body>
</html>

@php
    $logoSrc = ($showLogo ?? true) ? $company?->logoPdfSrc() : null;
    $printedAt = $printedAt ?? now()->format('Y-m-d');
    $asideLines = $asideLines ?? [];
    $logoHeight = $logoHeight ?? '84px';
    $logoWidth = $logoWidth ?? '180px';
@endphp

<style>
    table.pdf-company-header,
    table.pdf-company-header tr,
    table.pdf-company-header td {
        border: none !important;
        background: transparent !important;
        margin-top: 0;
        line-height: normal;
    }

    table.pdf-company-header {
        width: 100% !important;
        border-collapse: collapse;
        margin: 0 0 10px 0;
    }
</style>

<table class="pdf-company-header" style="width: 100%; border: none; border-collapse: collapse; margin: 0 0 10px 0;">
    <tr style="border: none; line-height: normal;">
        <td style="width: 36%; border: none; text-align: right; vertical-align: top; padding: 0 4px 0 0; background: transparent;">
            <label style="font-size: {{ $nameSize ?? '20pt' }};">
                {{ \App\Support\Utf8Text::clean($company?->display_name) }}
            </label>

            @if ($company?->display_name_suffix)
                <div>
                    <label style="font-size: {{ $suffixSize ?? '16pt' }};">
                        {{ \App\Support\Utf8Text::clean($company->display_name_suffix) }}
                    </label>
                </div>
            @endif

            @if ($company?->address)
                <div>
                    <label style="font-size: {{ $addressSize ?? '14pt' }};">
                        {{ \App\Support\Utf8Text::clean($company->address) }}
                    </label>
                </div>
            @endif

            @if ($company?->phone)
                <div>
                    <label style="font-size: {{ $phoneSize ?? '12pt' }};">
                        {{ \App\Support\Utf8Text::clean($company->phone) }}
                    </label>
                </div>
            @endif
        </td>
        <td style="width: 28%; border: none; text-align: center; vertical-align: middle; padding: 0; background: transparent;">
            @if ($logoSrc)
                <img src="{{ $logoSrc }}" alt="" style="max-height: {{ $logoHeight }}; max-width: {{ $logoWidth }};">
            @endif
        </td>
        <td style="width: 36%; border: none; text-align: left; vertical-align: top; padding: 2px 0 0 4px; font-size: 11pt; background: transparent;">
            <div>تاريخ الطباعة: {{ $printedAt }}</div>
            @foreach ($asideLines as $line)
                @if (filled($line))
                    <div style="margin-top: 4px;">{{ $line }}</div>
                @endif
            @endforeach
        </td>
    </tr>
</table>

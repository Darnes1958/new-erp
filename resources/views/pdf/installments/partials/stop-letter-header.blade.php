@include('pdf.partials.company-header', [
    'company' => $company ?? null,
    'nameSize' => '20pt',
    'suffixSize' => '11pt',
    'addressSize' => '14pt',
    'phoneSize' => '12pt',
    'logoHeight' => '100px',
    'logoWidth' => '220px',
    'asideLines' => filled($reportDate ?? null) ? ['التاريخ : '.$reportDate] : [],
])

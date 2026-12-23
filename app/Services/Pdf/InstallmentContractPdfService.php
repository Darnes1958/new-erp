<?php

namespace App\Services\Pdf;

use App\Models\InstallmentContract;
use App\Models\OurCompany;
use App\Services\Installments\InstallmentContractMetricsService;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Spatie\LaravelPdf\Facades\Pdf;
use Spatie\LaravelPdf\PdfBuilder;

class InstallmentContractPdfService
{
    /**
     * @param  Collection<int, \App\Models\InstallmentDeduction>  $deductions
     */
    public function summaryReport(
        InstallmentContract $contract,
        Collection $deductions,
        ?OurCompany $company = null,
        bool $includeInvoiceItems = true,
    ): PdfBuilder {
        $contract->loadMissing(['customer', 'installmentBank']);

        if ($includeInvoiceItems) {
            $contract->loadMissing(['salesInvoice.lines.item']);
        }

        return Pdf::view('pdf.installments.contract-summary', [
            'company' => $company ?? OurCompany::forCurrentUser(),
            'contract' => $contract,
            'includeInvoiceItems' => $includeInvoiceItems,
            'deductions' => $deductions->sortBy([
                ['sequence', 'asc'],
                ['id', 'asc'],
            ])->values(),
        ])
            ->name(($includeInvoiceItems ? 'contract-' : 'contract-without-invoice-').$contract->id.'.pdf');
    }

    public function contractFormReport(
        InstallmentContract $contract,
        ?OurCompany $company = null,
    ): PdfBuilder {
        $contract->loadMissing(['customer', 'installmentBank.payrollBank', 'payrollBank', 'workplace']);

        $payrollBank = $contract->payrollBank ?? $contract->installmentBank?->payrollBank;
        $customer = $contract->customer;
        $personalCard = filled($customer?->card_no) ? $customer->card_no : $customer?->others;
        $periodEnd = $contract->contract_end;

        if (blank($periodEnd) && filled($contract->contract_start) && (int) $contract->installment_count > 0) {
            $periodEnd = InstallmentContractMetricsService::contractEndDate(
                $contract->contract_start,
                (int) $contract->installment_count,
            );
        }

        return Pdf::view('pdf.installments.contract-form', [
            'company' => $company ?? OurCompany::forCurrentUser(),
            'contract' => $contract,
            'payrollBankName' => $payrollBank?->name ?? '',
            'payrollAccountNumber' => $payrollBank?->account_number ?? '',
            'periodFrom' => $this->monthYearLabel($contract->contract_start),
            'periodTo' => $this->monthYearLabel($periodEnd),
            'personalCard' => $personalCard ?? '',
            'workplaceName' => $contract->workplace?->name ?? '',
        ])
            ->format('a4')
            ->margins(0, 0, 0, 0)
            ->footerView('pdf.empty')
            ->name('contract-form-'.$contract->id.'.pdf');
    }

    protected function monthYearLabel(mixed $date): string
    {
        if (blank($date)) {
            return '';
        }

        $parsed = Carbon::parse($date);

        return $parsed->month.'-'.$parsed->year;
    }
}

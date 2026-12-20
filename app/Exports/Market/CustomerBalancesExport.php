<?php

namespace App\Exports\Market;

use App\Exports\Installments\Concerns\RtlInstallmentSheet;
use App\Models\Customer;
use App\Models\CustomerType;
use App\Models\OurCompany;
use App\Support\Utf8Text;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;

class CustomerBalancesExport implements FromCollection, WithEvents, WithHeadings, WithMapping
{
    use RtlInstallmentSheet;

    private const HEADER_ROW = 8;

    private const DATA_START_ROW = 9;

    /** @var array<int, string> */
    protected array $customerTypeNames = [];

    protected int $sequence = 0;

    /**
     * @param  Collection<int, object>  $rows
     * @param  array{debit: float, credit: float, balance: float}  $summary
     */
    public function __construct(
        protected Collection $rows,
        protected ?OurCompany $company,
        protected string $reportTitle,
        protected array $summary,
    ) {
        $typeNames = CustomerType::query()->pluck('name', 'id')->all();
        $customerTypes = Customer::query()->pluck('customer_type_id', 'id');

        foreach ($customerTypes as $customerId => $typeId) {
            $this->customerTypeNames[(int) $customerId] = $typeNames[$typeId] ?? '—';
        }
    }

    public function collection(): Collection
    {
        return collect();
    }

    public function map($row): array
    {
        $this->sequence++;

        return [
            $this->sequence,
            Utf8Text::clean($this->customerTypeNames[(int) $row->customer_id] ?? '—'),
            Utf8Text::clean($row->name),
            (float) $row->mden,
            (float) $row->daen,
            (float) $row->raseed,
        ];
    }

    public function headings(): array
    {
        return [
            [Utf8Text::clean($this->company?->display_name)],
            [Utf8Text::clean($this->company?->display_name_suffix)],
            [''],
            [''],
            [''],
            [''],
            [''],
            ['ت', 'التصنيف', 'الاسم', 'مدين', 'دائن', 'الرصيد'],
        ];
    }

    public function registerEvents(): array
    {
        $rtlEvents = $this->rtlSheetEvents(
            headerRow: self::HEADER_ROW,
            columnCount: 6,
            columnWidths: [
                'A' => 8,
                'B' => 14,
                'C' => 50,
                'D' => 14,
                'E' => 14,
                'F' => 14,
            ],
            rightAlignedRows: [2],
            centeredInfoRows: [5],
        );

        return [
            AfterSheet::class => function (AfterSheet $event) use ($rtlEvents): void {
                $rtlEvents[AfterSheet::class]($event);

                $sheet = $event->sheet->getDelegate();

                $sheet->mergeCells('A1:C1');
                $sheet->setCellValue('A1', Utf8Text::clean($this->company?->display_name));
                $sheet->getStyle('A1')->getAlignment()
                    ->setHorizontal(Alignment::HORIZONTAL_RIGHT)
                    ->setVertical(Alignment::VERTICAL_CENTER);
                $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(16);

                $sheet->mergeCells('E1:F1');
                $sheet->setCellValue('E1', 'تاريخ الطباعة : '.now()->toDateString());
                $sheet->getStyle('E1:F1')->getAlignment()
                    ->setHorizontal(Alignment::HORIZONTAL_LEFT)
                    ->setVertical(Alignment::VERTICAL_CENTER);
                $sheet->getStyle('E1')->getFont()->setSize(11);

                $sheet->getStyle('A2')->getFont()->setSize(13);

                $sheet->mergeCells('A5:F5');
                $sheet->setCellValue('A5', $this->reportTitle);

                $rowIndex = self::DATA_START_ROW;
                $this->sequence = 0;

                foreach ($this->rows as $entry) {
                    $sheet->fromArray($this->map($entry), null, "A{$rowIndex}");
                    $rowIndex++;
                }

                $dataEndRow = $rowIndex - 1;

                if ($dataEndRow >= self::DATA_START_ROW) {
                    $sheet->getStyle('A'.self::DATA_START_ROW.":B{$dataEndRow}")
                        ->getAlignment()
                        ->setHorizontal(Alignment::HORIZONTAL_CENTER);

                    foreach (['D', 'E', 'F'] as $column) {
                        $sheet->getStyle("{$column}".self::DATA_START_ROW.":{$column}{$dataEndRow}")
                            ->getNumberFormat()
                            ->setFormatCode(NumberFormat::FORMAT_NUMBER_COMMA_SEPARATED1);
                        $sheet->getStyle("{$column}".self::DATA_START_ROW.":{$column}{$dataEndRow}")
                            ->getAlignment()
                            ->setHorizontal(Alignment::HORIZONTAL_CENTER);
                    }
                }

                $totalRow = max(self::DATA_START_ROW, $dataEndRow + 1);
                $sheet->setCellValue("C{$totalRow}", 'الإجمالـــــــــي');
                $sheet->setCellValue("D{$totalRow}", (float) $this->summary['debit']);
                $sheet->setCellValue("E{$totalRow}", (float) $this->summary['credit']);
                $sheet->setCellValue("F{$totalRow}", (float) $this->summary['balance']);

                $sheet->getStyle("A{$totalRow}:F{$totalRow}")
                    ->getFont()
                    ->setBold(true);
                $sheet->getStyle("A{$totalRow}:F{$totalRow}")
                    ->getFill()
                    ->setFillType(Fill::FILL_SOLID)
                    ->getStartColor()
                    ->setARGB('FF9DC1D3');

                foreach (['D', 'E', 'F'] as $column) {
                    $sheet->getStyle("{$column}{$totalRow}")
                        ->getNumberFormat()
                        ->setFormatCode(NumberFormat::FORMAT_NUMBER_COMMA_SEPARATED1);
                    $sheet->getStyle("{$column}{$totalRow}")
                        ->getAlignment()
                        ->setHorizontal(Alignment::HORIZONTAL_CENTER);
                }
            },
        ];
    }
}

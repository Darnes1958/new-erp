<?php

namespace App\Exports\Market;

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
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;

class WarehouseStockCostSummaryExport implements FromCollection, WithHeadings, WithMapping, WithEvents
{
    private const HEADER_ROW = 8;

    private const DATA_START_ROW = 9;

    /**
     * @param  Collection<int, object>  $rows
     * @param  array{buy_total: float, cost_total: float, cash_sell_total: float, installment_sell_total: float}  $summary
     */
    public function __construct(
        protected Collection $rows,
        protected ?OurCompany $company,
        protected string $reportTitle,
        protected array $summary,
    ) {}

    public function collection(): Collection
    {
        return collect();
    }

    public function map($row): array
    {
        return [
            Utf8Text::clean($row->name),
            (float) $row->buy_total,
            (float) $row->cost_total,
            (float) $row->cash_sell_total,
            (float) $row->installment_sell_total,
        ];
    }

    public function headings(): array
    {
        return [
            [Utf8Text::clean($this->company?->display_name)],
            [Utf8Text::clean($this->company?->display_name_suffix)],
            [''],
            [Utf8Text::clean($this->reportTitle)],
            [''],
            [''],
            [''],
            ['المخزن / الصالة', 'سعر الشراء', 'سعر التكلفة', 'سعر البيع نقداً', 'سعر البيع تقسيط'],
        ];
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event): void {
                $sheet = $event->sheet->getDelegate();
                $sheet->setRightToLeft(true);
                $sheet->getPageSetup()
                    ->setOrientation(PageSetup::ORIENTATION_LANDSCAPE)
                    ->setFitToPage(true)
                    ->setFitToWidth(1)
                    ->setFitToHeight(0);

                $sheet->mergeCells('A1:D1');
                $sheet->mergeCells('A2:D2');
                $sheet->setCellValue('A1', Utf8Text::clean($this->company?->display_name) ?? '');
                $sheet->setCellValue('A2', Utf8Text::clean($this->company?->display_name_suffix) ?? '');
                $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);
                $sheet->getStyle('A1:A2')->getAlignment()
                    ->setHorizontal(Alignment::HORIZONTAL_RIGHT)
                    ->setVertical(Alignment::VERTICAL_CENTER);

                $sheet->setCellValue('E1', now()->format('Y/m/d'));
                $sheet->getStyle('E1')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);

                $sheet->mergeCells('A4:E4');
                $sheet->getStyle('A4')->getFont()->setBold(true)->setSize(13);
                $sheet->getStyle('A4')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

                foreach (['A' => 28, 'B' => 18, 'C' => 18, 'D' => 18, 'E' => 18] as $letter => $width) {
                    $sheet->getColumnDimension($letter)->setWidth($width);
                }

                $rowIndex = self::DATA_START_ROW;

                foreach ($this->rows as $row) {
                    $sheet->setCellValue('A'.$rowIndex, Utf8Text::clean($row->name));
                    $sheet->setCellValue('B'.$rowIndex, (float) $row->buy_total);
                    $sheet->setCellValue('C'.$rowIndex, (float) $row->cost_total);
                    $sheet->setCellValue('D'.$rowIndex, (float) $row->cash_sell_total);
                    $sheet->setCellValue('E'.$rowIndex, (float) $row->installment_sell_total);
                    $rowIndex++;
                }

                $sheet->setCellValue('A'.$rowIndex, 'الإجمالي');
                $sheet->setCellValue('B'.$rowIndex, (float) $this->summary['buy_total']);
                $sheet->setCellValue('C'.$rowIndex, (float) $this->summary['cost_total']);
                $sheet->setCellValue('D'.$rowIndex, (float) $this->summary['cash_sell_total']);
                $sheet->setCellValue('E'.$rowIndex, (float) $this->summary['installment_sell_total']);
                $sheet->getStyle('A'.$rowIndex.':E'.$rowIndex)->getFont()->setBold(true);

                $sheet->getStyle('A'.self::HEADER_ROW.':E'.self::HEADER_ROW)
                    ->getFill()
                    ->setFillType(Fill::FILL_SOLID)
                    ->getStartColor()
                    ->setARGB('FFE5E7EB');
                $sheet->getStyle('A'.self::HEADER_ROW.':E'.self::HEADER_ROW)
                    ->getAlignment()
                    ->setHorizontal(Alignment::HORIZONTAL_CENTER);

                if ($rowIndex >= self::DATA_START_ROW) {
                    $sheet->getStyle('B'.self::DATA_START_ROW.':E'.$rowIndex)
                        ->getNumberFormat()
                        ->setFormatCode(NumberFormat::FORMAT_NUMBER_COMMA_SEPARATED1);
                }
            },
        ];
    }
}

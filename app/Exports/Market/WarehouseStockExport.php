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
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;

class WarehouseStockExport implements FromCollection, WithHeadings, WithMapping, WithEvents
{
    private const HEADER_ROW = 8;

    private const DATA_START_ROW = 9;

    /**
     * @param  Collection<int, object>  $rows
     * @param  array{warehouse_cost_total: float}  $summary
     */
    public function __construct(
        protected Collection $rows,
        protected ?OurCompany $company,
        protected string $reportTitle,
        protected array $summary,
        protected ?string $warehouseName,
        protected bool $showCosts,
        protected bool $multiWarehouse,
    ) {}

    public function collection(): Collection
    {
        return collect();
    }

    public function map($row): array
    {
        $columns = [
            Utf8Text::clean($row->item_type_name ?? ''),
        ];

        if ($this->multiWarehouse) {
            $columns[] = Utf8Text::clean($row->warehouse_name);
        }

        $columns[] = (int) $row->item_id;
        $columns[] = Utf8Text::clean($row->item_barcode ?? '') ?? '';
        $columns[] = Utf8Text::clean($row->item_name);
        $columns[] = (float) $row->total_qty_primary;

        if ($this->multiWarehouse) {
            $columns[] = (float) $row->warehouse_qty_primary;
        }

        if ($this->showCosts) {
            $columns[] = (float) $row->total_cost_all;
            $columns[] = (float) $row->avg_unit_cost;
            $columns[] = (float) $row->catalog_buy_price;
            $columns[] = (float) $row->warehouse_cost_total;
        }

        $columns[] = (float) $row->sell_price_primary;

        return $columns;
    }

    public function headings(): array
    {
        $header = ['التصنيف'];

        if ($this->multiWarehouse) {
            $header[] = 'المكان';
        }

        $header[] = 'رقم الصنف';
        $header[] = 'الباركود';
        $header[] = 'اسم الصنف';
        $header[] = 'الرصيد الكلي';

        if ($this->multiWarehouse) {
            $header[] = 'رصيد المكان';
        }

        if ($this->showCosts) {
            $header[] = 'التكلفة الكلية';
            $header[] = 'متوسط السعر';
            $header[] = 'سعر الشراء';
            $header[] = 'تكلفة المكان';
        }

        $header[] = 'سعر البيع';

        return [
            [Utf8Text::clean($this->company?->display_name)],
            [Utf8Text::clean($this->company?->display_name_suffix)],
            [''],
            [Utf8Text::clean($this->reportTitle)],
            [$this->warehouseName ? Utf8Text::clean('المكان: '.$this->warehouseName) : ''],
            [''],
            [''],
            $header,
        ];
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event): void {
                $sheet = $event->sheet->getDelegate();
                $sheet->setRightToLeft(true);

                $columns = $this->columnLetters();
                $lastColumn = $this->resolveLastColumn();
                $nameColumn = $columns['name'];

                $sheet->getPageSetup()
                    ->setOrientation(PageSetup::ORIENTATION_LANDSCAPE)
                    ->setFitToPage(true)
                    ->setFitToWidth(1)
                    ->setFitToHeight(0);
                $sheet->getSheetView()->setZoomScale(80);

                $companyName = Utf8Text::clean($this->company?->display_name) ?? '';
                $companySuffix = Utf8Text::clean($this->company?->display_name_suffix) ?? '';

                $sheet->mergeCells("A1:{$nameColumn}1");
                $sheet->mergeCells("A2:{$nameColumn}2");
                $sheet->setCellValue('A1', $companyName);
                $sheet->setCellValue('A2', $companySuffix);
                $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);
                $sheet->getStyle('A1:A2')->getAlignment()
                    ->setHorizontal(Alignment::HORIZONTAL_RIGHT)
                    ->setVertical(Alignment::VERTICAL_CENTER);

                $sheet->setCellValue($lastColumn.'1', now()->format('Y/m/d'));
                $sheet->getStyle($lastColumn.'1')->getAlignment()
                    ->setHorizontal(Alignment::HORIZONTAL_LEFT)
                    ->setVertical(Alignment::VERTICAL_CENTER);

                foreach ([4, 5] as $titleRow) {
                    $sheet->mergeCells("A{$titleRow}:{$lastColumn}{$titleRow}");
                    $style = $sheet->getStyle("A{$titleRow}");
                    $style->getAlignment()->setHorizontal(
                        $titleRow === 4 ? Alignment::HORIZONTAL_CENTER : Alignment::HORIZONTAL_RIGHT,
                    );
                    $style->getAlignment()->setVertical(Alignment::VERTICAL_CENTER);

                    if ($titleRow === 4) {
                        $style->getFont()->setBold(true)->setSize(13);
                    }
                }

                foreach ($this->columnWidths($columns) as $letter => $width) {
                    $sheet->getColumnDimension($letter)->setWidth($width);
                }

                $rowIndex = self::DATA_START_ROW;

                foreach ($this->rows as $row) {
                    $column = 'A';

                    $sheet->setCellValue($column++.$rowIndex, Utf8Text::clean($row->item_type_name ?? ''));

                    if ($this->multiWarehouse) {
                        $sheet->setCellValue($column++.$rowIndex, Utf8Text::clean($row->warehouse_name));
                    }

                    $sheet->setCellValue($column++.$rowIndex, (int) $row->item_id);
                    $sheet->setCellValueExplicit(
                        $column++.$rowIndex,
                        Utf8Text::clean($row->item_barcode ?? '') ?? '',
                        DataType::TYPE_STRING,
                    );
                    $sheet->setCellValue($column++.$rowIndex, Utf8Text::clean($row->item_name));
                    $sheet->setCellValue($column++.$rowIndex, (float) $row->total_qty_primary);

                    if ($this->multiWarehouse) {
                        $sheet->setCellValue($column++.$rowIndex, (float) $row->warehouse_qty_primary);
                    }

                    if ($this->showCosts) {
                        $sheet->setCellValue($column++.$rowIndex, (float) $row->total_cost_all);
                        $sheet->setCellValue($column++.$rowIndex, (float) $row->avg_unit_cost);
                        $sheet->setCellValue($column++.$rowIndex, (float) $row->catalog_buy_price);
                        $sheet->setCellValue($column++.$rowIndex, (float) $row->warehouse_cost_total);
                    }

                    $sheet->setCellValue($column.$rowIndex, (float) $row->sell_price_primary);
                    $rowIndex++;
                }

                if ($this->showCosts && $this->rows->isNotEmpty()) {
                    $totalColumn = $this->resolveTotalColumn();
                    $sheet->setCellValue('A'.$rowIndex, Utf8Text::clean('الإجمالي'));
                    $sheet->setCellValue(
                        $totalColumn.$rowIndex,
                        (float) $this->summary['warehouse_cost_total'],
                    );
                    $sheet->getStyle('A'.$rowIndex.':'.$totalColumn.$rowIndex)
                        ->getFont()
                        ->setBold(true);
                }

                $sheet->getStyle('A'.self::HEADER_ROW.':'.$lastColumn.self::HEADER_ROW)
                    ->getFill()
                    ->setFillType(Fill::FILL_SOLID)
                    ->getStartColor()
                    ->setARGB('FFE5E7EB');
                $sheet->getStyle('A'.self::HEADER_ROW.':'.$lastColumn.self::HEADER_ROW)
                    ->getAlignment()
                    ->setHorizontal(Alignment::HORIZONTAL_CENTER);

                $numericStart = $columns['total_qty'];
                $sheet->getStyle($numericStart.self::DATA_START_ROW.':'.$lastColumn.($rowIndex - 1))
                    ->getNumberFormat()
                    ->setFormatCode(NumberFormat::FORMAT_NUMBER_00);
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function columnLetters(): array
    {
        $letter = 'A';
        $next = static function () use (&$letter): string {
            $current = $letter;
            $letter++;

            return $current;
        };

        $columns = [
            'type' => $next(),
        ];

        if ($this->multiWarehouse) {
            $columns['warehouse'] = $next();
        }

        $columns['item_id'] = $next();
        $columns['barcode'] = $next();
        $columns['name'] = $next();
        $columns['total_qty'] = $next();

        if ($this->multiWarehouse) {
            $columns['warehouse_qty'] = $next();
        }

        if ($this->showCosts) {
            $columns['total_cost'] = $next();
            $columns['avg_cost'] = $next();
            $columns['buy_price'] = $next();
            $columns['warehouse_cost'] = $next();
        }

        $columns['sell_price'] = $next();

        return $columns;
    }

    /**
     * @param  array<string, string>  $columns
     * @return array<string, float>
     */
    protected function columnWidths(array $columns): array
    {
        $widths = [
            $columns['type'] => 16,
            $columns['item_id'] => 10,
            $columns['barcode'] => 16,
            $columns['name'] => 32,
            $columns['total_qty'] => 11,
            $columns['sell_price'] => 11,
        ];

        if (isset($columns['warehouse'])) {
            $widths[$columns['warehouse']] = 14;
        }

        if (isset($columns['warehouse_qty'])) {
            $widths[$columns['warehouse_qty']] = 11;
        }

        foreach (['total_cost', 'avg_cost', 'buy_price', 'warehouse_cost'] as $key) {
            if (isset($columns[$key])) {
                $widths[$columns[$key]] = 12;
            }
        }

        return $widths;
    }

    protected function resolveLastColumn(): string
    {
        return $this->columnLetters()['sell_price'];
    }

    protected function resolveTotalColumn(): string
    {
        return $this->columnLetters()['warehouse_cost'];
    }
}

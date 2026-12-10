<?php

namespace Modules\Attendance\Exports\Concerns;

use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Style\Alignment;

trait HasAttendanceReportTitle
{
    public function reportPeriodLabel(): string
    {
        return $this->periodLabel;
    }

    public function startCell(): string
    {
        return 'A5';
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event): void {
                $sheet = $event->sheet->getDelegate();
                $lastColumn = Coordinate::stringFromColumnIndex(count($this->headings()));
                $titleRows = [
                    1 => 'Rumah Sakit Umum Kasih Insani',
                    2 => 'Laporan Presensi',
                    3 => $this->periodLabel,
                ];

                foreach ($titleRows as $row => $title) {
                    $range = "A{$row}:{$lastColumn}{$row}";
                    $sheet->mergeCells($range);
                    $sheet->setCellValue("A{$row}", $title);
                    $sheet->getStyle($range)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                    $sheet->getStyle($range)->getAlignment()->setVertical(Alignment::VERTICAL_CENTER);
                }

                $sheet->getStyle("A1:{$lastColumn}1")->getFont()->setBold(true)->setSize(16);
                $sheet->getStyle("A2:{$lastColumn}2")->getFont()->setBold(true)->setSize(14);
                $sheet->getStyle("A3:{$lastColumn}3")->getFont()->setSize(11);
                $sheet->getRowDimension(1)->setRowHeight(26);
                $sheet->getRowDimension(2)->setRowHeight(23);
                $sheet->getRowDimension(3)->setRowHeight(20);
            },
        ];
    }
}

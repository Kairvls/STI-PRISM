<?php

namespace App\Services;

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\SimpleType\Jc;
use PhpOffice\PhpWord\SimpleType\TblWidth;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReceivingReportFormExporter
{
    use FormExporterHelpers;
    public static function blankData(): array
    {
        return [
            'rr' => (object) [
                'receiving_report_form_number' => '',
                'receiving_report_date' => null,
                'receiving_report_received_from' => '',
                'receiving_report_supplier_address_override' => '',
                'receiving_report_invoice_no' => '',
                'receiving_report_dr_no' => '',
                'receiving_report_delivery_date' => null,
                'receiving_report_received_by_signature' => '',
                'receiving_report_second_count_signature' => '',
                'receiving_report_second_count_by' => '',
            ],
            'items' => collect(),
        ];
    }

    /**
     * @param  array|object|null  $rrOrData
     * @param  mixed  $items
     */
    public function downloadExcel($rrOrData = null, $items = null)
    {
        $data = $this->resolveExportData($rrOrData, $items, 'rr', fn () => self::blankData());
        $rr = $data['rr'];
        $items = collect($data['items'] ?? []);
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Receiving Report');
        $borderAll = ['borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]]];
        $bottom = ['borders' => ['bottom' => ['borderStyle' => Border::BORDER_THIN]]];

        $sheet->setCellValue('A1', '№ ' . (($rr->receiving_report_form_number ?? '') ?: '______'));
        $sheet->mergeCells('A2:I2');
        $sheet->setCellValue('A2', 'STI-College - ORMOC, INC.');
        $sheet->getStyle('A2')->getFont()->setBold(true)->setSize(14);
        $sheet->getStyle('A2')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->mergeCells('A3:I3');
        $sheet->setCellValue('A3', 'Ormoc City');
        $sheet->getStyle('A3')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->mergeCells('A4:I4');
        $sheet->setCellValue('A4', 'RECEIVING REPORT');
        $sheet->getStyle('A4')->getFont()->setBold(true)->setUnderline(true)->setSize(12);
        $sheet->getStyle('A4')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        $sheet->setCellValue('I5', 'Date: ' . $this->d($rr->receiving_report_date ?? null));

        $sheet->setCellValue('A7', 'Received from:');
        $sheet->mergeCells('C7:I7');
        $sheet->setCellValue('C7', $rr->receiving_report_received_from ?? '');
        $sheet->getStyle('C7:I7')->applyFromArray($bottom);
        $sheet->setCellValue('A8', 'Address:');
        $sheet->mergeCells('C8:I8');
        $sheet->setCellValue('C8', $rr->receiving_report_supplier_address_override ?? '');
        $sheet->getStyle('C8:I8')->applyFromArray($bottom);

        $sheet->setCellValue('A9', 'Refer Invoice No.:');
        $sheet->mergeCells('C9:I9');
        $sheet->setCellValue('C9', $rr->receiving_report_invoice_no ?? '');
        $sheet->getStyle('C9:I9')->applyFromArray($bottom);
        $sheet->setCellValue('A10', 'D.R. No.:');
        $sheet->mergeCells('C10:I10');
        $sheet->setCellValue('C10', $rr->receiving_report_dr_no ?? '');
        $sheet->getStyle('C10:I10')->applyFromArray($bottom);
        $sheet->setCellValue('A11', 'Delivery Date:');
        $sheet->mergeCells('C11:I11');
        $sheet->setCellValue('C11', $this->d($rr->receiving_report_delivery_date ?? null));
        $sheet->getStyle('C11:I11')->applyFromArray($bottom);

        $sheet->setCellValue('A13', 'Received the following items:');
        $sheet->mergeCells('A14:C14');
        $sheet->setCellValue('A14', 'QUANTITY');
        $sheet->setCellValue('A15', 'ORDERED');
        $sheet->setCellValue('B15', 'RECEIVED');
        $sheet->setCellValue('C15', 'DAMAGED');
        $sheet->mergeCells('D14:D15');
        $sheet->setCellValue('D14', 'UNIT');
        $sheet->mergeCells('E14:E15');
        $sheet->setCellValue('E14', 'ITEM');
        $sheet->mergeCells('F14:F15');
        $sheet->setCellValue('F14', 'BRAND');
        $sheet->mergeCells('G14:G15');
        $sheet->setCellValue('G14', 'UNIT COST');
        $sheet->mergeCells('H14:H15');
        $sheet->setCellValue('H14', 'SERIAL NO.');
        $sheet->mergeCells('I14:I15');
        $sheet->setCellValue('I14', 'CONDITION');
        $sheet->getStyle('A14:I15')->getFont()->setBold(true);
        $sheet->getStyle('A14:I15')->getAlignment()
            ->setHorizontal(Alignment::HORIZONTAL_CENTER)
            ->setVertical(Alignment::VERTICAL_CENTER);
        $sheet->getStyle('A14:I15')->applyFromArray($borderAll);

        $row = 16;
        foreach ($items as $item) {
            $orderedQty = $item->receiving_report_item_ordered_qty ?? '';
            $recQty = $item->receiving_report_item_quantity ?? '';
            $dmgQty = (int) ($item->receiving_report_item_damaged_qty ?? 0);
            $unitPrice = $item->receiving_report_item_unit_price ?? null;
            $remarks = $this->formatItemRemarks($item);
            $serials = $this->parseSerialNumbers($item->receiving_report_item_serial_number ?? null);

            $startRow = $row;
            $rowSpan = max(1, count($serials));
            $endRow = $startRow + $rowSpan - 1;

            if (count($serials) > 1) {
                foreach ($serials as $sIdx => $sn) {
                    $sheet->setCellValue('H' . ($startRow + $sIdx), $sn);
                }
                foreach (['A', 'B', 'C', 'D', 'E', 'F', 'G', 'I'] as $mergeCol) {
                    $sheet->mergeCells("{$mergeCol}{$startRow}:{$mergeCol}{$endRow}");
                }
                $sheet->getStyle("A{$startRow}:I{$endRow}")->getAlignment()->setVertical(Alignment::VERTICAL_CENTER);
                $sheet->getStyle("H{$startRow}:H{$endRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            } else {
                $sheet->setCellValue("H{$startRow}", $serials[0] ?? '');
                $sheet->getStyle("H{$startRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            }
            $sheet->setCellValue("A{$startRow}", $orderedQty !== '' && $orderedQty !== null ? $orderedQty : '');
            $sheet->setCellValue("B{$startRow}", $recQty);
            $sheet->setCellValue("C{$startRow}", $dmgQty > 0 ? $dmgQty : (($item->receiving_report_item_article ?? '') !== '' ? 0 : ''));
            $sheet->setCellValue("D{$startRow}", $item->receiving_report_item_unit ?? '');
            $sheet->setCellValue("E{$startRow}", $item->receiving_report_item_article ?? '');
            $sheet->setCellValue("F{$startRow}", $item->receiving_report_item_brand ?? '');
            $sheet->setCellValue("G{$startRow}", $unitPrice !== null && $unitPrice !== '' ? '₱' . number_format((float) $unitPrice, 2) : '');
            $sheet->setCellValue("I{$startRow}", $remarks);
            $sheet->getStyle("A{$startRow}:D{$endRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("F{$startRow}:F{$endRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("G{$startRow}:G{$endRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            $row = $endRow + 1;
        }
        $minRows = max(9, $items->count());
        while ($row < 16 + $minRows) {
            $row++;
        }
        $sheet->getStyle('A16:I' . ($row - 1))->applyFromArray($borderAll);

        $row += 2;
        $sheet->setCellValue("A{$row}", 'Second Count:');
        $sheet->setCellValue("G{$row}", 'Received by:');
        $sheet->getStyle("A{$row}")->getFont()->setBold(true);
        $sheet->getStyle("G{$row}")->getFont()->setBold(true);
        $row++;
        $sheet->mergeCells("A{$row}:D{$row}");
        $sheet->setCellValue("A{$row}", $this->plainName($rr->receiving_report_second_count_signature ?? $rr->receiving_report_second_count_by ?? ''));
        $sheet->getStyle("A{$row}:D{$row}")->applyFromArray($bottom);
        $sheet->mergeCells("G{$row}:I{$row}");
        $sheet->setCellValue("G{$row}", $this->plainName($rr->receiving_report_received_by_name ?? '')
            ?: $this->plainName($rr->receiving_report_received_by_signature ?? ''));
        $sheet->getStyle("G{$row}:I{$row}")->applyFromArray($bottom);

        $sheet->getColumnDimension('A')->setWidth(10);
        $sheet->getColumnDimension('B')->setWidth(10);
        $sheet->getColumnDimension('C')->setWidth(10);
        $sheet->getColumnDimension('D')->setWidth(10);
        $sheet->getColumnDimension('E')->setWidth(24);
        $sheet->getColumnDimension('F')->setWidth(14);
        $sheet->getColumnDimension('G')->setWidth(14);
        $sheet->getColumnDimension('H')->setWidth(18);
        $sheet->getColumnDimension('I')->setWidth(22);

        $filename = (($rr->receiving_report_form_number ?? '') ?: 'blank-rr') . '.xlsx';

        return new StreamedResponse(function () use ($spreadsheet) {
            (new Xlsx($spreadsheet))->save('php://output');
        }, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ]);
    }

    /**
     * @param  array|object|null  $rrOrData
     * @param  mixed  $items
     */
    public function downloadWord($rrOrData = null, $items = null)
    {
        $data = $this->resolveExportData($rrOrData, $items, 'rr', fn () => self::blankData());
        $rr = $data['rr'];
        $items = collect($data['items'] ?? []);

        $phpWord = new PhpWord();
        $section = $phpWord->addSection([
            'marginTop' => 700,
            'marginBottom' => 700,
            'marginLeft' => 800,
            'marginRight' => 800,
        ]);

        $section->addText('№ ' . (($rr->receiving_report_form_number ?? '') ?: '______'), ['bold' => true, 'size' => 10, 'color' => '990000']);
        $section->addText('STI-College - ORMOC, INC.', ['bold' => true, 'size' => 14], ['alignment' => Jc::CENTER]);
        $section->addText('Ormoc City', ['size' => 10], ['alignment' => Jc::CENTER]);
        $section->addText('RECEIVING REPORT', ['bold' => true, 'underline' => 'single', 'size' => 14], ['alignment' => Jc::CENTER, 'spaceAfter' => 200]);
        $section->addText('Date: ' . $this->d($rr->receiving_report_date ?? null), ['size' => 10], ['alignment' => Jc::END]);

        foreach ([
            ['Received from:', $rr->receiving_report_received_from ?? ''],
            ['Address:', $rr->receiving_report_supplier_address_override ?? ''],
            ['Refer Invoice No.:', $rr->receiving_report_invoice_no ?? ''],
            ['D.R. No.:', $rr->receiving_report_dr_no ?? ''],
            ['Delivery Date:', $this->d($rr->receiving_report_delivery_date ?? null)],
        ] as [$label, $value]) {
            $t = $section->addTable(['borderSize' => 0, 'unit' => TblWidth::TWIP, 'width' => 9000]);
            $t->addRow();
            $t->addCell(2500)->addText($label, ['size' => 10]);
            $t->addCell(6500, ['borderBottomSize' => 6, 'borderBottomColor' => '000000'])->addText((string) $value, ['size' => 10]);
        }

        $section->addTextBreak(1);
        $section->addText('Received the following items:', ['size' => 10]);

        $table = $section->addTable([
            'borderSize' => 6,
            'borderColor' => '000000',
            'cellMargin' => 35,
            'unit' => TblWidth::TWIP,
            'width' => 9600,
        ]);
        $h = ['bold' => true, 'size' => 8];
        $c = ['alignment' => Jc::CENTER];
        $r = ['alignment' => Jc::END];
        $table->addRow();
        $table->addCell(1650, ['gridSpan' => 3])->addText('QUANTITY', $h, $c);
        $table->addCell(700, ['vMerge' => 'restart'])->addText('UNIT', $h, $c);
        $table->addCell(1650, ['vMerge' => 'restart'])->addText('ITEM', $h, $c);
        $table->addCell(1000, ['vMerge' => 'restart'])->addText('BRAND', $h, $c);
        $table->addCell(1100, ['vMerge' => 'restart'])->addText('UNIT COST', $h, $c);
        $table->addCell(1500, ['vMerge' => 'restart'])->addText('SERIAL NO.', $h, $c);
        $table->addCell(2000, ['vMerge' => 'restart'])->addText('CONDITION', $h, $c);
        $table->addRow();
        $table->addCell(620)->addText('ORDERED', $h, $c);
        $table->addCell(620)->addText('RECEIVED', $h, $c);
        $table->addCell(620)->addText('DAMAGED', $h, $c);
        $table->addCell(700, ['vMerge' => 'continue']);
        $table->addCell(1650, ['vMerge' => 'continue']);
        $table->addCell(1000, ['vMerge' => 'continue']);
        $table->addCell(1100, ['vMerge' => 'continue']);
        $table->addCell(1500, ['vMerge' => 'continue']);
        $table->addCell(2000, ['vMerge' => 'continue']);

        $body = ['size' => 8];
        foreach ($items as $item) {
            $orderedQty = $item->receiving_report_item_ordered_qty ?? '';
            $recQty = $item->receiving_report_item_quantity ?? '';
            $dmgQty = (int) ($item->receiving_report_item_damaged_qty ?? 0);
            $unitPrice = $item->receiving_report_item_unit_price ?? null;
            $remarks = $this->formatItemRemarks($item);

            $table->addRow();
            $table->addCell(550)->addText((string) ($orderedQty !== '' && $orderedQty !== null ? $orderedQty : ''), $body, $c);
            $table->addCell(550)->addText((string) $recQty, $body, $c);
            $table->addCell(550)->addText((string) ($dmgQty > 0 ? $dmgQty : (($item->receiving_report_item_article ?? '') !== '' ? '0' : '')), $body, $c);
            $table->addCell(700)->addText((string) ($item->receiving_report_item_unit ?? ''), $body, $c);
            $table->addCell(1650)->addText((string) ($item->receiving_report_item_article ?? ''), $body);
            $table->addCell(1000)->addText((string) ($item->receiving_report_item_brand ?? ''), $body, $c);
            $table->addCell(1100)->addText($unitPrice !== null && $unitPrice !== '' ? '₱' . number_format((float) $unitPrice, 2) : '', $body, $r);
            $serials = $this->parseSerialNumbers($item->receiving_report_item_serial_number ?? null);
            $serialCell = $table->addCell(1500);
            if (count($serials) > 1) {
                foreach ($serials as $sn) {
                    $serialCell->addText($sn, $body, $c);
                }
            } else {
                $serialCell->addText((string) ($serials[0] ?? ''), $body, $c);
            }
            $table->addCell(2000)->addText($remarks, $body);
        }
        for ($i = $items->count(); $i < 9; $i++) {
            $table->addRow();
            $table->addCell(550)->addText('', $body);
            $table->addCell(550)->addText('', $body);
            $table->addCell(550)->addText('', $body);
            $table->addCell(700)->addText('', $body);
            $table->addCell(1650)->addText('', $body);
            $table->addCell(1000)->addText('', $body);
            $table->addCell(1100)->addText('', $body);
            $table->addCell(1500)->addText('', $body);
            $table->addCell(2000)->addText('', $body);
        }

        $section->addTextBreak(2);
        $sigs = $section->addTable(['borderSize' => 0, 'unit' => TblWidth::TWIP, 'width' => 9000]);
        $sigs->addRow();
        $sigs->addCell(4500)->addText('Second Count:', ['bold' => true, 'size' => 10], ['alignment' => Jc::START]);
        $sigs->addCell(4500)->addText('Received by:', ['bold' => true, 'size' => 10], ['alignment' => Jc::START]);
        $sigs->addRow();
        $sigs->addCell(4500, ['borderBottomSize' => 6, 'borderBottomColor' => '000000'])
            ->addText($this->plainName($rr->receiving_report_second_count_signature ?? $rr->receiving_report_second_count_by ?? ''), ['size' => 10], ['alignment' => Jc::START]);
        $sigs->addCell(4500, ['borderBottomSize' => 6, 'borderBottomColor' => '000000'])
            ->addText(
                $this->plainName($rr->receiving_report_received_by_name ?? '')
                    ?: $this->plainName($rr->receiving_report_received_by_signature ?? ''),
                ['size' => 10],
                ['alignment' => Jc::START]
            );

        $filename = (($rr->receiving_report_form_number ?? '') ?: 'blank-rr') . '.docx';
        $tmp = tempnam(sys_get_temp_dir(), 'rr');
        $phpWord->save($tmp, 'Word2007');

        return response()->download($tmp, $filename)->deleteFileAfterSend(true);
    }

    protected function d($value, string $format = 'm/d/Y'): string
    {
        return $this->formatDate($value, $format);
    }

    protected function formatItemRemarks(object $item): string
    {
        $orderedQty = $item->receiving_report_item_ordered_qty ?? null;
        $qty = $item->receiving_report_item_quantity ?? null;
        $damagedQty = (int) ($item->receiving_report_item_damaged_qty ?? 0);
        $condition = (string) ($item->receiving_report_item_condition ?? 'ok');
        $conditionRemarks = trim((string) ($item->receiving_report_item_condition_remarks ?? ''));
        $damageRemarks = trim((string) ($item->receiving_report_item_damage_remarks ?? ''));
        $article = trim((string) ($item->receiving_report_item_article ?? ''));

        $receivedInt = ($qty !== '' && $qty !== null) ? (int) $qty : 0;
        $missingQty = ($orderedQty !== '' && $orderedQty !== null)
            ? max(0, (int) $orderedQty - $receivedInt)
            : 0;
        $parts = [];
        if ($condition === 'bad_order' && $damagedQty === 0) {
            $parts[] = 'Bad Order';
        }
        if ($condition === 'short' || $missingQty > 0) {
            $parts[] = $missingQty > 0 ? $missingQty . ' Missing' : 'Missing';
        }
        if ($damagedQty > 0) {
            $parts[] = $damagedQty . ' Damaged';
        }
        $hasData = $article !== '' || ($qty !== '' && $qty !== null);
        $label = $parts !== [] ? implode(' · ', $parts) : ($hasData ? 'Good' : '');

        $textParts = array_filter([
            $label,
            $conditionRemarks,
            ($damagedQty > 0 && $damageRemarks !== '' && $damageRemarks !== $conditionRemarks) ? $damageRemarks : '',
        ]);

        return implode(' — ', $textParts);
    }

    /**
     * @return list<string>
     */
    private function parseSerialNumbers(?string $raw): array
    {
        $text = trim((string) $raw);
        if ($text === '') {
            return [];
        }

        return array_values(array_filter(
            array_map('trim', preg_split('/[\r\n,;]+/', $text) ?: []),
            static fn (string $s): bool => $s !== ''
        ));
    }
}

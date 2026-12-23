<?php

namespace Tests\Feature;

use Tests\TestCase;

class ReceivingReportLackingColumnTest extends TestCase
{
    private function makeRr(string $status = 'Partial Receive', int $openBackOrders = 1): object
    {
        return (object) [
            'receiving_report_id' => 999001,
            'receiving_report_code' => 'RR-20261223-0000046',
            'receiving_report_date' => '2026-12-23',
            'receiving_report_received_from' => 'Depot',
            'receiving_report_supplier_address_override' => '',
            'receiving_report_invoice_no' => 'SI-48641321',
            'receiving_report_dr_no' => '',
            'receiving_report_delivery_date' => '2026-12-23',
            'receiving_report_status' => $status,
            'open_back_orders' => $openBackOrders,
            'receiving_report_received_by' => 'Eleanor Vance',
            'receiving_report_second_count_by' => 'Evelyn Ocampo',
            'receiving_report_remarks' => null,
        ];
    }

    private function makeItem(
        int $id,
        string $article,
        string $brand,
        string $unit,
        ?int $orderedQty,
        int $receivedQty,
        int $damagedQty = 0,
        ?int $backOrderId = null,
        string $condition = 'ok'
    ): object {
        return (object) [
            'receiving_report_item_id' => $id,
            'receiving_report_item_article' => $article,
            'receiving_report_item_brand' => $brand,
            'receiving_report_item_unit' => $unit,
            'receiving_report_item_ordered_qty' => $orderedQty,
            'receiving_report_item_quantity' => $receivedQty,
            'receiving_report_item_damaged_qty' => $damagedQty,
            'receiving_report_item_unit_price' => 50.00,
            'receiving_report_item_serial_number' => '',
            'receiving_report_item_condition' => $condition,
            'receiving_report_item_condition_remarks' => '',
            'receiving_report_item_damage_remarks' => '',
            'receiving_report_item_supplier_id' => null,
            'receiving_report_item_supplier_name' => '',
            'receiving_report_item_back_order_id' => $backOrderId,
        ];
    }

    public function test_back_order_row_does_not_inflate_ordered_qty_and_shows_accurate_lacking(): void
    {
        $html = view('partials.receiving-report-paper', [
            'rr' => $this->makeRr('Partial Receive', 1),
            'rows' => collect([
                $this->makeItem(1, 'bagong keyboard', 'ASUS', 'pcs', 10, 5, 0, null, 'short'),
                $this->makeItem(2, 'bagong keyboard', 'ASUS', 'pcs', 5, 2, 0, 77, 'short'),
            ]),
            'editable' => false,
            'secondCountEditable' => false,
            'verifiedItemIds' => [],
            'replacementLabels' => [],
        ])->render();

        $this->assertStringContainsString('colspan="4"', $html);
        $this->assertStringContainsString('>LACKING<', $html);

        // ORD. must remain 10 (never 15) and span both rows.
        $this->assertMatchesRegularExpression(
            '/<td[^>]*rowspan="2"[^>]*data-rr-ordered-cell[^>]*>\s*<span[^>]*>10<\/span>\s*<\/td>/s',
            $html
        );
        $this->assertDoesNotMatchRegularExpression(
            '/data-rr-ordered-cell[^>]*>\s*<span[^>]*>15<\/span>/s',
            $html
        );

        // LACKING must be 3 (10 ordered - 7 received good) and span both rows.
        $this->assertMatchesRegularExpression(
            '/<td[^>]*rowspan="2"[^>]*data-rr-lacking-cell[^>]*>\s*<span[^>]*>3<\/span>\s*<\/td>/s',
            $html
        );

        // Back Order notice must reflect grouped lacking (3 Missing), not duplicate 5 Missing · 3 Missing.
        $this->assertStringContainsString('3 Missing (bagong keyboard)', $html);
        $this->assertStringNotContainsString('5 Missing (bagong keyboard)', $html);
    }

    public function test_fully_fulfilled_back_order_shows_zero_lacking_and_original_ord(): void
    {
        $html = view('partials.receiving-report-paper', [
            'rr' => $this->makeRr('Completed', 0),
            'rows' => collect([
                $this->makeItem(1, 'bagong keyboard', 'ASUS', 'pcs', 10, 5, 0, null, 'short'),
                $this->makeItem(2, 'bagong keyboard', 'ASUS', 'pcs', 5, 5, 0, 77, 'ok'),
            ]),
            'editable' => false,
            'secondCountEditable' => false,
            'verifiedItemIds' => [],
            'replacementLabels' => [],
        ])->render();

        $this->assertMatchesRegularExpression(
            '/<td[^>]*rowspan="2"[^>]*data-rr-ordered-cell[^>]*>\s*<span[^>]*>10<\/span>\s*<\/td>/s',
            $html
        );
        $this->assertMatchesRegularExpression(
            '/<td[^>]*rowspan="2"[^>]*data-rr-lacking-cell[^>]*>\s*<span[^>]*>0<\/span>\s*<\/td>/s',
            $html
        );
    }

    public function test_damaged_units_count_toward_lacking_quantity(): void
    {
        $html = view('partials.receiving-report-paper', [
            'rr' => $this->makeRr('Partial Receive', 1),
            'rows' => collect([
                $this->makeItem(1, 'bagong keyboard', 'ASUS', 'pcs', 10, 10, 2, null, 'bad_order'),
            ]),
            'editable' => false,
            'secondCountEditable' => false,
            'verifiedItemIds' => [],
            'replacementLabels' => [],
        ])->render();

        $this->assertMatchesRegularExpression(
            '/data-rr-ordered-cell[^>]*>\s*<span[^>]*>10<\/span>\s*<\/td>/s',
            $html
        );
        $this->assertMatchesRegularExpression(
            '/data-rr-lacking-cell[^>]*>\s*<span[^>]*>2<\/span>\s*<\/td>/s',
            $html
        );
    }
}

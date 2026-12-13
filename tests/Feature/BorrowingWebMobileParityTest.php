<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\BorrowingSubmissionService;
use App\Support\BorrowingFees;
use App\Support\ReporterPins;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class BorrowingWebMobileParityTest extends TestCase
{
    use RefreshDatabase;

    private function seedBorrowFixtures(): array
    {
        $roomId = DB::table('rooms_table')->insertGetId([
            'room_name' => 'Storage Room A',
            'room_type' => 'Storage',
        ]);

        $eq1 = DB::table('equipment_table')->insertGetId([
            'equipment_name' => 'HDMI Projector',
            'equipment_room_id' => $roomId,
            'equipment_asset_tag' => 'PRJ-001',
            'equipment_qr_code' => 'QR-PRJ-001',
            'equipment_tracking_mode' => 'Individual',
            'equipment_quantity' => 1,
            'equipment_inventory_status' => 'Active',
            'equipment_condition_status' => 'Good',
            'equipment_is_borrowable' => 1,
            'equipment_purchase_cost' => 15000,
        ]);

        $eq2 = DB::table('equipment_table')->insertGetId([
            'equipment_name' => 'HDMI Projector',
            'equipment_room_id' => $roomId,
            'equipment_asset_tag' => 'PRJ-002',
            'equipment_qr_code' => 'QR-PRJ-002',
            'equipment_tracking_mode' => 'Individual',
            'equipment_quantity' => 1,
            'equipment_inventory_status' => 'Active',
            'equipment_condition_status' => 'Good',
            'equipment_is_borrowable' => 1,
            'equipment_purchase_cost' => 15000,
        ]);

        $pinHash = Hash::make('482913');
        $reporterId = DB::table('reporters_table')->insertGetId([
            'reporter_full_name' => 'Maria Clara',
            'reporter_employee_id' => 'EMP-1001',
            'reporter_email_address' => 'maria@example.com',
            'reporter_contact_number' => '09171234567',
            'reporter_status' => 'Active',
            'reporter_pin_hash' => $pinHash,
            'reporter_created_at' => now(),
        ]);

        $reporter = DB::table('reporters_table')->where('reporter_id', $reporterId)->first();

        $adminId = DB::table('users_table')->insertGetId([
            'user_role_id' => 1,
            'user_username' => 'sysadmin_borrow',
            'user_full_name' => 'System Admin',
            'user_email_address' => 'sysadmin@example.com',
            'user_password' => Hash::make('password123'),
        ]);
        $admin = User::findOrFail($adminId);

        $sessionState = [
            ReporterPins::SESSION_KEY => [
                'reporter_id' => (int) $reporter->reporter_id,
                'pin' => hash('sha256', (string) $reporter->reporter_pin_hash),
                'last_seen' => now()->timestamp,
            ],
        ];

        return compact('roomId', 'eq1', 'eq2', 'reporter', 'admin', 'sessionState');
    }

    public function test_web_qr_lookup_returns_room_grouped_siblings(): void
    {
        $fx = $this->seedBorrowFixtures();

        $res = $this->withSession($fx['sessionState'])
            ->getJson('/reporter/borrow/qr/QR-PRJ-001');

        $res->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('equipment.id', $fx['eq1'])
            ->assertJsonCount(2, 'siblings');
    }

    public function test_web_reporter_can_edit_and_cancel_pending_online_slip(): void
    {
        Mail::fake();
        $fx = $this->seedBorrowFixtures();

        $tomorrow = now()->addDay()->toDateString();
        $svc = app(BorrowingSubmissionService::class);
        $created = $svc->create([
            'borrowing_borrower_name' => 'Maria Clara',
            'borrowing_date' => $tomorrow.' 10:00',
            'borrowing_expected_return_date' => $tomorrow.' 14:00',
            'borrowing_event_location' => 'Room 201',
            'borrowing_purpose' => 'Initial class demo',
            'items' => [
                ['equipment_id' => $fx['eq1'], 'quantity' => 1],
            ],
        ], '127.0.0.1', null, 'online');

        $slipNo = $created['slip_no'];

        // Edit pending slip via Web PUT route
        $editRes = $this->withSession($fx['sessionState'])
            ->putJson('/reporter/borrow/'.$slipNo, [
                'borrowing_date' => $tomorrow.' 11:00',
                'borrowing_expected_return_date' => $tomorrow.' 16:00',
                'borrowing_event_location' => 'Auditorium',
                'borrowing_purpose' => 'Updated class defense',
                'items' => [
                    ['equipment_id' => $fx['eq1'], 'quantity' => 2],
                ],
            ]);

        $editRes->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('slip_no', $slipNo)
            ->assertJsonPath('line_count', 2);

        $this->assertDatabaseHas('borrowing_records_table', [
            'borrowing_transaction_no' => $slipNo,
            'borrowing_event_location' => 'Auditorium',
            'borrowing_purpose' => 'Updated class defense',
        ]);

        // Cancel pending slip via Web POST route
        $cancelRes = $this->withSession($fx['sessionState'])
            ->postJson('/reporter/borrow/'.$slipNo.'/cancel');

        $cancelRes->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('status', 'Cancelled')
            ->assertJsonPath('cancelled_count', 2);

        $this->assertSame(
            2,
            DB::table('borrowing_records_table')
                ->where('borrowing_transaction_no', $slipNo)
                ->where('borrowing_status', 'Cancelled')
                ->count()
        );
    }

    public function test_web_admin_qr_partial_release_and_return_scan_parity(): void
    {
        Mail::fake();
        $fx = $this->seedBorrowFixtures();

        $tomorrow = now()->addDay()->toDateString();
        $svc = app(BorrowingSubmissionService::class);
        $created = $svc->create([
            'borrowing_borrower_name' => 'Maria Clara',
            'borrowing_date' => $tomorrow.' 10:00',
            'borrowing_expected_return_date' => $tomorrow.' 15:00',
            'borrowing_event_location' => 'AVR',
            'borrowing_purpose' => 'Seminar',
            'items' => [
                ['equipment_id' => $fx['eq1'], 'quantity' => 2],
            ],
        ], '127.0.0.1', null, 'online');

        $slipNo = $created['slip_no'];
        $svc->acceptPendingSlip($slipNo, $fx['admin']->getKey(), '127.0.0.1');

        // Verify release QR on web admin endpoint
        $scanRes = $this->actingAs($fx['admin'])
            ->postJson('/admin/borrowing/'.$slipNo.'/release/scan', ['qr' => 'QR-PRJ-002']);

        $scanRes->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('unit.equipment_id', $fx['eq2']);

        // Partial release: only release 1 of 2 requested units
        $releaseRes = $this->actingAs($fx['admin'])
            ->postJson('/admin/borrowing/'.$slipNo.'/release/complete', [
                'equipment_ids' => [$fx['eq2']],
            ]);

        $releaseRes->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('released_count', 1)
            ->assertJsonPath('requested_count', 2);

        // eq2 is Borrowed, eq1 (unused reserved) returned to Active, 1 line Borrowed & 1 line Cancelled
        $this->assertDatabaseHas('equipment_table', [
            'equipment_id' => $fx['eq2'],
            'equipment_inventory_status' => 'Borrowed',
        ]);
        $this->assertDatabaseHas('equipment_table', [
            'equipment_id' => $fx['eq1'],
            'equipment_inventory_status' => 'Active',
        ]);
        $this->assertSame(
            1,
            DB::table('borrowing_records_table')
                ->where('borrowing_transaction_no', $slipNo)
                ->where('borrowing_status', 'Borrowed')
                ->count()
        );
        $this->assertSame(
            1,
            DB::table('borrowing_records_table')
                ->where('borrowing_transaction_no', $slipNo)
                ->where('borrowing_status', 'Cancelled')
                ->count()
        );

        // Verify return QR on web admin endpoint
        $returnScanRes = $this->actingAs($fx['admin'])
            ->postJson('/admin/borrowing/'.$slipNo.'/return/scan', ['qr' => 'QR-PRJ-002']);

        $returnScanRes->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('unit.equipment_id', $fx['eq2']);
    }

    public function test_mobile_bulk_return_syncs_fees_and_damaged_report_with_web(): void
    {
        Mail::fake();
        $fx = $this->seedBorrowFixtures();

        BorrowingFees::saveRates(50, 250, 500);

        $slipNo = 'SLIP-SYNC-001';
        DB::table('borrowing_records_table')->insert([
            [
                'borrowing_transaction_no' => $slipNo,
                'borrowing_equipment_id' => $fx['eq1'],
                'borrowing_from_room_id' => $fx['roomId'],
                'borrowing_borrower_name' => 'Maria Clara',
                'borrowing_quantity' => 1,
                'borrowing_status' => 'Overdue',
                'borrowing_date' => now()->subDays(5),
                'borrowing_expected_return_date' => now()->subDays(2),
                'borrowing_purpose' => 'Field test',
                'borrowing_source' => 'online',
            ],
            [
                'borrowing_transaction_no' => $slipNo,
                'borrowing_equipment_id' => $fx['eq2'],
                'borrowing_from_room_id' => $fx['roomId'],
                'borrowing_borrower_name' => 'Maria Clara',
                'borrowing_quantity' => 1,
                'borrowing_status' => 'Overdue',
                'borrowing_date' => now()->subDays(5),
                'borrowing_expected_return_date' => now()->subDays(2),
                'borrowing_purpose' => 'Field test',
                'borrowing_source' => 'online',
            ],
        ]);
        DB::table('equipment_table')
            ->whereIn('equipment_id', [$fx['eq1'], $fx['eq2']])
            ->update(['equipment_inventory_status' => 'Borrowed']);

        $res = $this->actingAs($fx['admin'], 'sanctum')
            ->postJson('/api/admin/borrowing/'.$slipNo.'/return/complete', [
                'items' => [
                    ['equipment_id' => $fx['eq1'], 'status' => 'damaged', 'remarks' => 'Cracked lens'],
                    ['equipment_id' => $fx['eq2'], 'status' => 'missing'],
                ],
            ]);

        $res->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('damaged_count', 1)
            ->assertJsonPath('missing_count', 1);

        $this->assertDatabaseHas('equipment_table', [
            'equipment_id' => $fx['eq1'],
            'equipment_inventory_status' => 'Under Maintenance',
            'equipment_condition_status' => 'Damaged',
        ]);
        $this->assertDatabaseHas('equipment_table', [
            'equipment_id' => $fx['eq2'],
            'equipment_inventory_status' => 'Missing',
            'equipment_condition_status' => 'Missing',
        ]);

        // Damaged unit auto-creates Pending Maintenance Report visible on Web
        $this->assertDatabaseHas('reports_table', [
            'report_equipment_id' => $fx['eq1'],
            'report_suggested_issue' => 'Damaged on borrow return',
            'report_current_status' => 'Pending',
        ]);

        // Fees persisted on borrowing records
        $line1 = DB::table('borrowing_records_table')
            ->where('borrowing_transaction_no', $slipNo)
            ->where('borrowing_equipment_id', $fx['eq1'])
            ->first();
        $this->assertGreaterThan(0, (float) ($line1->borrowing_late_fee ?? 0));
        $this->assertEquals(250.0, (float) ($line1->borrowing_damage_fee ?? 0));
        $this->assertSame('Unpaid', $line1->borrowing_fee_status ?? null);
    }

    public function test_web_borrow_submit_is_idempotent_with_submission_id(): void
    {
        Mail::fake();
        $fx = $this->seedBorrowFixtures();

        $tomorrow = now()->addDay()->toDateString();
        $payload = [
            'submission_id' => 'web-idem-test-001',
            'borrowing_date' => $tomorrow.' 10:00',
            'borrowing_expected_return_date' => $tomorrow.' 14:00',
            'borrowing_event_location' => 'Room 301',
            'borrowing_purpose' => 'Idempotency check',
            'items' => [
                ['equipment_id' => $fx['eq1'], 'quantity' => 1],
            ],
        ];

        $first = $this->withSession($fx['sessionState'])
            ->postJson('/reporter/borrow', $payload);

        $first->assertOk()->assertJsonPath('success', true);
        $slipNo = $first->json('slip_no');
        $this->assertNotEmpty($slipNo);

        // Retry with the same submission_id & session replays the exact same slip without duplicating rows
        $second = $this->withSession($fx['sessionState'])
            ->postJson('/reporter/borrow', $payload);

        $second->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('slip_no', $slipNo);

        $this->assertSame(
            1,
            DB::table('borrowing_records_table')
                ->where('borrowing_purpose', 'Idempotency check')
                ->count()
        );
    }

    public function test_admin_borrowing_index_paginates_by_distinct_slip(): void
    {
        $fx = $this->seedBorrowFixtures();

        // Create 10 distinct slips; slip #10 has 10 items to ensure multi-item slips never collapse page 1 to <8 rows or split across pages
        for ($s = 1; $s <= 10; $s++) {
            $slipNo = sprintf('BRW-202612-%04d', 900 + $s);
            $itemCount = $s === 10 ? 10 : 1;
            for ($i = 1; $i <= $itemCount; $i++) {
                DB::table('borrowing_records_table')->insert([
                    'borrowing_transaction_no' => $slipNo,
                    'borrowing_equipment_id' => $fx['eq1'],
                    'borrowing_from_room_id' => $fx['roomId'],
                    'borrowing_borrower_name' => 'Ana Reyes',
                    'borrowing_borrower_department' => 'Accounting',
                    'borrowing_date' => now()->addDays($s)->format('Y-m-d 09:00:00'),
                    'borrowing_expected_return_date' => now()->addDays($s)->format('Y-m-d 17:00:00'),
                    'borrowing_quantity' => 1,
                    'borrowing_purpose' => "Slip {$s} item {$i}",
                    'borrowing_status' => 'Cancelled',
                    'borrowing_source' => 'online',
                    'borrowing_created_at' => now()->subMinutes(100 - $s),
                ]);
            }
        }

        $page1 = $this->actingAs($fx['admin'])->get('/admin/borrowing');
        $page1->assertOk();
        $p1Paginator = $page1->viewData('borrowings');
        $this->assertSame(10, $p1Paginator->total());
        $this->assertCount(8, $p1Paginator->items());

        // Top slip (10 items) appears once on page 1 with all 10 items attached
        $firstSlip = $p1Paginator->items()[0];
        $this->assertSame('BRW-202612-0910', $firstSlip->borrowing_transaction_no);
        $this->assertCount(10, $firstSlip->slip_items);

        // Page 2 has the remaining 2 distinct slips, with zero overlap with page 1
        $page2 = $this->actingAs($fx['admin'])->get('/admin/borrowing?page=2');
        $page2->assertOk();
        $p2Paginator = $page2->viewData('borrowings');
        $this->assertCount(2, $p2Paginator->items());

        $p1Slips = collect($p1Paginator->items())->pluck('borrowing_transaction_no')->all();
        $p2Slips = collect($p2Paginator->items())->pluck('borrowing_transaction_no')->all();
        $this->assertSame([], array_intersect($p1Slips, $p2Slips));
    }
}

<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\BorrowingSubmissionService;
use App\Support\EquipmentInventoryStatuses;
use App\Support\RoleAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use Tests\TestCase;

class BorrowingReserveWhileBorrowedTest extends TestCase
{
    use RefreshDatabase;

    private function seedThreeBorrowedKeyboards(): array
    {
        $roomId = DB::table('rooms_table')->insertGetId([
            'room_name' => 'Storage Room',
            'room_type' => 'Storage',
        ]);

        $ids = [];
        for ($i = 1; $i <= 3; $i++) {
            $id = DB::table('equipment_table')->insertGetId([
                'equipment_name' => 'bagong keyboard',
                'equipment_room_id' => $roomId,
                'equipment_asset_tag' => sprintf('CEQ-BAGONGKEYBOARD-0000%d', $i),
                'equipment_qr_code' => sprintf('QR-KB-%03d', $i),
                'equipment_quantity' => 1,
                'equipment_tracking_mode' => 'Individual',
                'equipment_is_borrowable' => 1,
                'equipment_condition_status' => 'Good',
                'equipment_inventory_status' => EquipmentInventoryStatuses::BORROWED,
            ]);
            $ids[] = $id;

            DB::table('borrowing_records_table')->insert([
                'borrowing_transaction_no' => 'BRW-202612-0001',
                'borrowing_equipment_id' => $id,
                'borrowing_from_room_id' => $roomId,
                'borrowing_borrower_name' => 'Borrower Alpha',
                'borrowing_borrower_department' => 'Cashier',
                'borrowing_quantity' => 1,
                'borrowing_date' => now()->format('Y-m-d 09:00:00'),
                'borrowing_expected_return_date' => now()->addDay()->format('Y-m-d 17:00:00'),
                'borrowing_status' => 'Borrowed',
                'borrowing_source' => 'online',
                'borrowing_purpose' => 'Initial borrow',
                'borrowing_equipment_condition' => 'Good',
            ]);
        }

        return ['room_id' => $roomId, 'equipment_ids' => $ids];
    }

    public function test_second_borrower_can_search_qr_scan_and_reserve_all_three_borrowed_items(): void
    {
        $seeded = $this->seedThreeBorrowedKeyboards();
        $service = app(BorrowingSubmissionService::class);

        // 1. Admin desk catalog (default false) still hides currently-borrowed units.
        $deskCatalog = $service->borrowableCatalog(false);
        $this->assertCount(0, $deskCatalog);

        // 2. Borrower reservation catalog (true) includes all 3 currently-borrowed units.
        $reserveCatalog = $service->borrowableCatalog(true);
        $this->assertCount(3, $reserveCatalog);
        foreach ($reserveCatalog as $item) {
            $this->assertSame('bagong keyboard', $item['name']);
            $this->assertSame(1, $item['stock']);
            $this->assertSame(1, $item['onLoan']);
            $this->assertSame(0, $item['availableNow']);
            $this->assertTrue($item['currentlyBorrowed']);
            $this->assertSame(1, $item['available']);
        }

        // 3. QR scan on a currently-borrowed unit succeeds for reservation.
        $qrResult = $service->resolveBorrowableByQr('QR-KB-001', true);
        $this->assertTrue($qrResult['success']);
        $this->assertSame($seeded['equipment_ids'][0], $qrResult['equipment']['id']);
        $this->assertTrue($qrResult['equipment']['currentlyBorrowed']);

        // 4. Second borrower submits an online reservation for all 3 units.
        $tomorrow = now()->addDay()->format('Y-m-d');
        $nextDay = now()->addDays(2)->format('Y-m-d');
        $created = $service->create([
            'borrowing_borrower_name' => 'Borrower Beta',
            'borrowing_borrower_department' => 'Accounting',
            'borrowing_date' => $tomorrow.' 10:00',
            'borrowing_expected_return_date' => $nextDay.' 16:00',
            'borrowing_purpose' => 'Classroom activity',
            'borrowing_event_location' => 'Room 301',
            'items' => [
                [
                    'equipment_id' => $seeded['equipment_ids'][0],
                    'quantity' => 3,
                ],
            ],
        ], '127.0.0.1', null, 'online');

        $this->assertSame('Pending', $created['status']);
        $this->assertSame(3, $created['line_count']);
        $this->assertCount(3, $created['ids']);

        // Borrower Alpha's 3 active Borrowed rows are untouched.
        $this->assertSame(
            3,
            DB::table('borrowing_records_table')
                ->where('borrowing_borrower_name', 'Borrower Alpha')
                ->where('borrowing_status', 'Borrowed')
                ->count()
        );

        // Borrower Beta has 3 Pending reservation rows across the 3 units.
        $this->assertSame(
            3,
            DB::table('borrowing_records_table')
                ->where('borrowing_borrower_name', 'Borrower Beta')
                ->where('borrowing_status', 'Pending')
                ->count()
        );

        // 5. Property cannot approve Borrower Beta's slip while Borrower Alpha still holds the units.
        $this->expectException(RuntimeException::class);
        $service->acceptPendingSlip((string) $created['slip_no'], null, '127.0.0.1');
    }

    public function test_desk_borrow_still_blocks_currently_borrowed_items_and_maintenance_stays_blocked(): void
    {
        $seeded = $this->seedThreeBorrowedKeyboards();
        $service = app(BorrowingSubmissionService::class);

        // Maintenance item must STILL be excluded from reservation catalog and QR scan.
        DB::table('equipment_table')->insert([
            'equipment_name' => 'Broken Projector',
            'equipment_room_id' => $seeded['room_id'],
            'equipment_asset_tag' => 'AVE-PROJ-0001',
            'equipment_qr_code' => 'QR-BROKEN-001',
            'equipment_quantity' => 1,
            'equipment_tracking_mode' => 'Individual',
            'equipment_is_borrowable' => 1,
            'equipment_condition_status' => 'Damaged',
            'equipment_inventory_status' => EquipmentInventoryStatuses::UNDER_MAINTENANCE,
        ]);

        $qrBroken = $service->resolveBorrowableByQr('QR-BROKEN-001', true);
        $this->assertFalse($qrBroken['success']);
        $this->assertSame('not_borrowable', $qrBroken['code']);

        // Admin desk immediate borrow (source = 'admin') must STILL block currently borrowed items.
        $this->expectException(RuntimeException::class);
        $service->create([
            'borrowing_borrower_name' => 'Walk-in Borrower',
            'borrowing_borrower_department' => 'OCIT',
            'borrowing_date' => now()->format('Y-m-d 10:00'),
            'borrowing_expected_return_date' => now()->addDay()->format('Y-m-d 16:00'),
            'borrowing_purpose' => 'Immediate desk borrow',
            'items' => [
                [
                    'equipment_id' => $seeded['equipment_ids'][0],
                    'quantity' => 1,
                ],
            ],
        ], '127.0.0.1', null, 'admin');
    }

    public function test_same_borrower_cannot_reborrow_unreturned_items_but_can_after_returning(): void
    {
        $seeded = $this->seedThreeBorrowedKeyboards();
        $service = app(BorrowingSubmissionService::class);

        // Borrower Alpha holds all 3 units -> excluded from Alpha's catalog & QR scan.
        $heldAlpha = $service->activeHeldEquipmentIdsForBorrower(0, 'Borrower Alpha');
        $this->assertCount(3, $heldAlpha);
        $this->assertCount(0, $service->borrowableCatalog(true, $heldAlpha));

        $qrAlpha = $service->resolveBorrowableByQr('QR-KB-001', true, $heldAlpha);
        $this->assertFalse($qrAlpha['success']);
        $this->assertSame('already_held_by_borrower', $qrAlpha['code']);

        // Borrower Alpha attempting to submit an online reservation for their own unreturned items is blocked.
        $tomorrow = now()->addDay()->format('Y-m-d');
        $nextDay = now()->addDays(2)->format('Y-m-d');
        $blocked = false;
        try {
            $service->create([
                'borrowing_borrower_name' => 'Borrower Alpha',
                'borrowing_borrower_department' => 'Cashier',
                'borrowing_date' => $tomorrow.' 10:00',
                'borrowing_expected_return_date' => $nextDay.' 16:00',
                'borrowing_purpose' => 'Trying to re-borrow unreturned items',
                'borrowing_event_location' => 'Room 301',
                'items' => [
                    [
                        'equipment_id' => $seeded['equipment_ids'][0],
                        'quantity' => 3,
                    ],
                ],
            ], '127.0.0.1', null, 'online');
        } catch (RuntimeException $e) {
            $blocked = true;
            $this->assertStringContainsString('not been returned yet', $e->getMessage());
        }
        $this->assertTrue($blocked, 'Same borrower must be blocked from re-borrowing unreturned items.');

        // Borrower Beta (a different borrower) still sees all 3 units and can reserve them.
        $heldBeta = $service->activeHeldEquipmentIdsForBorrower(0, 'Borrower Beta');
        $this->assertCount(0, $heldBeta);
        $this->assertCount(3, $service->borrowableCatalog(true, $heldBeta));
        $qrBeta = $service->resolveBorrowableByQr('QR-KB-001', true, $heldBeta);
        $this->assertTrue($qrBeta['success']);

        // Once Borrower Alpha returns the 3 items, Alpha can borrow them again.
        DB::table('borrowing_records_table')
            ->where('borrowing_borrower_name', 'Borrower Alpha')
            ->update(['borrowing_status' => 'Returned', 'borrowing_actual_return_date' => now()]);
        DB::table('equipment_table')
            ->whereIn('equipment_id', $seeded['equipment_ids'])
            ->update(['equipment_inventory_status' => EquipmentInventoryStatuses::ACTIVE]);

        $heldAlphaAfter = $service->activeHeldEquipmentIdsForBorrower(0, 'Borrower Alpha');
        $this->assertCount(0, $heldAlphaAfter);
        $this->assertCount(3, $service->borrowableCatalog(true, $heldAlphaAfter));
        $qrAlphaAfter = $service->resolveBorrowableByQr('QR-KB-001', true, $heldAlphaAfter);
        $this->assertTrue($qrAlphaAfter['success']);
    }

    public function test_fifo_queue_ordering_admin_badges_and_next_in_queue_handoff_on_good_return(): void
    {
        $seeded = $this->seedThreeBorrowedKeyboards();
        $service = app(BorrowingSubmissionService::class);

        // Catalog exposes expected return metadata on currently borrowed items.
        $catalog = $service->borrowableCatalog(true);
        $this->assertNotEmpty($catalog[0]['expectedReturnAt']);
        $this->assertNotEmpty($catalog[0]['expectedReturnLabel']);

        // Borrower Beta reserves first (earliest schedule) -> Queue #1
        $beta = $service->create([
            'borrowing_borrower_name' => 'Borrower Beta',
            'borrowing_borrower_department' => 'Accounting',
            'borrowing_date' => now()->addDay()->format('Y-m-d').' 10:00',
            'borrowing_expected_return_date' => now()->addDays(2)->format('Y-m-d').' 16:00',
            'borrowing_purpose' => 'Beta class',
            'borrowing_event_location' => 'Room 301',
            'items' => [['equipment_id' => $seeded['equipment_ids'][0], 'quantity' => 3]],
        ], '127.0.0.1', null, 'online');

        // Borrower Gamma reserves second (later schedule) -> Queue #2
        $gamma = $service->create([
            'borrowing_borrower_name' => 'Borrower Gamma',
            'borrowing_borrower_department' => 'IT',
            'borrowing_date' => now()->addDays(2)->format('Y-m-d').' 10:00',
            'borrowing_expected_return_date' => now()->addDays(3)->format('Y-m-d').' 16:00',
            'borrowing_purpose' => 'Gamma class',
            'borrowing_event_location' => 'Room 302',
            'items' => [['equipment_id' => $seeded['equipment_ids'][0], 'quantity' => 3]],
        ], '127.0.0.1', null, 'online');

        $queue = $service->queuedReservationsForEquipment($seeded['equipment_ids']);
        $this->assertCount(2, $queue);
        $this->assertSame(1, $queue[0]['position']);
        $this->assertSame('Borrower Beta', $queue[0]['borrower_name']);
        $this->assertSame(2, $queue[1]['position']);
        $this->assertSame('Borrower Gamma', $queue[1]['borrower_name']);

        $meta = $service->queuePositionsForPendingSlips([(string) $beta['slip_no'], (string) $gamma['slip_no']]);
        $this->assertSame(1, $meta[$beta['slip_no']]['position']);
        $this->assertTrue($meta[$beta['slip_no']]['waiting_for_return']);
        $this->assertSame(2, $meta[$gamma['slip_no']]['position']);
        $this->assertTrue($meta[$gamma['slip_no']]['waiting_for_return']);

        // Admin Borrowing page shows Queue #1 · Next up, Queue #2, and Waiting for return.
        $adminId = DB::table('users_table')->insertGetId([
            'user_role_id' => RoleAccess::ADMIN,
            'user_username' => 'admin_queue_test',
            'user_full_name' => 'Eleanor Vance',
            'user_email_address' => 'admin_queue_test@example.com',
            'user_password' => Hash::make('secret123'),
        ]);
        $admin = User::findOrFail($adminId);

        $this->actingAs($admin)
            ->get(route('admin.borrowing.index'))
            ->assertOk()
            ->assertSee('Queue #1 · Next up')
            ->assertSee('Queue #2')
            ->assertSee('Waiting for return');
    }
}

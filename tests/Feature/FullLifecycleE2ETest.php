<?php

namespace Tests\Feature;

use App\Http\Controllers\ReceivingController;
use App\Models\User;
use App\Services\BorrowingSubmissionService;
use App\Services\MaintenanceReportService;
use App\Services\ReportSubmissionService;
use App\Support\BorrowingFees;
use App\Support\ReporterPins;
use App\Support\RoomCategories;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use ReflectionMethod;
use Tests\TestCase;

class FullLifecycleE2ETest extends TestCase
{
    use RefreshDatabase;

    public function test_complete_single_cycle_procurement_to_inventory_to_borrow_to_report_to_maintenance(): void
    {
        Mail::fake();

        // ── Base actors & rooms ──
        $storageRoomId = DB::table('rooms_table')->insertGetId([
            'room_name' => 'Main Storage',
            'room_type' => RoomCategories::STORAGE_TYPE,
        ]);
        $classroomId = DB::table('rooms_table')->insertGetId([
            'room_name' => 'Room 305',
            'room_type' => 'Classroom',
        ]);

        $adminId = DB::table('users_table')->insertGetId([
            'user_role_id' => 1,
            'user_username' => 'e2e_admin',
            'user_full_name' => 'E2E System Admin',
            'user_email_address' => 'e2e_admin@example.com',
            'user_password' => Hash::make('secret123'),
        ]);
        $admin = User::findOrFail($adminId);

        $maintId = DB::table('users_table')->insertGetId([
            'user_role_id' => 2,
            'user_username' => 'e2e_maint',
            'user_full_name' => 'E2E Maintenance Tech',
            'user_email_address' => 'e2e_maint@example.com',
            'user_password' => Hash::make('secret123'),
        ]);
        $maint = User::findOrFail($maintId);

        $pinHash = Hash::make('592841');
        $reporterId = DB::table('reporters_table')->insertGetId([
            'reporter_full_name' => 'Juan Dela Cruz',
            'reporter_employee_id' => 'EMP-E2E-01',
            'reporter_email_address' => 'juan@example.com',
            'reporter_contact_number' => '09171112222',
            'reporter_status' => 'Active',
            'reporter_pin_hash' => $pinHash,
            'reporter_created_at' => now(),
        ]);
        $reporter = DB::table('reporters_table')->where('reporter_id', $reporterId)->first();

        $webSession = [
            ReporterPins::SESSION_KEY => [
                'reporter_id' => (int) $reporter->reporter_id,
                'pin' => hash('sha256', (string) $reporter->reporter_pin_hash),
                'last_seen' => now()->timestamp,
            ],
        ];
        $mobileToken = ReporterPins::issueApiToken($reporter);

        BorrowingFees::saveRates(50, 300, 1000);

        // ── STAGE 1: Procurement → Inventory (with automatic Storage room fallback) ──
        $receivingCtrl = app(ReceivingController::class);
        $insertMethod = new ReflectionMethod($receivingCtrl, 'insertEquipment');
        $insertMethod->setAccessible(true);

        $equipmentId = $insertMethod->invoke(
            $receivingCtrl,
            (object) ['receiving_report_date' => now()->toDateString()],
            (object) [
                'receiving_report_item_article' => 'Portable Projector',
                'receiving_report_item_quantity' => 1,
                'receiving_report_item_amount' => 18500,
            ],
            now()
        );

        $this->assertNotNull($equipmentId);
        $eq = DB::table('equipment_table')->where('equipment_id', $equipmentId)->first();
        $this->assertSame('Active', $eq->equipment_inventory_status);
        $this->assertSame('Good', $eq->equipment_condition_status);
        $this->assertSame($storageRoomId, (int) $eq->equipment_room_id);
        $this->assertNotEmpty($eq->equipment_asset_tag);

        // Ensure QR code is set for QR scan steps
        $qrCode = trim((string) ($eq->equipment_qr_code ?? ''));
        if ($qrCode === '') {
            $qrCode = 'QR-E2E-PROJ-01';
            DB::table('equipment_table')
                ->where('equipment_id', $equipmentId)
                ->update(['equipment_qr_code' => $qrCode]);
        }

        // ── STAGE 2: Inventory → Room Assignment → Visible in Web & Mobile Borrow Catalog ──
        DB::table('equipment_table')
            ->where('equipment_id', $equipmentId)
            ->update(['equipment_room_id' => $classroomId]);

        $webBootstrap = $this->withSession($webSession)->getJson('/reporter/borrow/bootstrap');
        $webBootstrap->assertOk()->assertJsonPath('success', true);
        $this->assertTrue(
            collect($webBootstrap->json('equipment'))->contains('id', $equipmentId),
            'Procured & room-assigned equipment must appear in Web borrowable catalog.'
        );

        $mobileBootstrap = $this->withHeader('X-Reporter-Token', $mobileToken)
            ->getJson('/api/reporter/borrow/bootstrap');
        $mobileBootstrap->assertOk()->assertJsonPath('success', true);
        $this->assertTrue(
            collect($mobileBootstrap->json('equipment'))->contains('id', $equipmentId),
            'Procured & room-assigned equipment must appear in Mobile borrowable catalog.'
        );

        // ── STAGE 3: Cross-Client Borrowing (Mobile submit → Web edit → Web QR release → Mobile QR return Good) ──
        $tomorrow = now()->addDay()->toDateString();
        $mobileBorrow = $this->withHeader('X-Reporter-Token', $mobileToken)
            ->postJson('/api/reporter/borrow', [
                'submission_id' => 'e2e-sub-001',
                'borrowing_date' => $tomorrow.' 09:30',
                'borrowing_expected_return_date' => $tomorrow.' 15:00',
                'borrowing_event_location' => 'Room 305',
                'borrowing_purpose' => 'Mobile initial borrow',
                'items' => [['equipment_id' => $equipmentId, 'quantity' => 1]],
            ]);
        $mobileBorrow->assertOk()->assertJsonPath('success', true);
        $slip1 = $mobileBorrow->json('slip_no');
        $this->assertNotEmpty($slip1);

        // Edit the mobile-created Pending slip on Web
        $webEdit = $this->withSession($webSession)
            ->putJson('/reporter/borrow/'.$slip1, [
                'borrowing_date' => $tomorrow.' 10:00',
                'borrowing_expected_return_date' => $tomorrow.' 16:00',
                'borrowing_event_location' => 'Auditorium',
                'borrowing_purpose' => 'Edited on Web',
                'items' => [['equipment_id' => $equipmentId, 'quantity' => 1]],
            ]);
        $webEdit->assertOk()->assertJsonPath('success', true);

        // Admin approves (Ready for Pickup) and releases via Web QR endpoint
        $borrowingSvc = app(BorrowingSubmissionService::class);
        $borrowingSvc->acceptPendingSlip($slip1, $admin->getKey(), '127.0.0.1');

        $this->actingAs($admin)
            ->postJson('/admin/borrowing/'.$slip1.'/release/scan', ['qr' => $qrCode])
            ->assertOk()
            ->assertJsonPath('unit.equipment_id', $equipmentId);

        $this->actingAs($admin)
            ->postJson('/admin/borrowing/'.$slip1.'/release/complete', ['equipment_ids' => [$equipmentId]])
            ->assertOk()
            ->assertJsonPath('released_count', 1);

        $this->assertDatabaseHas('equipment_table', [
            'equipment_id' => $equipmentId,
            'equipment_inventory_status' => 'Borrowed',
        ]);

        // Return Good via Mobile Admin QR Return → back to Active & borrowable
        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/admin/borrowing/'.$slip1.'/return/complete', [
                'items' => [['equipment_id' => $equipmentId, 'status' => 'good']],
            ])
            ->assertOk()
            ->assertJsonPath('good_count', 1);

        $this->assertDatabaseHas('equipment_table', [
            'equipment_id' => $equipmentId,
            'equipment_inventory_status' => 'Active',
            'equipment_condition_status' => 'Good',
        ]);

        // ── STAGE 4: Damaged Borrow Return → Auto Pending Maintenance Report → Maintenance Resolves → Back to Borrowable ──
        $created2 = $borrowingSvc->create([
            'borrowing_borrower_name' => 'Juan Dela Cruz',
            'borrowing_date' => $tomorrow.' 10:00',
            'borrowing_expected_return_date' => $tomorrow.' 14:00',
            'borrowing_event_location' => 'Lab 1',
            'borrowing_purpose' => 'Demo 2',
            'items' => [['equipment_id' => $equipmentId, 'quantity' => 1]],
        ], '127.0.0.1', null, 'online');
        $slip2 = $created2['slip_no'];
        $borrowingSvc->acceptPendingSlip($slip2, $admin->getKey(), '127.0.0.1');
        $borrowingSvc->completeAdminQrRelease($slip2, [$equipmentId], $admin->getKey(), '127.0.0.1', 'mobile');

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/admin/borrowing/'.$slip2.'/return/complete', [
                'items' => [['equipment_id' => $equipmentId, 'status' => 'damaged', 'remarks' => 'Broken lamp']],
            ])
            ->assertOk()
            ->assertJsonPath('damaged_count', 1);

        $this->assertDatabaseHas('equipment_table', [
            'equipment_id' => $equipmentId,
            'equipment_inventory_status' => 'Under Maintenance',
            'equipment_condition_status' => 'Damaged',
        ]);

        $autoReport = DB::table('reports_table')
            ->where('report_equipment_id', $equipmentId)
            ->where('report_current_status', 'Pending')
            ->orderByDesc('report_id')
            ->first();
        $this->assertNotNull($autoReport, 'Damaged borrow return must auto-create a Pending Maintenance Report.');

        // Maintenance moves Pending -> Processing -> Resolved via shared MaintenanceReportService
        $maintSvc = app(MaintenanceReportService::class);
        $started = $maintSvc->updateStatus(
            (int) $autoReport->report_id,
            (int) $maint->getKey(),
            ['status' => 'Processing', 'remarks' => 'Inspecting damaged lamp']
        );
        $this->assertTrue($started['success'] ?? false, (string) ($started['message'] ?? ''));

        $resolved = $maintSvc->updateStatus(
            (int) $autoReport->report_id,
            (int) $maint->getKey(),
            ['status' => 'Resolved', 'remarks' => 'Replaced lamp and tested OK']
        );
        $this->assertTrue($resolved['success'] ?? false, (string) ($resolved['message'] ?? ''));

        $this->assertDatabaseHas('equipment_table', [
            'equipment_id' => $equipmentId,
            'equipment_inventory_status' => 'Active',
            'equipment_condition_status' => 'Good',
        ]);
        $this->assertTrue(
            collect($borrowingSvc->borrowableCatalog())->contains('id', $equipmentId),
            'Resolved equipment must immediately become borrowable again.'
        );

        // ── STAGE 5: Reporting ↔ Borrowing Conflict + For Replacement (closing the loop back to Procurement) ──
        $created3 = $borrowingSvc->create([
            'borrowing_borrower_name' => 'Juan Dela Cruz',
            'borrowing_date' => $tomorrow.' 13:00',
            'borrowing_expected_return_date' => $tomorrow.' 16:00',
            'borrowing_event_location' => 'Room 305',
            'borrowing_purpose' => 'Pending before broken report',
            'items' => [['equipment_id' => $equipmentId, 'quantity' => 1]],
        ], '127.0.0.1', null, 'online');
        $slip3 = $created3['slip_no'];

        // Web Reporting submits a broken report for the same equipment
        $reportSvc = app(ReportSubmissionService::class);
        $reportReq = Request::create('/submit-report', 'POST', [
            'report_reporter_employee_id' => 'EMP-E2E-01',
            'report_room_id' => $classroomId,
            'report_equipment_id' => $equipmentId,
            'report_suggested_issue' => 'Power failure',
            'report_problem_description' => 'Will not turn on at all',
        ]);
        $reportRes = $reportSvc->submit($reportReq);
        $this->assertTrue($reportRes['success'] ?? false);
        $reportId2 = (int) ($reportRes['report_id'] ?? 0);
        $this->assertGreaterThan(0, $reportId2);

        // Pending borrow slip must be automatically Denied/Cancelled and unit excluded from borrowableCatalog
        $slip3Status = DB::table('borrowing_records_table')
            ->where('borrowing_transaction_no', $slip3)
            ->value('borrowing_status');
        $this->assertContains($slip3Status, ['Denied', 'Cancelled']);
        $this->assertFalse(
            collect($borrowingSvc->borrowableCatalog())->contains('id', $equipmentId),
            'Equipment with an open maintenance report must be excluded from borrowing.'
        );

        // Maintenance moves report Pending -> Processing -> For Replacement (feeds back to Procurement)
        $started2 = $maintSvc->updateStatus(
            $reportId2,
            (int) $maint->getKey(),
            ['status' => 'Processing', 'remarks' => 'Diagnosing power failure']
        );
        $this->assertTrue($started2['success'] ?? false, (string) ($started2['message'] ?? ''));

        $forRepl = $maintSvc->updateStatus(
            $reportId2,
            (int) $maint->getKey(),
            ['status' => 'For Replacement', 'remarks' => 'Motherboard fried']
        );
        $this->assertTrue($forRepl['success'] ?? false, (string) ($forRepl['message'] ?? ''));

        $this->assertDatabaseHas('equipment_table', [
            'equipment_id' => $equipmentId,
            'equipment_inventory_status' => 'For Replacement',
        ]);
    }

    public function test_multi_item_report_supports_mixed_per_item_statuses_in_one_submit(): void
    {
        Mail::fake();

        $maintId = DB::table('users_table')->insertGetId([
            'user_role_id' => 2,
            'user_username' => 'mix_maint',
            'user_full_name' => 'Mix Maintenance Tech',
            'user_email_address' => 'mix_maint@example.com',
            'user_password' => Hash::make('secret123'),
        ]);
        $maint = User::findOrFail($maintId);

        $roomId = DB::table('rooms_table')->insertGetId([
            'room_name' => 'Room 305',
            'room_type' => 'Classroom',
        ]);

        $eq1 = DB::table('equipment_table')->insertGetId([
            'equipment_name' => 'MixTest Projector',
            'equipment_asset_tag' => 'AVE-MIX-00001',
            'equipment_qr_code' => 'AVE-MIX-00001',
            'equipment_room_id' => $roomId,
            'equipment_quantity' => 1,
            'equipment_condition_status' => 'Under Maintenance',
            'equipment_inventory_status' => 'Under Maintenance',
            'equipment_is_borrowable' => 1,
        ]);

        $eq2 = DB::table('equipment_table')->insertGetId([
            'equipment_name' => 'MixTest Projector',
            'equipment_asset_tag' => 'AVE-MIX-00002',
            'equipment_qr_code' => 'AVE-MIX-00002',
            'equipment_room_id' => $roomId,
            'equipment_quantity' => 1,
            'equipment_condition_status' => 'Under Maintenance',
            'equipment_inventory_status' => 'Under Maintenance',
            'equipment_is_borrowable' => 1,
        ]);

        $reportId = DB::table('reports_table')->insertGetId([
            'report_reporter_employee_id' => 'EMP-MIX-01',
            'report_room_id' => $roomId,
            'report_equipment_id' => $eq1,
            'report_problem_description' => 'Two projectors failing',
            'report_urgency_level' => 'Urgent',
            'report_current_status' => 'Processing',
            'report_assigned_personnel_id' => (int) $maint->getKey(),
            'report_is_archived' => 0,
            'report_submitted_at' => now(),
            'report_updated_at' => now(),
        ]);

        \App\Support\ReportItems::createForReport($reportId, [
            [
                'equipment_id' => $eq1,
                'room_id' => $roomId,
                'problem_description' => 'Loose cable',
            ],
            [
                'equipment_id' => $eq2,
                'room_id' => $roomId,
                'problem_description' => 'Burnt lamp board',
            ],
        ], 'Processing');

        $items = \App\Support\ReportItems::forReport($reportId)->values();
        $item1 = (int) $items[0]->report_item_id;
        $item2 = (int) $items[1]->report_item_id;

        $storageRoomId = DB::table('rooms_table')->insertGetId([
            'room_name' => 'Storage Room A',
            'room_type' => RoomCategories::STORAGE_TYPE,
        ]);

        // Matching spare stock in Storage — should allow choosing "procurement" even when stock exists
        DB::table('equipment_table')->insert([
            'equipment_name' => 'MixTest Projector',
            'equipment_asset_tag' => 'AVE-MIX-SPARE1',
            'equipment_qr_code' => 'AVE-MIX-SPARE1',
            'equipment_room_id' => $storageRoomId,
            'equipment_quantity' => 1,
            'equipment_condition_status' => 'Good',
            'equipment_inventory_status' => 'Active',
            'equipment_is_borrowable' => 1,
        ]);

        $res = $this->actingAs($maint)
            ->from('/maintenance/reports')
            ->post('/maintenance/reports/update-status/'.$reportId, [
                'item_statuses' => [
                    $item1 => 'Resolved',
                    $item2 => 'For Replacement',
                ],
                'replacement_choice' => [
                    $item2 => 'procurement',
                ],
                'remarks' => 'Unit 1 cable fixed; Unit 2 board fried (keep storage spare reserved).',
            ]);

        $res->assertRedirect('/maintenance/reports')
            ->assertSessionHas('success');

        $this->assertDatabaseHas('report_items_table', [
            'report_item_id' => $item1,
            'report_item_status' => 'Resolved',
        ]);
        $this->assertDatabaseHas('report_items_table', [
            'report_item_id' => $item2,
            'report_item_status' => 'For Replacement',
        ]);
        $this->assertDatabaseHas('equipment_table', [
            'equipment_id' => $eq1,
            'equipment_inventory_status' => 'Active',
        ]);
        $this->assertDatabaseHas('equipment_table', [
            'equipment_id' => $eq2,
            'equipment_inventory_status' => 'For Replacement',
        ]);
    }

    public function test_schedule_store_rejects_past_dates_and_accepts_today_or_future(): void
    {
        $adminId = DB::table('users_table')->insertGetId([
            'user_role_id' => 1,
            'user_username' => 'sched_admin',
            'user_full_name' => 'Schedule Admin',
            'user_email_address' => 'sched_admin@example.com',
            'user_password' => Hash::make('secret123'),
        ]);
        $admin = User::findOrFail($adminId);

        $roomId = DB::table('rooms_table')->insertGetId([
            'room_name' => 'Room 401',
            'room_type' => 'Classroom',
        ]);

        $eqId = DB::table('equipment_table')->insertGetId([
            'equipment_name' => 'Split AC Unit',
            'equipment_asset_tag' => 'AVE-AC-00001',
            'equipment_qr_code' => 'AVE-AC-00001',
            'equipment_room_id' => $roomId,
            'equipment_quantity' => 1,
            'equipment_condition_status' => 'Good',
            'equipment_inventory_status' => 'Active',
            'equipment_is_borrowable' => 1,
        ]);

        // Past date must be rejected
        $past = $this->actingAs($admin)
            ->from('/admin/schedules')
            ->post('/admin/schedules/store', [
                'schedules' => [[
                    'equipment_id' => $eqId,
                    'title' => 'Filter cleaning',
                    'frequency' => 'Monthly',
                    'next_date' => now()->subDay()->toDateString(),
                ]],
            ]);
        $past->assertSessionHasErrors('schedules.0.next_date');

        // Today must be accepted
        $today = $this->actingAs($admin)
            ->from('/admin/schedules')
            ->post('/admin/schedules/store', [
                'schedules' => [[
                    'equipment_id' => $eqId,
                    'title' => 'Filter cleaning',
                    'frequency' => 'Monthly',
                    'next_date' => now()->toDateString(),
                ]],
            ]);
        $today->assertSessionHasNoErrors();
        $this->assertDatabaseHas('maintenance_schedules_table', [
            'maintenance_schedule_equipment_id' => $eqId,
            'maintenance_schedule_title' => 'Filter cleaning',
            'maintenance_schedule_next_date' => now()->toDateString(),
        ]);
    }

    public function test_web_and_mobile_maintenance_parity_schedule_stock_and_admin_override(): void
    {
        Mail::fake();

        $adminId = DB::table('users_table')->insertGetId([
            'user_role_id' => 1,
            'user_username' => 'parity_admin',
            'user_full_name' => 'Parity Admin',
            'user_email_address' => 'parity_admin@example.com',
            'user_password' => Hash::make('secret123'),
        ]);
        $admin = User::findOrFail($adminId);

        $maintId = DB::table('users_table')->insertGetId([
            'user_role_id' => 2,
            'user_username' => 'parity_maint',
            'user_full_name' => 'Parity Maint',
            'user_email_address' => 'parity_maint@example.com',
            'user_password' => Hash::make('secret123'),
        ]);
        $maint = User::findOrFail($maintId);

        $storageRoomId = DB::table('rooms_table')->insertGetId([
            'room_name' => 'Storage Main',
            'room_type' => RoomCategories::STORAGE_TYPE,
        ]);
        $classRoomId = DB::table('rooms_table')->insertGetId([
            'room_name' => 'Room 402',
            'room_type' => 'Classroom',
        ]);

        $eqBroken = DB::table('equipment_table')->insertGetId([
            'equipment_name' => 'Parity Monitor',
            'equipment_asset_tag' => 'CEQ-PMON-00001',
            'equipment_qr_code' => 'CEQ-PMON-00001',
            'equipment_room_id' => $classRoomId,
            'equipment_quantity' => 1,
            'equipment_condition_status' => 'Under Maintenance',
            'equipment_inventory_status' => 'Under Maintenance',
            'equipment_is_borrowable' => 1,
        ]);

        DB::table('equipment_table')->insert([
            'equipment_name' => 'Parity Monitor',
            'equipment_asset_tag' => 'CEQ-PMON-SPARE',
            'equipment_qr_code' => 'CEQ-PMON-SPARE',
            'equipment_room_id' => $storageRoomId,
            'equipment_quantity' => 1,
            'equipment_condition_status' => 'Good',
            'equipment_inventory_status' => 'Active',
            'equipment_is_borrowable' => 1,
        ]);

        // 1. Mobile PUT /api/maintenance/schedule/{id} resets Overdue -> Active when moved to future
        $schedId = DB::table('maintenance_schedules_table')->insertGetId([
            'maintenance_schedule_equipment_id' => $eqBroken,
            'maintenance_schedule_title' => 'Quarterly check',
            'maintenance_schedule_frequency' => 'Quarterly',
            'maintenance_schedule_next_date' => now()->subDays(5)->toDateString(),
            'maintenance_schedule_status' => 'Overdue',
        ]);

        \Laravel\Sanctum\Sanctum::actingAs($maint);
        $this->putJson('/api/maintenance/schedule/'.$schedId, [
            'title' => 'Quarterly check',
            'description' => 'Moved to next week',
            'frequency' => 'Quarterly',
            'next_date' => now()->addDays(7)->toDateString(),
            'last_date' => null,
            'status' => 'Overdue',
        ])->assertOk()->assertJsonPath('schedule.maintenance_schedule_status', 'Active');

        // 2. Mobile GET /api/maintenance/reports/{id}/replacement-stock returns matching Storage stock
        $reportId = DB::table('reports_table')->insertGetId([
            'report_reporter_employee_id' => 'EMP-PAR-01',
            'report_room_id' => $classRoomId,
            'report_equipment_id' => $eqBroken,
            'report_problem_description' => 'No power',
            'report_urgency_level' => 'Urgent',
            'report_current_status' => 'Processing',
            'report_assigned_personnel_id' => $maintId,
            'report_is_archived' => 0,
            'report_submitted_at' => now(),
            'report_updated_at' => now(),
        ]);

        \App\Support\ReportItems::createForReport($reportId, [[
            'equipment_id' => $eqBroken,
            'room_id' => $classRoomId,
            'problem_description' => 'No power',
        ]], 'Processing');

        $stockRes = $this->getJson('/api/maintenance/reports/'.$reportId.'/replacement-stock');
        $stockRes->assertOk()->assertJsonPath('has_stock', true);

        // 3. Web POST /maintenance/reports/update-status/{id} allows System Admin (in Maintenance portal) to override an assigned report
        DB::table('user_roles_table')->insert([
            'user_id' => $adminId,
            'role_id' => \App\Support\RoleAccess::MAINTENANCE,
        ]);
        $overrideRes = $this->actingAs($admin)
            ->withSession([\App\Support\RoleAccess::PORTAL_SESSION_KEY => 'maintenance'])
            ->from('/maintenance/reports')
            ->post('/maintenance/reports/update-status/'.$reportId, [
                'status' => 'Resolved',
                'remarks' => 'Admin override resolution',
            ]);
        $overrideRes->assertRedirect('/maintenance/reports')->assertSessionHas('success');
        $this->assertDatabaseHas('reports_table', [
            'report_id' => $reportId,
            'report_current_status' => 'Resolved',
        ]);
    }
}

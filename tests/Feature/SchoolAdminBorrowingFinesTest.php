<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\BorrowingFees;
use App\Support\RoleAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class SchoolAdminBorrowingFinesTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(int $roleId, string $username, string $fullName): User
    {
        $id = DB::table('users_table')->insertGetId([
            'user_role_id' => $roleId,
            'user_username' => $username,
            'user_full_name' => $fullName,
            'user_email_address' => $username.'@example.com',
            'user_password' => Hash::make('secret123'),
        ]);

        return User::findOrFail($id);
    }

    public function test_school_admin_can_view_and_update_borrowing_fines_with_history(): void
    {
        $schoolAdmin = $this->makeUser(RoleAccess::SCHOOL_ADMIN, 'sa_fines', 'Victoria Evelyn Cross');

        $this->actingAs($schoolAdmin)
            ->get(route('school-admin.borrowing-fees.index'))
            ->assertOk()
            ->assertSee('Borrowing Fines')
            ->assertSee('Fine Change History');

        $this->actingAs($schoolAdmin)
            ->post(route('school-admin.borrowing-fees.update'), [
                'late_fee_per_day' => 25.50,
                'damage_fee' => 150.00,
                'missing_fee' => 500.00,
                'change_reason' => 'Updated per AY 2026-2027 handbook',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $rates = BorrowingFees::rates();
        $this->assertSame(25.5, $rates['late_fee_per_day']);
        $this->assertSame(150.0, $rates['damage_fee']);
        $this->assertSame(500.0, $rates['missing_fee']);

        $history = DB::table('borrowing_fee_history_table')->orderByDesc('borrowing_fee_history_id')->get();
        $this->assertCount(1, $history);
        $entry = $history->first();
        $this->assertSame(0.0, (float) $entry->previous_late_fee_per_day);
        $this->assertSame(25.5, (float) $entry->new_late_fee_per_day);
        $this->assertSame(0.0, (float) $entry->previous_damage_fee);
        $this->assertSame(150.0, (float) $entry->new_damage_fee);
        $this->assertSame(0.0, (float) $entry->previous_missing_fee);
        $this->assertSame(500.0, (float) $entry->new_missing_fee);
        $this->assertSame('Updated per AY 2026-2027 handbook', $entry->change_reason);
        $this->assertSame((int) $schoolAdmin->user_id, (int) $entry->changed_by_user_id);
        $this->assertSame('Victoria Evelyn Cross', $entry->changed_by_name);
        $this->assertSame('School Administrator', $entry->changed_by_role);
        $this->assertSame('school-admin', $entry->portal_source);

        // Verify the history renders cleanly on the School Admin page.
        $this->actingAs($schoolAdmin)
            ->get(route('school-admin.borrowing-fees.index'))
            ->assertOk()
            ->assertSee('Victoria Evelyn Cross')
            ->assertSee('Updated per AY 2026-2027 handbook')
            ->assertSee('₱25.50')
            ->assertSee('₱150.00')
            ->assertSee('₱500.00');
    }

    public function test_submitting_unchanged_fines_does_not_create_duplicate_history_entry(): void
    {
        $schoolAdmin = $this->makeUser(RoleAccess::SCHOOL_ADMIN, 'sa_noop', 'Victoria Evelyn Cross');

        $this->actingAs($schoolAdmin)
            ->post(route('school-admin.borrowing-fees.update'), [
                'late_fee_per_day' => 20,
                'damage_fee' => 100,
                'missing_fee' => 300,
                'change_reason' => 'Initial set',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->actingAs($schoolAdmin)
            ->post(route('school-admin.borrowing-fees.update'), [
                'late_fee_per_day' => 20,
                'damage_fee' => 100,
                'missing_fee' => 300,
                'change_reason' => 'No actual change',
            ])
            ->assertRedirect()
            ->assertSessionHas('info');

        $this->assertSame(1, DB::table('borrowing_fee_history_table')->count());
    }

    public function test_consecutive_updates_preserve_full_chronological_history_and_affect_assessment(): void
    {
        $schoolAdmin = $this->makeUser(RoleAccess::SCHOOL_ADMIN, 'sa_chain', 'Victoria Evelyn Cross');

        $this->actingAs($schoolAdmin)->post(route('school-admin.borrowing-fees.update'), [
            'late_fee_per_day' => 20,
            'damage_fee' => 100,
            'missing_fee' => 400,
            'change_reason' => 'First adjustment',
        ])->assertRedirect();

        $this->actingAs($schoolAdmin)->post(route('school-admin.borrowing-fees.update'), [
            'late_fee_per_day' => 35,
            'damage_fee' => 100,
            'missing_fee' => 450,
            'change_reason' => 'Second adjustment',
        ])->assertRedirect();

        $rows = DB::table('borrowing_fee_history_table')->orderBy('borrowing_fee_history_id')->get();
        $this->assertCount(2, $rows);
        $this->assertSame(20.0, (float) $rows[1]->previous_late_fee_per_day);
        $this->assertSame(35.0, (float) $rows[1]->new_late_fee_per_day);
        $this->assertSame(400.0, (float) $rows[1]->previous_missing_fee);
        $this->assertSame(450.0, (float) $rows[1]->new_missing_fee);

        // Verify BorrowingFees::assess uses the latest rates immediately.
        $assessment = BorrowingFees::assess(now()->subDays(2), true);
        $this->assertSame(2, $assessment['days']);
        $this->assertSame(70.0, $assessment['late_fee']);
        $this->assertSame(100.0, $assessment['damage_fee']);
        $this->assertSame(170.0, $assessment['total']);
    }

    public function test_non_school_admin_cannot_access_school_admin_borrowing_fines(): void
    {
        $purchaser = $this->makeUser(RoleAccess::PURCHASER, 'purch_no_fines', 'Purchaser User');

        $this->actingAs($purchaser)
            ->get(route('school-admin.borrowing-fees.index'))
            ->assertForbidden();

        $this->actingAs($purchaser)
            ->post(route('school-admin.borrowing-fees.update'), [
                'late_fee_per_day' => 50,
                'damage_fee' => 200,
                'missing_fee' => 500,
            ])
            ->assertForbidden();
    }

    public function test_comma_formatted_currency_inputs_are_saved_and_displayed_with_commas(): void
    {
        $schoolAdmin = $this->makeUser(RoleAccess::SCHOOL_ADMIN, 'sa_commas', 'Victoria Evelyn Cross');

        $this->actingAs($schoolAdmin)
            ->post(route('school-admin.borrowing-fees.update'), [
                'late_fee_per_day' => '4,000.00',
                'damage_fee' => '35,000.00',
                'missing_fee' => '50,000.00',
                'change_reason' => 'Comma currency check',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $rates = BorrowingFees::rates();
        $this->assertSame(4000.0, $rates['late_fee_per_day']);
        $this->assertSame(35000.0, $rates['damage_fee']);
        $this->assertSame(50000.0, $rates['missing_fee']);

        $this->actingAs($schoolAdmin)
            ->get(route('school-admin.borrowing-fees.index'))
            ->assertOk()
            ->assertSee('4,000.00')
            ->assertSee('35,000.00')
            ->assertSee('50,000.00');
    }

    public function test_school_admin_borrowed_equipment_table_displays_fines_column(): void
    {
        $schoolAdmin = $this->makeUser(RoleAccess::SCHOOL_ADMIN, 'sa_ops_fines', 'Victoria Evelyn Cross');
        BorrowingFees::saveRates(400.00, 350.00, 500.00, $schoolAdmin, 'Test rates', 'school-admin');

        $equipmentId = DB::table('equipment_table')->insertGetId([
            'equipment_name' => 'Test Monitor',
            'equipment_asset_tag' => 'CEQ-TEST-0001',
            'equipment_quantity' => 1,
            'equipment_condition_status' => 'Good',
            'equipment_inventory_status' => 'Borrowed',
        ]);

        // Overdue borrow: 3 days late -> 3 * 400 = ₱1,200.00 accrued
        DB::table('borrowing_records_table')->insert([
            'borrowing_equipment_id' => $equipmentId,
            'borrowing_borrower_name' => 'Overdue Borrower',
            'borrowing_borrower_department' => 'OCIT',
            'borrowing_quantity' => 1,
            'borrowing_date' => now()->subDays(5)->toDateString(),
            'borrowing_expected_return_date' => now()->subDays(3)->toDateString(),
            'borrowing_status' => 'Overdue',
            'borrowing_purpose' => 'Class',
            'borrowing_equipment_condition' => 'Good',
        ]);

        // On-time borrow -> ₱0.00
        DB::table('borrowing_records_table')->insert([
            'borrowing_equipment_id' => $equipmentId,
            'borrowing_borrower_name' => 'Ontime Borrower',
            'borrowing_borrower_department' => 'Cashier',
            'borrowing_quantity' => 1,
            'borrowing_date' => now()->toDateString(),
            'borrowing_expected_return_date' => now()->addDays(2)->toDateString(),
            'borrowing_status' => 'Borrowed',
            'borrowing_purpose' => 'Class',
            'borrowing_equipment_condition' => 'Good',
        ]);

        // Returned borrow with recorded fine -> ₱1,550.00 Paid
        DB::table('borrowing_records_table')->insert([
            'borrowing_equipment_id' => $equipmentId,
            'borrowing_borrower_name' => 'Returned Borrower',
            'borrowing_borrower_department' => 'VSU',
            'borrowing_quantity' => 1,
            'borrowing_date' => now()->subDays(10)->toDateString(),
            'borrowing_expected_return_date' => now()->subDays(7)->toDateString(),
            'borrowing_actual_return_date' => now()->subDays(4)->toDateString(),
            'borrowing_status' => 'Returned',
            'borrowing_purpose' => 'Class',
            'borrowing_equipment_condition' => 'Good',
            'borrowing_late_fee' => 1200.00,
            'borrowing_damage_fee' => 350.00,
            'borrowing_fee_status' => 'Paid',
        ]);

        $this->actingAs($schoolAdmin)
            ->get(route('school-admin.operations.borrowing', ['filter' => 'all']))
            ->assertOk()
            ->assertSee('Fines')
            ->assertSee('₱1,200.00')
            ->assertSee('Accrued · ₱400.00/day')
            ->assertSee('₱0.00')
            ->assertSee('₱1,550.00')
            ->assertSee('Paid');
    }

    public function test_system_admin_borrowing_table_displays_fines_column(): void
    {
        $admin = $this->makeUser(RoleAccess::ADMIN, 'admin_fines_col', 'Eleanor Vance');
        BorrowingFees::saveRates(50.00, 350.00, 500.00, $admin, 'Admin test rates', 'admin');

        $equipmentId = DB::table('equipment_table')->insertGetId([
            'equipment_name' => 'Admin Test TV',
            'equipment_asset_tag' => 'AVE-TEST-0009',
            'equipment_quantity' => 1,
            'equipment_condition_status' => 'Good',
            'equipment_inventory_status' => 'Borrowed',
        ]);

        // Overdue borrow: 4 days late -> 4 * 50 = ₱200.00 accrued
        DB::table('borrowing_records_table')->insert([
            'borrowing_equipment_id' => $equipmentId,
            'borrowing_borrower_name' => 'Admin Overdue Borrower',
            'borrowing_borrower_department' => 'OCIT',
            'borrowing_quantity' => 1,
            'borrowing_date' => now()->subDays(6)->toDateString(),
            'borrowing_expected_return_date' => now()->subDays(4)->toDateString(),
            'borrowing_status' => 'Overdue',
            'borrowing_purpose' => 'Class',
            'borrowing_equipment_condition' => 'Good',
        ]);

        // Returned borrow with unpaid fine -> ₱2,000.00 Unpaid
        DB::table('borrowing_records_table')->insert([
            'borrowing_equipment_id' => $equipmentId,
            'borrowing_borrower_name' => 'Admin Returned Borrower',
            'borrowing_borrower_department' => 'Accounting',
            'borrowing_quantity' => 1,
            'borrowing_date' => now()->subDays(10)->toDateString(),
            'borrowing_expected_return_date' => now()->subDays(8)->toDateString(),
            'borrowing_actual_return_date' => now()->subDays(1)->toDateString(),
            'borrowing_status' => 'Returned',
            'borrowing_purpose' => 'Class',
            'borrowing_equipment_condition' => 'Good',
            'borrowing_late_fee' => 2000.00,
            'borrowing_damage_fee' => 0.00,
            'borrowing_fee_status' => 'Unpaid',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.borrowing.index'))
            ->assertOk()
            ->assertSee('Fines')
            ->assertSee('₱200.00')
            ->assertSee('Accrued · ₱50.00/day')
            ->assertSee('₱2,000.00')
            ->assertSee('Unpaid');
    }
}

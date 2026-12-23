<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\CanvassWorkflow;
use App\Support\RoleAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CanvassSchoolAdminJustificationTest extends TestCase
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

    private function seedCanvass(User $purchaser, float $unitPrice1, float $unitPrice2, int $qty = 5): array
    {
        $now = now();

        $uomId = DB::table('uom_table')->insertGetId([
            'uom_name' => 'Pc',
        ]);

        $brandId = DB::table('brands_table')->insertGetId([
            'brand_name' => 'Acer',
            'brand_status' => 'Active',
        ]);

        $sup1 = DB::table('suppliers_table')->insertGetId([
            'supplier_store_type' => 'Physical Store',
            'supplier_is_active' => 1,
            'supplier_created_at' => $now,
        ]);
        DB::table('physical_suppliers_table')->insert([
            'supplier_id' => $sup1,
            'company_name' => 'Supplier Alpha',
        ]);

        $sup2 = DB::table('suppliers_table')->insertGetId([
            'supplier_store_type' => 'Physical Store',
            'supplier_is_active' => 1,
            'supplier_created_at' => $now,
        ]);
        DB::table('physical_suppliers_table')->insert([
            'supplier_id' => $sup2,
            'company_name' => 'Supplier Beta',
        ]);

        $canvassId = DB::table('canvass_table')->insertGetId([
            'canvass_number' => 'CVS-TEST-'.random_int(100000, 999999),
            'canvass_owner_user_id' => $purchaser->user_id,
            'canvass_purpose' => 'Classroom equipment purchase',
            'canvass_urgency' => 'Normal',
            'canvass_status' => CanvassWorkflow::STATUS_REVIEWING,
            'canvass_submitted_at' => $now,
            'canvass_is_archived' => 0,
            'canvass_created_at' => $now,
            'canvass_updated_at' => $now,
        ]);

        $itemId = DB::table('canvass_items_table')->insertGetId([
            'canvass_id' => $canvassId,
            'canvass_item_name' => 'Desktop Monitor',
            'canvass_item_quantity' => $qty,
            'uom_id' => $uomId,
            'canvass_item_status' => CanvassWorkflow::ITEM_PENDING,
            'canvass_item_sort_order' => 0,
            'canvass_item_created_at' => $now,
            'canvass_item_updated_at' => $now,
        ]);

        $cs1 = DB::table('canvass_suppliers_table')->insertGetId([
            'canvass_item_id' => $itemId,
            'supplier_id' => $sup1,
            'canvass_supplier_sort_order' => 0,
            'canvass_supplier_created_at' => $now,
            'canvass_supplier_updated_at' => $now,
        ]);
        $offer1 = DB::table('canvass_offers_table')->insertGetId([
            'canvass_supplier_id' => $cs1,
            'brand_id' => $brandId,
            'offer_uom_id' => $uomId,
            'offer_units_per_pack' => 1,
            'offer_unit_price' => $unitPrice1,
            'offer_sort_order' => 0,
            'offer_created_at' => $now,
            'offer_updated_at' => $now,
        ]);

        $cs2 = DB::table('canvass_suppliers_table')->insertGetId([
            'canvass_item_id' => $itemId,
            'supplier_id' => $sup2,
            'canvass_supplier_sort_order' => 1,
            'canvass_supplier_created_at' => $now,
            'canvass_supplier_updated_at' => $now,
        ]);
        $offer2 = DB::table('canvass_offers_table')->insertGetId([
            'canvass_supplier_id' => $cs2,
            'brand_id' => $brandId,
            'offer_uom_id' => $uomId,
            'offer_units_per_pack' => 1,
            'offer_unit_price' => $unitPrice2,
            'offer_sort_order' => 0,
            'offer_created_at' => $now,
            'offer_updated_at' => $now,
        ]);

        return [
            'canvass_id' => $canvassId,
            'item_id' => $itemId,
            'offer1' => $offer1,
            'offer2' => $offer2,
        ];
    }

    public function test_school_admin_direct_approval_requires_and_saves_justification_even_for_lowest_offer(): void
    {
        $purchaser = $this->makeUser(RoleAccess::PURCHASER, 'cvs_pur1', 'Test Purchaser');
        $sa = $this->makeUser(RoleAccess::SCHOOL_ADMIN, 'cvs_sa1', 'Victoria Cross');

        // Within default threshold (5 * 50 = 250)
        $fx = $this->seedCanvass($purchaser, 50.0, 80.0, 5);
        $sig = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

        // Picking even the LOWEST offer without justification must fail with 422
        $this->actingAs($sa)
            ->postJson(route('school-admin.canvass-review.bulk-approve', $fx['canvass_id']), [
                'admin_signature' => $sig,
                'items' => [[
                    'item_id' => $fx['item_id'],
                    'allocations' => [[
                        'offer_id' => $fx['offer1'],
                        'qty' => 5,
                    ]],
                    'non_lowest_justification' => '',
                ]],
            ])
            ->assertStatus(422)
            ->assertJsonPath('ok', false);

        // Providing justification succeeds and persists on canvass_items_table
        $this->actingAs($sa)
            ->postJson(route('school-admin.canvass-review.bulk-approve', $fx['canvass_id']), [
                'admin_signature' => $sig,
                'items' => [[
                    'item_id' => $fx['item_id'],
                    'allocations' => [[
                        'offer_id' => $fx['offer1'],
                        'qty' => 5,
                    ]],
                    'non_lowest_justification' => 'Lowest price with 2-year local warranty and immediate stock.',
                ]],
            ])
            ->assertOk()
            ->assertJsonPath('ok', true);

        $this->assertDatabaseHas('canvass_items_table', [
            'canvass_item_id' => $fx['item_id'],
            'canvass_item_non_lowest_justification' => 'Lowest price with 2-year local warranty and immediate stock.',
        ]);
    }

    public function test_forward_to_president_requires_choice_and_justification_and_shows_on_president_side(): void
    {
        $purchaser = $this->makeUser(RoleAccess::PURCHASER, 'cvs_pur2', 'Test Purchaser');
        $sa = $this->makeUser(RoleAccess::SCHOOL_ADMIN, 'cvs_sa2', 'Victoria Cross');
        $president = $this->makeUser(RoleAccess::PRESIDENT, 'cvs_pres2', 'Dr. President');

        // Above budget threshold (5 * 5000 = 25,000)
        $fx = $this->seedCanvass($purchaser, 5000.0, 6000.0, 5);

        // Forwarding without selecting an offer fails with 422
        $this->actingAs($sa)
            ->postJson(route('school-admin.canvass-review.forward-to-president', $fx['canvass_id']), [
                'remarks' => 'Please review',
            ])
            ->assertStatus(422)
            ->assertJsonPath('ok', false);

        // Forwarding with chosen offer but missing justification fails with 422
        $this->actingAs($sa)
            ->postJson(route('school-admin.canvass-review.forward-to-president', $fx['canvass_id']), [
                'items' => [[
                    'item_id' => $fx['item_id'],
                    'allocations' => [[
                        'offer_id' => $fx['offer2'],
                        'approved_offer_units' => 5,
                    ]],
                    'non_lowest_justification' => 'ok',
                ]],
            ])
            ->assertStatus(422)
            ->assertJsonPath('ok', false);

        // Forwarding with chosen offer + valid justification succeeds and persists both
        $justification = 'Supplier Beta includes onsite service and faster delivery than Alpha.';
        $this->actingAs($sa)
            ->postJson(route('school-admin.canvass-review.forward-to-president', $fx['canvass_id']), [
                'remarks' => 'Recommended for approval.',
                'items' => [[
                    'item_id' => $fx['item_id'],
                    'allocations' => [[
                        'offer_id' => $fx['offer2'],
                        'approved_offer_units' => 5,
                    ]],
                    'non_lowest_justification' => $justification,
                ]],
            ])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('canvass_status', CanvassWorkflow::STATUS_FORWARDED_PRESIDENT);

        // Item stays Pending for President final approval, but stores School Admin's chosen offer + justification
        $this->assertDatabaseHas('canvass_items_table', [
            'canvass_item_id' => $fx['item_id'],
            'canvass_item_status' => CanvassWorkflow::ITEM_PENDING,
            'canvass_item_selected_offer_id' => $fx['offer2'],
            'canvass_item_non_lowest_justification' => $justification,
        ]);

        $this->assertDatabaseHas('canvass_item_allocations_table', [
            'canvass_item_id' => $fx['item_id'],
            'canvass_offer_id' => $fx['offer2'],
            'approved_offer_units' => 5,
        ]);

        // LoadFull reflects School Admin's chosen offer as selected for President view
        $loaded = CanvassWorkflow::loadFull($fx['canvass_id']);
        $offersById = $loaded['items']->first()->comparison_offers->keyBy('canvass_offer_id');
        $this->assertFalse((bool) $offersById[$fx['offer1']]->is_selected);
        $this->assertTrue((bool) $offersById[$fx['offer2']]->is_selected);
        $this->assertSame(5, (int) $offersById[$fx['offer2']]->approved_offer_units);

        // President portal renders the School Admin endorsement, chosen option badge, and justification
        $this->actingAs($president)
            ->get(route('president.canvass-review.index'))
            ->assertOk()
            ->assertSee('Approved by School Admin')
            ->assertSee('Chosen by School Admin')
            ->assertSee($justification);
    }
}

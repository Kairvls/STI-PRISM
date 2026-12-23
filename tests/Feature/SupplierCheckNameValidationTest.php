<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\RoleAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class SupplierCheckNameValidationTest extends TestCase
{
    use RefreshDatabase;

    private function makePurchaser(): User
    {
        $id = DB::table('users_table')->insertGetId([
            'user_role_id' => RoleAccess::PURCHASER,
            'user_username' => 'test_purchaser_chk',
            'user_full_name' => 'Test Purchaser',
            'user_email_address' => 'test_purchaser_chk@example.com',
            'user_password' => Hash::make('secret123'),
        ]);

        return User::findOrFail($id);
    }

    private function physicalPayload(string $companyName, ?string $checkName = null, array $overrides = []): array
    {
        return array_merge([
            'supplier_store_type' => 'Physical Store',
            'company_name' => $companyName,
            'supplier_check_name' => $checkName,
            'contact_person' => 'Juan Dela Cruz',
            'email_address' => 'supplier@example.com',
            'contact_number' => '09171234567',
            'company_address' => 'Ormoc City',
        ], $overrides);
    }

    private function onlinePayload(string $shopName, ?string $checkName = null, array $overrides = []): array
    {
        return array_merge([
            'supplier_store_type' => 'Online Store',
            'app_used' => 'Shopee',
            'shop_name' => $shopName,
            'supplier_check_name' => $checkName,
        ], $overrides);
    }

    public function test_adding_supplier_blocks_duplicate_check_name_case_and_whitespace_insensitive(): void
    {
        $purchaser = $this->makePurchaser();

        // First supplier with check name succeeds
        $this->actingAs($purchaser)
            ->from(route('purchaser.suppliers.index'))
            ->post(route('purchaser.suppliers.store'), $this->physicalPayload('Wilcon Hardware', 'Wilcon Depot Ormoc'))
            ->assertRedirect(route('purchaser.suppliers.index'))
            ->assertSessionHasNoErrors();

        // Exact duplicate check name on new physical supplier fails
        $this->actingAs($purchaser)
            ->from(route('purchaser.suppliers.index'))
            ->post(route('purchaser.suppliers.store'), $this->physicalPayload('Other Store', 'Wilcon Depot Ormoc'))
            ->assertSessionHasErrors('supplier_check_name');

        // Different casing and extra spaces on new online supplier fails
        $this->actingAs($purchaser)
            ->from(route('purchaser.suppliers.index'))
            ->post(route('purchaser.suppliers.store'), $this->onlinePayload('Online Gadget Hub', '  wilcon   DEPOT  ormoc '))
            ->assertSessionHasErrors('supplier_check_name');

        // Quick-store JSON endpoint also blocks duplicate check name with 422
        $this->actingAs($purchaser)
            ->postJson(route('purchaser.suppliers.quick-store'), $this->physicalPayload('Quick Add Co', 'WILCON DEPOT ORMOC'))
            ->assertStatus(422)
            ->assertJsonValidationErrors('supplier_check_name');

        $this->assertSame(1, DB::table('suppliers_table')->count());
    }

    public function test_check_name_cannot_duplicate_another_suppliers_company_or_shop_name(): void
    {
        $purchaser = $this->makePurchaser();

        // Supplier 1 leaves check name blank (its company name is its effective check payee)
        $this->actingAs($purchaser)
            ->post(route('purchaser.suppliers.store'), $this->physicalPayload('AP Furnitures', null))
            ->assertSessionHasNoErrors();

        // Supplier 2 leaves check name blank (online shop name)
        $this->actingAs($purchaser)
            ->post(route('purchaser.suppliers.store'), $this->onlinePayload('EasyPC Online', null))
            ->assertSessionHasNoErrors();

        // Another supplier trying to use "AP Furnitures" as its check name is blocked
        $this->actingAs($purchaser)
            ->from(route('purchaser.suppliers.index'))
            ->post(route('purchaser.suppliers.store'), $this->physicalPayload('AP Electronics', '  ap   furnitures '))
            ->assertSessionHasErrors('supplier_check_name');

        // Another supplier trying to use "EasyPC Online" as its check name is blocked
        $this->actingAs($purchaser)
            ->from(route('purchaser.suppliers.index'))
            ->post(route('purchaser.suppliers.store'), $this->physicalPayload('Tech Depot', 'easypc online'))
            ->assertSessionHasErrors('supplier_check_name');
    }

    public function test_multiple_suppliers_can_leave_check_name_blank_or_match_own_name(): void
    {
        $purchaser = $this->makePurchaser();

        // Two suppliers with blank check names both succeed
        $this->actingAs($purchaser)
            ->post(route('purchaser.suppliers.store'), $this->physicalPayload('Blank Check Co 1', ''))
            ->assertSessionHasNoErrors();

        $this->actingAs($purchaser)
            ->post(route('purchaser.suppliers.store'), $this->onlinePayload('Blank Check Shop 2', '   '))
            ->assertSessionHasNoErrors();

        // A new supplier whose check name matches its own company name succeeds
        $this->actingAs($purchaser)
            ->post(route('purchaser.suppliers.store'), $this->physicalPayload('Self Payee Corp', 'Self Payee Corp'))
            ->assertSessionHasNoErrors();

        $this->assertSame(3, DB::table('suppliers_table')->count());
    }

    public function test_editing_existing_supplier_allows_keeping_own_check_name_and_blocks_others(): void
    {
        $purchaser = $this->makePurchaser();

        $this->actingAs($purchaser)
            ->post(route('purchaser.suppliers.store'), $this->physicalPayload('Bagong Shop', 'Shop na bago'))
            ->assertSessionHasNoErrors();

        $this->actingAs($purchaser)
            ->post(route('purchaser.suppliers.store'), $this->physicalPayload('Depot', 'Depot Ormoc'))
            ->assertSessionHasNoErrors();

        $bagongId = (int) DB::table('physical_suppliers_table')
            ->where('company_name', 'Bagong Shop')
            ->value('supplier_id');
        $depotId = (int) DB::table('physical_suppliers_table')
            ->where('company_name', 'Depot')
            ->value('supplier_id');

        // Editing Bagong Shop while keeping its own check name (and changing contact person) succeeds
        $this->actingAs($purchaser)
            ->from(route('purchaser.suppliers.index'))
            ->put(route('purchaser.suppliers.update', $bagongId), $this->physicalPayload('Bagong Shop', 'Shop na bago', [
                'contact_person' => 'Maria Clara',
            ]))
            ->assertRedirect(route('purchaser.suppliers.index'))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('physical_suppliers_table', [
            'supplier_id' => $bagongId,
            'contact_person' => 'Maria Clara',
        ]);

        // Editing Bagong Shop to set check name to its OWN company name succeeds
        $this->actingAs($purchaser)
            ->from(route('purchaser.suppliers.index'))
            ->put(route('purchaser.suppliers.update', $bagongId), $this->physicalPayload('Bagong Shop', 'Bagong Shop'))
            ->assertSessionHasNoErrors();

        // Editing Bagong Shop to take Depot's check name ("Depot Ormoc") is blocked and DB stays unchanged
        $this->actingAs($purchaser)
            ->from(route('purchaser.suppliers.index'))
            ->put(route('purchaser.suppliers.update', $bagongId), $this->physicalPayload('Bagong Shop', 'depot  ormoc'))
            ->assertSessionHasErrors('supplier_check_name');

        $this->assertDatabaseHas('suppliers_table', [
            'supplier_id' => $bagongId,
            'supplier_check_name' => 'Bagong Shop',
        ]);

        // Editing Bagong Shop to take Depot's company name ("Depot") as check name is blocked
        $this->actingAs($purchaser)
            ->from(route('purchaser.suppliers.index'))
            ->put(route('purchaser.suppliers.update', $bagongId), $this->physicalPayload('Bagong Shop', 'Depot'))
            ->assertSessionHasErrors('supplier_check_name');

        // Clearing check name back to blank succeeds
        $this->actingAs($purchaser)
            ->from(route('purchaser.suppliers.index'))
            ->put(route('purchaser.suppliers.update', $depotId), $this->physicalPayload('Depot', ''))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('suppliers_table', [
            'supplier_id' => $depotId,
            'supplier_check_name' => null,
        ]);
    }
}

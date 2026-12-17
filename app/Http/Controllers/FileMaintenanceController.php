<?php

namespace App\Http\Controllers;

use App\Models\Brand;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\ItemSubCategory;
use App\Models\Uom;
use App\Support\EquipmentBrands;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class FileMaintenanceController extends Controller
{
    public const TABS = ['brands', 'items', 'uom', 'categories', 'subcategories'];

    public function index(Request $request)
    {
        $tab = $request->query('tab', 'brands');
        if (! in_array($tab, self::TABS, true)) {
            $tab = 'brands';
        }

        $data = [
            'tab' => $tab,
            'brands' => null,
            'items' => null,
            'uoms' => null,
            'categories' => null,
            'subcategories' => null,
            'parentCategories' => null,
            'summary' => [],
        ];

        if ($tab === 'brands') {
            $query = Brand::query();

            if ($request->filled('search')) {
                $query->where('brand_name', 'LIKE', '%' . $request->search . '%');
            }

            if ($request->filled('status')) {
                $query->where('brand_status', $request->status);
            }

            // Shared catalog with Admin Equipment Catalog (same brands_table).
            $brands = $query->orderBy('brand_name')->paginate(8)->withQueryString();
            $brands->setCollection(EquipmentBrands::attachUsageFlags($brands->getCollection()));
            $data['brands'] = $brands;
            $data['summary'] = [
                'total' => Brand::count(),
                'active' => Brand::where('brand_status', 'Active')->count(),
                'inactive' => Brand::where('brand_status', 'Inactive')->count(),
            ];
        }

        if ($tab === 'items') {
            $query = Item::query()->select('items_table.*');
            if (Schema::hasTable('equipment_categories_table') && Schema::hasColumn('items_table', 'item_category_id')) {
                $query->leftJoin(
                    'equipment_categories_table',
                    'items_table.item_category_id',
                    '=',
                    'equipment_categories_table.equipment_category_id'
                )->addSelect('equipment_categories_table.equipment_category_name');
            }
            $data['parentCategories'] = Schema::hasTable('equipment_categories_table')
                ? ItemCategory::orderBy('equipment_category_name')->get()
                : collect();

            if (Schema::hasTable('requisition_issue_slip_items_table')) {
                $query->selectSub(
                    DB::table('requisition_issue_slip_items_table')
                        ->selectRaw('COUNT(*)')
                        ->whereRaw('TRIM(requisition_issue_slip_items_table.ris_item_name_description) COLLATE utf8mb4_unicode_ci = items_table.item_name COLLATE utf8mb4_unicode_ci'),
                    'usage_count'
                );
            } else {
                $query->selectRaw('0 as usage_count');
            }

            if ($request->filled('search')) {
                $query->where('item_name', 'LIKE', '%' . $request->search . '%');
            }

            if ($request->filled('status')) {
                $query->where('item_status', $request->status);
            }

            if ($request->query('sort') === 'most_used') {
                $query->orderByDesc('usage_count');
            }

            $itemsPage = $query->orderBy('item_name')->orderBy('item_id')->paginate(8)->withQueryString();
            $itemIds = $itemsPage->getCollection()->pluck('item_id')->all();
            $canvassUsedItemIds = (Schema::hasTable('canvass_items_table') && Schema::hasColumn('canvass_items_table', 'item_id') && $itemIds !== [])
                ? DB::table('canvass_items_table')->whereIn('item_id', $itemIds)->pluck('item_id')->map(fn ($v) => (int) $v)->flip()->all()
                : [];
            $risUsedNames = (Schema::hasTable('requisition_issue_slip_items_table') && Schema::hasColumn('requisition_issue_slip_items_table', 'ris_item_name'))
                ? DB::table('requisition_issue_slip_items_table')->selectRaw('DISTINCT LOWER(TRIM(ris_item_name)) as k')->pluck('k')->filter()->flip()->all()
                : [];
            foreach ($itemsPage as $it) {
                $nameKey = mb_strtolower(trim((string) $it->item_name));
                $it->in_use = ((int) ($it->usage_count ?? 0) > 0)
                    || isset($canvassUsedItemIds[(int) $it->item_id])
                    || ($nameKey !== '' && isset($risUsedNames[$nameKey]));
            }
            $data['items'] = $itemsPage;
            $data['summary'] = [
                'total' => Item::count(),
                'active' => Item::where('item_status', 'Active')->count(),
                'inactive' => Item::where('item_status', 'Inactive')->count(),
            ];
        }

        if ($tab === 'uom') {
            $query = Uom::query();

            if ($request->filled('search')) {
                $query->where(function ($q) use ($request) {
                    $q->where('uom_name', 'LIKE', '%' . $request->search . '%')
                        ->orWhere('uom_description', 'LIKE', '%' . $request->search . '%');
                });
            }

            $uomsPage = $query->orderBy('uom_name')->paginate(8)->withQueryString();
            $uomIds = $uomsPage->getCollection()->pluck('uom_id')->all();
            $usedUomIds = [];
            $usedUomNames = [];
            if ($uomIds !== []) {
                if (Schema::hasTable('requisition_issue_slip_items_table') && Schema::hasColumn('requisition_issue_slip_items_table', 'ris_item_uom_id')) {
                    foreach (DB::table('requisition_issue_slip_items_table')->whereIn('ris_item_uom_id', $uomIds)->distinct()->pluck('ris_item_uom_id') as $id) {
                        $usedUomIds[(int) $id] = true;
                    }
                }
                if (Schema::hasTable('canvass_items_table') && Schema::hasColumn('canvass_items_table', 'uom_id')) {
                    foreach (DB::table('canvass_items_table')->whereIn('uom_id', $uomIds)->distinct()->pluck('uom_id') as $id) {
                        $usedUomIds[(int) $id] = true;
                    }
                }
                if (Schema::hasTable('canvass_offers_table') && Schema::hasColumn('canvass_offers_table', 'offer_uom_id')) {
                    foreach (DB::table('canvass_offers_table')->whereIn('offer_uom_id', $uomIds)->distinct()->pluck('offer_uom_id') as $id) {
                        $usedUomIds[(int) $id] = true;
                    }
                }
            }
            if (Schema::hasTable('requisition_issue_slip_items_table') && Schema::hasColumn('requisition_issue_slip_items_table', 'ris_item_unit')) {
                foreach (DB::table('requisition_issue_slip_items_table')->selectRaw('DISTINCT LOWER(TRIM(ris_item_unit)) as u')->pluck('u')->filter() as $u) {
                    $usedUomNames[(string) $u] = true;
                }
            }
            if (Schema::hasTable('receiving_report_items_table') && Schema::hasColumn('receiving_report_items_table', 'receiving_report_item_unit')) {
                foreach (DB::table('receiving_report_items_table')->selectRaw('DISTINCT LOWER(TRIM(receiving_report_item_unit)) as u')->pluck('u')->filter() as $u) {
                    $usedUomNames[(string) $u] = true;
                }
            }
            foreach ($uomsPage as $u) {
                $uKey = mb_strtolower(trim((string) $u->uom_name));
                $u->in_use = isset($usedUomIds[(int) $u->uom_id]) || ($uKey !== '' && isset($usedUomNames[$uKey]));
            }
            $data['uoms'] = $uomsPage;
            $data['summary'] = [
                'total' => Uom::count(),
            ];
        }

        if ($tab === 'categories') {
            $query = ItemCategory::query()->withCount('subcategories');

            if ($request->filled('search')) {
                $query->where(function ($q) use ($request) {
                    $q->where('equipment_category_name', 'LIKE', '%' . $request->search . '%')
                        ->orWhere('equipment_category_description', 'LIKE', '%' . $request->search . '%');
                });
            }

            if ($request->filled('status')) {
                $query->where('equipment_category_status', $request->status);
            }

            $categoriesPage = $query->orderBy('equipment_category_name')->paginate(8)->withQueryString();
            $catIds = $categoriesPage->getCollection()->pluck('equipment_category_id')->all();
            $equipUsedCatIds = (Schema::hasTable('equipment_table') && $catIds !== [])
                ? DB::table('equipment_table')->whereIn('equipment_category_id', $catIds)->distinct()->pluck('equipment_category_id')->map(fn ($v) => (int) $v)->flip()->all()
                : [];
            foreach ($categoriesPage as $cat) {
                $cat->in_use = ((int) ($cat->subcategories_count ?? 0) > 0) || isset($equipUsedCatIds[(int) $cat->equipment_category_id]);
            }
            $data['categories'] = $categoriesPage;
            $data['summary'] = [
                'total' => ItemCategory::count(),
                'active' => ItemCategory::where('equipment_category_status', 'Active')->count(),
                'inactive' => ItemCategory::where('equipment_category_status', 'Inactive')->count(),
            ];
        }

        if ($tab === 'subcategories') {
            $query = ItemSubCategory::query()
                ->leftJoin('equipment_categories_table', 'item_subcategories_table.item_category_id', '=', 'equipment_categories_table.equipment_category_id')
                ->select(
                    'item_subcategories_table.*',
                    'equipment_categories_table.equipment_category_name as item_category_name'
                );

            if ($request->filled('search')) {
                $query->where(function ($q) use ($request) {
                    $q->where('item_subcategories_table.item_subcategory_name', 'LIKE', '%' . $request->search . '%')
                        ->orWhere('item_subcategories_table.item_subcategory_description', 'LIKE', '%' . $request->search . '%')
                        ->orWhere('equipment_categories_table.equipment_category_name', 'LIKE', '%' . $request->search . '%');
                });
            }

            if ($request->filled('status')) {
                $query->where('item_subcategories_table.item_subcategory_status', $request->status);
            }

            if ($request->filled('category_id')) {
                $query->where('item_subcategories_table.item_category_id', $request->category_id);
            }

            $subcategoriesPage = $query
                ->orderBy('equipment_categories_table.equipment_category_name')
                ->orderBy('item_subcategories_table.item_subcategory_name')
                ->paginate(8)
                ->withQueryString();

            $subIds = $subcategoriesPage->getCollection()->pluck('item_subcategory_id')->all();
            $usedSubIds = [];
            if ($subIds !== []) {
                if (Schema::hasTable('items_table') && Schema::hasColumn('items_table', 'item_sub_category_id')) {
                    foreach (DB::table('items_table')->whereIn('item_sub_category_id', $subIds)->distinct()->pluck('item_sub_category_id') as $id) {
                        $usedSubIds[(int) $id] = true;
                    }
                }
                if (Schema::hasTable('equipment_table')) {
                    foreach (['item_subcategory_id', 'equipment_subcategory_id', 'subcategory_id'] as $col) {
                        if (Schema::hasColumn('equipment_table', $col)) {
                            foreach (DB::table('equipment_table')->whereIn($col, $subIds)->distinct()->pluck($col) as $id) {
                                $usedSubIds[(int) $id] = true;
                            }
                        }
                    }
                }
            }
            foreach ($subcategoriesPage as $sub) {
                $sub->in_use = isset($usedSubIds[(int) $sub->item_subcategory_id]);
            }
            $data['subcategories'] = $subcategoriesPage;

            $data['parentCategories'] = ItemCategory::orderBy('equipment_category_name')->get();
            $data['summary'] = [
                'total' => ItemSubCategory::count(),
                'active' => ItemSubCategory::where('item_subcategory_status', 'Active')->count(),
                'inactive' => ItemSubCategory::where('item_subcategory_status', 'Inactive')->count(),
            ];
        }

        return view('purchaser.file-maintenance.index', $data);
    }
}

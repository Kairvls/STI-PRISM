<?php

namespace App\Support;

use App\Models\Brand;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Brand catalog for inventory intake (brands_table + equipment history).
 */
class EquipmentBrands
{
    public const TABLE = 'brands_table';

    public static function maxLength(): int
    {
        return InputLimits::BRAND;
    }

    public static function tableReady(): bool
    {
        return Schema::hasTable(self::TABLE);
    }

    /**
     * Remove a redundant trailing "(Brand)" suffix when a dedicated Brand field already holds it.
     */
    public static function stripTrailingBrand(string $name, ?string $brand = null): string
    {
        $cleanName = trim($name);
        $cleanBrand = trim((string) $brand);
        if ($cleanName === '' || $cleanBrand === '') {
            return $cleanName;
        }

        $pattern = '/\s*\('.preg_quote($cleanBrand, '/').'\)\s*$/iu';
        $stripped = trim((string) preg_replace($pattern, '', $cleanName));

        return $stripped !== '' ? $stripped : $cleanName;
    }

    /**
     * Labels for searchable select (option value = brand name).
     *
     * @return Collection<int, string>
     */
    public static function options(): Collection
    {
        $names = collect();

        if (self::tableReady()) {
            $query = Brand::query()->orderBy('brand_name');
            if (Schema::hasColumn(self::TABLE, 'brand_status')) {
                $query->where('brand_status', 'Active');
            }
            $names = $names->merge($query->pluck('brand_name'));
        }

        if (
            Schema::hasTable('equipment_table')
            && Schema::hasColumn('equipment_table', 'equipment_brand_name')
        ) {
            $names = $names->merge(
                DB::table('equipment_table')
                    ->whereNotNull('equipment_brand_name')
                    ->where('equipment_brand_name', '!=', '')
                    ->distinct()
                    ->orderBy('equipment_brand_name')
                    ->pluck('equipment_brand_name')
            );
        }

        $max = self::maxLength();
        $seen = [];

        return $names
            ->map(fn ($name) => trim((string) $name))
            ->filter()
            ->map(fn ($name) => mb_substr($name, 0, $max))
            ->filter(function ($name) use (&$seen) {
                $key = mb_strtolower($name);
                if (isset($seen[$key])) {
                    return false;
                }
                $seen[$key] = true;

                return true;
            })
            ->sort(fn ($a, $b) => strcasecmp($a, $b))
            ->values();
    }

    /**
     * Admin Classification module list (includes inactive).
     *
     * @return \Illuminate\Contracts\Pagination\LengthAwarePaginator
     */
    public static function manageList(?string $search = null, int $perPage = 8)
    {
        if (! self::tableReady()) {
            return new \Illuminate\Pagination\LengthAwarePaginator([], 0, $perPage);
        }

        $query = Brand::query()->orderBy('brand_name');

        $search = trim((string) $search);
        if ($search !== '') {
            $query->where('brand_name', 'like', '%'.$search.'%');
        }

        $paginator = $query->paginate($perPage)->withQueryString();
        $paginator->setCollection(
            self::attachUsageFlags($paginator->getCollection())
        );

        return $paginator;
    }

    /**
     * Mark brands referenced by equipment or RIS items as in use.
     *
     * @param  Collection<int, Brand|object>  $brands
     * @return Collection<int, Brand|object>
     */
    public static function attachUsageFlags(Collection $brands): Collection
    {
        if ($brands->isEmpty()) {
            return $brands;
        }

        $ids = $brands->pluck('brand_id')->map(fn ($id) => (int) $id)->filter()->values();
        $nameKeys = $brands
            ->mapWithKeys(function ($brand) {
                $key = mb_strtolower(trim((string) ($brand->brand_name ?? '')));

                return $key !== '' ? [$key => (int) $brand->brand_id] : [];
            });

        $usedIds = [];

        if (
            Schema::hasTable('equipment_table')
            && Schema::hasColumn('equipment_table', 'equipment_brand_name')
            && $nameKeys->isNotEmpty()
        ) {
            $equipmentNames = DB::table('equipment_table')
                ->whereNotNull('equipment_brand_name')
                ->where('equipment_brand_name', '!=', '')
                ->distinct()
                ->pluck('equipment_brand_name');

            foreach ($equipmentNames as $name) {
                $key = mb_strtolower(trim((string) $name));
                if ($key !== '' && $nameKeys->has($key)) {
                    $usedIds[$nameKeys[$key]] = true;
                }
            }
        }

        if (
            Schema::hasTable('requisition_issue_slip_items_table')
            && Schema::hasColumn('requisition_issue_slip_items_table', 'ris_item_brand_id')
            && $ids->isNotEmpty()
        ) {
            DB::table('requisition_issue_slip_items_table')
                ->whereIn('ris_item_brand_id', $ids->all())
                ->distinct()
                ->pluck('ris_item_brand_id')
                ->each(function ($id) use (&$usedIds) {
                    $usedIds[(int) $id] = true;
                });
        }

        if (
            Schema::hasTable('requisition_issue_slip_items_table')
            && Schema::hasColumn('requisition_issue_slip_items_table', 'ris_item_brand_ids')
            && $ids->isNotEmpty()
        ) {
            DB::table('requisition_issue_slip_items_table')
                ->whereNotNull('ris_item_brand_ids')
                ->pluck('ris_item_brand_ids')
                ->each(function ($json) use (&$usedIds, $ids) {
                    $decoded = is_string($json) ? json_decode($json, true) : $json;
                    if (! is_array($decoded)) {
                        return;
                    }
                    foreach ($decoded as $brandId) {
                        $id = (int) $brandId;
                        if ($id > 0 && $ids->contains($id)) {
                            $usedIds[$id] = true;
                        }
                    }
                });
        }

        if (
            Schema::hasTable('canvass_offers_table')
            && Schema::hasColumn('canvass_offers_table', 'brand_id')
            && $ids->isNotEmpty()
        ) {
            DB::table('canvass_offers_table')
                ->whereIn('brand_id', $ids->all())
                ->distinct()
                ->pluck('brand_id')
                ->each(function ($id) use (&$usedIds) {
                    $usedIds[(int) $id] = true;
                });
        }

        return $brands->map(function ($brand) use ($usedIds) {
            $brand->in_use = isset($usedIds[(int) $brand->brand_id]);

            return $brand;
        });
    }

    public static function isInUse(int $brandId): bool
    {
        if (! self::tableReady() || $brandId < 1) {
            return false;
        }

        $brand = Brand::query()->find($brandId);
        if (! $brand) {
            return false;
        }

        return (bool) (self::attachUsageFlags(collect([$brand]))->first()->in_use ?? false);
    }

    public static function update(int $brandId, string $name, string $status = 'Active'): void
    {
        if (! self::tableReady()) {
            abort(404);
        }

        $brand = Brand::findOrFail($brandId);

        if (self::isInUse($brandId)) {
            if (! in_array($status, ['Active', 'Inactive'], true)) {
                throw ValidationException::withMessages(['status' => 'Status must be Active or Inactive.']);
            }
            $requestedName = trim(preg_replace('/\s+/u', ' ', $name) ?? '');
            if ($requestedName !== '' && mb_strtolower($requestedName) !== mb_strtolower(trim((string) $brand->brand_name))) {
                throw ValidationException::withMessages([
                    'name' => 'This brand is in use; its name cannot be changed, but you can deactivate or reactivate its status.',
                ]);
            }
            $brand->update([
                'brand_status' => $status,
                'brand_updated_at' => now(),
            ]);

            return;
        }

        $name = trim(preg_replace('/\s+/u', ' ', $name) ?? '');
        $max = self::maxLength();

        if ($name === '') {
            throw ValidationException::withMessages(['name' => 'Enter the brand name.']);
        }
        if (mb_strlen($name) > $max) {
            throw ValidationException::withMessages(['name' => 'Brand name may not be longer than '.$max.' characters.']);
        }
        if (! in_array($status, ['Active', 'Inactive'], true)) {
            throw ValidationException::withMessages(['status' => 'Status must be Active or Inactive.']);
        }

        $dup = Brand::query()
            ->whereRaw('LOWER(brand_name) = ?', [mb_strtolower($name)])
            ->where('brand_id', '!=', $brandId)
            ->exists();
        if ($dup) {
            throw ValidationException::withMessages(['name' => 'That brand already exists.']);
        }

        $brand->update([
            'brand_name' => $name,
            'brand_status' => $status,
            'brand_updated_at' => now(),
        ]);
    }

    public static function delete(int $brandId): void
    {
        if (! self::tableReady()) {
            abort(404);
        }

        $brand = Brand::findOrFail($brandId);

        if (self::isInUse($brandId)) {
            throw ValidationException::withMessages([
                'name' => 'Cannot delete this brand because it is already in use.',
            ]);
        }

        $brand->delete();
    }

    /**
     * Quick-add for searchable select. Returns id = name so the option value stores the label.
     *
     * @return object{id:string,name:string,existing:bool}
     */
    public static function quickAdd(string $name): object
    {
        $name = trim(preg_replace('/\s+/u', ' ', $name) ?? '');
        $max = self::maxLength();

        if ($name === '') {
            throw ValidationException::withMessages(['name' => 'Type the brand name first.']);
        }
        if (mb_strlen($name) > $max) {
            throw ValidationException::withMessages(['name' => 'Brand name may not be longer than '.$max.' characters.']);
        }

        if (! self::tableReady()) {
            return (object) [
                'id' => $name,
                'name' => $name,
                'existing' => false,
            ];
        }

        $existing = Brand::query()
            ->whereRaw('LOWER(brand_name) = ?', [mb_strtolower($name)])
            ->first();

        if ($existing) {
            if (
                Schema::hasColumn(self::TABLE, 'brand_status')
                && strcasecmp((string) $existing->brand_status, 'Active') !== 0
            ) {
                $existing->update([
                    'brand_status' => 'Active',
                    'brand_updated_at' => now(),
                ]);
            }

            $label = mb_substr(trim((string) $existing->brand_name), 0, $max);

            return (object) [
                'id' => $label,
                'name' => $label,
                'existing' => true,
            ];
        }

        $now = now();
        Brand::create([
            'brand_name' => $name,
            'brand_status' => 'Active',
            'brand_created_at' => $now,
            'brand_updated_at' => $now,
        ]);

        return (object) [
            'id' => $name,
            'name' => $name,
            'existing' => false,
        ];
    }
}

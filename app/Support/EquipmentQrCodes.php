<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

class EquipmentQrCodes
{
    public const CAMPUS_PREFIX = 'OMC';

    public const AUTO_CATEGORY_CODES = [
        'Computer Equipment' => 'CEQ',
        'Audio Visual Equipment' => 'AVE',
        'Furniture and Fixtures' => 'FAF',
        'Office Equipment' => 'OEQ',
        'Laboratory Equipment' => 'LBE',
        'Kitchen Equipment' => 'KEQ',
        'Electrical Equipment' => 'EEQ',
        'Network Equipment' => 'NEQ',
    ];

    public static function requiresSerialNumber(?string $categoryName): bool
    {
        $name = trim((string) $categoryName);
        if ($name === '') {
            return false;
        }

        $normalized = strtoupper($name);
        if (in_array($normalized, ['AVE', 'CE', 'CEQ'], true)) {
            return true;
        }

        $code = self::codeForCategoryName($name);

        return in_array($code, ['AVE', 'CEQ'], true);
    }

    public static function requiresSerialNumberForCategoryId(int $categoryId): bool
    {
        if ($categoryId < 1) {
            return false;
        }

        $name = DB::table('equipment_categories_table')
            ->where('equipment_category_id', $categoryId)
            ->value('equipment_category_name');

        return self::requiresSerialNumber(is_string($name) ? $name : null);
    }

    public static function codeForCategoryName(?string $categoryName): ?string
    {
        $name = trim((string) $categoryName);
        if ($name === '') {
            return 'EQP';
        }

        if (isset(self::AUTO_CATEGORY_CODES[$name])) {
            return self::AUTO_CATEGORY_CODES[$name];
        }

        $patterns = [
            '/audio\s*visual|audiovisual|\bav\b/i' => 'AVE',
            '/computer|\bict\b|\bit\s+equip/i' => 'CEQ',
            '/furniture|fixture/i' => 'FAF',
            '/office/i' => 'OEQ',
            '/laboratory|\blab\b/i' => 'LBE',
            '/kitchen|culinary|appliance/i' => 'KEQ',
            '/electrical|power/i' => 'EEQ',
            '/air\s*condition|hvac|cooling/i' => 'ACE',
            '/network|communic|telecom/i' => 'NEQ',
            '/security|cctv|safety/i' => 'SEQ',
            '/maintenance|tool/i' => 'MNT',
            '/clean|janitor/i' => 'CLN',
            '/sport|athlet|gym/i' => 'SPE',
            '/medical|clinic|health/i' => 'MED',
            '/library|book/i' => 'LIB',
            '/music|instrument/i' => 'MUS',
            '/vehicle|transport/i' => 'VEH',
            '/consumable|suppl/i' => 'SUP',
        ];

        foreach ($patterns as $pattern => $code) {
            if (preg_match($pattern, $name)) {
                return $code;
            }
        }

        $stop = ['AND', 'OF', 'THE', 'FOR', 'IN', 'TO', 'WITH', 'A', 'AN'];
        $words = array_values(array_filter(
            preg_split('/\s+/', preg_replace('/[^A-Z0-9\s]+/', ' ', strtoupper($name))),
            fn ($w) => $w !== '' && ! in_array($w, $stop, true)
        ));

        if (count($words) >= 3) {
            return substr($words[0][0].$words[1][0].$words[2][0], 0, 3);
        }
        if (count($words) === 2) {
            return substr(substr($words[0], 0, 2).$words[1][0], 0, 3);
        }
        if (count($words) === 1) {
            return str_pad(substr($words[0], 0, 3), 2, 'X');
        }

        return 'EQP';
    }

    public static function assignIfEligible(int $equipmentId): ?string
    {
        $equipment = DB::table('equipment_table')
            ->leftJoin(
                'equipment_categories_table',
                'equipment_table.equipment_category_id',
                '=',
                'equipment_categories_table.equipment_category_id'
            )
            ->where('equipment_table.equipment_id', $equipmentId)
            ->select(
                'equipment_table.equipment_id',
                'equipment_table.equipment_qr_code',
                'equipment_categories_table.equipment_category_name'
            )
            ->first();

        if (!$equipment) {
            return null;
        }

        if (filled($equipment->equipment_qr_code)) {
            return $equipment->equipment_qr_code;
        }

        $typeCode = self::codeForCategoryName($equipment->equipment_category_name);

        if (!$typeCode) {
            return null;
        }

        $qrCode = self::nextCode($typeCode);

        $update = ['equipment_qr_code' => $qrCode];
        if (\Illuminate\Support\Facades\Schema::hasColumn('equipment_table', 'equipment_qr_issued_at')) {
            $update['equipment_qr_issued_at'] = now();
        }

        DB::table('equipment_table')
            ->where('equipment_id', $equipmentId)
            ->update($update);

        return $qrCode;
    }

    public static function nextCode(string $typeCode): string
    {
        $date = now()->format('mdY');
        $prefix = self::CAMPUS_PREFIX.'-'.strtoupper($typeCode).'-'.$date.'-';

        do {
            $latest = DB::table('equipment_table')
                ->where('equipment_qr_code', 'like', $prefix.'%')
                ->orderByDesc('equipment_qr_code')
                ->value('equipment_qr_code');

            $sequence = 1;

            if (is_string($latest) && preg_match('/-(\d{4})$/', $latest, $matches)) {
                $sequence = ((int) $matches[1]) + 1;
            }

            $qrCode = $prefix.str_pad((string) $sequence, 4, '0', STR_PAD_LEFT);
        } while (
            DB::table('equipment_table')->where('equipment_qr_code', $qrCode)->exists()
        );

        return $qrCode;
    }
}

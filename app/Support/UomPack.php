<?php

namespace App\Support;

/**
 * Container / pack UOM helper used across Canvass -> RIS -> ATP -> RFC -> RR -> LR -> Inventory.
 *
 * Ensures container units (box, pack, carton, case, bundle, set, ream, dozen, tray, crate, etc.)
 * always carry & display how many base units (e.g. pcs) are inside each pack ("box (10 pcs/box)"),
 * handles all 4 conversion directions cleanly (pcs->pcs, pcs->box, box->box, box->pcs), and
 * unpacks verified received boxes into separate inventory units on Add to Inventory.
 */
class UomPack
{
    /** @var list<string> */
    public const CONTAINER_UNITS = [
        'box', 'boxes',
        'pack', 'packs', 'pkg', 'package', 'packages',
        'carton', 'cartons', 'ctn',
        'case', 'cases',
        'bundle', 'bundles',
        'set', 'sets',
        'ream', 'reams',
        'dozen', 'dozens', 'doz',
        'tray', 'trays',
        'crate', 'crates',
        'pad', 'pads',
        'roll', 'rolls',
        'kit', 'kits',
        'lot', 'lots',
        'jar', 'jars',
        'tub', 'tubs',
        'sack', 'sacks',
        'bag', 'bags',
    ];

    /**
     * Strip any existing "(N base/unit)" suffix to get the bare unit name.
     */
    public static function baseUnitName(?string $unit): string
    {
        $raw = trim((string) ($unit ?? ''));
        if ($raw === '') {
            return '';
        }

        return trim((string) preg_replace('/\s*\([^)]*\)\s*$/', '', $raw));
    }

    public static function isContainerUnit(?string $unit): bool
    {
        $bare = strtolower(self::baseUnitName($unit));
        if ($bare === '') {
            return false;
        }

        return in_array($bare, self::CONTAINER_UNITS, true);
    }

    /**
     * Determine conversion direction between requested unit and supplier "Sold as" unit.
     *
     * - 'none': same non-container unit (no pack conversion needed)
     * - 'req_to_pack': e.g. requested pcs, sold as box -> ceil(reqQty / packSize) boxes
     * - 'pack_same': e.g. requested box, sold as box -> reqQty boxes (still collects pcs per box!)
     * - 'pack_to_base': e.g. requested box, sold as pcs -> reqQty * packSize pcs
     */
    public static function direction(?string $reqUnit, ?string $offerUnit): string
    {
        $r = strtolower(self::baseUnitName($reqUnit));
        $o = strtolower(self::baseUnitName($offerUnit));
        if ($o === '') {
            $o = $r;
        }
        $rCont = self::isContainerUnit($r);
        $oCont = self::isContainerUnit($o);

        if ($r === $o) {
            return $oCont ? 'pack_same' : 'none';
        }
        if ($rCont && ! $oCont) {
            return 'pack_to_base';
        }

        return 'req_to_pack';
    }

    /**
     * Compute supplier order units (how many units of the supplier's Sold-As UOM to buy).
     */
    public static function computeOrderUnits(int $requestedQty, float $unitsPerPack, ?string $reqUnit = null, ?string $offerUnit = null): int
    {
        if ($requestedQty <= 0) {
            return 0;
        }
        $pack = max(0.01, $unitsPerPack);
        $dir = self::direction($reqUnit, $offerUnit);

        if ($dir === 'pack_to_base') {
            return max(1, (int) ceil($requestedQty * $pack));
        }
        if ($dir === 'pack_same' || $dir === 'none') {
            return $requestedQty;
        }

        return max(1, (int) ceil($requestedQty / $pack));
    }

    /**
     * Format a unit label with pack-size disclosure whenever it's a container with > 1 inner units.
     * Example: formatUnit('box', 10, 'pcs') => "box (10 pcs/box)"
     */
    public static function formatUnit(?string $unit, ?float $unitsPerPack, ?string $baseUnit = 'pcs'): string
    {
        $raw = trim((string) ($unit ?? ''));
        if ($raw === '') {
            return '';
        }
        // Already formatted with pack info
        if (preg_match('/\(\s*\d+(?:\.\d+)?\s+[a-zA-Z]+\s*\/\s*[^)]+\)/', $raw)) {
            return $raw;
        }
        $bare = self::baseUnitName($raw);
        $pack = (float) ($unitsPerPack ?? 1);
        if ($pack <= 1.0001) {
            return $bare;
        }
        $base = trim((string) ($baseUnit ?? ''));
        if ($base === '' || strtolower($base) === strtolower($bare)) {
            $base = 'pcs';
        }
        $packStr = rtrim(rtrim(number_format($pack, 2, '.', ''), '0'), '.');

        return $bare.' ('.$packStr.' '.$base.'/'.$bare.')';
    }

    /**
     * Extract integer unpack multiplier for Add-to-Inventory from stored pack column or formatted unit label.
     */
    public static function extractPackSize(?string $unitLabel, ?float $storedPackSize = null): int
    {
        if ($storedPackSize !== null && $storedPackSize > 1.0001) {
            return max(1, (int) round($storedPackSize));
        }
        $raw = trim((string) ($unitLabel ?? ''));
        if ($raw !== '' && preg_match('/\(\s*(\d+(?:\.\d+)?)\s+[a-zA-Z]+\s*\/\s*[^)]+\)/', $raw, $m)) {
            $parsed = (float) $m[1];
            if ($parsed > 1.0001) {
                return max(1, (int) round($parsed));
            }
        }

        return 1;
    }
}

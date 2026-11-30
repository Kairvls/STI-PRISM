<script>
    window.equipmentAssetTags = (function () {
        const used = new Set(
            (@json(($usedAssetTags ?? collect())->values()->all()))
                .map((tag) => String(tag || '').trim().toLowerCase())
                .filter(Boolean)
        );

        const reserved = new Set();

        const CATEGORY_CODES = [
            [/audio\s*visual|audiovisual|\bav\b/i, 'AVE'],
            [/computer|\bict\b|\bit\s+equip/i, 'CEQ'],
            [/furniture|fixture/i, 'FAF'],
            [/office/i, 'OEQ'],
            [/laboratory|\blab\b/i, 'LBE'],
            [/kitchen|culinary|appliance/i, 'KEQ'],
            [/electrical|power/i, 'EEQ'],
            [/air\s*condition|hvac|cooling/i, 'ACE'],
            [/network|communic|telecom/i, 'NEQ'],
            [/security|cctv|safety/i, 'SEQ'],
            [/maintenance|tool/i, 'MNT'],
            [/clean|janitor/i, 'CLN'],
            [/sport|athlet|gym/i, 'SPE'],
            [/medical|clinic|health/i, 'MED'],
            [/library|book/i, 'LIB'],
            [/music|instrument/i, 'MUS'],
            [/vehicle|transport/i, 'VEH'],
            [/consumable|suppl/i, 'SUP'],
        ];

        const STOP_WORDS = new Set(['AND', 'OF', 'THE', 'FOR', 'IN', 'TO', 'WITH', 'A', 'AN']);

        function part(value, fallback) {
            return String(value || '')
                .toUpperCase()
                .replace(/[^A-Z0-9]+/g, '')
                || fallback;
        }

        function categoryCode(categoryName) {
            const raw = String(categoryName || '').trim();
            if (!raw) return 'EQP';

            for (const [pattern, code] of CATEGORY_CODES) {
                if (pattern.test(raw)) {
                    return code;
                }
            }

            const words = raw
                .toUpperCase()
                .replace(/[^A-Z0-9\s]+/g, ' ')
                .split(/\s+/)
                .filter((w) => w && !STOP_WORDS.has(w));

            if (words.length >= 3) {
                return (words[0][0] + words[1][0] + words[2][0]).slice(0, 3);
            }
            if (words.length === 2) {
                return (words[0].slice(0, 2) + words[1][0]).slice(0, 3);
            }
            if (words.length === 1) {
                return words[0].slice(0, 3).padEnd(2, 'X');
            }

            return 'EQP';
        }

        function equipmentNamePart(equipmentName) {
            const stripped = String(equipmentName || '')
                .replace(/\s*\([^)]*\)\s*/g, ' ')
                .trim();
            return part(stripped || equipmentName, 'EQP');
        }

        function prefix(categoryName, equipmentName) {
            const code = categoryCode(categoryName || equipmentName);
            const eq = equipmentNamePart(equipmentName);
            return `${code}-${eq}-`;
        }

        function formatTag(tagPrefix, sequence) {
            return `${tagPrefix}${String(sequence).padStart(5, '0')}`;
        }

        function isTaken(tag) {
            const key = String(tag || '').trim().toLowerCase();
            return !key || used.has(key) || reserved.has(key);
        }

        function maxSequenceForPrefix(tagPrefix) {
            const normalizedPrefix = String(tagPrefix || '').toLowerCase();
            let max = 0;

            const scan = (tag) => {
                const value = String(tag || '').trim();
                if (!value.toLowerCase().startsWith(normalizedPrefix)) {
                    return;
                }
                const suffix = value.slice(tagPrefix.length);
                const match = suffix.match(/^(\d+)/);
                if (match) {
                    max = Math.max(max, Number(match[1]) || 0);
                }
            };

            used.forEach(scan);
            reserved.forEach(scan);

            return max;
        }

        function nextSequence(tagPrefix) {
            let sequence = maxSequenceForPrefix(tagPrefix) + 1;
            while (isTaken(formatTag(tagPrefix, sequence))) {
                sequence += 1;
            }
            return sequence;
        }

        function generateByCategory(categoryName, equipmentName, count = 1) {
            let eqName = equipmentName;
            let qtyArg = count;
            if (typeof equipmentName === 'number') {
                qtyArg = equipmentName;
                eqName = categoryName;
            }
            const qty = Math.min(200, Math.max(1, Number(qtyArg) || 1));
            const tagPrefix = prefix(categoryName, eqName);
            const tags = [];
            let sequence = nextSequence(tagPrefix);

            for (let i = 0; i < qty; i += 1) {
                while (isTaken(formatTag(tagPrefix, sequence))) {
                    sequence += 1;
                }
                const tag = formatTag(tagPrefix, sequence);
                tags.push(tag);
                reserved.add(tag.toLowerCase());
                sequence += 1;
            }

            return tags;
        }

        function generate(firstArg, secondArg, count = 1) {
            if (typeof secondArg === 'number') {
                return generateByCategory(firstArg, firstArg, secondArg);
            }
            return generateByCategory(firstArg, secondArg || firstArg, count);
        }

        function release(tags) {
            (tags || []).forEach((tag) => {
                const key = String(tag || '').trim().toLowerCase();
                if (key) {
                    reserved.delete(key);
                }
            });
        }

        function register(tags) {
            (tags || []).forEach((tag) => {
                const key = String(tag || '').trim().toLowerCase();
                if (key) {
                    used.add(key);
                }
            });
        }

        function resetReserved() {
            reserved.clear();
        }

        return {
            part,
            categoryCode,
            prefix,
            formatTag,
            generate,
            generateByCategory,
            register,
            release,
            resetReserved,
            isTaken,
        };
    })();
</script>

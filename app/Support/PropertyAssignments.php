<?php

namespace App\Support;

use App\Models\PropertyAssignment;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

class PropertyAssignments
{
    public const RETURN_CONDITIONS = ['Good', 'Damaged'];

    public const OFFICE_ROOM_TYPES = ['Office', 'Faculty Room', 'Library', 'School Clinic'];

    public const PEOPLE_FILTERS = [
        'all' => 'Everyone',
        'holding' => 'Holding property',
        'none' => 'No property',
        'inactive' => 'Inactive',
    ];

    /**
     * The module runs under /maintenance/property-assignments and /admin/property-assignments;
     * links stay in the portal the user is browsing.
     */
    public static function route(string $name, mixed $parameters = []): string
    {
        return route((self::inAdminPortal() ? 'admin.' : 'maintenance.').'property-assignments.'.$name, $parameters);
    }

    public static function url(string $path = ''): string
    {
        return url((self::inAdminPortal() ? '/admin' : '/maintenance').'/property-assignments'.$path);
    }

    private static function inAdminPortal(): bool
    {
        return request()->is('admin/*');
    }

    public static function tableReady(): bool
    {
        return Schema::hasTable('property_assignments_table')
            && Schema::hasTable('custodians_table')
            && Schema::hasColumn('property_assignments_table', 'assignment_custodian_id');
    }

    /**
     * People who currently hold equipment, for the administrator dashboard modal.
     *
     * @return array{href: string, total: int, people: list<array<string, mixed>>}
     */
    public static function dashboardPreview(): array
    {
        $href = route('admin.property-assignments.index');
        $empty = ['href' => $href, 'total' => 0, 'people' => []];
        if (! self::tableReady()) {
            return $empty;
        }

        $columns = [
            'person.custodian_id',
            'person.custodian_full_name',
            'person.custodian_position',
            'e.equipment_name',
        ];
        if (Schema::hasTable('rooms_table') && Schema::hasColumn('equipment_table', 'equipment_room_id')) {
            $columns[] = 'room.room_name';
        }
        foreach (EquipmentIdentity::columns() as $column) {
            $columns[] = 'e.'.substr($column, strlen('equipment_table.'));
        }

        $query = DB::table('property_assignments_table as pa')
            ->join('equipment_table as e', 'e.equipment_id', '=', 'pa.assignment_equipment_id')
            ->join('custodians_table as person', 'person.custodian_id', '=', 'pa.assignment_custodian_id')
            ->where('pa.assignment_status', PropertyAssignment::STATUS_ACTIVE)
            ->orderBy('person.custodian_full_name')
            ->orderBy('e.equipment_name');

        if (in_array('room.room_name', $columns, true)) {
            $query->leftJoin('rooms_table as room', 'room.room_id', '=', 'e.equipment_room_id');
        }

        $people = [];
        foreach ($query->get(array_values(array_unique($columns))) as $row) {
            $id = (int) $row->custodian_id;
            if (! isset($people[$id])) {
                $people[$id] = [
                    'name' => trim((string) ($row->custodian_full_name ?? '')) ?: 'Person',
                    'meta' => trim((string) ($row->custodian_position ?? '')),
                    'href' => route('admin.property-assignments.person', $id),
                    'items' => [],
                ];
            }
            $people[$id]['items'][] = [
                'equipment_id' => (int) ($row->equipment_id ?? 0),
                'name' => trim((string) ($row->equipment_name ?? '')) ?: 'Equipment',
                'identity' => EquipmentIdentity::label($row) ?: 'No asset tag / serial',
                'room' => isset($row->room_name) ? trim((string) $row->room_name) : '',
            ];
        }

        $setsByEquipment = self::computerSetsForEquipment(
            collect($people)->flatMap(fn (array $person) => collect($person['items'])->pluck('equipment_id'))->filter()->unique()->all()
        );

        foreach ($people as &$person) {
            $grouped = [];
            $loose = [];
            foreach ($person['items'] as $item) {
                $set = $setsByEquipment[(int) ($item['equipment_id'] ?? 0)] ?? null;
                if ($set === null) {
                    $loose[] = $item;
                    continue;
                }
                $setId = (int) $set['id'];
                if (! isset($grouped[$setId])) {
                    $grouped[$setId] = [
                        'set' => true,
                        'name' => $set['tag'] !== '' ? $set['tag'] : ('Set '.$setId),
                        'identity' => $set['name'],
                        'room' => '',
                        'members' => [],
                    ];
                }
                $grouped[$setId]['members'][] = $item;
            }
            $person['count'] = count($person['items']);
            $person['items'] = array_values([...$grouped, ...$loose]);
        }
        unset($person);

        $list = array_values($people);

        return [
            'href' => $href,
            'total' => count($list),
            'people' => $list,
        ];
    }

    /**
     * @param  list<int>  $equipmentIds
     * @return array<int, array{id: int, tag: string, name: string}>
     */
    private static function computerSetsForEquipment(array $equipmentIds): array
    {
        if ($equipmentIds === [] || ! ComputerSets::tablesReady()) {
            return [];
        }

        $rows = DB::table('computer_set_members_table as m')
            ->join('computer_sets_table as cs', 'cs.computer_set_id', '=', 'm.computer_set_id')
            ->whereIn('m.equipment_id', $equipmentIds)
            ->where('cs.computer_set_status', ComputerSets::STATUS_ACTIVE)
            ->get([
                'm.equipment_id',
                'cs.computer_set_id',
                'cs.computer_set_tag',
                'cs.computer_set_name',
            ]);

        $map = [];
        foreach ($rows as $row) {
            $map[(int) $row->equipment_id] = [
                'id' => (int) $row->computer_set_id,
                'tag' => trim((string) ($row->computer_set_tag ?? '')),
                'name' => trim((string) ($row->computer_set_name ?? '')),
            ];
        }

        return $map;
    }

    /**
     * @return array{active: int, custodians: int, offices: int, unassigned: int, people: int}
     */
    public static function stats(): array
    {
        if (! self::tableReady()) {
            return ['active' => 0, 'custodians' => 0, 'offices' => 0, 'unassigned' => 0, 'people' => 0];
        }

        $active = DB::table('property_assignments_table as pa')
            ->join('equipment_table as e', 'e.equipment_id', '=', 'pa.assignment_equipment_id')
            ->where('pa.assignment_status', PropertyAssignment::STATUS_ACTIVE);

        $unassigned = DB::table('equipment_table as e')
            ->join('rooms_table as room', 'room.room_id', '=', 'e.equipment_room_id')
            ->whereIn('room.room_type', self::OFFICE_ROOM_TYPES);
        self::scopeUnassigned($unassigned);

        return [
            'active' => (clone $active)->count(),
            'custodians' => (clone $active)->distinct()->count('pa.assignment_custodian_id'),
            'offices' => (clone $active)->distinct()->count('e.equipment_room_id'),
            'unassigned' => $unassigned->count(),
            'people' => DB::table('custodians_table')->where('custodian_status', '!=', 'Inactive')->count(),
        ];
    }

    /**
     * The people directory with each person's active item count.
     */
    public static function peopleSummary(string $search = '', string $filter = 'all', ?int $departmentId = null, int $perPage = 8)
    {
        $departmentsReady = Departments::tableReady();

        $active = DB::table('property_assignments_table as pa')
            ->join('equipment_table as e', 'e.equipment_id', '=', 'pa.assignment_equipment_id')
            ->leftJoin('rooms_table as room', 'room.room_id', '=', 'e.equipment_room_id')
            ->where('pa.assignment_status', PropertyAssignment::STATUS_ACTIVE)
            ->groupBy('pa.assignment_custodian_id')
            ->select(
                'pa.assignment_custodian_id',
                DB::raw('COUNT(*) as active_count'),
                DB::raw('MAX(pa.assignment_issued_at) as last_issued_at'),
                DB::raw("GROUP_CONCAT(DISTINCT room.room_name ORDER BY room.room_name SEPARATOR ', ') as room_names"),
                // id^^name^^asset^^serial — uniqueness + deep-link for multi-item hover tooltips
                DB::raw("GROUP_CONCAT(CONCAT(
                    e.equipment_id,
                    '^^',
                    COALESCE(e.equipment_name, ''),
                    '^^',
                    COALESCE(e.equipment_asset_tag, ''),
                    '^^',
                    COALESCE(e.equipment_serial_number, '')
                ) ORDER BY e.equipment_name SEPARATOR '||') as equipment_names")
            );

        $personsReady = Persons::tableReady() && Schema::hasColumn('custodians_table', 'person_id');

        $query = Custodians::withDepartment(DB::table('custodians_table as person'))
            ->leftJoinSub($active, 'a', 'a.assignment_custodian_id', '=', 'person.custodian_id')
            ->leftJoin('rooms_table as home', 'home.room_id', '=', 'person.custodian_room_id')
            ->when($personsReady, function ($query) {
                $query->leftJoin('persons_table as campus', 'campus.person_id', '=', 'person.person_id');
                if (Departments::tableReady()) {
                    $query->leftJoin('departments_table as campus_dept', 'campus_dept.department_id', '=', 'campus.person_department_id');
                }
            })
            ->when($search !== '', function ($query) use ($search, $departmentsReady, $personsReady) {
                $query->where(function ($q) use ($search, $departmentsReady, $personsReady) {
                    $q->where('person.custodian_full_name', 'like', "%{$search}%")
                        ->orWhere('person.custodian_employee_id', 'like', "%{$search}%")
                        ->orWhere('person.custodian_position', 'like', "%{$search}%");
                    if ($departmentsReady) {
                        $q->orWhere('dept.department_name', 'like', "%{$search}%");
                    }
                    if ($personsReady) {
                        $q->orWhere('campus.person_full_name', 'like', "%{$search}%")
                            ->orWhere('campus.person_employee_id', 'like', "%{$search}%");
                        if ($departmentsReady) {
                            $q->orWhere('campus_dept.department_name', 'like', "%{$search}%");
                        }
                    }
                });
            })
            ->when($departmentId && $departmentsReady, function ($query) use ($departmentId, $personsReady) {
                $query->where(function ($q) use ($departmentId, $personsReady) {
                    $q->where('person.custodian_department_id', $departmentId);
                    if ($personsReady) {
                        $q->orWhere('campus.person_department_id', $departmentId);
                    }
                });
            });

        match ($filter) {
            'holding' => $query->whereNotNull('a.active_count'),
            'none' => $query->whereNull('a.active_count')->where('person.custodian_status', '!=', 'Inactive'),
            'inactive' => $query->where('person.custodian_status', 'Inactive'),
            default => $query->where(function ($q) {
                $q->where('person.custodian_status', '!=', 'Inactive')->orWhereNotNull('a.active_count');
            }),
        };

        $departmentSelect = $personsReady && $departmentsReady
            ? DB::raw('COALESCE(campus_dept.department_name, dept.department_name) as custodian_department')
            : Custodians::departmentNameColumn();

        return $query
            ->orderByDesc('active_count')
            ->orderBy('person.custodian_full_name')
            ->select(
                'person.*',
                $departmentSelect,
                'home.room_name as home_room_name',
                DB::raw('COALESCE(a.active_count, 0) as active_count'),
                'a.last_issued_at',
                'a.room_names',
                'a.equipment_names'
            )
            ->paginate($perPage)
            ->withQueryString();
    }

    /**
     * Office-type rooms plus any room that holds assigned property.
     */
    public static function roomsSummary(string $search = '', int $perPage = 8)
    {
        $assigned = DB::table('property_assignments_table as pa')
            ->join('equipment_table as e', 'e.equipment_id', '=', 'pa.assignment_equipment_id')
            ->where('pa.assignment_status', PropertyAssignment::STATUS_ACTIVE)
            ->groupBy('e.equipment_room_id')
            ->select(
                'e.equipment_room_id as room_id',
                DB::raw('COUNT(*) as assigned_count'),
                DB::raw('COUNT(DISTINCT pa.assignment_custodian_id) as custodian_count')
            );

        $unassigned = DB::table('equipment_table as e')
            ->groupBy('e.equipment_room_id')
            ->select('e.equipment_room_id as room_id', DB::raw('COUNT(*) as unassigned_count'));
        self::scopeUnassigned($unassigned);

        return DB::table('rooms_table as room')
            ->leftJoin('floors_table as f', 'f.floor_id', '=', 'room.room_floor_id')
            ->leftJoin('buildings_table as b', 'b.building_id', '=', 'f.floor_building_id')
            ->leftJoinSub($assigned, 'a', 'a.room_id', '=', 'room.room_id')
            ->leftJoinSub($unassigned, 'u', 'u.room_id', '=', 'room.room_id')
            ->when(
                Schema::hasColumn('rooms_table', 'room_is_archived'),
                fn ($query) => $query->where('room.room_is_archived', false)
            )
            ->where(function ($query) {
                $query->whereNotNull('a.assigned_count')
                    ->orWhereIn('room.room_type', self::OFFICE_ROOM_TYPES);
            })
            ->when($search !== '', fn ($query) => $query->where('room.room_name', 'like', "%{$search}%"))
            ->orderByDesc(DB::raw('COALESCE(a.assigned_count, 0)'))
            ->orderBy('room.room_name')
            ->select(
                'room.room_id',
                'room.room_name',
                'room.room_type',
                'f.floor_level',
                'b.building_name',
                DB::raw('COALESCE(a.assigned_count, 0) as assigned_count'),
                DB::raw('COALESCE(a.custodian_count, 0) as custodian_count'),
                DB::raw('COALESCE(u.unassigned_count, 0) as unassigned_count')
            )
            ->paginate($perPage)
            ->withQueryString();
    }

    public static function activeForCustodian(int $custodianId): Collection
    {
        if (! self::tableReady()) {
            return collect();
        }

        $items = self::itemQuery()
            ->where('pa.assignment_custodian_id', $custodianId)
            ->where('pa.assignment_status', PropertyAssignment::STATUS_ACTIVE)
            ->orderBy('current_room.room_name')
            ->orderBy('e.equipment_name')
            ->get();

        $membership = ComputerSets::membershipMapForEquipmentIds(
            $items->pluck('equipment_id')->map(fn ($id) => (int) $id)->all()
        );

        return $items->map(function ($row) use ($membership) {
            $set = $membership[(int) $row->equipment_id] ?? null;
            $row->computer_set_id = $set->computer_set_id ?? null;
            $row->computer_set_tag = $set->computer_set_tag ?? null;
            $row->computer_set_name = $set->computer_set_name ?? null;
            $row->computer_set_member_role = $set->member_role ?? null;
            $row->computer_set_room_id = isset($set->computer_set_room_id) ? (int) $set->computer_set_room_id : null;
            $row->computer_set_room_name = $set->computer_set_room_name ?? null;
            $row->computer_set_member_deployed = ! empty($set->is_deployed);

            return $row;
        })->values();
    }

    public static function pastForCustodian(int $custodianId, int $limit = 50): Collection
    {
        if (! self::tableReady()) {
            return collect();
        }

        return self::itemQuery()
            ->where('pa.assignment_custodian_id', $custodianId)
            ->where('pa.assignment_status', '!=', PropertyAssignment::STATUS_ACTIVE)
            ->orderByDesc('pa.assignment_returned_at')
            ->limit($limit)
            ->get();
    }

    public static function activeForRoom(int $roomId): Collection
    {
        if (! self::tableReady()) {
            return collect();
        }

        return self::itemQuery()
            ->where('e.equipment_room_id', $roomId)
            ->where('pa.assignment_status', PropertyAssignment::STATUS_ACTIVE)
            ->orderBy('person.custodian_full_name')
            ->orderBy('e.equipment_name')
            ->get();
    }

    public static function unassignedForRoom(int $roomId): Collection
    {
        if (! self::tableReady()) {
            return collect();
        }

        $query = DB::table('equipment_table as e')
            ->leftJoin('equipment_categories_table as c', 'c.equipment_category_id', '=', 'e.equipment_category_id')
            ->where('e.equipment_room_id', $roomId)
            ->orderBy('e.equipment_name')
            ->select(
                'e.equipment_id',
                'e.equipment_name',
                'e.equipment_asset_tag',
                'e.equipment_serial_number',
                'e.equipment_brand_name',
                'e.equipment_model',
                'e.equipment_condition_status',
                'c.equipment_category_name'
            );
        self::scopeUnassigned($query);

        return $query->get();
    }

    /**
     * Individually tracked, in-service items with no active custodian.
     */
    private static function scopeUnassigned($query): void
    {
        $query->where(function ($q) {
            $q->where('e.equipment_tracking_mode', 'Individual')
                ->orWhere('e.equipment_quantity', 1);
        })
            ->where(function ($q) {
                $q->whereNull('e.equipment_inventory_status')
                    ->orWhereNotIn('e.equipment_inventory_status', ['Disposed', 'Borrowed']);
            })
            ->where(function ($q) {
                $q->whereNull('e.equipment_condition_status')
                    ->orWhere('e.equipment_condition_status', '!=', 'Disposed');
            })
            ->whereNotExists(function ($sub) {
                $sub->from('property_assignments_table as open_pa')
                    ->whereColumn('open_pa.assignment_equipment_id', 'e.equipment_id')
                    ->where('open_pa.assignment_status', PropertyAssignment::STATUS_ACTIVE);
            });
    }

    private static function itemQuery()
    {
        return DB::table('property_assignments_table as pa')
            ->join('equipment_table as e', 'e.equipment_id', '=', 'pa.assignment_equipment_id')
            ->leftJoin('equipment_categories_table as c', 'c.equipment_category_id', '=', 'e.equipment_category_id')
            ->leftJoin('rooms_table as current_room', 'current_room.room_id', '=', 'e.equipment_room_id')
            ->leftJoin('workstation_slots_table as slot', 'slot.workstation_slot_id', '=', 'e.workstation_slot_id')
            ->leftJoin('custodians_table as person', 'person.custodian_id', '=', 'pa.assignment_custodian_id')
            ->leftJoin('users_table as issuer', 'issuer.user_id', '=', 'pa.assignment_issued_by')
            ->select(
                'pa.*',
                'e.equipment_id',
                'e.equipment_name',
                'e.equipment_asset_tag',
                'e.equipment_serial_number',
                'e.equipment_brand_name',
                'e.equipment_model',
                'e.equipment_condition_status',
                'e.equipment_inventory_status',
                'e.equipment_tracking_mode',
                'c.equipment_category_name',
                'current_room.room_id as current_room_id',
                'current_room.room_name as current_room_name',
                'slot.workstation_slot_label',
                'person.custodian_full_name',
                'person.custodian_employee_id',
                'person.custodian_position',
                'issuer.user_full_name as issued_by_name'
            );
    }

    public static function current(int $equipmentId): ?object
    {
        if (! self::tableReady()) {
            return null;
        }

        return self::baseQuery()
            ->where('pa.assignment_equipment_id', $equipmentId)
            ->where('pa.assignment_status', PropertyAssignment::STATUS_ACTIVE)
            ->orderByDesc('pa.assignment_issued_at')
            ->first();
    }

    /**
     * Current custodian per equipment id, shaped for the room layout.
     *
     * @param  array<int>  $equipmentIds
     * @return array<int, array{assignment_id: int, custodian_id: int, name: ?string, employee_id: ?string, position: ?string, document_no: ?string, since: ?string, person_url: string}>
     */
    public static function activeByEquipment(array $equipmentIds): array
    {
        $equipmentIds = array_values(array_unique(array_filter(array_map('intval', $equipmentIds))));
        if ($equipmentIds === [] || ! self::tableReady()) {
            return [];
        }

        $custodians = [];
        foreach (array_chunk($equipmentIds, 500) as $chunk) {
            DB::table('property_assignments_table as pa')
                ->leftJoin('custodians_table as person', 'person.custodian_id', '=', 'pa.assignment_custodian_id')
                ->whereIn('pa.assignment_equipment_id', $chunk)
                ->where('pa.assignment_status', PropertyAssignment::STATUS_ACTIVE)
                ->get([
                    'pa.assignment_id',
                    'pa.assignment_equipment_id',
                    'pa.assignment_custodian_id',
                    'pa.assignment_document_no',
                    'pa.assignment_issued_at',
                    'person.custodian_full_name',
                    'person.custodian_employee_id',
                    'person.custodian_position',
                ])
                ->each(function ($row) use (&$custodians) {
                    $custodians[(int) $row->assignment_equipment_id] = [
                        'assignment_id' => (int) $row->assignment_id,
                        'custodian_id' => (int) $row->assignment_custodian_id,
                        'name' => $row->custodian_full_name,
                        'employee_id' => $row->custodian_employee_id,
                        'position' => $row->custodian_position,
                        'document_no' => $row->assignment_document_no,
                        'since' => $row->assignment_issued_at,
                        'person_url' => self::url('/people/'.$row->assignment_custodian_id),
                    ];
                });
        }

        return $custodians;
    }

    /**
     * Per-room counts for the 3D building view. Unassigned items only count in
     * office-type rooms or rooms that already have custodians, so lecture rooms
     * full of shared equipment stay quiet.
     *
     * @param  array<int>  $roomIds
     * @return array<int, array{assigned: int, custodians: int, unassigned: int}>
     */
    public static function roomSummaries(array $roomIds): array
    {
        $roomIds = array_values(array_unique(array_filter(array_map('intval', $roomIds))));
        if ($roomIds === [] || ! self::tableReady()) {
            return [];
        }

        $assigned = DB::table('property_assignments_table as pa')
            ->join('equipment_table as e', 'e.equipment_id', '=', 'pa.assignment_equipment_id')
            ->where('pa.assignment_status', PropertyAssignment::STATUS_ACTIVE)
            ->whereIn('e.equipment_room_id', $roomIds)
            ->groupBy('e.equipment_room_id')
            ->get([
                'e.equipment_room_id as room_id',
                DB::raw('COUNT(*) as assigned_count'),
                DB::raw('COUNT(DISTINCT pa.assignment_custodian_id) as custodian_count'),
            ])
            ->keyBy('room_id');

        $unassignedQuery = DB::table('equipment_table as e')
            ->whereIn('e.equipment_room_id', $roomIds)
            ->groupBy('e.equipment_room_id')
            ->select('e.equipment_room_id as room_id', DB::raw('COUNT(*) as unassigned_count'));
        self::scopeUnassigned($unassignedQuery);
        $unassigned = $unassignedQuery->get()->keyBy('room_id');

        $officeRoomIds = DB::table('rooms_table')
            ->whereIn('room_id', $roomIds)
            ->whereIn('room_type', self::OFFICE_ROOM_TYPES)
            ->pluck('room_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $summaries = [];
        foreach ($roomIds as $roomId) {
            $assignedCount = (int) ($assigned[$roomId]->assigned_count ?? 0);
            $tracksPeople = $assignedCount > 0 || in_array($roomId, $officeRoomIds, true);
            if (! $tracksPeople) {
                continue;
            }

            $summaries[$roomId] = [
                'assigned' => $assignedCount,
                'custodians' => (int) ($assigned[$roomId]->custodian_count ?? 0),
                'unassigned' => (int) ($unassigned[$roomId]->unassigned_count ?? 0),
            ];
        }

        return $summaries;
    }

    /**
     * People holding property in the given rooms, for "find a person" in the 3D view.
     *
     * @param  array<int>  $roomIds
     * @return array<int, array{id: int, name: string, employeeId: ?string, itemCount: int, rooms: array<int, array{roomId: int, count: int}>}>
     */
    public static function custodianDirectory(array $roomIds): array
    {
        $roomIds = array_values(array_unique(array_filter(array_map('intval', $roomIds))));
        if ($roomIds === [] || ! self::tableReady()) {
            return [];
        }

        $rows = DB::table('property_assignments_table as pa')
            ->join('equipment_table as e', 'e.equipment_id', '=', 'pa.assignment_equipment_id')
            ->join('custodians_table as person', 'person.custodian_id', '=', 'pa.assignment_custodian_id')
            ->where('pa.assignment_status', PropertyAssignment::STATUS_ACTIVE)
            ->whereIn('e.equipment_room_id', $roomIds)
            ->groupBy('person.custodian_id', 'person.custodian_full_name', 'person.custodian_employee_id', 'e.equipment_room_id')
            ->orderBy('person.custodian_full_name')
            ->get([
                'person.custodian_id',
                'person.custodian_full_name',
                'person.custodian_employee_id',
                'e.equipment_room_id as room_id',
                DB::raw('COUNT(*) as item_count'),
            ]);

        $people = [];
        foreach ($rows as $row) {
            $id = (int) $row->custodian_id;
            $people[$id] ??= [
                'id' => $id,
                'name' => (string) $row->custodian_full_name,
                'employeeId' => $row->custodian_employee_id,
                'itemCount' => 0,
                'rooms' => [],
            ];
            $people[$id]['itemCount'] += (int) $row->item_count;
            $people[$id]['rooms'][] = ['roomId' => (int) $row->room_id, 'count' => (int) $row->item_count];
        }

        return array_values($people);
    }

    public static function inspectionColumnsReady(): bool
    {
        return self::tableReady()
            && Schema::hasColumn('semester_inspection_items_table', 'item_custodian_id')
            && Schema::hasColumn('semester_inspection_items_table', 'item_custodian_verified');
    }

    /**
     * SQL for the custodian of an inspection item: the live holder while the
     * item is pending, and the person recorded at inspection time afterwards.
     */
    public static function inspectionCustodianExpression(): string
    {
        return "CASE WHEN semester_inspection_items_table.item_status = 'Pending'"
            .' THEN live_pa.assignment_custodian_id'
            .' ELSE semester_inspection_items_table.item_custodian_id END';
    }

    /**
     * Adds custodian columns to a query over semester_inspection_items_table
     * (already joined to equipment_table).
     */
    public static function joinInspectionCustodian($query)
    {
        if (! self::inspectionColumnsReady()) {
            return $query->addSelect(
                DB::raw('NULL as custodian_id'),
                DB::raw('NULL as custodian_name'),
                DB::raw('NULL as custodian_employee_id'),
                DB::raw('NULL as custodian_verified_at')
            );
        }

        return self::joinInspectionCustodianTables($query)
            ->addSelect(
                'custodian.custodian_id as custodian_id',
                'custodian.custodian_full_name as custodian_name',
                'custodian.custodian_employee_id as custodian_employee_id',
                'live_pa.assignment_verified_at as custodian_verified_at'
            );
    }

    private static function joinInspectionCustodianTables($query)
    {
        return $query
            ->leftJoin('property_assignments_table as live_pa', function ($join) {
                $join->on('live_pa.assignment_equipment_id', '=', 'semester_inspection_items_table.item_equipment_id')
                    ->where('live_pa.assignment_status', PropertyAssignment::STATUS_ACTIVE);
            })
            ->leftJoin('custodians_table as custodian', function ($join) {
                $join->on(DB::raw(self::inspectionCustodianExpression()), '=', 'custodian.custodian_id');
            });
    }

    /**
     * Filter values: '' (everyone), 'assigned', 'unassigned', 'unconfirmed', or a custodian id.
     */
    public static function applyInspectionCustodianFilter($query, string $filter): void
    {
        if ($filter === '' || ! self::inspectionColumnsReady()) {
            return;
        }

        $expression = self::inspectionCustodianExpression();

        if ($filter === 'assigned') {
            $query->whereRaw("({$expression}) IS NOT NULL");
        } elseif ($filter === 'unassigned') {
            $query->whereRaw("({$expression}) IS NULL");
        } elseif ($filter === 'unconfirmed') {
            $query->where('semester_inspection_items_table.item_status', 'Inspected')
                ->where('semester_inspection_items_table.item_custodian_verified', false);
        } elseif (ctype_digit($filter)) {
            $query->whereRaw("({$expression}) = ?", [(int) $filter]);
        }
    }

    /**
     * People holding items in a campaign, for the custodian filter.
     */
    public static function inspectionCustodianOptions(int $campaignId): Collection
    {
        if (! self::inspectionColumnsReady()) {
            return collect();
        }

        return self::joinInspectionCustodianTables(DB::table('semester_inspection_items_table'))
            ->where('semester_inspection_items_table.item_campaign_id', $campaignId)
            ->whereNotNull('custodian.custodian_id')
            ->groupBy('custodian.custodian_id', 'custodian.custodian_full_name')
            ->orderBy('custodian.custodian_full_name')
            ->get([
                'custodian.custodian_id',
                'custodian.custodian_full_name',
                DB::raw('COUNT(*) as item_count'),
            ]);
    }

    /**
     * Stamps the custodian check made during a semester inspection.
     *
     * @param  bool|null  $verified  true = seen with the custodian, false = could not confirm, null = not checked
     * @return array{item_custodian_id: ?int, item_custodian_verified: ?bool}
     */
    public static function recordInspectionCheck(int $equipmentId, ?bool $verified): array
    {
        if (! self::inspectionColumnsReady()) {
            return [];
        }

        $assignment = DB::table('property_assignments_table')
            ->where('assignment_equipment_id', $equipmentId)
            ->where('assignment_status', PropertyAssignment::STATUS_ACTIVE)
            ->orderByDesc('assignment_issued_at')
            ->first(['assignment_id', 'assignment_custodian_id']);

        if (! $assignment) {
            return ['item_custodian_id' => null, 'item_custodian_verified' => null];
        }

        if ($verified === true) {
            DB::table('property_assignments_table')
                ->where('assignment_id', $assignment->assignment_id)
                ->update([
                    'assignment_verified_at' => now(),
                    'assignment_verified_by' => Auth::id(),
                    'assignment_updated_at' => now(),
                ]);
        }

        return [
            'item_custodian_id' => (int) $assignment->assignment_custodian_id,
            'item_custodian_verified' => $verified,
        ];
    }

    /**
     * Audit log suffix for a custodian check, e.g. " (custodian Juan Dela Cruz: confirmed)".
     */
    public static function inspectionCheckNote(array $check): string
    {
        $custodianId = $check['item_custodian_id'] ?? null;
        if (! $custodianId) {
            return '';
        }

        $name = DB::table('custodians_table')->where('custodian_id', $custodianId)->value('custodian_full_name') ?: 'custodian';
        $result = match ($check['item_custodian_verified'] ?? null) {
            true => 'confirmed',
            false => 'could not confirm',
            default => 'not checked',
        };

        return " (custodian {$name}: {$result})";
    }

    /**
     * Read-only list for the public report form: units held by this reporter
     * via property assignment (including computer-set members).
     *
     * Softer than the room picker filters: held units stay visible even when
     * Damaged / For Replacement so reporters can find what they already hold.
     */
    public static function reportableForEmployee(string $employeeId): Collection
    {
        if (! self::tableReady()) {
            return collect();
        }

        $custodianIds = Custodians::idsForEmployee($employeeId);
        if ($custodianIds === []) {
            return collect();
        }

        $query = DB::table('equipment_table')
            ->join('property_assignments_table as pa', 'pa.assignment_equipment_id', '=', 'equipment_table.equipment_id')
            ->join('rooms_table as room', 'room.room_id', '=', 'equipment_table.equipment_room_id')
            ->whereIn('pa.assignment_custodian_id', $custodianIds)
            ->where('pa.assignment_status', PropertyAssignment::STATUS_ACTIVE)
            ->where('room.room_type', '!=', RoomCategories::STORAGE_TYPE)
            ->where('equipment_table.equipment_inventory_status', '!=', 'Disposed');

        if (Schema::hasColumn('rooms_table', 'room_is_archived')) {
            $query->where('room.room_is_archived', false);
        }

        $select = [
            'equipment_table.equipment_id',
            'equipment_table.equipment_name',
            'equipment_table.equipment_inventory_status',
            'equipment_table.equipment_condition_status',
            'room.room_id',
            'room.room_name',
        ];
        foreach (['equipment_asset_tag', 'equipment_serial_number', 'equipment_category_id'] as $column) {
            if (Schema::hasColumn('equipment_table', $column)) {
                $select[] = 'equipment_table.'.$column;
            }
        }

        $rows = $query
            ->orderBy('room.room_name')
            ->orderBy('equipment_table.equipment_name')
            ->limit(50)
            ->get($select)
            ->unique('equipment_id')
            ->values();

        $membership = ComputerSets::membershipMapForEquipmentIds(
            $rows->pluck('equipment_id')->map(fn ($id) => (int) $id)->all()
        );

        $blockedIds = self::heldEquipmentBlockedByOpenReplacement(
            $rows->pluck('equipment_id')->map(fn ($id) => (int) $id)->all()
        );

        return $rows->map(function ($row) use ($membership, $blockedIds) {
            $equipmentId = (int) $row->equipment_id;
            $set = $membership[$equipmentId] ?? null;
            $row->computer_set_id = $set->computer_set_id ?? null;
            $row->computer_set_tag = $set->computer_set_tag ?? null;
            $row->computer_set_name = $set->computer_set_name ?? null;
            $row->computer_set_member_role = $set->member_role ?? null;
            $row->computer_set_room_id = isset($set->computer_set_room_id) ? (int) $set->computer_set_room_id : null;
            $row->computer_set_room_name = $set->computer_set_room_name ?? null;

            $isDeployed = ! empty($set->is_deployed ?? false);
            // Prefer the set's room when the unit travels with the set.
            if ($set && ! $isDeployed && (int) ($set->computer_set_room_id ?? 0) > 0) {
                $row->room_id = (int) $set->computer_set_room_id;
                if (! empty($set->computer_set_room_name)) {
                    $row->room_name = $set->computer_set_room_name;
                }
            }

            $inventory = (string) ($row->equipment_inventory_status ?? '');
            $isReplacementBlocked = $inventory === 'For Replacement'
                || $inventory === 'Replaced'
                || isset($blockedIds[$equipmentId]);
            $isOtherBlocked = in_array($inventory, ['Pending Disposal', 'Missing', 'Under Maintenance'], true);

            $row->can_report = ! $isReplacementBlocked && ! $isOtherBlocked;
            $row->report_block_reason = $row->can_report
                ? null
                : ($isReplacementBlocked
                    ? 'Already queued for replacement'
                    : ($inventory === 'Under Maintenance'
                        ? 'Currently under maintenance'
                        : 'Marked as '.$inventory));

            return $row;
        })->values();
    }

    /**
     * @param  list<int>  $equipmentIds
     * @return array<int, true>
     */
    private static function heldEquipmentBlockedByOpenReplacement(array $equipmentIds): array
    {
        if ($equipmentIds === []) {
            return [];
        }

        $blocked = DB::table('reports_table')
            ->whereIn('report_equipment_id', $equipmentIds)
            ->where('report_current_status', 'For Replacement')
            ->where('report_is_archived', false)
            ->pluck('report_equipment_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        if (ReportItems::tableExists()) {
            $blocked = array_merge($blocked, DB::table('report_items_table')
                ->join('reports_table', 'reports_table.report_id', '=', 'report_items_table.report_id')
                ->whereIn('report_items_table.report_item_equipment_id', $equipmentIds)
                ->where('report_items_table.report_item_status', 'For Replacement')
                ->where('reports_table.report_is_archived', false)
                ->pluck('report_items_table.report_item_equipment_id')
                ->map(fn ($id) => (int) $id)
                ->all());
        }

        $map = [];
        foreach ($blocked as $id) {
            $map[$id] = true;
        }

        return $map;
    }

    /**
     * Preferred report location for a verified employee: most common held-equipment
     * room first, then personal home room, else the department's linked office room.
     *
     * @param  Collection<int, object>|null  $heldEquipment
     * @return array{room_id:int,room_name:string}|null
     */
    public static function reporterDefaultRoom(string $employeeId, ?Collection $heldEquipment = null): ?array
    {
        $held = $heldEquipment ?? self::reportableForEmployee($employeeId);
        if ($held->isNotEmpty()) {
            $counts = [];
            $names = [];
            foreach ($held as $item) {
                $roomId = (int) ($item->room_id ?? 0);
                if ($roomId < 1) {
                    continue;
                }
                $counts[$roomId] = ($counts[$roomId] ?? 0) + 1;
                $names[$roomId] = (string) ($item->room_name ?? ('Room #'.$roomId));
            }
            if ($counts !== []) {
                arsort($counts);
                $roomId = (int) array_key_first($counts);

                return [
                    'room_id' => $roomId,
                    'room_name' => $names[$roomId] ?? ('Room #'.$roomId),
                ];
            }
        }

        $custodianId = Custodians::idForEmployee($employeeId);
        if ($custodianId) {
            $person = Custodians::find($custodianId);
            if ($person && (int) ($person->custodian_room_id ?? 0) > 0) {
                $name = trim((string) ($person->home_room_name ?? ''));
                if ($name === '') {
                    $name = (string) (DB::table('rooms_table')
                        ->where('room_id', (int) $person->custodian_room_id)
                        ->value('room_name') ?: '');
                }

                return [
                    'room_id' => (int) $person->custodian_room_id,
                    'room_name' => $name !== '' ? $name : ('Room #'.$person->custodian_room_id),
                ];
            }
        }

        if (Persons::tableReady()) {
            $campus = Persons::findByEmployeeId(Persons::normalizeEmployeeId($employeeId));
            $deptId = (int) ($campus->person_department_id ?? 0);
            if ($deptId > 0 && RoomDepartments::ready()) {
                $room = RoomDepartments::primaryForDepartment($deptId);
                if ($room) {
                    return [
                        'room_id' => (int) $room['id'],
                        'room_name' => (string) $room['name'],
                    ];
                }
            }
        }

        return null;
    }

    public static function history(int $equipmentId, int $limit = 20): Collection
    {
        if (! self::tableReady()) {
            return collect();
        }

        return self::baseQuery()
            ->where('pa.assignment_equipment_id', $equipmentId)
            ->orderByDesc('pa.assignment_issued_at')
            ->orderByDesc('pa.assignment_id')
            ->limit($limit)
            ->get();
    }

    /**
     * Reason the equipment cannot be issued to a person, or null when it can.
     */
    public static function blocker(object $equipment): ?string
    {
        if (! self::tableReady()) {
            return 'Property assignments are not set up yet. Run the database migrations first.';
        }

        $isIndividual = ($equipment->equipment_tracking_mode ?? null) === 'Individual'
            || (int) ($equipment->equipment_quantity ?? 0) === 1;
        if (! $isIndividual) {
            return 'Only individually tracked items (quantity of 1) can be assigned to a person. Bulk items stay assigned to the room.';
        }

        if (($equipment->equipment_inventory_status ?? null) === 'Disposed'
            || ($equipment->equipment_condition_status ?? null) === 'Disposed') {
            return 'Disposed equipment cannot be assigned.';
        }

        if (in_array((string) ($equipment->equipment_inventory_status ?? ''), ['Missing', 'Pending Disposal', 'For Replacement', 'Replaced', 'Under Maintenance'], true)
            || in_array((string) ($equipment->equipment_condition_status ?? ''), ['Condemned', 'Missing', 'Critical', 'Damaged', 'Defective', 'Under Maintenance'], true)) {
            return 'This item is marked '.($equipment->equipment_condition_status ?: $equipment->equipment_inventory_status).' and cannot be assigned.';
        }

        if (($equipment->equipment_inventory_status ?? null) === 'Borrowed'
            || ($equipment->equipment_inventory_status ?? null) === 'Ready for Pickup') {
            return 'This item is currently borrowed or reserved for pickup. Clear borrowing before assigning it.';
        }

        if (Schema::hasTable('borrowing_records_table') && ! empty($equipment->equipment_id)) {
            $activeBorrowStatus = DB::table('borrowing_records_table')
                ->where('borrowing_equipment_id', (int) $equipment->equipment_id)
                ->whereIn('borrowing_status', ['Ready for Pickup', 'Borrowed', 'Overdue'])
                ->value('borrowing_status');
            if ($activeBorrowStatus) {
                return 'This item has an active borrowing record ('.$activeBorrowStatus.'). Clear borrowing before assigning it.';
            }
        }

        if (empty($equipment->equipment_room_id)) {
            return 'Deploy this item to a room before assigning it to a person.';
        }

        $roomType = DB::table('rooms_table')
            ->where('room_id', $equipment->equipment_room_id)
            ->value('room_type');
        if (RoomCategories::isStorageType($roomType)) {
            return 'This item is still in storage. Deploy it to the person\'s room before assigning it.';
        }

        return null;
    }

    /**
     * Issue the equipment to a person. If someone already holds it, their
     * assignment is closed as Transferred in the same transaction.
     */
    public static function issue(int $equipmentId, int $custodianId, array $data = []): PropertyAssignment
    {
        return DB::transaction(function () use ($equipmentId, $custodianId, $data) {
            $equipment = DB::table('equipment_table')
                ->where('equipment_id', $equipmentId)
                ->lockForUpdate()
                ->first();

            if (! $equipment) {
                throw new RuntimeException('Equipment not found.');
            }

            if ($reason = self::blocker($equipment)) {
                throw new RuntimeException($reason);
            }

            $custodianActive = DB::table('custodians_table')
                ->where('custodian_id', $custodianId)
                ->where('custodian_status', Custodians::STATUS_ACTIVE)
                ->exists();
            if (! $custodianActive) {
                throw new RuntimeException('Choose an active person from the directory.');
            }

            $existing = PropertyAssignment::query()
                ->where('assignment_equipment_id', $equipmentId)
                ->active()
                ->lockForUpdate()
                ->get();

            if ($existing->contains('assignment_custodian_id', $custodianId)) {
                throw new RuntimeException('This item is already assigned to that person.');
            }

            $userId = Auth::id();
            $now = now();

            foreach ($existing as $previous) {
                $previous->update([
                    'assignment_status' => PropertyAssignment::STATUS_TRANSFERRED,
                    'assignment_returned_at' => $now,
                    'assignment_returned_by' => $userId,
                ]);
            }

            $assignment = PropertyAssignment::create([
                'assignment_equipment_id' => $equipmentId,
                'assignment_custodian_id' => $custodianId,
                'assignment_room_id' => $equipment->equipment_room_id,
                'assignment_slot_id' => $equipment->workstation_slot_id ?? null,
                'assignment_status' => PropertyAssignment::STATUS_ACTIVE,
                'assignment_document_no' => self::cleanText($data['document_no'] ?? null),
                'assignment_notes' => self::cleanText($data['notes'] ?? null),
                'assignment_issued_by' => $userId,
                'assignment_issued_at' => $now,
            ]);

            if ($assignment->assignment_document_no === null) {
                $assignment->update([
                    'assignment_document_no' => sprintf('PA-%s-%05d', $now->format('Y'), $assignment->assignment_id),
                ]);
            }

            Departments::syncEquipmentChargeFromHolder($equipmentId, $custodianId);

            return $assignment;
        });
    }

    /**
     * Issue several items to one person under a single document number.
     * All-or-nothing: if any item is blocked, nothing is issued.
     *
     * @param  array<int>  $equipmentIds
     * @return Collection<int, PropertyAssignment>
     */
    public static function issueMany(array $equipmentIds, int $custodianId, array $data = []): Collection
    {
        $equipmentIds = array_values(array_unique(array_filter(array_map('intval', $equipmentIds))));
        if ($equipmentIds === []) {
            throw new RuntimeException('Select at least one item to assign.');
        }

        return DB::transaction(function () use ($equipmentIds, $custodianId, $data) {
            $issued = collect();

            foreach ($equipmentIds as $equipmentId) {
                try {
                    $assignment = self::issue($equipmentId, $custodianId, $data);
                } catch (RuntimeException $e) {
                    $name = DB::table('equipment_table')->where('equipment_id', $equipmentId)->value('equipment_name')
                        ?: 'Item #'.$equipmentId;

                    throw new RuntimeException($name.': '.$e->getMessage());
                }

                if (blank($data['document_no'] ?? null)) {
                    $data['document_no'] = $assignment->assignment_document_no;
                }

                $issued->push($assignment);
            }

            return $issued;
        });
    }

    /**
     * Active computer sets that still have at least one member not held by this person.
     */
    public static function assignableComputerSets(int $custodianId, string $search = '', int $limit = 40): Collection
    {
        if (! self::tableReady() || ! ComputerSets::tablesReady()) {
            return collect();
        }

        $query = DB::table('computer_sets_table as cs')
            ->leftJoin('rooms_table as r', 'r.room_id', '=', 'cs.computer_set_room_id')
            ->leftJoin('floors_table as f', 'f.floor_id', '=', 'r.room_floor_id')
            ->join('computer_set_members_table as m', 'm.computer_set_id', '=', 'cs.computer_set_id')
            ->leftJoin('property_assignments_table as held', function ($join) use ($custodianId) {
                $join->on('held.assignment_equipment_id', '=', 'm.equipment_id')
                    ->where('held.assignment_custodian_id', $custodianId)
                    ->where('held.assignment_status', PropertyAssignment::STATUS_ACTIVE);
            })
            ->where('cs.computer_set_status', ComputerSets::STATUS_ACTIVE)
            ->groupBy(
                'cs.computer_set_id',
                'cs.computer_set_tag',
                'cs.computer_set_name',
                'cs.computer_set_placement_zone',
                'r.room_name',
                'f.floor_level'
            )
            ->havingRaw('COUNT(m.computer_set_member_id) > SUM(CASE WHEN held.assignment_id IS NULL THEN 0 ELSE 1 END)')
            ->select(
                'cs.computer_set_id',
                'cs.computer_set_tag',
                'cs.computer_set_name',
                'cs.computer_set_placement_zone',
                'r.room_name',
                'f.floor_level',
                DB::raw('COUNT(m.computer_set_member_id) as member_count'),
                DB::raw('SUM(CASE WHEN held.assignment_id IS NULL THEN 1 ELSE 0 END) as assignable_count')
            );

        $search = trim($search);
        if ($search !== '') {
            $like = '%'.$search.'%';
            $query->where(function ($q) use ($like) {
                $q->where('cs.computer_set_tag', 'like', $like)
                    ->orWhere('cs.computer_set_name', 'like', $like)
                    ->orWhere('cs.computer_set_placement_zone', 'like', $like)
                    ->orWhere('r.room_name', 'like', $like);
            });
        }

        // Natural name order so "Computer Set 10" follows 9, not 1.
        return $query->get()
            ->sort(function ($a, $b) {
                $room = strnatcasecmp((string) ($a->room_name ?? ''), (string) ($b->room_name ?? ''));
                if ($room !== 0) {
                    return $room;
                }

                $nameA = (string) ($a->computer_set_name ?: $a->computer_set_tag);
                $nameB = (string) ($b->computer_set_name ?: $b->computer_set_tag);
                $name = strnatcasecmp($nameA, $nameB);
                if ($name !== 0) {
                    return $name;
                }

                return strnatcasecmp((string) $a->computer_set_tag, (string) $b->computer_set_tag);
            })
            ->values()
            ->take($limit);
    }

    /**
     * Issue every member of a computer set to one person (skips items they already hold).
     * Reuses equipment-level assignments so audit / return stay per unit.
     *
     * @return Collection<int, PropertyAssignment>
     */
    public static function issueComputerSet(int $setId, int $custodianId, array $data = []): Collection
    {
        if (! ComputerSets::tablesReady()) {
            throw new RuntimeException('Computer sets are not set up yet. Run the database migrations first.');
        }

        $set = ComputerSets::find($setId);
        if (! $set || ($set->computer_set_status ?? null) !== ComputerSets::STATUS_ACTIVE) {
            throw new RuntimeException('Choose an active computer set.');
        }

        $memberIds = ComputerSets::members($setId)
            ->pluck('equipment_id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        if ($memberIds === []) {
            throw new RuntimeException('This computer set has no equipment to assign.');
        }

        $alreadyHeld = DB::table('property_assignments_table')
            ->where('assignment_custodian_id', $custodianId)
            ->where('assignment_status', PropertyAssignment::STATUS_ACTIVE)
            ->whereIn('assignment_equipment_id', $memberIds)
            ->pluck('assignment_equipment_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $toIssue = array_values(array_diff($memberIds, $alreadyHeld));
        if ($toIssue === []) {
            throw new RuntimeException('This person already holds every item in that computer set.');
        }

        $label = trim((string) ($set->computer_set_name ?: $set->computer_set_tag));
        if (blank($data['notes'] ?? null)) {
            $data['notes'] = 'Assigned as computer set '.$label.($set->computer_set_tag && $label !== $set->computer_set_tag ? ' ('.$set->computer_set_tag.')' : '');
        }

        return self::issueMany($toIssue, $custodianId, $data);
    }

    /**
     * Unassigned, in-service items a person could be given. Without a search or
     * room filter this shows office-type rooms, the person's home room, and
     * rooms the person already holds items in.
     */
    public static function assignableItems(int $custodianId, string $search = '', ?int $roomId = null, int $limit = 60): Collection
    {
        if (! self::tableReady()) {
            return collect();
        }

        $query = self::assignableItemsBase()
            ->leftJoin('equipment_categories_table as c', 'c.equipment_category_id', '=', 'e.equipment_category_id')
            ->orderBy('room.room_name')
            ->orderBy('e.equipment_name')
            ->limit($limit)
            ->select(
                'e.equipment_id',
                'e.equipment_name',
                'e.equipment_asset_tag',
                'e.equipment_serial_number',
                'e.equipment_brand_name',
                'e.equipment_model',
                'e.equipment_condition_status',
                'c.equipment_category_name',
                'room.room_id',
                'room.room_name',
                'room.room_type'
            );

        if ($roomId) {
            $query->where('room.room_id', $roomId);
        } elseif ($search === '') {
            $roomIds = DB::table('property_assignments_table as pa')
                ->join('equipment_table as held', 'held.equipment_id', '=', 'pa.assignment_equipment_id')
                ->where('pa.assignment_custodian_id', $custodianId)
                ->where('pa.assignment_status', PropertyAssignment::STATUS_ACTIVE)
                ->whereNotNull('held.equipment_room_id')
                ->distinct()
                ->pluck('held.equipment_room_id')
                ->all();

            $homeRoomId = DB::table('custodians_table')->where('custodian_id', $custodianId)->value('custodian_room_id');
            if ($homeRoomId) {
                $roomIds[] = $homeRoomId;
            }

            $query->where(function ($q) use ($roomIds) {
                $q->whereIn('room.room_type', self::OFFICE_ROOM_TYPES);
                if ($roomIds !== []) {
                    $q->orWhereIn('room.room_id', $roomIds);
                }
            });
        }

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('e.equipment_name', 'like', "%{$search}%")
                    ->orWhere('e.equipment_asset_tag', 'like', "%{$search}%")
                    ->orWhere('e.equipment_serial_number', 'like', "%{$search}%")
                    ->orWhere('room.room_name', 'like', "%{$search}%");
            });
        }

        return $query->get();
    }

    /**
     * Rooms that still have unassigned, assignable items, for the room filter.
     */
    public static function assignableRoomOptions(): Collection
    {
        if (! self::tableReady()) {
            return collect();
        }

        return self::assignableItemsBase()
            ->groupBy('room.room_id', 'room.room_name')
            ->orderBy('room.room_name')
            ->get(['room.room_id', 'room.room_name', DB::raw('COUNT(*) as item_count')]);
    }

    private static function assignableItemsBase()
    {
        $query = DB::table('equipment_table as e')
            ->join('rooms_table as room', 'room.room_id', '=', 'e.equipment_room_id')
            ->where(function ($q) {
                $q->whereNull('room.room_type')
                    ->orWhere('room.room_type', '!=', RoomCategories::STORAGE_TYPE);
            })
            ->when(
                Schema::hasColumn('rooms_table', 'room_is_archived'),
                fn ($q) => $q->where('room.room_is_archived', false)
            );
        self::scopeUnassigned($query);

        return $query;
    }

    public static function returnAssignment(int $assignmentId, string $condition, ?string $notes = null): PropertyAssignment
    {
        if (! in_array($condition, self::RETURN_CONDITIONS, true)) {
            throw new RuntimeException('Choose the condition the item was returned in.');
        }

        return DB::transaction(function () use ($assignmentId, $condition, $notes) {
            $assignment = PropertyAssignment::query()
                ->whereKey($assignmentId)
                ->lockForUpdate()
                ->first();

            if (! $assignment || $assignment->assignment_status !== PropertyAssignment::STATUS_ACTIVE) {
                throw new RuntimeException('This assignment is no longer active.');
            }

            $assignment->update([
                'assignment_status' => PropertyAssignment::STATUS_RETURNED,
                'assignment_returned_at' => now(),
                'assignment_returned_by' => Auth::id(),
                'assignment_return_condition' => $condition,
                'assignment_return_notes' => self::cleanText($notes),
            ]);

            $equipment = DB::table('equipment_table')
                ->where('equipment_id', $assignment->assignment_equipment_id)
                ->first(['equipment_condition_status']);

            if ($equipment && $condition === 'Damaged' && $equipment->equipment_condition_status !== 'Damaged') {
                DB::table('equipment_table')
                    ->where('equipment_id', $assignment->assignment_equipment_id)
                    ->update(['equipment_condition_status' => 'Damaged']);

                EquipmentConditionHistory::record(
                    (int) $assignment->assignment_equipment_id,
                    $equipment->equipment_condition_status,
                    'Damaged',
                    'Property return',
                    $assignment->assignment_return_notes
                );
            }

            return $assignment;
        });
    }

    private static function baseQuery()
    {
        return DB::table('property_assignments_table as pa')
            ->leftJoin('custodians_table as person', 'person.custodian_id', '=', 'pa.assignment_custodian_id')
            ->leftJoin('rooms_table as room', 'room.room_id', '=', 'pa.assignment_room_id')
            ->leftJoin('workstation_slots_table as slot', 'slot.workstation_slot_id', '=', 'pa.assignment_slot_id')
            ->leftJoin('users_table as issuer', 'issuer.user_id', '=', 'pa.assignment_issued_by')
            ->leftJoin('users_table as receiver', 'receiver.user_id', '=', 'pa.assignment_returned_by')
            ->select(
                'pa.*',
                'person.custodian_full_name',
                'person.custodian_employee_id',
                'person.custodian_position',
                'room.room_name',
                'slot.workstation_slot_label',
                'issuer.user_full_name as issued_by_name',
                'receiver.user_full_name as returned_by_name'
            );
    }

    private static function cleanText(?string $value): ?string
    {
        $value = trim((string) $value);

        return $value !== '' ? $value : null;
    }
}

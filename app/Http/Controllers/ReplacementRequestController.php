<?php

namespace App\Http\Controllers;

use App\Support\EquipmentTimeline;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use App\Support\PurchaserAttentionSummary;
use App\Support\ReplacementRequestBasket;
use App\Support\ReplacementRequestCode;
use App\Support\WorkflowNotifier;

class ReplacementRequestController extends Controller
{
    public function index(Request $request)
    {
        $archiveView = $request->query('view') === 'archive';

        $query = DB::table('procurement_requests_table')
            ->join('reports_table', 'procurement_requests_table.procurement_request_report_id', '=', 'reports_table.report_id')
            ->leftJoin('equipment_table', 'reports_table.report_equipment_id', '=', 'equipment_table.equipment_id')
            ->leftJoin('rooms_table', 'reports_table.report_room_id', '=', 'rooms_table.room_id')
            ->leftJoin(
                'reporters_table',
                'reports_table.report_reporter_employee_id',
                '=',
                'reporters_table.reporter_employee_id'
            )
            ->leftJoin('users_table as request_creator', 'procurement_requests_table.procurement_request_created_by', '=', 'request_creator.user_id')
            ->leftJoinSub(
                DB::table('requisition_issue_slip_table')
                    ->select('ris_procurement_request_id', DB::raw('MAX(ris_id) as ris_id'))
                    ->groupBy('ris_procurement_request_id'),
                'latest_ris',
                'procurement_requests_table.procurement_request_id',
                '=',
                'latest_ris.ris_procurement_request_id'
            )
            ->leftJoin(
                'requisition_issue_slip_table',
                'latest_ris.ris_id',
                '=',
                'requisition_issue_slip_table.ris_id'
            );

        $select = [
            'procurement_requests_table.*',
            'reports_table.report_id',
            'reports_table.report_unlisted_equipment_name',
            'reports_table.report_problem_description',
            'reports_table.report_suggested_issue',
            'reports_table.report_urgency_level',
            'reports_table.report_replacement_notes',
            'reports_table.report_replacement_image',
            'reports_table.report_uploaded_image',
            'reports_table.report_equipment_id',
            'reports_table.report_submitted_at',
            'equipment_table.equipment_name',
            'equipment_table.equipment_asset_tag',
            'rooms_table.room_name',
            'reporters_table.reporter_full_name',
            'reporters_table.reporter_employee_id',
            'reporters_table.reporter_contact_number',
            'request_creator.user_full_name as request_creator_name',
            'requisition_issue_slip_table.ris_id',
            'requisition_issue_slip_table.ris_form_number',
            'requisition_issue_slip_table.ris_status',
        ];

        if (Schema::hasTable('canvass_table') && Schema::hasColumn('canvass_table', 'canvass_procurement_request_id')) {
            $query
                ->leftJoinSub(
                    DB::table('canvass_table')
                        ->select('canvass_procurement_request_id', DB::raw('MAX(canvass_id) as canvass_id'))
                        ->whereNotNull('canvass_procurement_request_id')
                        ->groupBy('canvass_procurement_request_id'),
                    'latest_canvass',
                    'procurement_requests_table.procurement_request_id',
                    '=',
                    'latest_canvass.canvass_procurement_request_id'
                )
                ->leftJoin(
                    'canvass_table',
                    'latest_canvass.canvass_id',
                    '=',
                    'canvass_table.canvass_id'
                );
            $select[] = 'canvass_table.canvass_id';
            $select[] = 'canvass_table.canvass_number';
            $select[] = 'canvass_table.canvass_status';
        }

        $query->select($select);

        $recordId = max(0, (int) $request->query('record', 0));

        if ($recordId > 0) {
            $query->where('procurement_requests_table.procurement_request_id', $recordId);
            $request->query->remove('search');
            $request->query->remove('status');
        } elseif (!$archiveView) {
            $query->where('procurement_requests_table.procurement_request_is_archived', false);
        } else {
            $query->where('procurement_requests_table.procurement_request_is_archived', true);
        }

        if ($request->filled('search')) {
            $search = trim((string) $request->search);
            $requestIdFromCode = \App\Support\ReplacementRequestCode::parseSearch($search);
            $reportIdFromCode = \App\Support\ReportGrouping::parseTicketSearch($search);

            $query->where(function ($subQuery) use ($search, $requestIdFromCode, $reportIdFromCode) {
                $subQuery
                    ->where('procurement_requests_table.procurement_request_id', 'LIKE', '%' . $search . '%')
                    ->orWhere('reports_table.report_id', 'LIKE', '%' . $search . '%')
                    ->orWhere('equipment_table.equipment_name', 'LIKE', '%' . $search . '%')
                    ->orWhere('rooms_table.room_name', 'LIKE', '%' . $search . '%');

                if ($requestIdFromCode) {
                    $subQuery->orWhere('procurement_requests_table.procurement_request_id', $requestIdFromCode);
                }

                if ($reportIdFromCode) {
                    $subQuery->orWhere('reports_table.report_id', $reportIdFromCode);
                }

                if (\App\Support\ReplacementRequestBasket::tableExists()) {
                    $subQuery->orWhereExists(function ($exists) use ($search, $reportIdFromCode) {
                        $exists->select(DB::raw(1))
                            ->from('procurement_request_items_table as pri')
                            ->leftJoin('equipment_table as pri_eq', 'pri.equipment_id', '=', 'pri_eq.equipment_id')
                            ->leftJoin('reports_table as pri_r', 'pri.report_id', '=', 'pri_r.report_id')
                            ->leftJoin('rooms_table as pri_rooms', 'pri_r.report_room_id', '=', 'pri_rooms.room_id')
                            ->whereColumn(
                                'pri.procurement_request_id',
                                'procurement_requests_table.procurement_request_id'
                            )
                            ->where(function ($inner) use ($search, $reportIdFromCode) {
                                $inner
                                    ->where('pri_eq.equipment_name', 'LIKE', '%'.$search.'%')
                                    ->orWhere('pri.unlisted_equipment_name', 'LIKE', '%'.$search.'%')
                                    ->orWhere('pri_rooms.room_name', 'LIKE', '%'.$search.'%')
                                    ->orWhere('pri.report_id', 'LIKE', '%'.$search.'%');

                                if ($reportIdFromCode) {
                                    $inner->orWhere('pri.report_id', $reportIdFromCode);
                                }
                            });
                    });
                }
            });
        }

        $attentionFocus = $archiveView || $recordId > 0
            ? null
            : PurchaserAttentionSummary::focusFor($request, PurchaserAttentionSummary::FOCUS_REPLACEMENT_PENDING);
        if ($recordId > 0) {
            $attentionFocus = \App\Support\RecordFocus::make(
                \App\Support\ReplacementRequestCode::code((clone $query)->first() ?: $recordId),
                url('/purchaser/procurement/replacement-requests'),
                'replacement request'
            );
        } elseif ($attentionFocus) {
            PurchaserAttentionSummary::scopeReplacementPending($query);
        } elseif ($request->filled('status')) {
            $query->where('procurement_requests_table.procurement_request_status', $request->status);
        }

        // Action queue first: Pending, then Approved with no RIS yet.
        // Within each group keep newest-on-top stack order.
        $replacementRequests = $query
            ->orderByRaw("
                CASE
                    WHEN procurement_requests_table.procurement_request_status = 'Pending' THEN 0
                    WHEN procurement_requests_table.procurement_request_status = 'Approved'
                        AND latest_ris.ris_id IS NULL THEN 1
                    ELSE 2
                END ASC
            ")
            ->orderByDesc('procurement_requests_table.procurement_request_created_at')
            ->orderByDesc('procurement_requests_table.procurement_request_id')
            ->paginate(8)
            ->withQueryString();

        ReplacementRequestBasket::attachToRequests($replacementRequests);

        return view('purchaser.procurement.replacement-requests', compact('replacementRequests', 'archiveView', 'attentionFocus'));
    }

    /**
     * Key equipment details and lifecycle for a replacement request line.
     * Limited to equipment that appears on a replacement request.
     */
    public function equipment(int $equipmentId)
    {
        $onRequest = DB::table('procurement_requests_table')
            ->join('reports_table', 'procurement_requests_table.procurement_request_report_id', '=', 'reports_table.report_id')
            ->where('reports_table.report_equipment_id', $equipmentId)
            ->exists();

        if (! $onRequest && ReplacementRequestBasket::tableExists()) {
            $onRequest = DB::table('procurement_request_items_table')
                ->leftJoin('report_items_table', 'procurement_request_items_table.report_item_id', '=', 'report_items_table.report_item_id')
                ->where(function ($query) use ($equipmentId) {
                    $query->where('procurement_request_items_table.equipment_id', $equipmentId)
                        ->orWhere('report_items_table.report_item_equipment_id', $equipmentId);
                })
                ->exists();
        }

        if (! $onRequest) {
            return response()->json(['message' => 'Equipment is not part of a replacement request.'], 404);
        }

        $timeline = EquipmentTimeline::forEquipment($equipmentId);
        $profile = $timeline['equipment'] ?? null;

        if (! $profile) {
            return response()->json(['message' => 'Equipment not found.'], 404);
        }

        $image = DB::table('equipment_table')->where('equipment_id', $equipmentId)->value('equipment_image');

        return response()->json([
            'equipment' => Arr::only($profile, [
                'id', 'name', 'category', 'room_name', 'inventory_status', 'condition_status',
                'tracking_mode', 'quantity', 'asset_tag', 'serial_number', 'brand', 'model',
                'purchase_date', 'purchase_cost', 'acquired_date', 'warranty_expiration',
                'useful_life_years', 'supplier_name', 'receiving_report_number',
                'purchase_order_number', 'deployed_at', 'deployed_room', 'acquisition_source_label',
            ]) + [
                'image_url' => $image ? asset('storage/'.$image) : null,
            ],
            'report_summary' => $timeline['report_summary'] ?? null,
            'events' => $timeline['events'] ?? [],
            'stages' => $timeline['stages'] ?? [],
            'stage_counts' => $timeline['stage_counts'] ?? [],
        ]);
    }

    public function approve(Request $request, int $requestId)
    {
        return DB::transaction(function () use ($requestId) {
            $replacementRequest = DB::table('procurement_requests_table')
                ->where('procurement_request_id', $requestId)
                ->lockForUpdate()
                ->first();

            if (!$replacementRequest) {
                return back()->with('error', 'Replacement request not found.');
            }

            if ($replacementRequest->procurement_request_is_archived) {
                return back()->with('error', 'Archived requests cannot be approved.');
            }

            if ($replacementRequest->procurement_request_status !== 'Pending') {
                return back()->with('error', 'Only pending replacement requests can be approved.');
            }

            DB::table('procurement_requests_table')
                ->where('procurement_request_id', $requestId)
                ->update([
                    'procurement_request_status' => 'Approved',
                ]);

            $equipmentName = ReplacementRequestBasket::summaryLabel(
                ReplacementRequestBasket::itemsForRequest($requestId),
                (object) ['equipment_name' => null]
            );

            if ($equipmentName === 'Unknown Equipment') {
                $equipmentName = DB::table('procurement_requests_table')
                    ->leftJoin('reports_table', 'procurement_requests_table.procurement_request_report_id', '=', 'reports_table.report_id')
                    ->leftJoin('equipment_table', 'reports_table.report_equipment_id', '=', 'equipment_table.equipment_id')
                    ->where('procurement_requests_table.procurement_request_id', $requestId)
                    ->selectRaw("COALESCE(equipment_table.equipment_name, reports_table.report_unlisted_equipment_name, CONCAT('Replacement request #', procurement_requests_table.procurement_request_id)) as equipment_name")
                    ->value('equipment_name');
            }

            WorkflowNotifier::toRole(
                WorkflowNotifier::ROLE_PURCHASER,
                'Replacement approved',
                ($equipmentName ?: ('Replacement request #' . $requestId)) . ' is approved. Create an RIS to start purchasing.',
                'replacement_approved',
                'PROC',
                $requestId,
                '/purchaser/procurement/replacement-requests'
            );

            WorkflowNotifier::toRole(
                WorkflowNotifier::ROLE_MAINTENANCE,
                'Replacement approved',
                ($equipmentName ?: ('Replacement request #' . $requestId)) . ' is approved. Continue purchasing in the Purchaser portal (create RIS).',
                'replacement_approved',
                'PROC',
                $requestId,
                '/purchaser/procurement/replacement-requests'
            );

            DB::table('audit_logs_table')->insert([
                'audit_log_user_id' => Auth::id(),
                'audit_log_action' => 'Approved replacement request',
                'audit_log_table_name' => 'procurement_requests_table',
                'audit_log_reference_id' => $requestId,
                'audit_log_description' => 'Replacement request #' . $requestId . ' was approved.',
                'audit_log_ip_address' => request()->ip(),
                'audit_log_created_at' => now(),
            ]);

            return back()->with('success', 'Replacement request approved successfully.');
        });
    }

    public function reject(Request $request, int $requestId)
    {
        $validated = $request->validate([
            'remarks' => ['required', 'string', 'min:8', 'max:2000'],
        ]);

        return DB::transaction(function () use ($requestId, $validated) {
            $replacementRequest = DB::table('procurement_requests_table')
                ->where('procurement_request_id', $requestId)
                ->lockForUpdate()
                ->first();

            if (!$replacementRequest) {
                return back()->with('error', 'Replacement request not found.');
            }

            if ($replacementRequest->procurement_request_is_archived) {
                return back()->with('error', 'Archived requests cannot be rejected.');
            }

            if ($replacementRequest->procurement_request_status !== 'Pending') {
                return back()->with('error', 'Only pending replacement requests can be rejected.');
            }

            DB::table('procurement_requests_table')
                ->where('procurement_request_id', $requestId)
                ->update([
                    'procurement_request_status' => 'Rejected',
                ]);

            // Revert linked equipment from 'For Replacement' (including multi-report basket items) so none are stranded.
            if (Schema::hasTable('equipment_table')) {
                $equipIds = collect();
                if (! empty($replacementRequest->procurement_request_equipment_id)) {
                    $equipIds->push((int) $replacementRequest->procurement_request_equipment_id);
                }
                if (Schema::hasTable('procurement_request_items_table')) {
                    $basketEquipIds = DB::table('procurement_request_items_table')
                        ->where('procurement_request_id', $requestId)
                        ->whereNotNull('equipment_id')
                        ->pluck('equipment_id');
                    $equipIds = $equipIds->merge($basketEquipIds);
                }
                if (Schema::hasTable('report_items_table') && ! empty($replacementRequest->procurement_request_report_id)) {
                    $itemEquipIds = DB::table('report_items_table')
                        ->where('report_id', (int) $replacementRequest->procurement_request_report_id)
                        ->whereNotNull('report_item_equipment_id')
                        ->pluck('report_item_equipment_id');
                    $equipIds = $equipIds->merge($itemEquipIds);
                }
                $equipIds = $equipIds->map(fn ($i) => (int) $i)->filter(fn ($i) => $i > 0)->unique()->values()->all();
                if ($equipIds !== []) {
                    DB::table('equipment_table')
                        ->whereIn('equipment_id', $equipIds)
                        ->where('equipment_inventory_status', 'For Replacement')
                        ->update([
                            'equipment_inventory_status' => 'Active',
                            'equipment_condition_status' => DB::raw("CASE WHEN equipment_condition_status = 'Damaged' THEN 'Good' ELSE equipment_condition_status END"),
                        ]);
                }
            }

            // Close the linked 'For Replacement' report & items so the equipment is not permanently blocked from future reporting.
            $linkedReportIds = collect();
            if (! empty($replacementRequest->procurement_request_report_id)) {
                $linkedReportIds->push((int) $replacementRequest->procurement_request_report_id);
            }
            if (Schema::hasTable('procurement_request_items_table')) {
                $linkedReportIds = $linkedReportIds->merge(
                    DB::table('procurement_request_items_table')
                        ->where('procurement_request_id', $requestId)
                        ->whereNotNull('report_id')
                        ->pluck('report_id')
                );
            }
            $linkedReportIds = $linkedReportIds->map(fn ($i) => (int) $i)->filter(fn ($i) => $i > 0)->unique()->values()->all();
            if ($linkedReportIds !== [] && Schema::hasTable('reports_table')) {
                $closedStatus = \App\Support\ReportStatuses::CLOSED_CANCELLED;
                if (\App\Support\ReportItems::tableExists()) {
                    DB::table('report_items_table')
                        ->whereIn('report_id', $linkedReportIds)
                        ->where('report_item_status', 'For Replacement')
                        ->update([
                            'report_item_status' => $closedStatus,
                            'report_item_updated_at' => now(),
                        ]);
                    foreach ($linkedReportIds as $rid) {
                        \App\Support\ReportItems::refreshParentStatus($rid);
                    }
                }
                DB::table('reports_table')
                    ->whereIn('report_id', $linkedReportIds)
                    ->where('report_current_status', 'For Replacement')
                    ->update([
                        'report_current_status' => $closedStatus,
                        'report_updated_at' => now(),
                    ]);
            }

            DB::table('audit_logs_table')->insert([
                'audit_log_user_id' => Auth::id(),
                'audit_log_action' => 'Rejected replacement request',
                'audit_log_table_name' => 'procurement_requests_table',
                'audit_log_reference_id' => $requestId,
                'audit_log_description' => 'Replacement request #' . $requestId . ' was rejected. Reason: ' . $validated['remarks'],
                'audit_log_ip_address' => request()->ip(),
                'audit_log_created_at' => now(),
            ]);

            WorkflowNotifier::toRole(
                WorkflowNotifier::ROLE_PURCHASER,
                'Replacement rejected',
                'Replacement request #' . $requestId . ' was rejected. Reason: ' . $validated['remarks'],
                'replacement_rejected',
                'PROC',
                $requestId,
                '/purchaser/procurement/replacement-requests'
            );

            WorkflowNotifier::toRole(
                WorkflowNotifier::ROLE_MAINTENANCE,
                'Replacement rejected',
                'Replacement request #' . $requestId . ' was rejected. Reason: ' . $validated['remarks'],
                'replacement_rejected',
                'PROC',
                $requestId,
                '/maintenance/reports'
            );

            return back()->with('success', 'Replacement request rejected successfully.');
        });
    }

    public function archive(Request $request, int $requestId)
    {
        $replacementRequest = DB::table('procurement_requests_table')
            ->where('procurement_request_id', $requestId)
            ->first();

        if (!$replacementRequest) {
            return back()->with('error', 'Replacement request not found.');
        }

        if ($replacementRequest->procurement_request_is_archived) {
            return back()->with('error', 'This request is already archived.');
        }

        if (!in_array($replacementRequest->procurement_request_status, ['Approved', 'Rejected', 'Completed'], true)) {
            return back()->with('error', 'Only approved, rejected, or completed replacement requests can be archived.');
        }

        DB::transaction(function () use ($requestId) {
            DB::table('procurement_requests_table')
                ->where('procurement_request_id', $requestId)
                ->update([
                    'procurement_request_is_archived' => true,
                ]);

            DB::table('audit_logs_table')->insert([
                'audit_log_user_id' => Auth::id(),
                'audit_log_action' => 'Archived replacement request',
                'audit_log_table_name' => 'procurement_requests_table',
                'audit_log_reference_id' => $requestId,
                'audit_log_description' => 'Replacement request #' . $requestId . ' was archived.',
                'audit_log_ip_address' => request()->ip(),
                'audit_log_created_at' => now(),
            ]);
        });

        return back()->with('success', 'Replacement request archived successfully.');
    }

    public function restore(Request $request, int $requestId)
    {
        $replacementRequest = DB::table('procurement_requests_table')
            ->where('procurement_request_id', $requestId)
            ->first();

        if (!$replacementRequest) {
            return back()->with('error', 'Replacement request not found.');
        }

        if (!$replacementRequest->procurement_request_is_archived) {
            return back()->with('error', 'This request is not archived.');
        }

        DB::transaction(function () use ($requestId) {
            DB::table('procurement_requests_table')
                ->where('procurement_request_id', $requestId)
                ->update([
                    'procurement_request_is_archived' => false,
                ]);

            DB::table('audit_logs_table')->insert([
                'audit_log_user_id' => Auth::id(),
                'audit_log_action' => 'Restored replacement request',
                'audit_log_table_name' => 'procurement_requests_table',
                'audit_log_reference_id' => $requestId,
                'audit_log_description' => 'Replacement request #' . $requestId . ' was restored from archive.',
                'audit_log_ip_address' => request()->ip(),
                'audit_log_created_at' => now(),
            ]);
        });

        return back()->with('success', 'Replacement request restored successfully.');
    }
}
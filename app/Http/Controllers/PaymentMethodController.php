<?php

namespace App\Http\Controllers;

use App\Support\ProcurementPaymentPath;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class PaymentMethodController extends Controller
{
    public const ICONS = [
        'badge-check' => 'Check / Direct',
        'calendar-clock' => 'Installment / Schedule',
        'banknote' => 'Cash / Banknote',
        'landmark' => 'Bank Transfer',
        'wallet' => 'Wallet / Petty Cash',
        'credit-card' => 'Card / Online',
        'smartphone' => 'E-Wallet / Mobile',
    ];

    public function index()
    {
        $methods = collect();
        $usageCounts = [];

        if (Schema::hasTable('payment_methods_table')) {
            $methods = DB::table('payment_methods_table')
                ->orderBy('payment_method_sort_order')
                ->orderBy('payment_method_id')
                ->get();

            if (Schema::hasTable('authority_to_purchase_table') && Schema::hasColumn('authority_to_purchase_table', 'authority_purchase_payment_path')) {
                $atpCounts = DB::table('authority_to_purchase_table')
                    ->select('authority_purchase_payment_path as code', DB::raw('COUNT(*) as cnt'))
                    ->whereNotNull('authority_purchase_payment_path')
                    ->groupBy('authority_purchase_payment_path')
                    ->pluck('cnt', 'code')
                    ->all();
                foreach ($atpCounts as $code => $cnt) {
                    $norm = ProcurementPaymentPath::normalize($code) ?? $code;
                    $usageCounts[$norm] = ($usageCounts[$norm] ?? 0) + (int) $cnt;
                }
            }

            if (Schema::hasTable('request_check_table') && Schema::hasColumn('request_check_table', 'request_check_funding_type')) {
                $rfcCounts = DB::table('request_check_table')
                    ->select('request_check_funding_type as code', DB::raw('COUNT(*) as cnt'))
                    ->whereNotNull('request_check_funding_type')
                    ->groupBy('request_check_funding_type')
                    ->pluck('cnt', 'code')
                    ->all();
                foreach ($rfcCounts as $code => $cnt) {
                    $norm = ProcurementPaymentPath::normalize($code) ?? $code;
                    $usageCounts[$norm] = ($usageCounts[$norm] ?? 0) + (int) $cnt;
                }
            }

            if (Schema::hasTable('canvass_suppliers_table') && Schema::hasColumn('canvass_suppliers_table', 'canvass_supplier_payment_method')) {
                $canvassCounts = DB::table('canvass_suppliers_table')
                    ->select('canvass_supplier_payment_method as code', DB::raw('COUNT(*) as cnt'))
                    ->whereNotNull('canvass_supplier_payment_method')
                    ->groupBy('canvass_supplier_payment_method')
                    ->pluck('cnt', 'code')
                    ->all();
                foreach ($canvassCounts as $code => $cnt) {
                    $norm = ProcurementPaymentPath::normalize($code) ?? $code;
                    $usageCounts[$norm] = ($usageCounts[$norm] ?? 0) + (int) $cnt;
                }
            }
        }

        return view('purchaser.payment-methods.index', [
            'methods' => $methods,
            'usageCounts' => $usageCounts,
            'colors' => ProcurementPaymentPath::BADGE_COLORS,
            'icons' => self::ICONS,
        ]);
    }

    public function store(Request $request)
    {
        $validated = $this->validateMethod($request);

        $baseCode = Str::slug($validated['payment_method_name'], '_');
        if ($baseCode === '') {
            $baseCode = 'method_'.time();
        }
        $code = mb_substr($baseCode, 0, 56);
        $suffix = 2;
        while (
            $code === ProcurementPaymentPath::REQUEST_FOR_CHECK
            || DB::table('payment_methods_table')->where('payment_method_code', $code)->exists()
        ) {
            $code = mb_substr($baseCode, 0, 50).'_'.$suffix;
            $suffix++;
        }

        $maxOrder = (int) (DB::table('payment_methods_table')->max('payment_method_sort_order') ?? 30);
        $now = now();

        DB::table('payment_methods_table')->insert([
            'payment_method_code' => $code,
            'payment_method_name' => trim($validated['payment_method_name']),
            'payment_method_short_label' => filled($validated['payment_method_short_label'] ?? null)
                ? trim((string) $validated['payment_method_short_label'])
                : mb_substr(trim($validated['payment_method_name']), 0, 40),
            'payment_method_description' => filled($validated['payment_method_description'] ?? null)
                ? trim((string) $validated['payment_method_description'])
                : null,
            'payment_method_requires_liquidation' => ($validated['workflow_end'] ?? 'rr') === 'lr',
            'payment_method_allows_multi_supplier' => ($validated['back_order_policy'] ?? 'original_supplier') === 'allow_replacement',
            'payment_method_payee_is_purchaser' => ($validated['default_payee'] ?? 'supplier') === 'purchaser',
            'payment_method_badge_color' => $validated['payment_method_badge_color'],
            'payment_method_icon' => $validated['payment_method_icon'],
            'payment_method_is_core' => false,
            'payment_method_is_active' => true,
            'payment_method_sort_order' => (int) ($validated['payment_method_sort_order'] ?? ($maxOrder + 10)),
            'payment_method_created_by' => Auth::id(),
            'payment_method_created_at' => $now,
            'payment_method_updated_at' => $now,
        ]);

        ProcurementPaymentPath::flushCache();

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'method' => [
                    'code' => $code,
                    'label' => trim($validated['payment_method_name']),
                    'payeeIsPurchaser' => ($validated['default_payee'] ?? 'supplier') === 'purchaser',
                    'requiresLiquidation' => ($validated['workflow_end'] ?? 'rr') === 'lr',
                ],
            ], 201);
        }

        return redirect()
            ->route('purchaser.payment-methods.index')
            ->with('success', 'Payment method "'.trim($validated['payment_method_name']).'" added.');
    }

    public function update(Request $request, int $id)
    {
        $method = DB::table('payment_methods_table')->where('payment_method_id', $id)->first();
        abort_if(! $method, 404);

        $usedCount = $this->usageCountForCode((string) $method->payment_method_code);
        if ($usedCount > 0) {
            return back()->with(
                'error',
                '"'.$method->payment_method_name.'" is already used by '.$usedCount.' existing '.($usedCount === 1 ? 'record' : 'records').' and cannot be edited. Deactivate it and add a new payment method if you need a different policy.'
            );
        }

        $validated = $this->validateMethod($request, $id);

        DB::table('payment_methods_table')
            ->where('payment_method_id', $id)
            ->update([
                'payment_method_name' => trim($validated['payment_method_name']),
                'payment_method_short_label' => filled($validated['payment_method_short_label'] ?? null)
                    ? trim((string) $validated['payment_method_short_label'])
                    : mb_substr(trim($validated['payment_method_name']), 0, 40),
                'payment_method_description' => filled($validated['payment_method_description'] ?? null)
                    ? trim((string) $validated['payment_method_description'])
                    : null,
                'payment_method_requires_liquidation' => ($validated['workflow_end'] ?? 'rr') === 'lr',
                'payment_method_allows_multi_supplier' => ($validated['back_order_policy'] ?? 'original_supplier') === 'allow_replacement',
                'payment_method_payee_is_purchaser' => ($validated['default_payee'] ?? 'supplier') === 'purchaser',
                'payment_method_badge_color' => $validated['payment_method_badge_color'],
                'payment_method_icon' => $validated['payment_method_icon'],
                'payment_method_sort_order' => (int) ($validated['payment_method_sort_order'] ?? $method->payment_method_sort_order),
                'payment_method_updated_at' => now(),
            ]);

        ProcurementPaymentPath::flushCache();

        return redirect()
            ->route('purchaser.payment-methods.index')
            ->with('success', 'Payment method "'.trim($validated['payment_method_name']).'" updated.');
    }

    public function toggleActive(int $id)
    {
        $method = DB::table('payment_methods_table')->where('payment_method_id', $id)->first();
        abort_if(! $method, 404);

        $nextActive = empty($method->payment_method_is_active);
        if (! $nextActive) {
            $activeCount = (int) DB::table('payment_methods_table')
                ->where('payment_method_is_active', 1)
                ->count();
            if ($activeCount <= 1) {
                return back()->with('error', 'At least one payment method must remain active.');
            }
        }

        DB::table('payment_methods_table')
            ->where('payment_method_id', $id)
            ->update([
                'payment_method_is_active' => $nextActive,
                'payment_method_updated_at' => now(),
            ]);

        ProcurementPaymentPath::flushCache();

        return redirect()
            ->route('purchaser.payment-methods.index')
            ->with('success', 'Payment method "'.$method->payment_method_name.'" '.($nextActive ? 'activated.' : 'deactivated. Existing historical records remain intact.'));
    }

    public function destroy(int $id)
    {
        $method = DB::table('payment_methods_table')->where('payment_method_id', $id)->first();
        abort_if(! $method, 404);

        if (! empty($method->payment_method_is_core)) {
            return back()->with('error', 'Built-in payment methods cannot be deleted. You can edit their policy or deactivate them instead.');
        }

        $code = (string) $method->payment_method_code;
        if ($this->usageCountForCode($code) > 0) {
            return back()->with('error', '"'.$method->payment_method_name.'" is already used by existing Canvass, ATP, or RFC records. Deactivate it instead so historical records stay intact.');
        }

        DB::table('payment_methods_table')->where('payment_method_id', $id)->delete();
        ProcurementPaymentPath::flushCache();

        return redirect()
            ->route('purchaser.payment-methods.index')
            ->with('success', 'Payment method "'.$method->payment_method_name.'" deleted.');
    }

    private function usageCountForCode(string $code): int
    {
        $target = ProcurementPaymentPath::normalize($code) ?? $code;
        $total = 0;

        if (Schema::hasTable('authority_to_purchase_table') && Schema::hasColumn('authority_to_purchase_table', 'authority_purchase_payment_path')) {
            $rows = DB::table('authority_to_purchase_table')
                ->select('authority_purchase_payment_path as code', DB::raw('COUNT(*) as cnt'))
                ->whereNotNull('authority_purchase_payment_path')
                ->groupBy('authority_purchase_payment_path')
                ->pluck('cnt', 'code')
                ->all();
            foreach ($rows as $rowCode => $cnt) {
                if ((ProcurementPaymentPath::normalize($rowCode) ?? $rowCode) === $target) {
                    $total += (int) $cnt;
                }
            }
        }

        if (Schema::hasTable('request_check_table') && Schema::hasColumn('request_check_table', 'request_check_funding_type')) {
            $rows = DB::table('request_check_table')
                ->select('request_check_funding_type as code', DB::raw('COUNT(*) as cnt'))
                ->whereNotNull('request_check_funding_type')
                ->groupBy('request_check_funding_type')
                ->pluck('cnt', 'code')
                ->all();
            foreach ($rows as $rowCode => $cnt) {
                if ((ProcurementPaymentPath::normalize($rowCode) ?? $rowCode) === $target) {
                    $total += (int) $cnt;
                }
            }
        }

        if (Schema::hasTable('canvass_suppliers_table') && Schema::hasColumn('canvass_suppliers_table', 'canvass_supplier_payment_method')) {
            $rows = DB::table('canvass_suppliers_table')
                ->select('canvass_supplier_payment_method as code', DB::raw('COUNT(*) as cnt'))
                ->whereNotNull('canvass_supplier_payment_method')
                ->groupBy('canvass_supplier_payment_method')
                ->pluck('cnt', 'code')
                ->all();
            foreach ($rows as $rowCode => $cnt) {
                if ((ProcurementPaymentPath::normalize($rowCode) ?? $rowCode) === $target) {
                    $total += (int) $cnt;
                }
            }
        }

        return $total;
    }

    private function validateMethod(Request $request, ?int $ignoreId = null): array
    {
        return $request->validate([
            'payment_method_name' => [
                'required',
                'string',
                'max:100',
                Rule::unique('payment_methods_table', 'payment_method_name')->ignore($ignoreId, 'payment_method_id'),
            ],
            'payment_method_short_label' => ['nullable', 'string', 'max:40'],
            'payment_method_description' => ['nullable', 'string', 'max:255'],
            'workflow_end' => ['required', Rule::in(['rr', 'lr'])],
            'back_order_policy' => ['required', Rule::in(['original_supplier', 'allow_replacement'])],
            'default_payee' => ['required', Rule::in(['supplier', 'purchaser'])],
            'payment_method_badge_color' => ['required', Rule::in(array_keys(ProcurementPaymentPath::BADGE_COLORS))],
            'payment_method_icon' => ['required', Rule::in(array_keys(self::ICONS))],
            'payment_method_sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
        ]);
    }
}

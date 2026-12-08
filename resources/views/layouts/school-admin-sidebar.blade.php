{{-- School Administrator sidebar — same design as the Administrator sidebar --}}
@include('layouts.partials.admin-design')
@include('layouts.partials.admin-grayscale-theme', ['keepColors' => true])

@php
    $activeOicSession = \App\Support\OicSession::active(\App\Support\OicSession::SCOPE_SCHOOL_ADMIN);
    $saActiveOicPass = ! $activeOicSession ? \App\Support\OicSession::activePassForScope(\App\Support\OicSession::SCOPE_SCHOOL_ADMIN) : null;
@endphp

<div id="sidebar">

    {{-- ====================================== --}}
    {{-- HEADER --}}
    {{-- ====================================== --}}

    <div class="sidebar-header px-5 pt-5 pb-2">

        <div class="logo-icon">

            <img src="{{ asset('image/Paayo_Sidebar.png') }}" alt="">

        </div>

        <div>

            <h2>PaAyo</h2>

            <span>{{ $activeOicSession ? 'Acting School Admin' : \App\Support\RoleAccess::sidebarPortalLabel('school-admin') }}</span>

        </div>

    </div>

    <div class="sidebar-content">

        {{-- ====================================== --}}
        {{-- SEARCH --}}
        {{-- ====================================== --}}

        <!--<div class="sidebar-search">

            <div class="sidebar-dropdown">

                <div id="dropdownTrigger" class="dropdown-trigger">

                    <div class="flex items-center gap-2">

                        <i data-lucide="search"></i>

                        <span id="selectedSection">Search...</span>

                    </div>

                </div>

                <div id="dropdownMenu" class="dropdown-menu">

                    <div class="dropdown-item" data-target="dashboard-section">
                        Dashboard
                    </div>

                    <div class="dropdown-item" data-target="procurement-section">
                        RIS Requests
                    </div>

                    <div class="dropdown-item" data-target="signature-section">
                        Digital Signatures
                    </div>

                    <div class="dropdown-item" data-target="monitoring-section">
                        Monitoring
                    </div>

                    <div class="dropdown-item" data-target="settings-section">
                        Account
                    </div>

                </div>

            </div>

        </div>-->

        {{-- ====================================== --}}
        {{-- QUICK ACTIONS --}}
        {{-- ====================================== --}}

        <!--<div class="quick-actions">

            <a
                href="{{ route('school-admin.procurement-review') }}"
                class="quick-card {{ request()->is('school-admin/procurement-review*') ? 'active' : '' }}"
            >

                <i data-lucide="clipboard-check"></i>

                <span>Review RIS</span>

            </a>

            <a
                href="{{ route('school-admin.canvass-review.index') }}"
                class="quick-card {{ request()->is('school-admin/canvass-review*') ? 'active' : '' }}"
            >

                <i data-lucide="scale"></i>

                <span>Canvass Approvals</span>

            </a>

            <a
                href="{{ route('school-admin.operations.equipment') }}"
                class="quick-card {{ request()->is('school-admin/operations/equipment*') ? 'active' : '' }}"
            >

                <i data-lucide="monitor"></i>

                <span>Equipment</span>

            </a>

            <a
                href="{{ route('school-admin.semester-inspections.index') }}"
                class="quick-card {{ request()->is('school-admin/semester-inspections*') ? 'active' : '' }}"
            >

                <i data-lucide="clipboard-list"></i>

                <span>Inspections</span>

            </a>

        </div>-->

        {{-- ====================================== --}}
        {{-- DASHBOARD --}}
        {{-- ====================================== --}}

        @if (! $activeOicSession)
            <div class="menu-title" id="dashboard-section">

                DASHBOARD

            </div>

            <a
                href="{{ route('school-admin.dashboard') }}"
                class="menu-item {{ request()->is('school-admin/dashboard') ? 'active' : '' }}"
            >

                <i data-lucide="layout-dashboard"></i>

                <span>Overview</span>

            </a>
        @endif

        {{-- ====================================== --}}
        {{-- PROCUREMENT --}}
        {{-- ====================================== --}}

        <div class="menu-title" id="procurement-section">

            PROCUREMENT

        </div>

        @php
            $saCounts = \App\Support\SchoolAdminSidebarCounts::counts();
            $saCanvassPending = \App\Support\CanvassWorkflow::pendingReviewCount();
            $saUnifiedApprovalCount = $saCanvassPending + (int) ($saCounts['ris'] ?? 0);
            $navCount = 'menu-count ml-auto flex h-[20px] min-w-[20px] items-center justify-center rounded-md bg-amber-400/15 px-1.5 text-[11px] font-semibold leading-none ring-1 ring-inset ring-amber-400/30 !text-amber-300';
            $canvassApprovalsActive = request()->is('school-admin/canvass-review*')
                || request()->is('school-admin/procurement-review*')
                || request()->is('school-admin/digital-signatures/sign-ris*');
            $saPrPending = 0;
            try {
                if (\Illuminate\Support\Facades\Schema::hasTable('purchase_requests_table')) {
                    $saPrPending = (int) \Illuminate\Support\Facades\DB::table('purchase_requests_table')
                        ->where('pr_is_archived', 0)
                        ->where('pr_status', 'Submitted')
                        ->count();
                }
            } catch (\Throwable $e) {
                $saPrPending = 0;
            }
        @endphp
        <a
            href="{{ route('school-admin.pr.index') }}"
            class="menu-item {{ request()->is('school-admin/purchase-requests*') ? 'active' : '' }}"
        >
            <i data-lucide="file-plus-2"></i>
            <span>Purchase Requests</span>
            @if($saPrPending > 0)
                <span class="{{ $navCount }}" title="{{ $saPrPending }} purchase request(s) awaiting pre-canvass approval">{{ $saPrPending }}</span>
            @endif
        </a>

        <a
            href="{{ route('school-admin.canvass-review.index', ['filter' => $saCanvassPending > 0 ? 'pending' : 'all']) }}"
            class="menu-item {{ $canvassApprovalsActive ? 'active' : '' }}"
        >
            <i data-lucide="scale"></i>
            <span>Canvass Approvals</span>
            @if($saUnifiedApprovalCount > 0)
                <span class="{{ $navCount }}" title="{{ $saUnifiedApprovalCount }} pending review or approval">{{ $saUnifiedApprovalCount }}</span>
            @endif
        </a>

        @php
            $saPettyCashPending = 0;
            try {
                $saPettyCashPending = (int) \Illuminate\Support\Facades\DB::table('petty_cash_requests_table')
                    ->where('petty_cash_is_archived', 0)
                    ->where('petty_cash_status', 'Submitted')
                    ->count();
            } catch (\Throwable $e) {
                $saPettyCashPending = 0;
            }
        @endphp
        <a
            href="{{ route('school-admin.pc.index') }}"
            class="menu-item {{ request()->is('school-admin/petty-cash*') ? 'active' : '' }}"
        >
            <i data-lucide="banknote"></i>
            <span>Petty Cash Approvals</span>
            @if($saPettyCashPending > 0)
                <span class="{{ $navCount }}" title="{{ $saPettyCashPending }} petty cash request(s) pending approval">{{ $saPettyCashPending }}</span>
            @endif
        </a>

        @if (! $activeOicSession)
            {{-- Request for Check Approvals & Signature History retired from sidebar: RIS, ATP & RFC are accessible via Canvass Approvals and Monitoring --}}

            <a
                href="{{ route('school-admin.approval-summary.index') }}"
                class="menu-item {{ request()->is('school-admin/approval-summary*') ? 'active' : '' }}"
            >
                <i data-lucide="bar-chart-3"></i>
                <span>Approval Reports</span>
            </a>

            {{-- ====================================== --}}
            {{-- MONITORING --}}
            {{-- ====================================== --}}

            <div class="menu-title" id="monitoring-section">

                MONITORING

            </div>

            @php
                $monitoringLinks = [
                    ['url' => route('school-admin.operations.procurement'), 'active' => request()->is('school-admin/operations/procurement*') || request()->is('school-admin/operations/documents*'), 'icon' => 'git-branch', 'label' => 'Procurement'],
                    ['url' => route('school-admin.departments.index'), 'active' => request()->is('school-admin/departments*'), 'icon' => 'building-2', 'label' => 'Departments'],
                    ['url' => route('school-admin.operations.equipment'), 'active' => request()->is('school-admin/operations/equipment*'), 'icon' => 'monitor', 'label' => 'Equipment Inventory'],
                    ['url' => route('school-admin.operations.borrowing'), 'active' => request()->is('school-admin/operations/borrowing*'), 'icon' => 'hand-helping', 'label' => 'Borrowed Equipment'],
                    ['url' => route('school-admin.operations.schedules', ['filter' => 'overdue']), 'active' => request()->is('school-admin/operations/schedules*'), 'icon' => 'calendar-clock', 'label' => 'Overdue Schedules'],
                    ['url' => route('school-admin.disposal.index'), 'active' => request()->is('school-admin/disposal*'), 'icon' => 'trash-2', 'label' => 'Disposed Equipment'],
                ];
                $monitoringGroupActive = collect($monitoringLinks)->contains('active', true);
            @endphp

            <div class="menu-group {{ $monitoringGroupActive ? 'is-open' : '' }}" data-menu-group>
                <button
                    type="button"
                    class="menu-item menu-group-toggle {{ $monitoringGroupActive ? 'active-parent' : '' }}"
                    data-menu-group-toggle
                    aria-expanded="{{ $monitoringGroupActive ? 'true' : 'false' }}"
                >
                    <i data-lucide="radar"></i>
                    <span>Records &amp; Tracking</span>
                    <i data-lucide="chevron-down" class="menu-group-chevron"></i>
                </button>
                <div class="menu-sub" @if(! $monitoringGroupActive) hidden @endif>
                    @foreach($monitoringLinks as $link)
                        <a href="{{ $link['url'] }}" class="menu-sub-item {{ $link['active'] ? 'active' : '' }}">
                            <i data-lucide="{{ $link['icon'] }}"></i>
                            <span>{{ $link['label'] }}</span>
                        </a>
                    @endforeach
                </div>
            </div>

            <div class="menu-title" id="delegation-section">
                DELEGATION
            </div>

            <a
                href="{{ route('school-admin.oic.index') }}"
                class="menu-item {{ request()->is('school-admin/oic*') ? 'active' : '' }}"
            >
                <i data-lucide="key-round"></i>
                <span>Officer-in-Charge</span>
                @if ($saActiveOicPass)
                    <span class="ml-auto inline-flex h-2 w-2 rounded-full bg-emerald-400" title="Active OIC: {{ $saActiveOicPass->oic_full_name }}"></span>
                @endif
            </a>
        @else
            <div class="mt-6 rounded-xl border border-amber-400/25 bg-amber-400/10 p-3.5 text-[11px] leading-relaxed text-amber-200">
                <div class="font-bold uppercase tracking-wider text-amber-300">OIC Mode Active</div>
                <p class="mt-1 text-slate-300">
                    Access is restricted strictly to procurement approvals. Other modules are hidden for security.
                </p>
                <div class="mt-2 font-semibold text-amber-200">
                    Expires: {{ \Carbon\Carbon::parse($activeOicSession->oic_expires_at)->format('M d, Y h:i A') }}
                </div>
            </div>
        @endif

        {{-- ====================================== --}} 
        {{-- ACCOUNT --}}
        {{-- ====================================== --}}

        <!--<div class="menu-title" id="settings-section">

            ACCOUNT

        </div>

        <a
            href="{{ route('school-admin.profile') }}"
            class="menu-item {{ request()->is('school-admin/profile*') || request()->is('school-admin/security*') ? 'active' : '' }}"
        >

            <i data-lucide="user-cog"></i>

            <span>Account settings</span>

        </a>-->

    </div>

</div>

@include('layouts.partials.admin-sidebar-assets')

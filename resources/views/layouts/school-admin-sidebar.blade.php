{{-- School Administrator sidebar — same design as the Administrator sidebar --}}
@include('layouts.partials.admin-design')
@include('layouts.partials.admin-grayscale-theme', ['keepColors' => true])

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

            <span>{{ \App\Support\RoleAccess::sidebarPortalLabel('school-admin') }}</span>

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
                href="{{ route('school-admin.digital-signatures.sign-ris') }}"
                class="quick-card {{ request()->is('school-admin/digital-signatures/sign-ris*') ? 'active' : '' }}"
            >

                <i data-lucide="pen-tool"></i>

                <span>Sign RIS</span>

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

        {{-- ====================================== --}}
        {{-- PROCUREMENT --}}
        {{-- ====================================== --}}

        <div class="menu-title" id="procurement-section">

            PROCUREMENT APPROVALS

        </div>

        @php
            $saCounts = \App\Support\SchoolAdminSidebarCounts::counts();
            $saCanvassPending = \App\Support\CanvassWorkflow::pendingReviewCount();
            $saUnifiedApprovalCount = $saCanvassPending + (int) ($saCounts['ris'] ?? 0);
            $navCount = 'menu-count ml-auto flex h-[18px] min-w-[18px] items-center justify-center rounded-full bg-[#0025cc] px-1.5 text-[10px] font-bold leading-none !text-white';
            $canvassApprovalsActive = request()->is('school-admin/canvass-review*')
                || request()->is('school-admin/procurement-review*')
                || request()->is('school-admin/digital-signatures/sign-ris*');
        @endphp
        <a
            href="{{ route('school-admin.canvass-review.index', ['filter' => $saCanvassPending > 0 ? 'pending' : 'all']) }}"
            class="menu-item {{ $canvassApprovalsActive ? 'active' : '' }}"
        >
            <i data-lucide="scale"></i>
            <span>Purchase Approvals</span>
            @if($saUnifiedApprovalCount > 0)
                <span class="{{ $navCount }}" title="{{ $saUnifiedApprovalCount }} pending review or approval">{{ $saUnifiedApprovalCount }}</span>
            @endif
        </a>

        @php
            $rfcNavCount = (int) ($saCounts['rfc'] ?? 0);
            $rfcNavActive = request()->is('school-admin/request-check*')
                || request()->is('school-admin/authority-to-purchase*');
        @endphp
        <a
            href="{{ route('school-admin.rfc.index') }}"
            class="menu-item {{ $rfcNavActive ? 'active' : '' }}"
        >
            <i data-lucide="file-check"></i>
            <span>Request for Check Approvals</span>
            @if($rfcNavCount > 0)
                <span class="{{ $navCount }}" title="{{ $rfcNavCount }} RFC(s) awaiting review">{{ $rfcNavCount }}</span>
            @endif
        </a>

        <a
            href="{{ route('school-admin.digital-signatures.history') }}"
            class="menu-item {{ request()->is('school-admin/digital-signatures/history*') ? 'active' : '' }}"
        >
            <i data-lucide="history"></i>
            <span>Signature History</span>
        </a>

        <a
            href="{{ route('school-admin.approval-summary.index') }}"
            class="menu-item {{ request()->is('school-admin/approval-summary*') ? 'active' : '' }}"
        >
            <i data-lucide="bar-chart-3"></i>
            <span>Approval Summary</span>
        </a>

        {{-- ====================================== --}}
        {{-- MONITORING --}}
        {{-- ====================================== --}}

        <div class="menu-title" id="monitoring-section">

            MONITORING

        </div>

        <a
            href="{{ route('school-admin.operations.procurement') }}"
            class="menu-item {{ request()->is('school-admin/operations/procurement*') || request()->is('school-admin/operations/documents*') ? 'active' : '' }}"
        >
            <i data-lucide="git-branch"></i>
            <span>Procurement</span>
        </a>

        <a
            href="{{ route('school-admin.departments.index') }}"
            class="menu-item {{ request()->is('school-admin/departments*') ? 'active' : '' }}"
        >
            <i data-lucide="building-2"></i>
            <span>Departments</span>
        </a>

        @php
            $equipmentLinks = [
                ['url' => route('school-admin.operations.equipment'), 'active' => request()->is('school-admin/operations/equipment*'), 'icon' => 'monitor', 'label' => 'Equipment Inventory'],
                ['url' => route('school-admin.operations.borrowing'), 'active' => request()->is('school-admin/operations/borrowing*'), 'icon' => 'hand-helping', 'label' => 'Borrowed Equipment'],
                ['url' => route('school-admin.operations.schedules', ['filter' => 'overdue']), 'active' => request()->is('school-admin/operations/schedules*'), 'icon' => 'calendar-clock', 'label' => 'Overdue Schedules'],
                ['url' => route('school-admin.disposal.index'), 'active' => request()->is('school-admin/disposal*'), 'icon' => 'trash-2', 'label' => 'Disposed Equipment'],
            ];
            $equipmentGroupActive = collect($equipmentLinks)->contains('active', true);
        @endphp

        <div class="menu-group {{ $equipmentGroupActive ? 'is-open' : '' }}" data-menu-group>
            <button
                type="button"
                class="menu-item menu-group-toggle {{ $equipmentGroupActive ? 'active-parent' : '' }}"
                data-menu-group-toggle
                aria-expanded="{{ $equipmentGroupActive ? 'true' : 'false' }}"
            >
                <i data-lucide="radar"></i>
                <span>Equipment</span>
                <i data-lucide="chevron-down" class="menu-group-chevron"></i>
            </button>
            <div class="menu-sub" @if(! $equipmentGroupActive) hidden @endif>
                @foreach($equipmentLinks as $link)
                    <a href="{{ $link['url'] }}" class="menu-sub-item {{ $link['active'] ? 'active' : '' }}">
                        <i data-lucide="{{ $link['icon'] }}"></i>
                        <span>{{ $link['label'] }}</span>
                    </a>
                @endforeach
            </div>
        </div>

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

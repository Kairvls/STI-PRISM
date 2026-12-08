<div id="sidebar">
    <div class="sidebar-header px-5 pt-5 pb-2">
        <div class="logo-icon">
            <img src="{{ asset('image/Paayo_Sidebar.png') }}" alt="PaAyo Logo">
        </div>
        <div class="min-w-0">
            <h2>PaAyo</h2>
            <span>{{ \App\Support\RoleAccess::sidebarPortalLabel('supply-officer') }}</span>
        </div>
    </div>

    <div class="sidebar-content">
        <div class="menu-title" id="dashboard-section">DASHBOARD</div>
        <a
            href="{{ route('supply-officer.dashboard') }}"
            class="menu-item {{ request()->routeIs('supply-officer.dashboard') ? 'active' : '' }}"
        >
            <i data-lucide="layout-dashboard"></i>
            <span>Overviwe</span>
        </a>

        <div class="menu-title" id="procurement-section">PROCUREMENT</div>
        @php
            $soCounts = \App\Support\SupplyOfficerSidebarCounts::counts();
            $navCount = 'menu-count ml-auto flex h-[20px] min-w-[20px] items-center justify-center rounded-md bg-amber-400/15 px-1.5 text-[11px] font-semibold leading-none ring-1 ring-inset ring-amber-400/30 !text-amber-300';
        @endphp
        <a
            href="{{ route('supply-officer.incoming-ris') }}"
            class="menu-item {{ request()->routeIs('supply-officer.incoming-ris*') ? 'active' : '' }}"
        >
            <i data-lucide="inbox"></i>
            <span>Incoming RIS</span>
            @if($soCounts['ris'] > 0)
                <span class="{{ $navCount }}" title="{{ $soCounts['ris'] }} not viewed yet">{{ $soCounts['ris'] }}</span>
            @endif
        </a>
        <a
            href="{{ route('supply-officer.atp.index') }}"
            class="menu-item {{ request()->routeIs('supply-officer.atp*') ? 'active' : '' }}"
        >
            <i data-lucide="file-check-2"></i>
            <span>Authority to Purchase</span>
            @if($soCounts['atp'] > 0)
                <span class="{{ $navCount }}" title="{{ $soCounts['atp'] }} not viewed yet">{{ $soCounts['atp'] }}</span>
            @endif
        </a>

        <div class="menu-title" id="account-section">ACCOUNT</div>
        <a
            href="{{ route('supply-officer.notifications') }}"
            class="menu-item {{ request()->routeIs('supply-officer.notifications*') ? 'active' : '' }}"
        >
            <i data-lucide="bell"></i>
            <span>Notifications</span>
        </a>
        <a
            href="{{ route('supply-officer.profile') }}"
            class="menu-item {{ request()->is('supply-officer/profile*') || request()->is('supply-officer/security*') ? 'active' : '' }}"
        >
            <i data-lucide="user-cog"></i>
            <span>Account settings</span>
        </a>
    </div>
</div>

@include('layouts.partials.admin-sidebar-assets')

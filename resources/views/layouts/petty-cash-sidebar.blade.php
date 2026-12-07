@include('layouts.partials.admin-design')
@include('layouts.partials.admin-grayscale-theme', ['keepColors' => true])

<style>
    main,
    main * {
        font-family: "Inter", sans-serif !important;
    }

    main h1,
    main .admin-page-title,
    main .dashboard-title,
    main .stat-value,
    main .admin-stat-card-value,
    main [class*="Outfit"] {
        font-family: "Outfit", sans-serif !important;
    }
</style>

@php
    $navCount = 'menu-count ml-auto flex h-[18px] min-w-[18px] items-center justify-center rounded-full bg-[#0025cc] px-1.5 text-[10px] font-bold leading-none !text-white';
    $pcReleaseCount = 0;
    $pcVerifyCount = 0;
    try {
        $pcReleaseCount = (int) \Illuminate\Support\Facades\DB::table('petty_cash_requests_table')
            ->where('petty_cash_is_archived', false)
            ->whereIn('petty_cash_status', ['Approved', 'Ready for Release'])
            ->count();
        $pcVerifyCount = (int) \Illuminate\Support\Facades\DB::table('petty_cash_requests_table')
            ->where('petty_cash_is_archived', false)
            ->where('petty_cash_status', 'Liquidation Submitted')
            ->count();
    } catch (\Throwable $e) {
        $pcReleaseCount = 0;
        $pcVerifyCount = 0;
    }
    $activeTab = request('tab', 'release');
@endphp

<div id="sidebar">
    <div class="sidebar-header px-5 pt-5 pb-2">
        <div class="logo-icon">
            <img src="{{ asset('image/Paayo_Sidebar.png') }}" alt="">
        </div>
        <div>
            <h2>PaAyo</h2>
            <span>{{ \App\Support\RoleAccess::sidebarPortalLabel('petty-cash') }}</span>
        </div>
    </div>

    <div class="sidebar-content">
        <div class="menu-title">PETTY CASH</div>

        <a
            href="{{ route('petty-cash.index', ['tab' => 'release']) }}"
            class="menu-item {{ request()->routeIs('petty-cash.index') && $activeTab === 'release' ? 'active' : '' }}"
        >
            <i data-lucide="banknote"></i>
            <span>Fund Release Queue</span>
            @if($pcReleaseCount > 0)
                <span class="{{ $navCount }}" title="{{ $pcReleaseCount }} approved request(s) awaiting release">{{ $pcReleaseCount }}</span>
            @endif
        </a>

        <a
            href="{{ route('petty-cash.index', ['tab' => 'liquidation']) }}"
            class="menu-item {{ request()->routeIs('petty-cash.index') && $activeTab === 'liquidation' ? 'active' : '' }}"
        >
            <i data-lucide="receipt-text"></i>
            <span>Liquidations</span>
            @if($pcVerifyCount > 0)
                <span class="{{ $navCount }}" title="{{ $pcVerifyCount }} liquidation(s) awaiting verification">{{ $pcVerifyCount }}</span>
            @endif
        </a>

        <a
            href="{{ route('petty-cash.index', ['tab' => 'completed']) }}"
            class="menu-item {{ request()->routeIs('petty-cash.index') && $activeTab === 'completed' ? 'active' : '' }}"
        >
            <i data-lucide="check-circle-2"></i>
            <span>Completed Records</span>
        </a>

        <a
            href="{{ route('petty-cash.index', ['tab' => 'all']) }}"
            class="menu-item {{ request()->routeIs('petty-cash.index') && $activeTab === 'all' ? 'active' : '' }}"
        >
            <i data-lucide="list"></i>
            <span>All Requests</span>
        </a>
    </div>
</div>

<style>
    #sidebar {
        width: 280px;
        height: 100vh;
        background: #0d1120;
        color: white;
        display: flex;
        flex-direction: column;
        border-right: 1px solid rgba(255, 255, 255, 0.05);
    }

    .sidebar-content {
        flex: 1;
        overflow-y: auto;
        overflow-x: hidden;
        padding: 0 20px 32px 20px;
    }

    .sidebar-content::-webkit-scrollbar {
        width: 6px;
    }

    .sidebar-content::-webkit-scrollbar-thumb {
        background: #2d3748;
        border-radius: 999px;
    }

    .sidebar-header {
        display: flex;
        align-items: center;
        gap: 14px;
    }

    .logo-icon {
        width: 50px;
        height: 50px;
        border-radius: 14px;
        background: #FFF200;
        display: flex;
        align-items: center;
        justify-content: center;
    }

    .logo-icon img {
        width: 100%;
        height: 100%;
        border-radius: 14px;
    }

    .sidebar-header h2 {
        font-size: 20px;
        font-weight: 700;
    }

    .sidebar-header span {
        font-size: 13px;
        color: #94a3b8;
    }

    .menu-title {
        font-size: 11px;
        font-weight: 700;
        letter-spacing: 1.5px;
        color: #64748b;
        margin-top: 28px;
        margin-bottom: 10px;
        padding-left: 0;
    }

    .sidebar-content > .menu-title:first-child {
        margin-top: 12px;
    }

    .menu-item {
        position: relative;
        height: 48px;
        display: flex;
        align-items: center;
        gap: 12px;
        padding: 0 12px;
        border-radius: 10px;
        color: #94a3b8;
        font-size: 14px;
        font-weight: 500;
        text-decoration: none;
        transition: all 0.2s ease;
    }

    .menu-item svg {
        width: 18px;
        height: 18px;
        flex-shrink: 0;
    }

    .menu-item:hover {
        color: #ffffff;
        background: rgba(255, 255, 255, 0.06);
    }

    .menu-item.active {
        color: #ffffff;
        background: rgba(255, 255, 255, 0.08);
        font-weight: 600;
    }

    .menu-item.active::before {
        content: "";
        position: absolute;
        left: -20px;
        top: 8px;
        bottom: 8px;
        width: 4px;
        border-radius: 0 4px 4px 0;
        background: #FFF200;
    }

    .menu-item.active svg {
        color: #FFF200;
    }
</style>

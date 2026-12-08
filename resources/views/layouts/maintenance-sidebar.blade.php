<div id="sidebar">

    <div class="sidebar-header px-5 pt-5 pb-2">
        <div class="logo-icon">
            <img src="{{ asset('image/Paayo_Sidebar.png') }}" alt="" />
        </div>
        <div>
            <h2>PaAyo</h2>
            <span>{{ \App\Support\RoleAccess::sidebarPortalLabel('maintenance') }}</span>
        </div>
    </div>

    <div class="sidebar-content">
        

        <!--<div class="sidebar-search">
            <div class="sidebar-dropdown">
                <div id="dropdownTrigger" class="dropdown-trigger">
                    <div class="flex items-center gap-2">
                        <i class="h-5 w-5" data-lucide="search"></i>
                        <span id="selectedSection">Search...</span>
                    </div>
                </div>
                <div id="dropdownMenu" class="dropdown-menu">
                    <!--<div class="dropdown-item" data-target="dashboard-section">
                        Dashboard
                    </div>-->
                    <!--<div class="dropdown-item" data-target="reports-section">
                        Reports & Reporters
                    </div>-->
                    <!--<div
                        class="dropdown-item"
                        data-target="infrastructure-section"
                    >
                        Infrastructure
                    </div>
                    <div class="dropdown-item" data-target="equipment-section">
                        Equipment
                    </div>
                    <div
                        class="dropdown-item"
                        data-target="maintenance-section"
                    >
                        Maintenance
                    </div>
                    <div class="dropdown-item" data-target="account-section">
                        Account
                    </div>
                    <!--<div class="dropdown-item" data-target="users-section">
                        Users
                    </div>-->   
                <!--</div>
            </div>
        </div>

        <div class="quick-actions">

            {{-- ===================================== --}}
            {{-- URGENT REPORTS --}}
            {{-- ===================================== --}}

            <a
                href="/maintenance/reports/urgent"
                class="quick-card
                    {{ request()->is('maintenance/reports/urgent*') ? 'active' : '' }}"
            >
                <i data-lucide="triangle-alert"></i>

                <span>Critical &amp; High Reports</span>
            </a>


            {{-- ===================================== --}}
            {{-- ALERTS AND ACTIVITY --}}
            {{-- ===================================== --}}

            <a
                href="/maintenance/notifications"
                class="quick-card
                    {{ request()->is('maintenance/notifications*') ? 'active' : '' }}"
            >
                <i data-lucide="bell-ring"></i>

                <span>Alerts</span>
            </a>


            {{-- ===================================== --}}
            {{-- TODAY'S REPORTS --}}
            {{-- ===================================== --}}

            <a
                href="/maintenance/reports/today"
                class="quick-card
                    {{ request()->is('maintenance/reports/today*') ? 'active' : '' }}"
            >
                <i data-lucide="calendar-check"></i>

                <span>Today's Reports</span>
            </a>

        </div>-->

        <div class="menu-title" id="main-section">QUICK ACCESS</div>
        @php
            $todayReportsCount = \App\Support\ReportGrouping::todayCount();
        @endphp
        <a
            href="/maintenance/dashboard"
            class="menu-item {{ request()->is('maintenance/dashboard') ? 'active' : '' }}"
        >
            <i class="h-5 w-5" data-lucide="layout-dashboard"></i>
            <span>Dashboard</span>
        </a>
        <a
            href="/maintenance/reports"
            class="menu-item {{ request()->is('maintenance/reports') ? 'active' : '' }}"
        >
            <i class="h-5 w-5" data-lucide="file-text"></i>
            <span>Equipment Reports</span>
            @if ($todayReportsCount > 0)
                <span class="menu-count">{{ $todayReportsCount }}</span>
            @endif
        </a>
        <a
            href="{{ route('maintenance.reports.log') }}"
            class="menu-item {{ request()->is('maintenance/reports/log*') ? 'active' : '' }}"
        >
            <i class="h-5 w-5" data-lucide="clipboard-pen"></i>
            <span>Log walk-in report</span>
        </a>

        <a
            href="{{ route('maintenance.building-layout') }}"
            class="menu-item {{ request()->is('maintenance/building-layout*') ? 'active' : '' }}"
        >
            <i class="h-5 w-5" data-lucide="building"></i>
            <span>Campus Monitoring</span>
        </a>
        <a
            href="/maintenance/equipment/all"
            class="menu-item {{ request()->is('maintenance/equipment/all') || request()->is('maintenance/equipment/all/*') ? 'active' : '' }}"
        >
            <i class="h-5 w-5" data-lucide="layers"></i>
            <span>Equipment Inventory</span>
        </a>
        <a
            href="/maintenance/schedules/all"
            class="menu-item {{ request()->is('maintenance/schedules*', 'maintenance/semester-inspections*') ? 'active' : '' }}"
        >
            <i class="h-5 w-5" data-lucide="calendar-days"></i>
            <span>Maintenance Schedule</span>
        </a>

        <div class="menu-title" id="manage-section">EQUIPMENT</div>
        <a
            href="/maintenance/personnel-directory"
            class="menu-item {{ request()->is('maintenance/personnel-directory*') ? 'active' : '' }}"
        >
            <i class="h-5 w-5" data-lucide="book-user"></i>
            <span>Reporters Directory</span>
        </a>

        @php
            $managementActive = request()->is('maintenance/equipment/inventory')
                || request()->is('maintenance/equipment/inventory/*')
                || request()->is('maintenance/equipment/deployed')
                || request()->is('maintenance/equipment/deployed/*');
            $equipmentActive = request()->is('maintenance/equipment/transfer-requests*')
                || request()->is('maintenance/property-assignments*')
                || request()->is('maintenance/replacement-suggestions*')
                || request()->is('maintenance/disposal*')
                || request()->is('maintenance/equipment/history*')
                || request()->is('maintenance/lifespan-broadcasts*');
        @endphp
        <div class="menu-group {{ $managementActive ? 'is-open' : '' }}" data-menu-group>
            <button
                type="button"
                class="menu-item menu-group-toggle {{ $managementActive ? 'active-parent' : '' }}"
                data-menu-group-toggle
                aria-expanded="{{ $managementActive ? 'true' : 'false' }}"
            >
                <i class="h-5 w-5" data-lucide="package"></i>
                <span>Management</span>
                <span class="menu-group-trail">
                    <i data-lucide="chevron-down" class="menu-group-chevron"></i>
                </span>
            </button>
            <div class="menu-sub" @if (! $managementActive) hidden @endif>
                <a
                    href="/maintenance/equipment/inventory"
                    class="menu-sub-item {{ request()->is('maintenance/equipment/inventory') || request()->is('maintenance/equipment/inventory/*') ? 'active' : '' }}"
                >
                    <i data-lucide="package"></i>
                    <span>Equipment in Storage</span>
                </a>
                <a
                    href="/maintenance/equipment/deployed"
                    class="menu-sub-item {{ request()->is('maintenance/equipment/deployed') || request()->is('maintenance/equipment/deployed/*') ? 'active' : '' }}"
                >
                    <i data-lucide="boxes"></i>
                    <span>Deployed Equipment</span>
                </a>
            </div>
        </div>

        <div class="menu-group {{ $equipmentActive ? 'is-open' : '' }}" data-menu-group>
            <button
                type="button"
                class="menu-item menu-group-toggle {{ $equipmentActive ? 'active-parent' : '' }}"
                data-menu-group-toggle
                aria-expanded="{{ $equipmentActive ? 'true' : 'false' }}"
            >
                <i class="h-5 w-5" data-lucide="wrench"></i>
                <span>Operations</span>
                <span class="menu-group-trail">
                    <i data-lucide="chevron-down" class="menu-group-chevron"></i>
                </span>
            </button>
            <div class="menu-sub" @if (! $equipmentActive) hidden @endif>
                <a
                    href="{{ route('maintenance.lifespan-broadcasts.index') }}"
                    class="menu-sub-item {{ request()->is('maintenance/lifespan-broadcasts*') ? 'active' : '' }}"
                >
                    <i data-lucide="hourglass"></i>
                    <span>Lifespan broadcasts</span>
                </a>

                <a
                    href="/maintenance/equipment/transfer-requests"
                    class="menu-sub-item {{ request()->is('maintenance/equipment/transfer-requests*') ? 'active' : '' }}"
                >
                    <i data-lucide="shield-check"></i>
                    <span>Transfer Requests</span>
                </a>

                <a
                    href="/maintenance/property-assignments"
                    class="menu-sub-item {{ request()->is('maintenance/property-assignments*') ? 'active' : '' }}"
                >
                    <i data-lucide="user-round-check"></i>  
                    <span>Property Assignments</span>
                </a>

                <!--<a
                    href="/maintenance/replacement-suggestions"
                    class="menu-sub-item {{ request()->is('maintenance/replacement-suggestions*') ? 'active' : '' }}"
                >
                    <i data-lucide="hourglass"></i>
                    <span>Replacement suggestions</span>
                </a>-->

                <a
                    href="/maintenance/disposal"
                    class="menu-sub-item {{ request()->is('maintenance/disposal*') ? 'active' : '' }}"
                >
                    <i data-lucide="trash-2"></i>
                    <span>Equipment Disposal</span>
                </a>

                <a
                    href="/maintenance/equipment/history"
                    class="menu-sub-item {{ request()->is('maintenance/equipment/history*') ? 'active' : '' }}"
                >
                    <i data-lucide="history"></i>
                    <span>Equipment History</span>
                </a>
            </div>
        </div>
    </div>

    <!--<div class="user-card">
        <div class="avatar">AV</div>
        <div>
            <h4>Aljon Vega</h4>
            <p>Maintenance Personnel</p>
        </div>
    </div>-->
</div>

<style>
    /* ======================================
   SIDEBAR
====================================== */
    #sidebar {
        width: 280px;
        height: 100vh;
        max-height: 100vh;
        min-height: 0;
        overflow: hidden;
        background: #0d1120;
        color: white;
        display: flex;
        flex-direction: column;
        flex-shrink: 0;
        border-right: 1px solid rgba(255, 255, 255, 0.05);
    }

    /* ======================================
   SCROLLABLE CONTENT
====================================== */
    .sidebar-content {
        flex: 1 1 auto;
        min-height: 0;
        overflow-y: auto;
        overflow-x: hidden;
        padding: 0 20px 32px 20px;
        overscroll-behavior: contain;
    }
    

    /* ======================================
   SCROLLBAR
====================================== */
    .sidebar-content::-webkit-scrollbar {
        width: 6px;
    }
    .sidebar-content::-webkit-scrollbar-thumb {
        background: #2d3748;
        border-radius: 999px;
    }
    .sidebar-content::-webkit-scrollbar-thumb:hover {
        background: #4a5568;
    }

    /* ======================================
   HEADER
====================================== */
    .sidebar-header {
        display: flex;
        align-items: center;
        gap: 14px;
        flex-shrink: 0;
        /*margin-bottom: 32px;*/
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

    /* SEARCH INPUT */
    .sidebar-search {
        position: relative;
        background: #111827;
        border: 1px solid rgba(255, 255, 255, 0.05);
        border-radius: 10px;
        display: flex;
        align-items: center;
        gap: 8px;
        padding: 0;
        height: 38px;
        margin-bottom: 18px;
        font-size: 14px;
    }
    .sidebar-search i {
        width: 14px;
        height: 14px;
        color: #64748b;
    }

    /* ======================================
   QUICK ACTIONS
====================================== */
    .quick-actions {
        display: grid;
        grid-template-columns: repeat(2, 1fr);
        gap: 8px;
        margin-bottom: 20px;
    }
    .quick-card {
        height: 70px;
        background: #111827;
        border: 1px solid rgba(255, 255, 255, 0.05);
        border-radius: 12px;
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        gap: 6px;
        text-decoration: none;
        color: #cbd5e1;
        transition: all 0.2s ease;
    }
    .quick-card:hover {
        background: #182235;
        border-color: #2563eb;
        transform: translateY(-2px);
    }
    .quick-card i {
        width: 16px;
        height: 16px;
        color: #60a5fa;
        transition: all 0.2s ease;
    }
    .quick-card span {
        font-size: 11px;
        font-weight: 500;
    }

    /* NEW BLUE ACTIVE STATE STATE FOR QUICK ACTIONS */
    .quick-card.active {
        border: 1.5px solid #2563eb !important;
        color: #cbd5e1;
        font-weight: 600;
        box-shadow: 0 0 12px rgba(37, 99, 235, 0.2);
    }
    .quick-card.active i {
        color: #3b82f6;
    }

    /* ======================================
   SECTION TITLE
====================================== */

.menu-title {
    font-size: 11px;

    font-weight: 700;

    letter-spacing: 1.5px;

    color: #64748b;

    margin-top: 28px;

    margin-bottom: 10px;


    /*
    REMOVE THE EXTRA INDENTATION.

    sidebar-content ALREADY PROVIDES 20px.
    */

    padding-left: 0;

    transition: all 0.3s ease;
}

.sidebar-content > .menu-title:first-child {
    margin-top: 0;
}

    

    /* ======================================
   MENU ITEMS
====================================== */

.menu-item {
    position: relative;

    height: 48px;

    display: flex;
    align-items: center;

    gap: 12px;

    /*
    IMPORTANT:

    sidebar-content already has 20px padding.

    DO NOT add another 14px horizontal padding.

    This makes the menu icon align with:
    PaAyo logo
    Search box
    Quick Actions
    */

    padding: 0;

    border-radius: 0;

    color: #94a3b8;

    text-decoration: none;

    font-size: 14px;

    font-weight: 400;

    margin-bottom: 2px;

    transition:
        color 0.2s ease,
        opacity 0.2s ease;
}


/* ======================================
   MENU ICON

   LUCIDE CONVERTS <i> INTO <svg>
====================================== */

.menu-item svg {
    width: 18px;

    height: 18px;

    flex-shrink: 0;

    color: #94a3b8;

    stroke: currentColor;

    transition: color 0.2s ease;
}


/* ======================================
   MENU TEXT
====================================== */

.menu-item span {
    color: inherit;
}

.menu-count {
    margin-left: auto;
    min-width: 20px;
    height: 20px;
    padding: 0 6px;
    border-radius: 6px;
    background: rgba(251, 191, 36, 0.15);
    border: 1px solid rgba(251, 191, 36, 0.3);
    color: #fcd34d !important;
    font-size: 11px;
    font-weight: 600;
    line-height: 1;
    display: inline-flex;
    align-items: center;
    justify-content: center;
}

.menu-item.active .menu-count {
    background: rgba(251, 191, 36, 0.2);
    border-color: rgba(251, 191, 36, 0.4);
    color: #fde68a !important;
}

/* ======================================
   COLLAPSIBLE MENU GROUP
====================================== */

.menu-group {
    margin-bottom: 2px;
}

.menu-group-toggle {
    width: 100%;
    border: 0;
    background: transparent;
    cursor: pointer;
    text-align: left;
}

.menu-group-trail {
    margin-left: auto;
    display: inline-flex;
    align-items: center;
    gap: 8px;
}

.menu-group-toggle .menu-count {
    margin-left: 0;
}

.menu-group-toggle .menu-group-chevron {
    width: 16px;
    height: 16px;
    color: #64748b;
    transition: transform 0.2s ease, color 0.2s ease;
}

.menu-group.is-open > .menu-group-toggle .menu-group-chevron {
    transform: rotate(180deg);
    color: #94a3b8;
}

.menu-group-toggle.active-parent,
.menu-group-toggle.active-parent span:not(.menu-count) {
    color: #ffffff;
    font-weight: 600;
}

.menu-group-toggle.active-parent svg:not(.menu-group-chevron) {
    color: #fbbf24;
    stroke: #fbbf24;
}

.menu-sub {
    display: grid;
    gap: 2px;
    padding: 2px 0 8px 18px;
    border-left: 1px solid rgba(148, 163, 184, 0.18);
    margin: 0 0 4px 8px;
}

.menu-sub[hidden] {
    display: none;
}

.menu-sub-item {
    position: relative;
    display: flex;
    align-items: center;
    gap: 10px;
    min-height: 38px;
    padding: 0 8px 0 4px;
    border-radius: 8px;
    color: #94a3b8;
    text-decoration: none;
    font-size: 13px;
    font-weight: 400;
    transition: color 0.2s ease, background 0.2s ease;
}

.menu-sub-item svg {
    width: 15px;
    height: 15px;
    flex-shrink: 0;
    color: inherit;
}

.menu-sub-item:hover {
    color: #ffffff;
    background: rgba(255, 255, 255, 0.04);
}

.menu-sub-item.active {
    color: #fbbf24;
    background: rgba(251, 191, 36, 0.08);
    font-weight: 500;
}

.menu-sub-item.active svg {
    color: #fbbf24;
}

.menu-sub-item .menu-count {
    margin-left: auto;
}


/* ======================================
   MENU HOVER
====================================== */

.menu-item:hover {
    color: #ffffff;

    background: transparent;
}


.menu-item:hover svg {
    color: #ffffff;

    stroke: #ffffff;
}


/* ======================================
   ACTIVE MENU ITEM
====================================== */

.menu-item.active {
    background: transparent;

    color: #ffffff;

    font-weight: 600;
}


/* ======================================
   ACTIVE LEFT INDICATOR
====================================== */

.menu-item.active::before {
    content: "";

    position: absolute;


    /*
    MOVE THROUGH sidebar-content
    20px LEFT PADDING.

    THIS MAKES IT TOUCH THE SIDEBAR EDGE.
    */

    left: -20px;


    top: 50%;

    transform: translateY(-50%);


    width: 5px;

    height: 32px;


    background: #fff200;


    border-radius: 0 5px 5px 0;
}


/* ======================================
   ACTIVE ICON

   USE SVG BECAUSE OF LUCIDE
====================================== */

.menu-item.active svg {
    color: #fff200 !important;

    stroke: #fff200 !important;
}


/* ======================================
   ACTIVE TEXT
====================================== */

.menu-item.active span {
    color: #ffffff;
}

    /* ======================================
   USER CARD
====================================== */
    .user-card {
        flex-shrink: 0;
        margin: 16px;
        padding: 14px;
        background: #1a2234;
        border-radius: 18px;
        display: flex;
        align-items: center;
        gap: 12px;
        border: 1px solid rgba(255, 255, 255, 0.05);
    }
    .avatar {
        width: 44px;
        height: 44px;
        border-radius: 12px;
        background: linear-gradient(135deg, #8b5cf6, #6366f1);
        display: flex;
        align-items: center;
        justify-content: center;
        font-weight: 700;
    }
    .user-card h4 {
        font-size: 14px;
        font-weight: 600;
    }
    .user-card p {
        font-size: 12px;
        color: #94a3b8;
        margin-top: 2px;
    }

    .section-highlight {
        color: #fff200 !important;
        text-shadow: 0 0 10px rgba(255, 242, 0, 0.5);
    }

    .sidebar-dropdown {
        width: 100%;
        position: relative;
    }
    .dropdown-trigger {
        width: 100%;
        height: 38px;
        display: flex;
        align-items: center;
        justify-content: space-between;
        cursor: pointer;
        padding: 0 12px;
    }
    .dropdown-menu {
        display: none;
        position: absolute;
        top: 45px;
        left: 0;
        width: 100%;
        background: #111827;
        border: 1px solid rgba(255, 255, 255, 0.08);
        border-radius: 12px;
        overflow: hidden;
        z-index: 999;
        box-shadow: 0 10px 30px rgba(0, 0, 0, 0.35);
    }
    .dropdown-item {
        padding: 12px 14px;
        cursor: pointer;
        transition: 0.2s;
        font-size: 14px;
    }
    .dropdown-item:hover {
        background: #1f2937;
        color: #fff200;
    }
</style>

<script>
    // =====================================================
    // SIDEBAR ELEMENTS
    // =====================================================

    const trigger =
        document.getElementById("dropdownTrigger");

    const menu =
        document.getElementById("dropdownMenu");

    const selected =
        document.getElementById("selectedSection");

    const sidebarContent =
        document.querySelector(".sidebar-content");


    // =====================================================
    // SIDEBAR STORAGE KEY
    // =====================================================

    const sidebarScrollKey =
        "maintenanceSidebarScrollPosition";


    // =====================================================
    // SEARCH DROPDOWN OPEN / CLOSE
    // =====================================================

    if (trigger && menu) {

        trigger.addEventListener("click", () => {

            menu.style.display =
                menu.style.display === "block"
                    ? "none"
                    : "block";

        });

    }


    // =====================================================
    // SEARCH DROPDOWN SECTION NAVIGATION
    // =====================================================

    document
        .querySelectorAll(".dropdown-item")
        .forEach((item) => {

            item.addEventListener("click", () => {

                // =====================================================
                // UPDATE SEARCH LABEL
                // =====================================================

                if (selected) {

                    selected.textContent =
                        item.textContent.trim();

                }


                // =====================================================
                // GET TARGET SECTION
                // =====================================================

                const target =
                    document.getElementById(
                        item.dataset.target
                    );


                if (target && sidebarContent) {

                    // =====================================================
                    // GET SEARCH AREA HEIGHT
                    // =====================================================

                    const searchArea =
                        document.querySelector(
                            ".sidebar-search"
                        );

                    const searchHeight =
                        searchArea?.offsetHeight ?? 0;


                    // =====================================================
                    // SCROLL TO SELECTED SECTION
                    // =====================================================

                    sidebarContent.scrollTo({

                        top:
                            target.offsetTop
                            - searchHeight
                            - 20,

                        behavior: "smooth",

                    });


                    // =====================================================
                    // HIGHLIGHT SELECTED SECTION
                    // =====================================================

                    target.classList.add(
                        "section-highlight"
                    );


                    setTimeout(() => {

                        target.classList.remove(
                            "section-highlight"
                        );

                    }, 2000);

                }


                // =====================================================
                // CLOSE SEARCH DROPDOWN
                // =====================================================

                if (menu) {

                    menu.style.display = "none";

                }

            });

        });


    // =====================================================
    // CLOSE SEARCH DROPDOWN WHEN CLICKING OUTSIDE
    // =====================================================

    document.addEventListener("click", (event) => {

        if (!trigger || !menu) {
            return;
        }


        if (
            !trigger.contains(event.target) &&
            !menu.contains(event.target)
        ) {

            menu.style.display = "none";

        }

    });


    // =====================================================
    // COLLAPSIBLE MENU GROUPS
    // =====================================================

    const menuGroups = document.querySelectorAll("[data-menu-group]");

    const setMenuGroupOpen = (group, open) => {
        const toggle = group.querySelector("[data-menu-group-toggle]");
        const panel = group.querySelector(".menu-sub");
        if (!toggle || !panel) return;

        group.classList.toggle("is-open", open);
        panel.hidden = !open;
        toggle.setAttribute("aria-expanded", open ? "true" : "false");
    };

    menuGroups.forEach((group) => {
        const toggle = group.querySelector("[data-menu-group-toggle]");
        if (!toggle) return;

        toggle.addEventListener("click", () => {
            const willOpen = !group.classList.contains("is-open");

            if (willOpen) {
                menuGroups.forEach((other) => {
                    if (other !== group) setMenuGroupOpen(other, false);
                });
            }

            setMenuGroupOpen(group, willOpen);

            if (window.lucide && typeof window.lucide.createIcons === "function") {
                window.lucide.createIcons();
            }
        });
    });


    // =====================================================
    // SAVE SIDEBAR SCROLL POSITION
    // =====================================================

    if (sidebarContent) {

        sidebarContent.addEventListener("scroll", () => {

            sessionStorage.setItem(

                sidebarScrollKey,

                sidebarContent.scrollTop

            );

        });

    }


    // =====================================================
    // RESTORE SIDEBAR POSITION AFTER PAGE LOAD
    // =====================================================

    window.addEventListener("DOMContentLoaded", () => {

        if (!sidebarContent) {
            return;
        }


        // =====================================================
        // GET PREVIOUS SCROLL POSITION
        // =====================================================

        const savedScrollPosition =
            sessionStorage.getItem(
                sidebarScrollKey
            );


        // =====================================================
        // RESTORE PREVIOUS POSITION
        // =====================================================

        if (savedScrollPosition !== null) {

            sidebarContent.scrollTop =
                Number(savedScrollPosition);

        }


        // =====================================================
        // GET ACTIVE MENU ITEM
        // =====================================================

        const activeMenuItem =
            document.querySelector(
                ".menu-sub-item.active, .menu-item.active"
            );


        if (!activeMenuItem) {
            return;
        }


        // =====================================================
        // WAIT UNTIL BROWSER FINISHES LAYOUT
        // =====================================================

        requestAnimationFrame(() => {

            // =====================================================
            // GET CURRENT POSITIONS
            // =====================================================

            const sidebarRect =
                sidebarContent.getBoundingClientRect();

            const itemRect =
                activeMenuItem.getBoundingClientRect();


            // =====================================================
            // SAFE VISIBLE AREA
            // =====================================================

            const topPadding = 20;

            const bottomPadding = 20;


            // =====================================================
            // ACTIVE ITEM IS ABOVE VISIBLE AREA
            // =====================================================

            if (
                itemRect.top <
                sidebarRect.top + topPadding
            ) {

                sidebarContent.scrollTop -=

                    sidebarRect.top
                    + topPadding
                    - itemRect.top;

            }


            // =====================================================
            // ACTIVE ITEM IS BELOW VISIBLE AREA
            // =====================================================

            else if (
                itemRect.bottom >
                sidebarRect.bottom - bottomPadding
            ) {

                sidebarContent.scrollTop +=

                    itemRect.bottom
                    - sidebarRect.bottom
                    + bottomPadding;

            }


            // =====================================================
            // SAVE FINAL POSITION
            // =====================================================

            sessionStorage.setItem(

                sidebarScrollKey,

                sidebarContent.scrollTop

            );

        });

    });
</script>

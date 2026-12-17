{{-- borrowReadOnly hides the Return button; borrowProfileUrl (with __ID__) overrides the full profile link. --}}
@php
    $borrowReadOnly = $borrowReadOnly ?? false;
    $borrowProfileUrl = $borrowProfileUrl ?? null;
@endphp
    <!-- ===================================================== -->
    <!-- VIEW MODAL — slide-out details panel -->
    <!-- ===================================================== -->

    <div
        id="viewModal"
        class="fixed inset-0 z-[11000] hidden"
        onclick="if (event.target === this) closeViewModal()"
    >
        <div class="absolute inset-0 bg-gray-950/40"></div>

        <aside
            id="viewModalPanel"
            class="absolute inset-y-0 right-0 rounded-l-2xl flex h-full w-full max-w-md translate-x-full flex-col bg-white shadow-2xl transition-transform duration-300 ease-out sm:max-w-lg"
        >
            {{-- Header --}}
            <div class="flex shrink-0 items-start justify-between gap-4 border-b border-slate-200 px-6 py-5">
                <div class="min-w-0">
                    <h2 class="text-lg font-semibold tracking-tight text-slate-950">
                        Borrowing Details
                    </h2>
                    <p
                        id="viewSubtitle"
                        class="mt-1 text-sm text-slate-500"
                    >
                        Review borrowing record information.
                    </p>
                </div>

                <button
                    type="button"
                    onclick="closeViewModal()"
                    class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg text-slate-400 transition hover:bg-slate-100 hover:text-slate-700"
                    aria-label="Close modal"
                >
                    <i data-lucide="x" class="h-5 w-5"></i>
                </button>
            </div>

            {{-- Scrollable body --}}
            <div class="min-h-0 flex-1 overflow-y-auto">
                {{-- Profile summary --}}
                <div class="border-b border-slate-100 px-6 py-5">
                    <div class="flex items-start gap-4">
                        <div
                            id="viewAvatar"
                            class="flex h-16 w-16 shrink-0 items-center justify-center rounded-full bg-orange-100 text-lg font-semibold text-orange-700"
                        >
                            —
                        </div>

                        <div class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <h3
                                    id="viewBorrowerName"
                                    class="truncate text-base font-semibold text-slate-950"
                                >
                                    —
                                </h3>
                                <span
                                    id="viewStatusBadge"
                                    class="inline-flex items-center rounded-md bg-slate-100 px-2 py-0.5 text-[11px] font-semibold text-slate-600"
                                >
                                    —
                                </span>
                                <span
                                    id="viewDepartmentBadge"
                                    class="inline-flex items-center rounded-md bg-amber-50 px-2 py-0.5 text-[11px] font-semibold text-amber-700"
                                >
                                    —
                                </span>
                            </div>

                            <div class="mt-3 space-y-2">
                                <div class="flex items-center gap-2 text-sm text-slate-600">
                                    <i data-lucide="monitor" class="h-3.5 w-3.5 shrink-0 text-sky-600"></i>
                                    <span id="viewEquipmentMeta" class="truncate">—</span>
                                </div>
                                <div class="flex items-center gap-2 text-sm text-slate-600">
                                    <i data-lucide="map-pin" class="h-3.5 w-3.5 shrink-0 text-emerald-600"></i>
                                    <span id="viewDestinationMeta" class="truncate">—</span>
                                </div>
                            </div>
                        </div>
                    </div>

                    {{-- Multi-item unit switcher (matches Equipment Inventory Asset Details drawer) --}}
                    <div id="viewUnitSwitcherWrap" class="mt-4 hidden">
                        <div class="flex items-center gap-2">
                            <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-md bg-slate-100 text-slate-500">
                                <i data-lucide="tag" class="h-3.5 w-3.5"></i>
                            </span>
                            <div class="relative min-w-0 flex-1" id="viewUnitDropdownRoot">
                                <button
                                    type="button"
                                    id="viewUnitDropdownTrigger"
                                    onclick="toggleBorrowUnitDropdown(event)"
                                    aria-haspopup="listbox"
                                    aria-expanded="false"
                                    class="flex w-full items-center justify-between gap-2 rounded-lg border border-slate-200 bg-white px-3 py-2 text-left text-xs font-semibold text-slate-800 shadow-sm transition hover:border-slate-300 focus:border-[#0025cc] focus:outline-none focus:ring-2 focus:ring-blue-100"
                                >
                                    <span id="viewUnitDropdownLabel" class="truncate font-mono">—</span>
                                    <i id="viewUnitDropdownChevron" data-lucide="chevron-down" class="h-4 w-4 shrink-0 text-slate-400 transition-transform"></i>
                                </button>
                                <div
                                    id="viewUnitDropdownMenu"
                                    role="listbox"
                                    class="absolute left-0 right-0 top-[calc(100%+0.35rem)] z-40 hidden max-h-56 overflow-y-auto overscroll-contain rounded-xl border border-slate-200 bg-white p-1.5 shadow-xl"
                                ></div>
                            </div>
                            <button
                                type="button"
                                id="viewUnitCopyBtn"
                                onclick="copyBorrowDrawerAssetTag()"
                                class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg text-slate-400 transition hover:bg-slate-100 hover:text-slate-700"
                                title="Copy asset tag"
                                aria-label="Copy asset tag"
                            >
                                <i data-lucide="copy" class="h-3.5 w-3.5"></i>
                            </button>
                        </div>
                    </div>
                </div>

                {{-- Tabs --}}
                <div class="border-b border-slate-200 px-6">
                    <nav class="flex gap-6" aria-label="Borrowing details tabs">
                        <button
                            type="button"
                            data-view-tab="overview"
                            onclick="setViewTab('overview')"
                            class="view-tab relative -mb-px border-b-2 border-slate-950 py-3 text-sm font-semibold text-slate-950"
                        >
                            Overview
                        </button>
                        <button
                            type="button"
                            data-view-tab="equipment"
                            onclick="setViewTab('equipment')"
                            class="view-tab relative -mb-px border-b-2 border-transparent py-3 text-sm font-medium text-slate-500 transition hover:text-slate-800"
                        >
                            Equipment
                        </button>
                        <button
                            type="button"
                            data-view-tab="schedule"
                            onclick="setViewTab('schedule')"
                            class="view-tab relative -mb-px border-b-2 border-transparent py-3 text-sm font-medium text-slate-500 transition hover:text-slate-800"
                        >
                            Schedule
                        </button>
                        <button
                            type="button"
                            data-view-tab="notes"
                            onclick="setViewTab('notes')"
                            class="view-tab relative -mb-px border-b-2 border-transparent py-3 text-sm font-medium text-slate-500 transition hover:text-slate-800"
                        >
                            Notes
                        </button>
                    </nav>
                </div>

                {{-- Tab panels --}}
                <div class="px-6 py-5">
                    <div id="viewTabOverview" class="view-tab-panel space-y-4">
                        <h4 class="text-sm font-semibold text-slate-800">
                            Borrowing Information
                        </h4>
                        <div
                            id="viewOverviewRows"
                            class="divide-y divide-slate-100 overflow-hidden rounded-xl border border-slate-200 bg-white"
                        ></div>
                    </div>

                    <div id="viewTabEquipment" class="view-tab-panel hidden space-y-5">
                        <div id="viewEquipmentLoading" class="py-10 text-center text-sm text-slate-400">Loading equipment profile…</div>
                        <div id="viewEquipmentError" class="hidden rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-700"></div>
                        <div id="viewEquipmentContent" class="hidden space-y-5">
                            <div>
                                <div class="mb-3 flex items-center justify-between gap-3">
                                    <h4 class="text-sm font-semibold text-slate-800">Equipment profile</h4>
                                    <a id="viewEquipmentProfileLink" href="#" class="inline-flex items-center gap-1 text-xs font-semibold text-[#0025cc] hover:underline">
                                        Open full profile <i data-lucide="arrow-right" class="h-3 w-3"></i>
                                    </a>
                                </div>
                                <button
                                    type="button"
                                    id="viewEquipmentQrCard"
                                    onclick="openBorrowEquipmentQrLightbox()"
                                    class="mb-3 hidden w-full items-center gap-3 rounded-xl border border-slate-200 bg-slate-50/70 px-3 py-2.5 text-left transition hover:border-blue-200 hover:bg-blue-50/40"
                                    title="Click to enlarge QR code"
                                >
                                    <img
                                        id="viewEquipmentQrThumb"
                                        src=""
                                        alt="Equipment QR code"
                                        class="h-11 w-11 shrink-0 rounded-lg border border-slate-200 bg-white p-1 object-contain"
                                    >
                                    <div class="min-w-0 flex-1">
                                        <p class="text-[10px] font-bold uppercase tracking-[0.12em] text-slate-400">QR Code</p>
                                        <p id="viewEquipmentQrCodeText" class="truncate font-mono text-xs font-bold text-slate-900">—</p>
                                    </div>
                                    <span class="shrink-0 text-xs font-semibold text-[#0025cc]">View</span>
                                </button>
                                <div id="viewEquipmentRows" class="divide-y divide-slate-100 overflow-hidden rounded-xl border border-slate-200 bg-white"></div>
                            </div>
                            <div>
                                <div class="mb-3 flex items-center justify-between gap-3">
                                    <h4 class="text-sm font-semibold text-slate-800">Lifecycle timeline</h4>
                                    <span id="viewEquipmentTimelineNote" class="text-[11px] text-slate-400"></span>
                                </div>
                                <div id="viewEquipmentStages" class="mb-3 flex flex-wrap gap-2"></div>
                                <div id="viewEquipmentTimeline" class="space-y-0"></div>
                                <button id="viewEquipmentTimelineToggle" type="button" onclick="toggleBorrowTimeline()" class="mt-3 hidden items-center gap-1.5 text-sm font-semibold text-[#0025cc] hover:underline">
                                    <span id="viewEquipmentTimelineToggleIcon" class="inline-flex transition-transform">
                                        <i data-lucide="chevron-down" class="h-4 w-4"></i>
                                    </span>
                                    <span id="viewEquipmentTimelineToggleLabel">Show older events</span>
                                </button>
                            </div>
                        </div>
                    </div>

                    <div id="viewTabSchedule" class="view-tab-panel hidden space-y-4">
                        <h4 class="text-sm font-semibold text-slate-800">
                            Schedule
                        </h4>
                        <div
                            id="viewScheduleRows"
                            class="divide-y divide-slate-100 overflow-hidden rounded-xl border border-slate-200 bg-white"
                        ></div>
                    </div>

                    <div id="viewTabNotes" class="view-tab-panel hidden space-y-4">
                        <h4 class="text-sm font-semibold text-slate-800">
                            Purpose & return notes
                        </h4>
                        <div
                            id="viewNotesRows"
                            class="divide-y divide-slate-100 overflow-hidden rounded-xl border border-slate-200 bg-white"
                        ></div>
                    </div>
                </div>
            </div>

            {{-- Footer --}}
            <div class="flex shrink-0 items-center justify-end gap-2 border-t border-slate-200 bg-slate-50 px-6 py-4">
                <button
                    type="button"
                    id="viewPrintReleaseSlipBtn"
                    class="hidden inline-flex h-10 items-center justify-center gap-1.5 rounded-lg border border-slate-200 bg-white px-3.5 text-sm font-semibold text-slate-700 transition hover:bg-slate-50 hover:text-slate-950"
                >
                    <i data-lucide="file-check-2" class="h-4 w-4 text-slate-500"></i>
                    <span>Release slip</span>
                </button>

                <button
                    type="button"
                    id="viewPrintFineSlipBtn"
                    class="hidden inline-flex h-10 items-center justify-center gap-1.5 rounded-lg border border-slate-200 bg-white px-3.5 text-sm font-semibold text-slate-700 transition hover:bg-slate-50 hover:text-slate-950"
                >
                    <i data-lucide="printer" class="h-4 w-4 text-slate-500"></i>
                    <span>Print fine slip</span>
                </button>

                <button
                    type="button"
                    onclick="closeViewModal()"
                    class="inline-flex h-10 items-center justify-center rounded-lg border border-slate-200 bg-white px-4 text-sm font-semibold text-slate-700 transition hover:bg-slate-50"
                >
                    Close
                </button>

                @unless ($borrowReadOnly)
                    <button
                        type="button"
                        id="viewReturnButton"
                        class="hidden inline-flex h-10 items-center justify-center gap-2 rounded-lg bg-[#0025cc] px-4 text-sm font-semibold text-white transition hover:bg-blue-800"
                    >
                        <i data-lucide="archive-restore" class="h-4 w-4"></i>
                        Return equipment
                    </button>
                @endunless
            </div>
        </aside>
    </div>

{{-- Enlarged Equipment QR Lightbox (Borrowing Details) --}}
<div
    id="brwEquipmentQrLightbox"
    onclick="if (event.target === this) closeBorrowEquipmentQrLightbox();"
    class="fixed inset-0 z-[12000] hidden items-center justify-center bg-black/50 p-4"
    role="dialog"
    aria-modal="true"
    aria-labelledby="brwEquipmentQrLightboxTitle"
>
    <div class="relative w-full max-w-sm rounded-3xl border border-slate-200 bg-white p-6 text-center shadow-2xl">
        <button
            type="button"
            onclick="closeBorrowEquipmentQrLightbox()"
            class="absolute right-4 top-4 flex h-8 w-8 items-center justify-center rounded-lg text-slate-400 transition hover:bg-slate-100 hover:text-slate-900"
            aria-label="Close QR preview"
        >
            <i data-lucide="x" class="h-4 w-4"></i>
        </button>
        <p id="brwEquipmentQrLightboxTitle" class="truncate px-6 text-sm font-semibold text-slate-900"></p>
        <div class="mx-auto mt-4 inline-flex items-center justify-center rounded-2xl border border-slate-200 bg-white p-4">
            <img id="brwEquipmentQrLightboxImg" src="" alt="Equipment QR code" class="h-60 w-60 object-contain">
        </div>
        <p class="mt-4 text-[11px] font-bold uppercase tracking-[0.14em] text-slate-400">QR CODE</p>
        <p id="brwEquipmentQrLightboxCode" class="mt-1 break-all font-mono text-base font-bold tracking-wide text-slate-950"></p>
    </div>
</div>

<script>
        function escapeHtml(value) {
            return String(value ?? "")
                .replace(/&/g, "&amp;")
                .replace(/</g, "&lt;")
                .replace(/>/g, "&gt;")
                .replace(/"/g, "&quot;")
                .replace(/'/g, "&#39;");
        }

        function getBorrowerInitials(name) {
            const parts = String(name || "")
                .trim()
                .split(/\s+/)
                .filter(Boolean);

            if (!parts.length) return "?";
            if (parts.length === 1) return parts[0].slice(0, 2).toUpperCase();

            return (parts[0][0] + parts[parts.length - 1][0]).toUpperCase();
        }

        function formatViewDate(value) {
            if (!value || value === "null" || value === "undefined") return "—";

            const date = new Date(value);
            if (Number.isNaN(date.getTime())) return value;

            const hasTime = !/^\d{4}-\d{2}-\d{2}$/.test(String(value).trim())
                && (date.getHours() !== 0 || date.getMinutes() !== 0 || date.getSeconds() !== 0);

            if (!hasTime) {
                return date.toLocaleDateString("en-US", {
                    month: "short",
                    day: "numeric",
                    year: "numeric",
                });
            }

            return date.toLocaleString("en-US", {
                month: "short",
                day: "numeric",
                year: "numeric",
                hour: "numeric",
                minute: "2-digit",
            });
        }

        function statusBadgeClass(status) {
            switch (status) {
                case "Pending":
                    return "bg-amber-50 text-amber-800";
                case "Ready for Pickup":
                    return "bg-indigo-50 text-indigo-700";
                case "Borrowed":
                    return "bg-sky-50 text-sky-700";
                case "Returned":
                    return "bg-emerald-50 text-emerald-700";
                case "Overdue":
                    return "bg-rose-50 text-rose-700";
                case "Denied":
                    return "bg-slate-200 text-slate-700";
                case "Cancelled":
                    return "bg-slate-100 text-slate-600";
                default:
                    return "bg-slate-100 text-slate-600";
            }
        }

        function detailRow(label, valueHtml) {
            return `
                <div class="flex items-start justify-between gap-6 px-4 py-3.5">
                    <span class="shrink-0 text-sm text-slate-500">${label}</span>
                    <div class="min-w-0 text-right text-sm font-medium text-slate-900">
                        ${valueHtml}
                    </div>
                </div>
            `;
        }

        function setViewTab(tab) {
            const panels = {
                overview: document.getElementById("viewTabOverview"),
                equipment: document.getElementById("viewTabEquipment"),
                schedule: document.getElementById("viewTabSchedule"),
                notes: document.getElementById("viewTabNotes"),
            };

            Object.keys(panels).forEach(function (key) {
                panels[key].classList.toggle("hidden", key !== tab);
            });

            document.querySelectorAll(".view-tab").forEach(function (button) {
                const active = button.getAttribute("data-view-tab") === tab;
                button.classList.toggle("border-slate-950", active);
                button.classList.toggle("text-slate-950", active);
                button.classList.toggle("font-semibold", active);
                button.classList.toggle("border-transparent", !active);
                button.classList.toggle("text-slate-500", !active);
                button.classList.toggle("font-medium", !active);
            });
        }

        let borrowDrawerState = {
            record: null,
            items: [],
            activeIndex: 0,
            unitSearch: "",
            unitFilter: "all",
            flaggedOpen: false,
            flaggedSearch: "",
            flaggedFilter: "all",
        };

        function closeBorrowUnitDropdown() {
            const menu = document.getElementById("viewUnitDropdownMenu");
            const trigger = document.getElementById("viewUnitDropdownTrigger");
            const chev = document.getElementById("viewUnitDropdownChevron");
            if (menu) menu.classList.add("hidden");
            if (trigger) trigger.setAttribute("aria-expanded", "false");
            if (chev) chev.classList.remove("rotate-180");
        }

        function toggleBorrowUnitDropdown(event) {
            if (event) {
                event.preventDefault();
                event.stopPropagation();
            }
            const menu = document.getElementById("viewUnitDropdownMenu");
            const trigger = document.getElementById("viewUnitDropdownTrigger");
            const chev = document.getElementById("viewUnitDropdownChevron");
            if (!menu) return;
            const willOpen = menu.classList.contains("hidden");
            menu.classList.toggle("hidden", !willOpen);
            if (trigger) trigger.setAttribute("aria-expanded", willOpen ? "true" : "false");
            if (chev) chev.classList.toggle("rotate-180", willOpen);
        }

        document.addEventListener("click", function (e) {
            const root = document.getElementById("viewUnitDropdownRoot");
            if (root && !root.contains(e.target)) {
                closeBorrowUnitDropdown();
            }
        });

        function copyBorrowDrawerAssetTag() {
            const item = borrowDrawerState.items[borrowDrawerState.activeIndex];
            const tag = String((item && item.assetTag) || (borrowDrawerState.record && borrowDrawerState.record.assetTag) || "").trim();
            if (!tag) return;
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(tag).catch(() => {});
            }
            const btn = document.getElementById("viewUnitCopyBtn");
            if (btn) {
                btn.classList.add("text-emerald-600");
                setTimeout(() => btn.classList.remove("text-emerald-600"), 1200);
            }
        }

        function returnConditionBadgeHtml(cond) {
            const c = String(cond || "").trim();
            if (!c || c === "—") return "";
            if (c === "Damaged") {
                return '<span class="inline-flex items-center rounded-md px-2 py-0.5 text-[10px] font-semibold" style="background:#fef3c7;color:#92400e;border:1px solid #fde68a;">Damaged</span>';
            }
            if (c === "Missing") {
                return '<span class="inline-flex items-center rounded-md px-2 py-0.5 text-[10px] font-semibold" style="background:#ffe4e6;color:#be123c;border:1px solid #fecdd3;">Missing</span>';
            }
            if (c === "Good") {
                return '<span class="inline-flex items-center rounded-md px-2 py-0.5 text-[10px] font-semibold" style="background:#ecfdf5;color:#047857;border:1px solid #a7f3d0;">Good</span>';
            }
            return '<span class="inline-flex items-center rounded-md bg-slate-100 px-2 py-0.5 text-[10px] font-semibold text-slate-600">' + escapeHtml(c) + '</span>';
        }

        function getFlaggedBorrowUnits(items) {
            return (items || [])
                .map(function (it, i) {
                    return { item: it, index: i, cond: String(it.returnCondition || "").trim() };
                })
                .filter(function (entry) {
                    return entry.cond === "Damaged" || entry.cond === "Missing";
                });
        }

        function renderBorrowUnitOptionsHtml() {
            const items = borrowDrawerState.items || [];
            const idx = borrowDrawerState.activeIndex;
            const q = String(borrowDrawerState.unitSearch || "").trim().toLowerCase();
            const filter = borrowDrawerState.unitFilter || "all";

            const filtered = items
                .map(function (it, i) { return { item: it, index: i }; })
                .filter(function (entry) {
                    const it = entry.item;
                    const cond = String(it.returnCondition || "").trim();
                    if (filter === "flagged" && cond !== "Damaged" && cond !== "Missing") {
                        return false;
                    }
                    if (!q) return true;
                    const hay = [
                        it.assetTag || "",
                        it.equipment || "",
                        it.serialNumber || "",
                        cond,
                        it.status || "",
                        it.fromRoom || "",
                    ].join(" ").toLowerCase();
                    return hay.includes(q);
                });

            if (filtered.length === 0) {
                return '<p class="px-2.5 py-3 text-center text-[11px] text-slate-400">No matching units found.</p>';
            }

            return filtered.map(function (entry) {
                const it = entry.item;
                const i = entry.index;
                const isActive = i === idx;
                const primary = it.assetTag || it.equipment || ("Item #" + (i + 1));
                const cond = String(it.returnCondition || "").trim();
                const condPill = returnConditionBadgeHtml(cond);
                const subRight = !condPill ? (it.status || it.fromRoom || "—") : (it.fromRoom || "");

                return `
                    <button
                        type="button"
                        role="option"
                        aria-selected="${isActive ? "true" : "false"}"
                        onclick="selectBorrowDrawerUnit(${i})"
                        class="flex w-full items-center justify-between gap-3 rounded-lg px-2.5 py-2 text-left text-xs transition ${isActive ? "bg-blue-50 text-[#0025cc]" : "text-slate-700 hover:bg-slate-50"}"
                    >
                        <div class="min-w-0">
                            <p class="truncate font-mono font-semibold ${isActive ? "text-[#0025cc]" : "text-slate-900"}">${escapeHtml(primary)}</p>
                            ${it.assetTag && it.equipment ? `<p class="truncate text-[11px] ${isActive ? "text-blue-700/80" : "text-slate-500"}">${escapeHtml(it.equipment)}${subRight && condPill ? " · " + escapeHtml(subRight) : ""}</p>` : ""}
                        </div>
                        <span class="shrink-0 text-right text-[11px] ${isActive ? "font-semibold text-blue-700" : "text-slate-400"}">${condPill || escapeHtml(subRight)}</span>
                    </button>
                `;
            }).join("");
        }

        function setBorrowUnitSearch(val) {
            borrowDrawerState.unitSearch = String(val || "");
            const list = document.getElementById("viewUnitOptionsList");
            if (list) list.innerHTML = renderBorrowUnitOptionsHtml();
        }

        function setBorrowUnitFilter(mode, event) {
            if (event) {
                event.preventDefault();
                event.stopPropagation();
            }
            borrowDrawerState.unitFilter = mode === "flagged" ? "flagged" : "all";
            renderBorrowUnitSwitcher();
            const inp = document.getElementById("viewUnitSearchInput");
            if (inp) {
                inp.value = borrowDrawerState.unitSearch || "";
                inp.focus();
            }
        }

        function renderBorrowUnitSwitcher() {
            const wrap = document.getElementById("viewUnitSwitcherWrap");
            const labelEl = document.getElementById("viewUnitDropdownLabel");
            const menu = document.getElementById("viewUnitDropdownMenu");
            const copyBtn = document.getElementById("viewUnitCopyBtn");
            const items = borrowDrawerState.items;
            const idx = borrowDrawerState.activeIndex;

            if (!wrap || !labelEl || !menu) return;
            if (items.length <= 1) {
                wrap.classList.add("hidden");
                closeBorrowUnitDropdown();
                return;
            }

            wrap.classList.remove("hidden");
            const active = items[idx] || items[0];
            const activeCond = String(active.returnCondition || "").trim();
            const activeCondSuffix = activeCond ? (" · " + activeCond) : "";
            const activeLabel = (active.assetTag || active.equipment || "Item") + activeCondSuffix + " (" + (idx + 1) + " of " + items.length + ")";
            labelEl.textContent = activeLabel;
            if (copyBtn) {
                copyBtn.classList.toggle("hidden", !active.assetTag);
            }

            const flaggedCount = getFlaggedBorrowUnits(items).length;
            const showControls = items.length > 5;
            const controlsHtml = showControls
                ? `
                    <div class="sticky top-0 z-10 mb-1.5 border-b border-slate-100 bg-white px-1 pb-2 pt-1" onclick="event.stopPropagation()">
                        <input
                            type="text"
                            id="viewUnitSearchInput"
                            value="${escapeHtml(borrowDrawerState.unitSearch || "")}"
                            oninput="setBorrowUnitSearch(this.value)"
                            placeholder="Search ${items.length} units by tag or name..."
                            class="w-full rounded-lg border border-slate-200 bg-slate-50 px-2.5 py-1.5 text-xs text-slate-800 outline-none focus:border-[#0025cc] focus:bg-white"
                        >
                        ${flaggedCount > 0 ? `
                            <div class="mt-1.5 flex items-center gap-1.5">
                                <button
                                    type="button"
                                    onclick="setBorrowUnitFilter('all', event)"
                                    class="rounded-md px-2 py-0.5 text-[10px] font-semibold transition"
                                    style="${borrowDrawerState.unitFilter === "all" ? "background:#0025cc;color:#ffffff;" : "background:#f1f5f9;color:#475569;"}"
                                >All (${items.length})</button>
                                <button
                                    type="button"
                                    onclick="setBorrowUnitFilter('flagged', event)"
                                    class="rounded-md px-2 py-0.5 text-[10px] font-semibold transition"
                                    style="${borrowDrawerState.unitFilter === "flagged" ? "background:#b45309;color:#ffffff;" : "background:#fef3c7;color:#92400e;"}"
                                >Flagged (${flaggedCount})</button>
                            </div>
                        ` : ""}
                    </div>
                `
                : "";

            menu.innerHTML = controlsHtml + '<div id="viewUnitOptionsList">' + renderBorrowUnitOptionsHtml() + "</div>";
        }

        function renderFlaggedUnitsListHtml() {
            const flagged = getFlaggedBorrowUnits(borrowDrawerState.items);
            const q = String(borrowDrawerState.flaggedSearch || "").trim().toLowerCase();
            const filter = borrowDrawerState.flaggedFilter || "all";

            const matches = flagged.filter(function (entry) {
                if (filter !== "all" && entry.cond !== filter) return false;
                if (!q) return true;
                const hay = [
                    entry.item.assetTag || "",
                    entry.item.equipment || "",
                    entry.item.serialNumber || "",
                    entry.cond,
                ].join(" ").toLowerCase();
                return hay.includes(q);
            });

            if (matches.length === 0) {
                return '<p class="py-2.5 text-center text-[11px] text-amber-800/70">No matching flagged units.</p>';
            }

            return matches.map(function (entry) {
                const tagText = entry.item.assetTag || entry.item.equipment || ("Item #" + (entry.index + 1));
                const isSelected = entry.index === borrowDrawerState.activeIndex;
                return `
                    <button
                        type="button"
                        onclick="selectBorrowDrawerUnit(${entry.index})"
                        class="flex w-full items-center justify-between gap-2 rounded-lg px-2.5 py-1.5 text-left text-xs transition ${isSelected ? "bg-amber-100/90" : "bg-white hover:bg-amber-50"}"
                        style="${isSelected ? "border:1px solid #d97706;" : "border:1px solid #fde68a;"}"
                    >
                        <div class="min-w-0">
                            <span class="block truncate font-mono text-[11px] font-semibold text-slate-900">${escapeHtml(tagText)}</span>
                            ${entry.item.assetTag && entry.item.equipment ? `<span class="block truncate text-[10px] text-slate-500">${escapeHtml(entry.item.equipment)}</span>` : ""}
                        </div>
                        ${returnConditionBadgeHtml(entry.cond)}
                    </button>
                `;
            }).join("");
        }

        function toggleFlaggedUnitsPanel() {
            borrowDrawerState.flaggedOpen = !borrowDrawerState.flaggedOpen;
            renderBorrowDrawerForActiveUnit();
            if (borrowDrawerState.flaggedOpen) {
                const inp = document.getElementById("viewFlaggedSearchInput");
                if (inp) setTimeout(() => inp.focus(), 20);
            }
        }

        function setFlaggedUnitsSearch(val) {
            borrowDrawerState.flaggedSearch = String(val || "");
            const list = document.getElementById("viewFlaggedList");
            if (list) list.innerHTML = renderFlaggedUnitsListHtml();
        }

        function setFlaggedUnitsFilter(mode) {
            borrowDrawerState.flaggedFilter = mode;
            renderBorrowDrawerForActiveUnit();
            const inp = document.getElementById("viewFlaggedSearchInput");
            if (inp) {
                inp.value = borrowDrawerState.flaggedSearch || "";
                inp.focus();
            }
        }

        function renderBorrowDrawerForActiveUnit() {
            const record = borrowDrawerState.record;
            if (!record) return;

            const items = borrowDrawerState.items;
            const unit = items[borrowDrawerState.activeIndex] || null;
            const isMulti = items.length > 1;

            const safeBorrower = record.borrower || "Unknown borrower";
            const safeDepartment = record.department || "No department";
            const safeSlip = record.slipNo || "";
            const safeSource = record.source === "online" ? "online" : "admin";
            const safeEventLocation = record.eventLocation || "";

            const unitEquipment = (unit && unit.equipment) || record.equipment || "—";
            const unitAssetTag = (unit ? unit.assetTag : record.assetTag) || "";
            const unitQuantity = (unit && unit.quantity) || record.quantity || 1;
            const unitStatus = (unit && unit.status) || record.status || "Unknown";
            const unitRejection = (unit ? unit.rejectionReason : record.rejectionReason) || "";
            const unitBorrowDate = (unit && unit.borrowDate) || record.borrowDate;
            const unitExpectedReturn = (unit && unit.expectedReturn) || record.expectedReturn;
            const unitActualReturn = unit ? unit.actualReturn : record.actualReturn;
            const unitConditionOut = (unit ? unit.conditionOut : record.conditionOut) || "—";
            const unitReturnCondition = (unit ? unit.returnCondition : record.returnCondition) || "—";
            const unitReturnedTo = (unit ? unit.returnedTo : record.returnedTo) || "—";
            const unitReturnedBy = (unit ? unit.returnedBy : record.returnedBy) || "—";
            const unitDecidedBy = (unit ? unit.decidedBy : record.decidedBy) || record.decidedBy || "";
            const unitDecidedAt = (unit ? unit.decidedAt : record.decidedAt) || record.decidedAt || "";
            const unitReleasedBy = (unit ? unit.releasedBy : record.releasedBy) || record.releasedBy || "";
            const unitReleasedAt = (unit ? unit.releasedAt : record.releasedAt) || record.releasedAt || "";
            const unitPurpose = (unit && unit.purpose) || record.purpose || "—";
            const unitReturnRemarks = (unit ? unit.returnRemarks : record.returnRemarks) || "—";
            const unitEquipmentId = (unit && unit.equipmentId) || record.equipmentId;

            document.getElementById("viewEquipmentMeta").textContent = unitEquipment + (unitAssetTag ? " · " + unitAssetTag : "");
            document.getElementById("viewDestinationMeta").textContent = safeEventLocation || "—";

            const statusBadge = document.getElementById("viewStatusBadge");
            statusBadge.textContent = unitStatus;
            statusBadge.className =
                "inline-flex items-center rounded-md px-2 py-0.5 text-[11px] font-semibold " +
                statusBadgeClass(unitStatus);

            const flaggedUnits = isMulti ? getFlaggedBorrowUnits(items) : [];
            let flaggedBannerHtml = "";
            if (flaggedUnits.length > 0 && flaggedUnits.length <= 3) {
                flaggedBannerHtml =
                    '<div class="mb-3 rounded-xl border p-3 text-xs" style="background:#fffbeb;border-color:#fde68a;">' +
                    '<p class="mb-2 text-[11px] font-bold uppercase tracking-wide" style="color:#92400e;">Flagged units on this slip — click to inspect</p>' +
                    '<div class="flex flex-wrap gap-1.5">' +
                    flaggedUnits.map(function (entry) {
                        const tagText = entry.item.assetTag || entry.item.equipment || ("Item #" + (entry.index + 1));
                        const isSelected = entry.index === borrowDrawerState.activeIndex;
                        const pillStyle = entry.cond === "Missing"
                            ? (isSelected ? "background:#be123c;color:#ffffff;border:1px solid #be123c;" : "background:#fff1f2;color:#be123c;border:1px solid #fecdd3;")
                            : (isSelected ? "background:#b45309;color:#ffffff;border:1px solid #b45309;" : "background:#ffffff;color:#92400e;border:1px solid #fcd34d;");
                        return '<button type="button" onclick="selectBorrowDrawerUnit(' + entry.index + ')" class="inline-flex items-center gap-1.5 rounded-lg px-2.5 py-1 font-mono text-[11px] font-semibold transition hover:opacity-90" style="' + pillStyle + '">' +
                            '<span>' + escapeHtml(tagText) + '</span>' +
                            '<span class="font-sans text-[10px] opacity-90">· ' + escapeHtml(entry.cond) + '</span>' +
                            '</button>';
                    }).join("") +
                    '</div></div>';
            } else if (flaggedUnits.length > 3) {
                const dmgCnt = flaggedUnits.filter(function (e) { return e.cond === "Damaged"; }).length;
                const misCnt = flaggedUnits.filter(function (e) { return e.cond === "Missing"; }).length;
                const countParts = [];
                if (dmgCnt > 0) countParts.push(dmgCnt + " Damaged");
                if (misCnt > 0) countParts.push(misCnt + " Missing");
                const isOpen = Boolean(borrowDrawerState.flaggedOpen);
                const filterPills = (dmgCnt > 0 && misCnt > 0)
                    ? '<div class="mt-2 flex items-center gap-1.5">' +
                        '<button type="button" onclick="setFlaggedUnitsFilter(\'all\')" class="rounded-md px-2 py-0.5 text-[10px] font-semibold" style="' + (borrowDrawerState.flaggedFilter === "all" ? "background:#92400e;color:#ffffff;" : "background:#ffffff;color:#92400e;border:1px solid #fde68a;") + '">All (' + flaggedUnits.length + ')</button>' +
                        '<button type="button" onclick="setFlaggedUnitsFilter(\'Damaged\')" class="rounded-md px-2 py-0.5 text-[10px] font-semibold" style="' + (borrowDrawerState.flaggedFilter === "Damaged" ? "background:#b45309;color:#ffffff;" : "background:#ffffff;color:#92400e;border:1px solid #fde68a;") + '">Damaged (' + dmgCnt + ')</button>' +
                        '<button type="button" onclick="setFlaggedUnitsFilter(\'Missing\')" class="rounded-md px-2 py-0.5 text-[10px] font-semibold" style="' + (borrowDrawerState.flaggedFilter === "Missing" ? "background:#be123c;color:#ffffff;" : "background:#fff1f2;color:#be123c;border:1px solid #fecdd3;") + '">Missing (' + misCnt + ')</button>' +
                      '</div>'
                    : "";

                flaggedBannerHtml =
                    '<div class="mb-3 rounded-xl border p-3 text-xs" style="background:#fffbeb;border-color:#fde68a;">' +
                    '<button type="button" onclick="toggleFlaggedUnitsPanel()" class="flex w-full items-center justify-between gap-2 text-left">' +
                        '<div>' +
                            '<p class="text-[11px] font-bold uppercase tracking-wide" style="color:#92400e;">Flagged units (' + flaggedUnits.length + ')</p>' +
                            '<p class="mt-0.5 text-[11px]" style="color:#b45309;">' + escapeHtml(countParts.join(" · ")) + '</p>' +
                        '</div>' +
                        '<span class="inline-flex shrink-0 items-center gap-1 rounded-lg bg-white px-2.5 py-1 text-[11px] font-semibold" style="color:#92400e;border:1px solid #fcd34d;">' +
                            (isOpen ? 'Hide ▲' : 'Search / View ▼') +
                        '</span>' +
                    '</button>' +
                    (isOpen
                        ? '<div class="mt-2.5 border-t pt-2.5" style="border-color:#fde68a;">' +
                            '<input type="text" id="viewFlaggedSearchInput" value="' + escapeHtml(borrowDrawerState.flaggedSearch || "") + '" oninput="setFlaggedUnitsSearch(this.value)" placeholder="Search flagged asset tag or equipment..." class="w-full rounded-lg border bg-white px-2.5 py-1.5 text-xs text-slate-800 outline-none" style="border-color:#fcd34d;">' +
                            filterPills +
                            '<div id="viewFlaggedList" class="mt-2 max-h-40 space-y-1.5 overflow-y-auto pr-0.5">' + renderFlaggedUnitsListHtml() + '</div>' +
                          '</div>'
                        : '') +
                    '</div>';
            }

            document.getElementById("viewOverviewRows").innerHTML = flaggedBannerHtml + [
                detailRow(
                    "Slip No.",
                    safeSlip
                        ? '<span class="font-mono text-sm font-semibold tracking-wide text-slate-800">' + escapeHtml(safeSlip) + '</span>'
                        : "—"
                ),
                detailRow(
                    "Source",
                    safeSource === "online"
                        ? '<span class="inline-flex items-center rounded-md bg-indigo-50 px-2.5 py-1 text-[11px] font-semibold text-indigo-700 ring-1 ring-indigo-100">Online request</span>'
                        : '<span class="inline-flex items-center rounded-md bg-slate-100 px-2.5 py-1 text-[11px] font-semibold text-slate-600">Desk / admin</span>'
                ),
                detailRow("Location", escapeHtml(safeEventLocation || "—")),
                detailRow("Equipment", escapeHtml(unitEquipment) + (unitAssetTag ? '<span class="block font-mono text-xs font-normal text-slate-500">' + escapeHtml(unitAssetTag) + "</span>" : "")),
                detailRow("Borrower", escapeHtml(safeBorrower)),
                detailRow("Department", escapeHtml(safeDepartment)),
                detailRow(
                    "Quantity",
                    '<span class="inline-flex min-w-8 items-center justify-center rounded-lg bg-slate-100 px-2.5 py-1 text-sm font-semibold text-slate-700">' +
                        escapeHtml(unitQuantity || "—") +
                        "</span>" +
                        (isMulti ? '<span class="ml-1.5 text-xs font-normal text-slate-400">(of ' + items.length + ' on slip)</span>' : "")
                ),
                detailRow(
                    "Status",
                    '<span class="inline-flex items-center rounded-md px-2.5 py-1 text-[11px] font-medium ' +
                        statusBadgeClass(unitStatus) +
                        '">' +
                        escapeHtml(unitStatus) +
                        "</span>"
                ),
                ...(unitReturnCondition && unitReturnCondition !== "—"
                    ? [detailRow("Return condition", returnConditionBadgeHtml(unitReturnCondition))]
                    : []),
                ...((unitStatus === "Denied" || unitStatus === "Cancelled") && unitRejection
                    ? [detailRow(unitStatus === "Cancelled" ? "Cancellation reason" : "Denial reason", escapeHtml(unitRejection))]
                    : []),
            ].join("");

            document.getElementById("viewScheduleRows").innerHTML = [
                detailRow(
                    "Borrow date",
                    '<span class="inline-flex items-center gap-1.5"><i data-lucide="calendar" class="h-3.5 w-3.5 text-sky-600"></i>' +
                        escapeHtml(formatViewDate(unitBorrowDate)) +
                        "</span>"
                ),
                detailRow(
                    "Expected return",
                    '<span class="inline-flex items-center gap-1.5"><i data-lucide="clock" class="h-3.5 w-3.5 text-amber-600"></i>' +
                        escapeHtml(formatViewDate(unitExpectedReturn)) +
                        "</span>"
                ),
                detailRow(
                    "Actual return",
                    unitActualReturn
                        ? '<span class="inline-flex items-center gap-1.5"><i data-lucide="check-circle-2" class="h-3.5 w-3.5 text-emerald-600"></i>' +
                            escapeHtml(formatViewDate(unitActualReturn)) +
                            "</span>"
                        : '<span class="' + (unitStatus === "Overdue" ? "font-semibold text-rose-600" : "text-slate-500") + '">Not returned yet</span>'
                ),
                ...(unitDecidedBy || unitDecidedAt
                    ? [detailRow("Approved / decided by", escapeHtml([unitDecidedBy || "—", unitDecidedAt ? formatViewDate(unitDecidedAt) : ""].filter(Boolean).join(" · ")))]
                    : []),
                ...(unitReleasedBy || unitReleasedAt
                    ? [detailRow("Released by", escapeHtml([unitReleasedBy || "—", unitReleasedAt ? formatViewDate(unitReleasedAt) : ""].filter(Boolean).join(" · ")))]
                    : []),
                detailRow("Condition when lent", escapeHtml(unitConditionOut)),
                detailRow("Condition on return", escapeHtml(unitReturnCondition)),
                detailRow("Returned to", escapeHtml(unitReturnedTo)),
                detailRow("Received back by", escapeHtml(unitReturnedBy)),
            ].join("");

            document.getElementById("viewNotesRows").innerHTML = [
                detailRow(
                    "Purpose",
                    '<span class="whitespace-pre-wrap text-slate-700">' +
                        escapeHtml(unitPurpose) +
                        "</span>"
                ),
                detailRow(
                    "Return remarks",
                    '<span class="whitespace-pre-wrap text-slate-700">' +
                        escapeHtml(unitReturnRemarks) +
                        "</span>"
                ),
            ].join("");

            loadBorrowEquipment(unitEquipmentId);
            if (window.lucide) lucide.createIcons();
        }

        function selectBorrowDrawerUnit(index) {
            const items = borrowDrawerState.items;
            if (!items.length || index < 0 || index >= items.length) return;
            borrowDrawerState.activeIndex = index;
            closeBorrowUnitDropdown();
            renderBorrowUnitSwitcher();
            renderBorrowDrawerForActiveUnit();
        }

        function viewBorrowing(record) {
            const recordId = record.id;
            const quantity = record.quantity;
            const safeBorrower = record.borrower || "Unknown borrower";
            const safeEquipment = record.equipment || "—";
            const safeDepartment = record.department || "No department";
            const safeStatus = record.status || "Unknown";
            const safeSlip = record.slipNo || "";
            const safeEvent = record.eventName || "";
            const isOut = safeStatus === "Borrowed" || safeStatus === "Overdue";

            const normalizedItems = Array.isArray(record.slipItems) && record.slipItems.length > 0
                ? record.slipItems
                : [{
                    id: recordId,
                    equipmentId: record.equipmentId,
                    equipment: safeEquipment,
                    assetTag: record.assetTag || "",
                    tracking: record.tracking || "Individual",
                    quantity: quantity || 1,
                    status: safeStatus,
                    rejectionReason: record.rejectionReason || null,
                    borrowDate: record.borrowDate,
                    expectedReturn: record.expectedReturn,
                    actualReturn: record.actualReturn,
                    conditionOut: record.conditionOut,
                    returnCondition: record.returnCondition,
                    fromRoom: record.fromRoom,
                    returnedTo: record.returnedTo,
                    returnedBy: record.returnedBy,
                    purpose: record.purpose,
                    returnRemarks: record.returnRemarks,
                }];

            borrowDrawerState = {
                record,
                items: normalizedItems,
                activeIndex: 0,
                unitSearch: "",
                unitFilter: "all",
                flaggedOpen: false,
                flaggedSearch: "",
                flaggedFilter: "all",
            };

            document.getElementById("viewSubtitle").textContent = safeEvent
                ? (safeEvent + (safeSlip ? " · Slip " + safeSlip : ""))
                : (safeSlip
                    ? ("Slip " + safeSlip + " · " + safeBorrower)
                    : ("Review " + safeBorrower + "'s borrowing record."));
            document.getElementById("viewBorrowerName").textContent = safeBorrower;
            document.getElementById("viewAvatar").textContent =
                getBorrowerInitials(safeBorrower);
            document.getElementById("viewDepartmentBadge").textContent =
                safeDepartment;

            closeBorrowUnitDropdown();
            renderBorrowUnitSwitcher();
            renderBorrowDrawerForActiveUnit();

            const printReleaseBtn = document.getElementById("viewPrintReleaseSlipBtn");
            if (printReleaseBtn) {
                const canPrintRelease = typeof window.printBorrowReleaseSlip === "function"
                    && ["Borrowed", "Overdue", "Returned"].includes(safeStatus);
                printReleaseBtn.classList.toggle("hidden", !canPrintRelease);
                printReleaseBtn.onclick = canPrintRelease
                    ? function () {
                        window.printBorrowReleaseSlip({
                            slipNo: record.slipNo || ("#" + recordId),
                            borrower: safeBorrower,
                            department: safeDepartment === "No department" ? "" : safeDepartment,
                            location: record.eventLocation || "",
                            borrowDate: formatViewDate(record.borrowDate),
                            expectedReturn: formatViewDate(record.expectedReturn),
                            releasedAt: formatViewDate(record.releasedAt || record.borrowDate),
                            releasedBy: record.releasedBy || "Property Custodian",
                            approvedBy: record.decidedBy || "",
                            purpose: record.purpose || "",
                            items: normalizedItems,
                        });
                    }
                    : null;
            }

            const printFineBtn = document.getElementById("viewPrintFineSlipBtn");
            if (printFineBtn) {
                const totalFine = Number(record.lateFee || 0) + Number(record.damageFee || 0) + Number(record.missingFine || 0);
                const canPrintFine = typeof window.printBorrowFineSlip === "function" && totalFine > 0;
                printFineBtn.classList.toggle("hidden", !canPrintFine);
                printFineBtn.onclick = canPrintFine
                    ? function () {
                        window.printBorrowFineSlip({
                            slipNo: record.slipNo || ("#" + recordId),
                            borrower: safeBorrower,
                            department: safeDepartment,
                            date: formatViewDate(record.actualReturn) || new Date().toLocaleDateString("en-PH"),
                            processedBy: record.returnedBy || "Property Custodian",
                            lateDays: Number(record.lateDays || 0),
                            lateFee: Number(record.lateFee || 0),
                            damageFee: Number(record.damageFee || 0),
                            missingFine: Number(record.missingFine || 0),
                            total: totalFine,
                            remarks: record.returnRemarks || "",
                            items: Array.isArray(record.fineItems) ? record.fineItems : [],
                        });
                    }
                    : null;
            }

            const returnButton = document.getElementById("viewReturnButton");
            if (returnButton) {
                returnButton.classList.toggle("hidden", !isOut);
                returnButton.onclick = isOut
                    ? function () {
                        closeViewModal();
                        openReturnModal({
                            id: recordId,
                            slipNo: record.slipNo || '',
                            borrower: safeBorrower,
                            department: safeDepartment,
                            equipment: safeEquipment,
                            assetTag: record.assetTag || '',
                            uniqueness: Array.isArray(record.uniqueness) ? record.uniqueness : [],
                            tracking: record.tracking || '',
                            quantity: Number(record.returnQuantity || quantity || 1),
                            fromRoom: record.fromRoom || '',
                            expectedReturn: record.expectedReturn || '',
                            status: safeStatus,
                        });
                    }
                    : null;
            }

            setViewTab("overview");

            const modal = document.getElementById("viewModal");
            const panel = document.getElementById("viewModalPanel");

            modal.classList.remove("hidden");
            document.body.style.overflow = "hidden";

            requestAnimationFrame(function () {
                panel.classList.remove("translate-x-full");
            });

            if (window.lucide) lucide.createIcons();
        }

        const BORROW_STAGE_CLASSES = {
            purchase: "bg-indigo-50 text-indigo-700",
            received: "bg-sky-50 text-sky-700",
            inventory: "bg-slate-100 text-slate-700",
            assigned: "bg-violet-50 text-violet-700",
            borrowed: "bg-cyan-50 text-cyan-700",
            repair: "bg-amber-50 text-amber-700",
            for_replacement: "bg-orange-50 text-orange-700",
            replacement: "bg-emerald-50 text-emerald-700",
            disposal: "bg-rose-50 text-rose-700",
        };
        const BORROW_PROFILE_URL = @json($borrowProfileUrl);
        const BORROW_TIMELINE_LIMIT = 10;
        let borrowTimeline = { events: [], stages: {}, counts: {}, stage: "all", expanded: false, request: 0 };

        function formatMoney(value) {
            if (value === null || value === undefined || value === "") return "—";
            return "₱" + Number(value).toLocaleString("en-PH", { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        }

        function renderBorrowTimeline() {
            const { events, stages, counts, stage } = borrowTimeline;
            const chip = (key, label, count) => {
                const on = stage === key;
                return `<button type="button" onclick="filterBorrowTimeline('${key}')" class="rounded-full px-2.5 py-1 text-[11px] font-semibold ring-1 transition ${on ? "bg-[#0025cc] text-white ring-[#0025cc]" : "bg-slate-50 text-slate-600 ring-slate-200 hover:bg-slate-100"}">${escapeHtml(label)} · ${count}</button>`;
            };

            document.getElementById("viewEquipmentStages").innerHTML = events.length
                ? chip("all", "All", events.length) + Object.keys(stages)
                    .filter((key) => counts[key])
                    .map((key) => chip(key, stages[key], counts[key]))
                    .join("")
                : "";

            const matching = stage === "all" ? events : events.filter((event) => event.stage === stage);
            const expanded = borrowTimeline.expanded;
            const visible = expanded ? matching : matching.slice(0, BORROW_TIMELINE_LIMIT);
            const older = matching.length - BORROW_TIMELINE_LIMIT;

            document.getElementById("viewEquipmentTimelineNote").textContent =
                older > 0 && !expanded ? `Latest ${BORROW_TIMELINE_LIMIT} of ${matching.length}` : "";
            const toggle = document.getElementById("viewEquipmentTimelineToggle");
            toggle.classList.toggle("hidden", older <= 0);
            toggle.classList.toggle("inline-flex", older > 0);
            document.getElementById("viewEquipmentTimelineToggleIcon").classList.toggle("rotate-180", expanded);
            document.getElementById("viewEquipmentTimelineToggleLabel").textContent = expanded
                ? "Show fewer"
                : `Show ${older} older ${older === 1 ? "event" : "events"}`;

            document.getElementById("viewEquipmentTimeline").innerHTML = visible.length
                ? visible.map((event, index) => `
                    <div class="relative flex gap-3 ${index < visible.length - 1 ? "pb-4" : ""}">
                        ${index < visible.length - 1 ? '<span class="absolute left-[5px] top-4 bottom-0 w-px bg-slate-200"></span>' : ""}
                        <span class="relative z-10 mt-1.5 h-2.5 w-2.5 shrink-0 rounded-full ring-4 ring-white ${escapeHtml(event.meta?.dot || "bg-slate-400")}"></span>
                        <div class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-center gap-1.5">
                                <p class="text-sm font-semibold text-slate-900">${escapeHtml(event.title)}</p>
                                <span class="rounded-md px-1.5 py-0.5 text-[10px] font-semibold ${BORROW_STAGE_CLASSES[event.stage] || "bg-slate-100 text-slate-700"}">${escapeHtml(event.stage_label || event.type_label)}</span>
                            </div>
                            <p class="mt-0.5 text-xs text-slate-400">${escapeHtml(formatViewDate(event.occurred_at))}</p>
                            ${event.description ? `<p class="mt-1 text-xs leading-5 text-slate-600">${escapeHtml(event.description)}</p>` : ""}
                        </div>
                    </div>`).join("")
                : '<p class="rounded-xl border border-dashed border-slate-200 px-4 py-6 text-center text-sm text-slate-400">No events for this stage.</p>';
        }

        function filterBorrowTimeline(stage) {
            borrowTimeline.stage = stage;
            borrowTimeline.expanded = false;
            renderBorrowTimeline();
        }

        function toggleBorrowTimeline() {
            const collapsing = borrowTimeline.expanded;
            borrowTimeline.expanded = !collapsing;
            renderBorrowTimeline();
            if (collapsing) {
                document.getElementById("viewEquipmentTimelineToggle").scrollIntoView({ block: "nearest", behavior: "smooth" });
            }
        }

        async function loadBorrowEquipment(equipmentId) {
            const loading = document.getElementById("viewEquipmentLoading");
            const error = document.getElementById("viewEquipmentError");
            const content = document.getElementById("viewEquipmentContent");
            const requestId = ++borrowTimeline.request;

            loading.classList.remove("hidden");
            error.classList.add("hidden");
            content.classList.add("hidden");

            if (!equipmentId) {
                loading.classList.add("hidden");
                error.textContent = "This record is not linked to an equipment item.";
                error.classList.remove("hidden");
                return;
            }

            try {
                const response = await fetch(`/maintenance/equipment/timeline/${equipmentId}`, {
                    headers: { Accept: "application/json" },
                    credentials: "same-origin",
                });
                if (!response.ok) throw new Error("Could not load the equipment profile.");
                const data = await response.json();
                if (requestId !== borrowTimeline.request) return;

                const p = data.equipment || {};
                const brandModel = [p.brand, p.model].filter(Boolean).join(" ");
                const qrCodeVal = String(p.qr_code || "").trim();
                const qrCard = document.getElementById("viewEquipmentQrCard");
                const qrThumb = document.getElementById("viewEquipmentQrThumb");
                const qrText = document.getElementById("viewEquipmentQrCodeText");
                window.__brwEquipmentCurrentQr = {
                    code: qrCodeVal,
                    name: p.name || "Equipment",
                    src: qrCodeVal ? ("/maintenance/equipment/qr-image/" + encodeURIComponent(qrCodeVal)) : "",
                };
                if (qrCard && qrThumb && qrText) {
                    if (qrCodeVal !== "") {
                        qrText.textContent = qrCodeVal;
                        qrThumb.src = window.__brwEquipmentCurrentQr.src;
                        qrCard.classList.remove("hidden");
                        qrCard.classList.add("flex");
                    } else {
                        qrText.textContent = "—";
                        qrThumb.removeAttribute("src");
                        qrCard.classList.add("hidden");
                        qrCard.classList.remove("flex");
                    }
                }
                document.getElementById("viewEquipmentRows").innerHTML = [
                    detailRow("Name", escapeHtml(p.name || "—")),
                    detailRow("Asset tag", escapeHtml(p.asset_tag || "—")),
                    detailRow("Classification", escapeHtml(p.category || "—")),
                    detailRow("Brand / model", escapeHtml(brandModel || "—")),
                    detailRow("Serial no.", escapeHtml(p.serial_number || "—")),
                    detailRow("Tracking", escapeHtml([p.tracking_mode, p.quantity ? "Qty " + p.quantity : null].filter(Boolean).join(" · ") || "—")),
                    detailRow("Status", escapeHtml(p.inventory_status || "—")),
                    detailRow("Condition", escapeHtml(p.condition_status || "—")),
                    detailRow("Room on record", escapeHtml(p.room_name || "—")),
                    detailRow("Purchase date", escapeHtml(formatViewDate(p.purchase_date))),
                    detailRow("Purchase cost", escapeHtml(formatMoney(p.purchase_cost))),
                    detailRow("Supplier", escapeHtml(p.supplier_name || "—")),
                    detailRow("Received (RR)", escapeHtml(p.receiving_report_number ? "#" + p.receiving_report_number : "—")),
                    detailRow("Added to inventory", escapeHtml(formatViewDate(p.acquired_date || p.created_at))),
                    detailRow("Warranty until", escapeHtml(formatViewDate(p.warranty_expiration))),
                ].join("");
                const rawProfileUrl = BORROW_PROFILE_URL
                    ? BORROW_PROFILE_URL.replace("__ID__", encodeURIComponent(equipmentId))
                    : (p.view_url || `/maintenance/equipment/view/${equipmentId}`);
                const baseProfileUrl = rawProfileUrl.split("?")[0];
                document.getElementById("viewEquipmentProfileLink").href =
                    `${baseProfileUrl}?return_to=${encodeURIComponent(window.location.href)}`;

                borrowTimeline = {
                    events: data.events || [],
                    stages: data.stages || {},
                    counts: data.stage_counts || {},
                    stage: "all",
                    expanded: false,
                    request: borrowTimeline.request,
                };
                renderBorrowTimeline();

                loading.classList.add("hidden");
                content.classList.remove("hidden");
                if (window.lucide) lucide.createIcons();
            } catch (e) {
                if (requestId !== borrowTimeline.request) return;
                loading.classList.add("hidden");
                error.textContent = e.message || "Could not load the equipment profile.";
                error.classList.remove("hidden");
            }
        }

        function openBorrowEquipmentQrLightbox() {
            const info = window.__brwEquipmentCurrentQr || {};
            if (!info.code || !info.src) return;
            const modal = document.getElementById("brwEquipmentQrLightbox");
            const img = document.getElementById("brwEquipmentQrLightboxImg");
            const title = document.getElementById("brwEquipmentQrLightboxTitle");
            const code = document.getElementById("brwEquipmentQrLightboxCode");
            if (!modal || !img || !title || !code) return;
            title.textContent = info.name || "Equipment";
            img.src = info.src;
            code.textContent = info.code;
            modal.classList.remove("hidden");
            modal.classList.add("flex");
            if (window.lucide) lucide.createIcons();
        }

        function closeBorrowEquipmentQrLightbox() {
            const modal = document.getElementById("brwEquipmentQrLightbox");
            if (!modal) return;
            modal.classList.add("hidden");
            modal.classList.remove("flex");
        }

        function closeViewModal() {
            closeBorrowEquipmentQrLightbox();
            const modal = document.getElementById("viewModal");
            const panel = document.getElementById("viewModalPanel");

            panel.classList.add("translate-x-full");
            document.body.style.overflow = "";

            setTimeout(function () {
                modal.classList.add("hidden");
            }, 280);
        }
</script>

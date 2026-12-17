        <div
            id="viewEquipmentModal"
            class="fixed inset-0 z-50 hidden"
            aria-hidden="true"
        >
            <div
                class="absolute inset-0 bg-gray-950/40 transition-opacity"
                onclick="closeEquipmentModal()"
            ></div>

            <aside
                id="viewEquipmentModalPanel"
                class="absolute right-0 top-0 flex h-full w-full max-w-md translate-x-full flex-col overflow-hidden rounded-l-2xl border-l border-slate-200 bg-white shadow-2xl shadow-slate-950/10 transition-transform duration-300 ease-out sm:max-w-lg"
                role="dialog"
                aria-modal="true"
                aria-labelledby="eqAssetModal_drawer_title"
            >
                <div class="flex shrink-0 items-start justify-between gap-4 border-b border-slate-200 px-6 py-5">
                    <div class="min-w-0">
                        <h2 id="eqAssetModal_drawer_title" class="text-lg font-semibold tracking-tight text-slate-950">Asset details</h2>
                        <p id="eqAssetModal_drawer_subtitle" class="mt-1 truncate text-sm text-slate-500">Review equipment information and lifecycle.</p>
                    </div>
                    <button type="button" onclick="closeEquipmentModal()" class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg text-slate-400 transition hover:bg-slate-100 hover:text-slate-900" aria-label="Close">
                        <i data-lucide="x" class="h-4 w-4"></i>
                    </button>
                </div>

                @include('maintenance-personnel.equipment.partials.equipment-asset-details-body')
            </aside>
        </div>

        {{-- Enlarged QR Code Lightbox --}}
        <div
            id="eqAssetQrLightbox"
            onclick="if (event.target === this) closeEquipmentQrLightbox();"
            class="fixed inset-0 z-[12000] hidden items-center justify-center bg-black/50 p-4"
            role="dialog"
            aria-modal="true"
            aria-labelledby="eqAssetQrLightboxTitle"
        >
            <div class="relative w-full max-w-sm rounded-3xl border border-slate-200 bg-white p-6 text-center shadow-2xl">
                <button
                    type="button"
                    onclick="closeEquipmentQrLightbox()"
                    class="absolute right-4 top-4 flex h-8 w-8 items-center justify-center rounded-lg text-slate-400 transition hover:bg-slate-100 hover:text-slate-900"
                    aria-label="Close QR preview"
                >
                    <i data-lucide="x" class="h-4 w-4"></i>
                </button>
                <p id="eqAssetQrLightboxTitle" class="truncate px-6 text-sm font-semibold text-slate-900"></p>
                <div class="mx-auto mt-4 inline-flex items-center justify-center rounded-2xl border border-slate-200 bg-white p-4">
                    <img id="eqAssetQrLightboxImg" src="" alt="Equipment QR code" class="h-60 w-60 object-contain">
                </div>
                <p class="mt-4 text-[11px] font-bold uppercase tracking-[0.14em] text-slate-400">QR CODE</p>
                <p id="eqAssetQrLightboxCode" class="mt-1 break-all font-mono text-base font-bold tracking-wide text-slate-950"></p>
            </div>
        </div>

        <style>
            .eq-drawer-scroll {
                scrollbar-width: thin;
                scrollbar-color: #cbd5e1 transparent;
            }

            .eq-drawer-scroll::-webkit-scrollbar {
                width: 6px;
            }

            .eq-drawer-scroll::-webkit-scrollbar-thumb {
                border-radius: 999px;
                background: #cbd5e1;
            }
        </style>

    @include('layouts.partials.equipment-layout-icons')
    <script>
        const equipmentModalLifecycleUrl = @json($assetLifecycleUrl ?? url('/maintenance/equipment/lifecycle/__ID__'));
        const equipmentModalCanViewSchedules = @json(\App\Support\RoleAccess::hasRole(\App\Support\RoleAccess::ADMIN) || \App\Support\RoleAccess::hasRole(\App\Support\RoleAccess::MAINTENANCE));
        const equipmentModalScheduleBaseUrl = @json(\App\Support\RoleAccess::hasRole(\App\Support\RoleAccess::ADMIN) ? url('/admin/schedules') : url('/maintenance/schedules'));
        const equipmentActiveMeansInStock = @json((bool) ($equipmentActiveMeansInStock ?? false));
        let equipmentModalLifecycleRequest = 0;
        let equipmentModalCurrentAssetTag = '';
        let equipmentModalCurrentUnitTag = '';
        let equipmentModalCurrentAssetName = '';

        function formatEquipmentAssetDate(value) {
            if (!value) return '—';
            const date = new Date(String(value).replace(' ', 'T'));
            if (Number.isNaN(date.getTime())) return String(value);
            return date.toLocaleDateString(undefined, {
                year: 'numeric',
                month: 'short',
                day: 'numeric',
            });
        }

        function setEquipmentModalText(id, value) {
            const el = document.getElementById(id);
            if (el) {
                el.textContent = value && String(value).trim() !== '' ? value : '—';
            }
        }

        function equipmentInventoryStatusLabel(status) {
            const raw = status == null ? '' : String(status);
            if (raw === 'Active' || raw === 'In Stock') {
                return 'Available';
            }
            return raw;
        }

        function applyEquipmentStatusBadge(status) {
            const el = document.getElementById('eqAssetModal_status_badge');
            if (!el) return;

            const raw = status && String(status).trim() !== '' ? String(status) : '';
            const label = raw === '' ? 'Unknown' : equipmentInventoryStatusLabel(raw);
            el.textContent = label;
            el.className = 'inline-flex items-center rounded-full px-2 py-0.5 text-[11px] font-semibold';

            const map = {
                'Active': 'bg-emerald-50 text-emerald-700',
                'Under Maintenance': 'bg-amber-50 text-amber-700',
                'Borrowed': 'bg-sky-50 text-sky-700',
                'Missing': 'bg-rose-50 text-rose-700',
                'For Replacement': 'bg-orange-50 text-orange-700',
                'Replaced': 'bg-blue-50 text-blue-700',
                'Disposed': 'bg-rose-50 text-rose-700',
            };

            el.classList.add(...(map[raw] || 'bg-slate-100 text-slate-600').split(' '));
        }

        function applyEquipmentConditionBadge(condition) {
            const el = document.getElementById('eqAssetModal_condition_badge');
            if (!el) return;

            const label = condition && String(condition).trim() !== '' ? condition : '—';
            el.textContent = label;
            el.className = 'inline-flex items-center rounded-full px-2 py-0.5 text-[11px] font-medium';

            if (label === 'Good') {
                el.classList.add('bg-emerald-50', 'text-emerald-700');
            } else if (label === 'Under Maintenance') {
                el.classList.add('bg-amber-50', 'text-amber-700');
            } else if (label === 'Defective') {
                el.classList.add('bg-orange-50', 'text-orange-700');
            } else if (label === 'Damaged') {
                el.classList.add('bg-rose-50', 'text-rose-700');
            } else if (label === 'Disposed') {
                el.classList.add('bg-slate-200', 'text-slate-700');
            } else {
                el.classList.add('bg-slate-100', 'text-slate-600');
            }
        }

        function applyEquipmentPlacementBadge(roomType) {
            const el = document.getElementById('eqAssetModal_placement_badge');
            if (!el) return;

            const isStorage = roomType === @json(\App\Support\RoomCategories::STORAGE_TYPE);
            el.textContent = isStorage ? 'In storage' : 'Deployed';
            el.className = 'inline-flex items-center rounded-full px-2 py-0.5 text-[11px] font-medium';
            el.classList.add(
                ...(isStorage
                    ? ['bg-amber-50', 'text-amber-700']
                    : ['bg-sky-50', 'text-sky-700'])
            );
        }

        function switchEquipmentModalTab(tab) {
            const tabs = ['overview', 'lifecycle', 'activity'];
            tabs.forEach((name) => {
                const button = document.getElementById(`eqAssetModal_tab_${name}`);
                const panel = document.getElementById(`eqAssetModal_panel_${name}`);
                const active = name === tab;

                if (button) {
                    button.classList.toggle('border-[#0025cc]', active);
                    button.classList.toggle('text-[#0025cc]', active);
                    button.classList.toggle('font-semibold', active);
                    button.classList.toggle('border-transparent', !active);
                    button.classList.toggle('text-slate-500', !active);
                    button.classList.toggle('font-medium', !active);
                    button.setAttribute('aria-selected', active ? 'true' : 'false');
                }

                panel?.classList.toggle('hidden', !active);
            });
        }

        function copyEquipmentAssetTag() {
            if (!equipmentModalCurrentAssetTag) return;

            navigator.clipboard?.writeText(equipmentModalCurrentAssetTag).then(() => {
                const btn = document.getElementById('eqAssetModal_copy_tag');
                if (!btn) return;
                const original = btn.innerHTML;
                btn.innerHTML = '<i data-lucide="check" class="h-3.5 w-3.5 text-emerald-600"></i>';
                if (window.lucide) window.lucide.createIcons();
                setTimeout(() => {
                    btn.innerHTML = original;
                    if (window.lucide) window.lucide.createIcons();
                }, 1500);
            });
        }

        const EQUIPMENT_TIMELINE_LIMIT = 10;
        const EQUIPMENT_STAGE_CLASSES = {
            purchase: 'bg-indigo-50 text-indigo-700',
            received: 'bg-sky-50 text-sky-700',
            inventory: 'bg-slate-100 text-slate-700',
            assigned: 'bg-violet-50 text-violet-700',
            borrowed: 'bg-cyan-50 text-cyan-700',
            repair: 'bg-amber-50 text-amber-700',
            for_replacement: 'bg-orange-50 text-orange-700',
            replacement: 'bg-emerald-50 text-emerald-700',
            disposal: 'bg-rose-50 text-rose-700',
        };
        let equipmentModalTimeline = { events: [], stages: {}, counts: {}, stage: 'all', expanded: false };

        function escapeEquipmentHtml(value) {
            return String(value ?? '').replace(/[&<>"']/g, (ch) => ({
                '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;',
            })[ch]);
        }

        function renderEquipmentLifecycleTimeline() {
            const { events, stages, counts, stage } = equipmentModalTimeline;
            const stagesEl = document.getElementById('eqAssetModal_lifecycle_stages');
            const timelineEl = document.getElementById('eqAssetModal_lifecycle_timeline');
            const noteEl = document.getElementById('eqAssetModal_lifecycle_note');
            const moreEl = document.getElementById('eqAssetModal_lifecycle_more');
            if (!stagesEl || !timelineEl) return;

            const chip = (key, label, count) => {
                const on = stage === key;
                return `<button type="button" onclick="filterEquipmentLifecycle('${key}')" class="rounded-full px-2.5 py-1 text-[11px] font-semibold ring-1 transition ${on ? 'bg-[#0025cc] text-white ring-[#0025cc]' : 'bg-slate-50 text-slate-600 ring-slate-200 hover:bg-slate-100'}">${escapeEquipmentHtml(label)} · ${count}</button>`;
            };

            stagesEl.innerHTML = events.length
                ? chip('all', 'All', events.length) + Object.keys(stages)
                    .filter((key) => counts[key])
                    .map((key) => chip(key, stages[key], counts[key]))
                    .join('')
                : '';

            const matching = stage === 'all' ? events : events.filter((event) => event.stage === stage);
            const expanded = equipmentModalTimeline.expanded;
            const visible = expanded ? matching : matching.slice(0, EQUIPMENT_TIMELINE_LIMIT);

            timelineEl.innerHTML = visible.length
                ? visible.map((event, index) => `
                    <div class="relative flex gap-2.5 ${index < visible.length - 1 ? 'pb-3' : ''}">
                        ${index < visible.length - 1 ? '<span class="absolute left-[4px] top-3.5 bottom-0 w-px bg-slate-200"></span>' : ''}
                        <span class="relative z-10 mt-1 h-2.5 w-2.5 shrink-0 rounded-full ring-4 ring-white ${escapeEquipmentHtml(event.meta?.dot || 'bg-slate-400')}"></span>
                        <div class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-center gap-1.5">
                                <p class="text-xs font-semibold text-slate-900">${escapeEquipmentHtml(event.title)}</p>
                                <span class="rounded-md px-1.5 py-0.5 text-[10px] font-semibold ${EQUIPMENT_STAGE_CLASSES[event.stage] || 'bg-slate-100 text-slate-700'}">${escapeEquipmentHtml(event.stage_label || event.type_label)}</span>
                            </div>
                            <p class="mt-0.5 text-[11px] text-slate-400">${escapeEquipmentHtml(formatEquipmentAssetDate(event.occurred_at))}</p>
                            ${event.description ? `<p class="mt-0.5 text-xs leading-4 text-slate-600">${escapeEquipmentHtml(event.description)}</p>` : ''}
                        </div>
                    </div>`).join('')
                : `<p class="rounded-xl border border-dashed border-slate-200 px-3.5 py-5 text-center text-xs text-slate-400">${events.length ? 'No events for this stage.' : 'No lifecycle events recorded yet.'}</p>`;

            const older = matching.length - EQUIPMENT_TIMELINE_LIMIT;
            if (noteEl) {
                noteEl.textContent = older > 0 && !expanded ? `Latest ${EQUIPMENT_TIMELINE_LIMIT} of ${matching.length}` : '';
            }
            if (moreEl) {
                moreEl.classList.toggle('hidden', older <= 0);
                moreEl.classList.toggle('inline-flex', older > 0);
                document.getElementById('eqAssetModal_lifecycle_more_icon')?.classList.toggle('rotate-180', expanded);
                const label = document.getElementById('eqAssetModal_lifecycle_more_label');
                if (label) {
                    label.textContent = expanded
                        ? 'Show fewer'
                        : `Show ${older} older ${older === 1 ? 'event' : 'events'}`;
                }
            }
        }

        function filterEquipmentLifecycle(stage) {
            equipmentModalTimeline.stage = stage;
            equipmentModalTimeline.expanded = false;
            renderEquipmentLifecycleTimeline();
        }

        function toggleEquipmentLifecycle() {
            const collapsing = equipmentModalTimeline.expanded;
            equipmentModalTimeline.expanded = !collapsing;
            renderEquipmentLifecycleTimeline();
            if (collapsing) {
                document.getElementById('eqAssetModal_lifecycle_more')?.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
            }
        }

        function renderEquipmentActivity(data) {
            const contentEl = document.getElementById('eqAssetModal_activity_content');
            const emptyEl = document.getElementById('eqAssetModal_activity_empty');
            if (!contentEl) return;

            contentEl.innerHTML = '';
            const transfers = Array.isArray(data.transfers) ? data.transfers.slice(0, 6) : [];
            const maintenance = Array.isArray(data.maintenance) ? data.maintenance.slice(0, 6) : [];

            if (!transfers.length && !maintenance.length) {
                contentEl.classList.add('hidden');
                emptyEl?.classList.remove('hidden');
                return;
            }

            emptyEl?.classList.add('hidden');
            contentEl.classList.remove('hidden');

            if (transfers.length) {
                const block = document.createElement('div');
                block.className = 'overflow-hidden rounded-xl border border-slate-200 bg-white';
                block.innerHTML = '<div class="border-b border-slate-100 bg-slate-50/60 px-3.5 py-2 text-[11px] font-semibold uppercase tracking-wide text-slate-500">Recent movements</div>';
                transfers.forEach((move, index) => {
                    const item = document.createElement('div');
                    item.className = `px-3.5 py-2 ${index ? 'border-t border-slate-100' : ''}`;
                    item.innerHTML = `
                        <p class="text-xs font-medium text-slate-800">${move.from_room_name || 'Unassigned'} → ${move.to_room_name || '—'}</p>
                        <p class="mt-0.5 text-[11px] text-slate-400">${formatEquipmentAssetDate(move.created_at)}</p>
                    `;
                    block.appendChild(item);
                });
                contentEl.appendChild(block);
            }

            if (maintenance.length) {
                const block = document.createElement('div');
                block.className = 'overflow-hidden rounded-xl border border-slate-200 bg-white';
                block.innerHTML = '<div class="border-b border-slate-100 bg-slate-50/60 px-3.5 py-2 text-[11px] font-semibold uppercase tracking-wide text-slate-500">Maintenance</div>';
                maintenance.forEach((row, index) => {
                    const item = document.createElement('div');
                    item.className = `px-3.5 py-2 ${index ? 'border-t border-slate-100' : ''}`;
                    item.innerHTML = `
                        <p class="truncate text-xs font-medium text-slate-800">${row.findings || row.status || 'Maintenance'}</p>
                        <p class="mt-0.5 text-[11px] text-slate-400">${formatEquipmentAssetDate(row.at)}</p>
                    `;
                    block.appendChild(item);
                });
                contentEl.appendChild(block);
            }
        }

        function renderEquipmentModalLifecycle(data) {
            const loadingEl = document.getElementById('eqAssetModal_lifecycle_loading');
            const contentEl = document.getElementById('eqAssetModal_lifecycle_content');
            const emptyEl = document.getElementById('eqAssetModal_lifecycle_empty');
            const activityLoadingEl = document.getElementById('eqAssetModal_activity_loading');
            const activityContentEl = document.getElementById('eqAssetModal_activity_content');
            const activityEmptyEl = document.getElementById('eqAssetModal_activity_empty');

            loadingEl?.classList.add('hidden');
            activityLoadingEl?.classList.add('hidden');
            emptyEl?.classList.add('hidden');
            activityEmptyEl?.classList.add('hidden');

            equipmentModalTimeline = {
                events: Array.isArray(data.events) ? data.events : [],
                stages: data.stages || {},
                counts: data.stage_counts || {},
                stage: 'all', expanded: false,
            };
            renderEquipmentLifecycleTimeline();
            contentEl?.classList.remove('hidden');
            if (window.lucide) window.lucide.createIcons();

            renderEquipmentActivity(data);
            renderEquipmentModalProcurement(data?.procurement || null);
            renderEquipmentModalMaintenanceSchedule(data);
        }

        function resetEquipmentModalMaintenanceSchedule(stateText) {
            const nextEl = document.getElementById('eqAssetModal_schedule_next');
            const badgeEl = document.getElementById('eqAssetModal_schedule_badge');
            const titleRow = document.getElementById('eqAssetModal_schedule_title_row');
            const freqRow = document.getElementById('eqAssetModal_schedule_frequency_row');
            const lastRow = document.getElementById('eqAssetModal_schedule_last_row');
            const moreRow = document.getElementById('eqAssetModal_schedule_more_row');
            const linkEl = document.getElementById('eqAssetModal_schedule_link');
            const linkLabelEl = document.getElementById('eqAssetModal_schedule_link_label');

            if (nextEl) {
                nextEl.textContent = stateText || 'No schedule';
                nextEl.className = 'text-slate-400';
            }
            if (badgeEl) {
                badgeEl.textContent = '';
                badgeEl.className = 'hidden items-center rounded-full px-2 py-0.5 text-[11px] font-semibold leading-none';
            }
            [titleRow, freqRow, lastRow, moreRow].forEach((row) => {
                if (!row) return;
                row.classList.add('hidden');
                row.classList.remove('flex');
            });
            if (linkEl) {
                if (equipmentModalCanViewSchedules) {
                    const searchVal = equipmentModalCurrentUnitTag || equipmentModalCurrentAssetName || '';
                    linkEl.href = equipmentModalScheduleBaseUrl + (searchVal ? ('?search=' + encodeURIComponent(searchVal)) : '');
                    if (linkLabelEl) linkLabelEl.textContent = 'Set schedule';
                    linkEl.classList.remove('hidden');
                    linkEl.classList.add('inline-flex');
                } else {
                    linkEl.classList.add('hidden');
                    linkEl.classList.remove('inline-flex');
                }
            }
        }

        function renderEquipmentModalMaintenanceSchedule(data) {
            const schedules = Array.isArray(data?.maintenance_schedules) ? data.maintenance_schedules : [];
            const primary = data?.next_maintenance_schedule || schedules[0] || null;

            if (!primary) {
                resetEquipmentModalMaintenanceSchedule('No schedule');
                return;
            }

            const nextEl = document.getElementById('eqAssetModal_schedule_next');
            const badgeEl = document.getElementById('eqAssetModal_schedule_badge');
            const titleRow = document.getElementById('eqAssetModal_schedule_title_row');
            const freqRow = document.getElementById('eqAssetModal_schedule_frequency_row');
            const lastRow = document.getElementById('eqAssetModal_schedule_last_row');
            const moreRow = document.getElementById('eqAssetModal_schedule_more_row');
            const moreText = document.getElementById('eqAssetModal_schedule_more_text');
            const linkEl = document.getElementById('eqAssetModal_schedule_link');
            const linkLabelEl = document.getElementById('eqAssetModal_schedule_link_label');

            const status = String(primary.status || 'Active');
            const isOverdue = Boolean(primary.is_overdue || status === 'Overdue');
            const nextDateLabel = primary.next_date ? formatEquipmentAssetDate(primary.next_date) : '—';

            if (nextEl) {
                nextEl.textContent = nextDateLabel;
                nextEl.className = isOverdue ? 'font-semibold text-rose-700' : 'font-medium text-slate-900';
            }

            if (badgeEl) {
                badgeEl.textContent = status;
                let badgeTone = 'bg-slate-100 text-slate-600 ring-1 ring-inset ring-slate-200';
                if (isOverdue) {
                    badgeTone = 'bg-rose-50 text-rose-700 ring-1 ring-inset ring-rose-200';
                } else if (status === 'Active') {
                    badgeTone = 'bg-emerald-50 text-emerald-700 ring-1 ring-inset ring-emerald-200';
                }
                badgeEl.className = 'inline-flex items-center rounded-full px-2 py-0.5 text-[11px] font-semibold leading-none ' + badgeTone;
            }

            const titleVal = String(primary.title || '').trim();
            if (titleRow) {
                if (titleVal !== '') {
                    setEquipmentModalText('eqAssetModal_schedule_title', titleVal);
                    titleRow.classList.remove('hidden');
                    titleRow.classList.add('flex');
                } else {
                    titleRow.classList.add('hidden');
                    titleRow.classList.remove('flex');
                }
            }

            const freqVal = String(primary.frequency || '').trim();
            if (freqRow) {
                if (freqVal !== '') {
                    setEquipmentModalText('eqAssetModal_schedule_frequency', freqVal);
                    freqRow.classList.remove('hidden');
                    freqRow.classList.add('flex');
                } else {
                    freqRow.classList.add('hidden');
                    freqRow.classList.remove('flex');
                }
            }

            if (lastRow) {
                if (primary.last_date) {
                    setEquipmentModalText('eqAssetModal_schedule_last', formatEquipmentAssetDate(primary.last_date));
                    lastRow.classList.remove('hidden');
                    lastRow.classList.add('flex');
                } else {
                    lastRow.classList.add('hidden');
                    lastRow.classList.remove('flex');
                }
            }

            const extraCount = Math.max(0, schedules.length - 1);
            if (moreRow && moreText) {
                if (extraCount > 0) {
                    moreText.textContent = '+' + extraCount + ' more ' + (extraCount === 1 ? 'schedule' : 'schedules') + ' linked to this asset';
                    moreRow.classList.remove('hidden');
                    moreRow.classList.add('flex');
                } else {
                    moreRow.classList.add('hidden');
                    moreRow.classList.remove('flex');
                }
            }

            if (linkEl) {
                if (equipmentModalCanViewSchedules) {
                    linkEl.href = primary.id
                        ? (equipmentModalScheduleBaseUrl + '?record=' + encodeURIComponent(primary.id))
                        : equipmentModalScheduleBaseUrl;
                    if (linkLabelEl) linkLabelEl.textContent = 'View schedule';
                    linkEl.classList.remove('hidden');
                    linkEl.classList.add('inline-flex');
                } else {
                    linkEl.classList.add('hidden');
                    linkEl.classList.remove('inline-flex');
                }
            }
        }

        function renderEquipmentModalProcurement(profile) {
            if (!profile || typeof profile !== 'object') return;

            setEquipmentModalText('eqAssetModal_supplier', profile.supplier_name || '');
            setEquipmentModalText('eqAssetModal_rr', profile.receiving_report_number || '');

            const atp = String(profile.atp_number || '').trim();
            const ris = String(profile.ris_number || '').trim();
            const atpRis = [atp || null, ris || null].filter(Boolean).join(' / ');
            setEquipmentModalText('eqAssetModal_atp_ris', atpRis);

            if (profile.purchase_date || profile.purchase_order_date) {
                const purchaseEl = document.getElementById('eqAssetModal_purchase_date');
                if (purchaseEl && (!purchaseEl.textContent || purchaseEl.textContent.trim() === '—' || purchaseEl.textContent.trim() === '-')) {
                    setEquipmentModalText(
                        'eqAssetModal_purchase_date',
                        formatEquipmentAssetDate(profile.purchase_order_date || profile.purchase_date)
                    );
                }
            }
            if (profile.acquired_date || profile.receiving_report_date) {
                const acquiredEl = document.getElementById('eqAssetModal_acquired_date');
                if (acquiredEl && (!acquiredEl.textContent || acquiredEl.textContent.trim() === '—' || acquiredEl.textContent.trim() === '-')) {
                    setEquipmentModalText(
                        'eqAssetModal_acquired_date',
                        formatEquipmentAssetDate(profile.acquired_date || profile.receiving_report_date)
                    );
                }
            }
        }

        async function loadEquipmentModalLifecycle(equipmentId) {
            const loadingEl = document.getElementById('eqAssetModal_lifecycle_loading');
            const contentEl = document.getElementById('eqAssetModal_lifecycle_content');
            const emptyEl = document.getElementById('eqAssetModal_lifecycle_empty');
            const activityLoadingEl = document.getElementById('eqAssetModal_activity_loading');
            const activityContentEl = document.getElementById('eqAssetModal_activity_content');
            const activityEmptyEl = document.getElementById('eqAssetModal_activity_empty');
            const requestId = ++equipmentModalLifecycleRequest;

            loadingEl?.classList.remove('hidden');
            activityLoadingEl?.classList.remove('hidden');
            contentEl?.classList.add('hidden');
            activityContentEl?.classList.add('hidden');
            emptyEl?.classList.add('hidden');
            activityEmptyEl?.classList.add('hidden');
            equipmentModalTimeline = { events: [], stages: {}, counts: {}, stage: 'all', expanded: false };
            const noteEl = document.getElementById('eqAssetModal_lifecycle_note');
            if (noteEl) noteEl.textContent = '';
            if (activityContentEl) activityContentEl.innerHTML = '';

            if (!equipmentId) {
                loadingEl?.classList.add('hidden');
                activityLoadingEl?.classList.add('hidden');
                emptyEl?.classList.remove('hidden');
                activityEmptyEl?.classList.remove('hidden');
                resetEquipmentModalMaintenanceSchedule('No schedule');
                return;
            }

            try {
                const response = await fetch(equipmentModalLifecycleUrl.replace('__ID__', encodeURIComponent(equipmentId)), {
                    headers: { Accept: 'application/json' },
                });

                if (requestId !== equipmentModalLifecycleRequest) return;

                if (!response.ok) {
                    throw new Error('Failed to load lifecycle');
                }

                const data = await response.json();
                if (requestId !== equipmentModalLifecycleRequest) return;

                renderEquipmentModalLifecycle(data);
            } catch (error) {
                if (requestId !== equipmentModalLifecycleRequest) return;
                loadingEl?.classList.add('hidden');
                activityLoadingEl?.classList.add('hidden');
                contentEl?.classList.add('hidden');
                activityContentEl?.classList.add('hidden');
                emptyEl?.classList.remove('hidden');
                activityEmptyEl?.classList.remove('hidden');
                resetEquipmentModalMaintenanceSchedule('Unable to load');
            }
        }

        function toggleEquipmentUnitChooser() {
            const list = document.getElementById('eqAssetModal_unit_chooser_list');
            const toggle = document.getElementById('eqAssetModal_unit_chooser_toggle');
            if (!list || !toggle) return;
            const open = list.classList.toggle('hidden') === false;
            toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
            toggle.querySelector('[data-unit-chevron]')?.classList.toggle('rotate-180', open);
        }

        function openEquipmentModal(asset) {
            if (!asset || typeof asset !== 'object') return;

            const unitItems = Array.isArray(asset.unit_items) && asset.unit_items.length > 1
                ? asset.unit_items
                : [];
            const unitTags = unitItems.length > 1
                ? unitItems.map((u) => String(u.asset_tag || '').trim()).filter(Boolean)
                : (Array.isArray(asset.unit_tags)
                    ? asset.unit_tags.map((tag) => String(tag || '').trim()).filter(Boolean)
                    : []);
            equipmentModalCurrentAssetTag = unitTags.length > 1 ? unitTags.join('\n') : (asset.asset_tag || '');
            equipmentModalCurrentUnitTag = String(asset.asset_tag || unitTags[0] || '').trim();
            const displayName = asset.name || 'Equipment';

            setEquipmentModalText('eqAssetModal_drawer_subtitle', `Review ${displayName} information and lifecycle.`);
            setEquipmentModalText('eqAssetModal_profile_name', displayName);
            const assetTag = asset.asset_tag && String(asset.asset_tag).trim() !== '' ? String(asset.asset_tag).trim() : '';
            const tagDetails = document.getElementById('eqAssetModal_tag_details');
            const tagList = document.getElementById('eqAssetModal_tag_list');
            const tagSummary = document.getElementById('eqAssetModal_tag_summary');
            const metaTagEl = document.getElementById('eqAssetModal_meta_tag');
            if ((unitItems.length > 1 || unitTags.length > 1) && tagDetails && tagList && tagSummary && metaTagEl) {
                metaTagEl.classList.add('hidden');
                tagDetails.classList.remove('hidden');
                tagDetails.open = false;
                const totalUnits = unitItems.length > 1 ? unitItems.length : unitTags.length;
                const activeIdx = unitItems.length > 1
                    ? unitItems.findIndex((u) => String(u.id) === String(asset.id))
                    : -1;
                tagSummary.textContent = assetTag
                    ? (activeIdx >= 0
                        ? `${assetTag} (${activeIdx + 1} of ${totalUnits} units)`
                        : `${assetTag} (${totalUnits} units)`)
                    : `${totalUnits} units`;
                tagList.replaceChildren();
                if (unitItems.length > 1) {
                    unitItems.forEach((unit) => {
                        const isActiveUnit = String(unit.id) === String(asset.id);
                        const item = document.createElement('li');
                        const btn = document.createElement('button');
                        btn.type = 'button';
                        btn.className = 'flex w-full items-center justify-between gap-2 rounded-md px-2 py-1.5 text-left text-xs transition '
                            + (isActiveUnit
                                ? 'bg-[#0025cc]/10 font-semibold text-[#0025cc]'
                                : 'text-slate-700 hover:bg-slate-100 hover:text-slate-950');
                        const leftSpan = document.createElement('span');
                        leftSpan.className = 'min-w-0 truncate font-mono';
                        leftSpan.textContent = String(unit.asset_tag || ('Unit #' + unit.id));
                        const rightSpan = document.createElement('span');
                        rightSpan.className = 'shrink-0 text-[10px] font-normal ' + (isActiveUnit ? 'text-[#0025cc]/80' : 'text-slate-400');
                        rightSpan.textContent = [unit.serial_number, unit.room_name].filter(Boolean).join(' · ');
                        btn.appendChild(leftSpan);
                        if (rightSpan.textContent) btn.appendChild(rightSpan);
                        btn.addEventListener('click', () => {
                            const activeTabBtn = document.querySelector('#viewEquipmentModal [data-eq-tab][aria-selected="true"]');
                            const preserveTab = activeTabBtn ? activeTabBtn.getAttribute('data-eq-tab') : 'overview';
                            openEquipmentModal({
                                ...unit,
                                unit_items: unitItems,
                                unit_tags: unitTags,
                                unit_profiles: asset.unit_profiles,
                                _preserveTab: preserveTab,
                            });
                        });
                        item.appendChild(btn);
                        tagList.appendChild(item);
                    });
                } else {
                    unitTags.forEach((tag) => {
                        const item = document.createElement('li');
                        item.className = 'break-words';
                        item.textContent = tag;
                        tagList.appendChild(item);
                    });
                }
            } else if (metaTagEl) {
                metaTagEl.classList.remove('hidden');
                tagDetails?.classList.add('hidden');
                setEquipmentModalText('eqAssetModal_meta_tag', assetTag);
                metaTagEl.setAttribute('title', assetTag);
            }
            const metaTagTip = document.getElementById('eqAssetModal_meta_tag_tip');
            if (metaTagTip) {
                metaTagTip.textContent = unitTags.length > 1 ? unitTags.join('\n') : assetTag;
                metaTagTip.classList.toggle('group-hover/assettag:block', false);
            }
            setEquipmentModalText('eqAssetModal_meta_serial', asset.serial_number);
            setEquipmentModalText('eqAssetModal_meta_room', asset.room_name);
            setEquipmentModalText('eqAssetModal_brand', asset.brand);
            setEquipmentModalText('eqAssetModal_model', asset.model);
            setEquipmentModalText('eqAssetModal_serial', asset.serial_number);
            setEquipmentModalText('eqAssetModal_category', asset.category_name);
            setEquipmentModalText('eqAssetModal_quantity', String(asset.quantity ?? 1));
            setEquipmentModalText('eqAssetModal_tracking_mode', asset.tracking_mode || 'Individual');
            setEquipmentModalText('eqAssetModal_condition', asset.condition);
            setEquipmentModalText('eqAssetModal_status', equipmentInventoryStatusLabel(asset.inventory_status));
            setEquipmentModalText('eqAssetModal_purchase_date', formatEquipmentAssetDate(asset.purchase_date));
            setEquipmentModalText(
                'eqAssetModal_purchase_cost',
                asset.purchase_cost != null && asset.purchase_cost !== ''
                    ? ('₱' + Number(asset.purchase_cost).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 }))
                    : ''
            );
            setEquipmentModalText(
                'eqAssetModal_useful_life',
                asset.useful_life_years != null && asset.useful_life_years !== ''
                    ? (String(asset.useful_life_years) + (Number(asset.useful_life_years) === 1 ? ' year' : ' years'))
                    : ''
            );
            setEquipmentModalText('eqAssetModal_warranty', formatEquipmentAssetDate(asset.warranty_expiration));
            setEquipmentModalText('eqAssetModal_acquired_date', formatEquipmentAssetDate(asset.acquired_date || asset.purchase_date));
            setEquipmentModalText('eqAssetModal_room', asset.room_name);
            const rawZone = String(asset.placement_zone || asset.location || '').trim();
            const showZone = rawZone !== '' && rawZone.toLowerCase() !== 'holding';
            setEquipmentModalText('eqAssetModal_zone', showZone ? rawZone : '');
            document.getElementById('eqAssetModal_zone_row')?.classList.toggle('hidden', !showZone);
            setEquipmentModalText('eqAssetModal_supplier', '');
            setEquipmentModalText('eqAssetModal_rr', '');
            setEquipmentModalText('eqAssetModal_atp_ris', '');
            equipmentModalCurrentAssetName = String(asset.name || '').trim();
            resetEquipmentModalMaintenanceSchedule('Checking…');

            const categoryBadge = document.getElementById('eqAssetModal_category_badge');
            if (categoryBadge) {
                categoryBadge.textContent = asset.category_name || 'Uncategorized';
            }

            applyEquipmentStatusBadge(asset.inventory_status);
            applyEquipmentConditionBadge(asset.condition);
            applyEquipmentPlacementBadge(asset.room_type);

            const isBorrowable = asset.is_borrowable !== false && asset.is_borrowable !== 0 && asset.is_borrowable !== '0';
            const borrowableLabel = isBorrowable ? 'Borrowable' : 'Not borrowable';
            setEquipmentModalText('eqAssetModal_borrowable', borrowableLabel);
            const borrowableBadge = document.getElementById('eqAssetModal_borrowable_badge');
            if (borrowableBadge) {
                borrowableBadge.textContent = borrowableLabel;
                borrowableBadge.className = 'inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium '
                    + (isBorrowable ? 'bg-indigo-50 text-indigo-700' : 'bg-slate-100 text-slate-600');
            }

            const qrCodeVal = String(asset.qr_code || '').trim();
            const qrRow = document.getElementById('eqAssetModal_qr_row');
            const qrThumb = document.getElementById('eqAssetModal_qr_thumb');
            const qrMeta = document.getElementById('eqAssetModal_meta_qr');
            window.__eqAssetCurrentQr = {
                code: qrCodeVal,
                name: asset.name || 'Equipment',
                src: qrCodeVal ? ('/maintenance/equipment/qr-image/' + encodeURIComponent(qrCodeVal)) : '',
            };
            if (qrRow && qrThumb && qrMeta) {
                if (qrCodeVal !== '') {
                    qrMeta.textContent = qrCodeVal;
                    qrThumb.src = window.__eqAssetCurrentQr.src;
                    qrRow.classList.remove('hidden');
                } else {
                    qrMeta.textContent = '—';
                    qrThumb.removeAttribute('src');
                    qrRow.classList.add('hidden');
                }
            }

            switchEquipmentModalTab(asset._preserveTab || 'overview');

            const profileLink = document.getElementById('eqAssetModal_profile_link');
            const unitChooser = document.getElementById('eqAssetModal_unit_chooser');
            const unitChooserList = document.getElementById('eqAssetModal_unit_chooser_list');
            const unitChooserToggle = document.getElementById('eqAssetModal_unit_chooser_toggle');
            const baseUrl = (asset.view_url || `/maintenance/equipment/view/${asset.id}`).split('?')[0];
            const returnParam = encodeURIComponent(window.location.href);
            if (unitTags.length > 1 && profileLink && unitChooser && unitChooserList) {
                profileLink.classList.add('hidden');
                unitChooser.classList.remove('hidden');
                unitChooserList.classList.add('hidden');
                unitChooserList.replaceChildren();
                if (unitChooserToggle) {
                    unitChooserToggle.setAttribute('aria-expanded', 'false');
                    unitChooserToggle.querySelector('[data-unit-chevron]')?.classList.remove('rotate-180');
                }
                const profiles = Array.isArray(asset.unit_profiles) && asset.unit_profiles.length
                    ? asset.unit_profiles
                    : unitTags.map((tag) => ({ id: asset.id, tag: tag, synthetic: true }));
                profiles.forEach((profile) => {
                    const tag = String(profile.tag || '').trim();
                    if (!tag) return;
                    const id = profile.id || asset.id;
                    const root = baseUrl.replace(/\/\d+$/, '/' + id);
                    const item = document.createElement('li');
                    const link = document.createElement('a');
                    link.href = `${root}?return=${returnParam}` + (profile.synthetic ? `&unit=${encodeURIComponent(tag)}` : '');
                    link.className = 'block rounded-lg px-3 py-2 text-xs font-medium text-slate-800 transition hover:bg-white hover:text-[#0025cc]';
                    link.textContent = tag;
                    item.appendChild(link);
                    unitChooserList.appendChild(item);
                });
            } else if (profileLink) {
                profileLink.classList.remove('hidden');
                unitChooser?.classList.add('hidden');
                profileLink.href = `${baseUrl}?return=${returnParam}`;
            }

            const imageUrl = asset.image_url || '';
            const imageWrap = document.getElementById('modal_image_wrap');
            const image = document.getElementById('modal_image');
            const iconWrap = document.getElementById('modal_layout_icon_wrap');
            const icon = document.getElementById('modal_layout_icon');

            if (imageUrl) {
                image.src = imageUrl;
                image.alt = displayName;
                imageWrap.classList.remove('hidden');
                iconWrap.classList.add('hidden');
                iconWrap.classList.remove('flex');
            } else {
                image.src = '';
                image.alt = '';
                imageWrap.classList.add('hidden');
                iconWrap.classList.remove('hidden');
                iconWrap.classList.add('flex');
                if (icon) {
                    icon.innerHTML = window.PrismEquipmentIcons
                        ? window.PrismEquipmentIcons.svg(displayName)
                        : '';
                }
            }

            const modal = document.getElementById('viewEquipmentModal');
            const panel = document.getElementById('viewEquipmentModalPanel');

            modal.classList.remove('hidden');
            modal.setAttribute('aria-hidden', 'false');
            document.body.style.overflow = 'hidden';

            requestAnimationFrame(() => {
                panel?.classList.remove('translate-x-full');
            });

            loadEquipmentModalLifecycle(asset.id);

            if (window.lucide) window.lucide.createIcons();
        }

        function openEquipmentQrLightbox() {
            const info = window.__eqAssetCurrentQr || {};
            if (!info.code || !info.src) return;
            const modal = document.getElementById('eqAssetQrLightbox');
            const img = document.getElementById('eqAssetQrLightboxImg');
            const codeEl = document.getElementById('eqAssetQrLightboxCode');
            const titleEl = document.getElementById('eqAssetQrLightboxTitle');
            if (!modal || !img || !codeEl) return;
            img.src = info.src;
            codeEl.textContent = info.code;
            if (titleEl) titleEl.textContent = info.name || '';
            modal.classList.remove('hidden');
            modal.classList.add('flex');
            if (window.lucide) window.lucide.createIcons();
        }

        function closeEquipmentQrLightbox() {
            const modal = document.getElementById('eqAssetQrLightbox');
            if (!modal) return;
            modal.classList.add('hidden');
            modal.classList.remove('flex');
        }

        document.addEventListener('keydown', function (e) {
            if (e.key !== 'Escape') return;
            const qrModal = document.getElementById('eqAssetQrLightbox');
            if (qrModal && !qrModal.classList.contains('hidden')) {
                e.preventDefault();
                closeEquipmentQrLightbox();
            }
        });

        function closeEquipmentModal() {
            equipmentModalLifecycleRequest++;
            const modal = document.getElementById('viewEquipmentModal');
            const panel = document.getElementById('viewEquipmentModalPanel');

            panel?.classList.add('translate-x-full');
            modal.setAttribute('aria-hidden', 'true');
            document.body.style.overflow = '';

            setTimeout(() => {
                if (panel?.classList.contains('translate-x-full')) {
                    modal.classList.add('hidden');
                }
            }, 300);
        }

        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape') {
                const modal = document.getElementById('viewEquipmentModal');
                if (modal && !modal.classList.contains('hidden')) {
                    closeEquipmentModal();
                }
            }
        });
    </script>

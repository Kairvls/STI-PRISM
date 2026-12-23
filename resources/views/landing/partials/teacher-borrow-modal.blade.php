{{-- Teacher online borrow modal (PIN-verified). Catalog loaded live. --}}
<div id="teacherBorrowModal"
     data-no-backdrop-close
     class="hidden fixed inset-0 z-50 flex items-center justify-center bg-[#0b1220]/70 p-3 sm:p-4 overscroll-none"
     style="background: rgba(11, 18, 32, 0.7);"
     role="dialog"
     aria-modal="true"
     aria-labelledby="teacherBorrowTitle">
    <div class="teacher-borrow-wrap relative flex max-h-[min(920px,92vh)] w-full max-w-[720px] flex-col overflow-hidden rounded-2xl bg-white shadow-[0_24px_80px_rgba(15,23,42,0.28)]">
        <div class="flex shrink-0 items-start justify-between gap-3 border-b border-slate-100 px-5 py-4 sm:px-6">
            <div class="min-w-0">
                <p class="text-[11px] font-semibold uppercase tracking-[0.14em] text-slate-500">Equipment borrowing</p>
                <h2 id="teacherBorrowTitle" class="mt-0.5 text-lg font-semibold tracking-tight text-slate-950 sm:text-xl">
                    Request equipment
                </h2>
                <p id="teacherBorrowIdentity" class="mt-1 truncate text-sm text-slate-600">
                    Verify your employee ID to continue.
                </p>
            </div>
            <div class="relative z-30 flex shrink-0 items-center gap-2">
                <div id="teacherBorrowCautionWrap" class="relative hidden">
                    <button type="button"
                            id="teacherBorrowCautionBtn"
                            class="relative flex h-9 w-9 items-center justify-center rounded-xl border border-slate-200 bg-white text-slate-500 transition hover:bg-slate-50 hover:text-slate-900"
                            aria-expanded="false"
                            aria-controls="teacherBorrowCautionPanel"
                            aria-label="Equipment you still have">
                        <i data-lucide="clipboard-list" class="h-4 w-4"></i>
                        <span id="teacherBorrowCautionBadge" class="hidden absolute -right-1 -top-1 flex h-4 min-w-[16px] items-center justify-center rounded-full bg-amber-500 px-1 text-[10px] font-bold text-white ring-2 ring-white"></span>
                    </button>
                    <div id="teacherBorrowCautionPanel"
                         class="absolute right-0 top-[calc(100%+0.45rem)] hidden max-h-[min(24rem,60vh)] w-80 overflow-y-auto rounded-xl border border-slate-200 bg-white p-3 shadow-xl"
                         role="dialog"
                         aria-label="Equipment you still have"></div>
                </div>
                <div id="teacherBorrowViewSwitch" class="inline-flex rounded-xl bg-slate-100 p-0.5" role="tablist" aria-label="Borrow view">
                    <button type="button"
                            id="tbTabFormBtn"
                            role="tab"
                            aria-selected="true"
                            class="rounded-lg bg-white px-2.5 py-1.5 text-xs font-semibold text-slate-900 shadow-sm transition">
                        New request
                    </button>
                    <button type="button"
                            id="tbTabStatusBtn"
                            role="tab"
                            aria-selected="false"
                            class="rounded-lg px-2.5 py-1.5 text-xs font-semibold text-slate-500 transition hover:text-slate-800">
                        My requests
                    </button>
                </div>
                <button type="button"
                        onclick="returnToEmployeePortalFromBorrow(event)"
                        class="inline-flex h-9 shrink-0 items-center gap-1 rounded-xl border border-slate-200 bg-white px-2.5 text-xs font-semibold text-slate-600 transition hover:bg-slate-50 hover:text-slate-900"
                        title="Back to Employee Portal"
                        aria-label="Back to Employee Portal">
                    <i data-lucide="arrow-left" class="h-3.5 w-3.5"></i>
                    <span class="hidden sm:inline">Portal</span>
                </button>
                <button type="button"
                        onclick="requestCloseTeacherBorrowModal()"
                        class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl border border-slate-200 bg-white text-slate-500 transition hover:bg-slate-50 hover:text-slate-900"
                        aria-label="Close">
                    <i data-lucide="x" class="h-4 w-4"></i>
                </button>
            </div>
        </div>

        <form id="teacherBorrowForm" class="flex min-h-0 flex-1 flex-col" novalidate>
            @csrf
            <div class="min-h-0 flex-1 space-y-4 overflow-y-auto px-5 py-4 sm:px-6 sm:py-5">
                {{-- Active Temporary Urgent Pass Banner (live countdown) --}}
                <div id="teacherBorrowPassBanner" class="hidden rounded-2xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-xs text-emerald-950">
                    <div class="flex items-start gap-2.5">
                        <span class="mt-0.5 flex h-6 w-6 shrink-0 items-center justify-center rounded-lg bg-emerald-100 text-emerald-700">
                            <i data-lucide="clock" class="h-3.5 w-3.5"></i>
                        </span>
                        <div class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <p class="font-semibold text-emerald-950">Temporary urgent borrow pass active</p>
                                <span id="teacherBorrowPassCountdown" class="rounded-full bg-emerald-600 px-2 py-0.5 font-mono text-[11px] font-bold tabular-nums text-white"></span>
                            </div>
                            <p id="teacherBorrowPassText" class="mt-0.5 leading-relaxed text-emerald-800"></p>
                        </div>
                    </div>
                </div>

                {{-- Editing Pending Slip Banner --}}
                <div id="teacherBorrowEditBanner" class="hidden rounded-2xl border border-indigo-200 bg-indigo-50 px-4 py-3 text-xs text-indigo-950">
                    <div class="flex items-center justify-between gap-3">
                        <div class="flex min-w-0 items-center gap-2.5">
                            <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-lg bg-indigo-100 text-indigo-700">
                                <i data-lucide="pencil" class="h-3.5 w-3.5"></i>
                            </span>
                            <div class="min-w-0">
                                <p class="font-semibold text-indigo-950">Editing pending request <span id="teacherBorrowEditSlipNo" class="font-mono"></span></p>
                                <p class="text-indigo-800/90">Update items, schedule, location, or purpose while it is still pending.</p>
                            </div>
                        </div>
                        <button type="button"
                                id="teacherBorrowCancelEditBtn"
                                class="shrink-0 rounded-lg border border-indigo-200 bg-white px-2.5 py-1.5 text-xs font-semibold text-indigo-700 transition hover:bg-indigo-100/60">
                            Cancel edit
                        </button>
                    </div>
                </div>

                {{-- Items to borrow --}}
                <div class="space-y-3 rounded-2xl bg-slate-50/80 p-4 ring-1 ring-slate-200/80">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <p class="text-[11px] font-semibold uppercase tracking-wide text-slate-500">
                            Items to borrow <span class="text-red-500" aria-hidden="true">*</span>
                        </p>
                        <p id="teacherBorrowCartBadge"
                           aria-live="polite"
                           class="rounded-lg bg-white px-2.5 py-1 text-xs font-medium text-slate-600 ring-1 ring-slate-200/80">
                            No items selected
                        </p>
                    </div>

                    <button
                        type="button"
                        id="teacherBorrowQrCard"
                        class="group flex w-full items-center gap-3 rounded-2xl bg-[#0025cc] px-3.5 py-3 text-left text-white shadow-sm transition hover:bg-[#001fad] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#0025cc]/40"
                    >
                        <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-white/15 text-[#fff200]">
                            <i data-lucide="qr-code" class="h-5 w-5" aria-hidden="true"></i>
                        </span>
                        <span class="min-w-0 flex-1">
                            <span class="block text-sm font-extrabold tracking-tight">Scan equipment QR</span>
                            <span class="mt-0.5 block text-xs font-medium text-white/75">Adds the unit to your borrow list</span>
                        </span>
                        <i data-lucide="chevron-right" class="h-5 w-5 shrink-0 text-white/80" aria-hidden="true"></i>
                    </button>
                    <p id="teacherBorrowQrError" class="hidden text-xs font-medium text-red-600" role="alert"></p>

                    <div class="relative flex items-center gap-3 py-1">
                        <div class="h-px flex-1 bg-slate-200"></div>
                        <span class="text-[11px] font-semibold uppercase tracking-wide text-slate-400">or search below</span>
                        <div class="h-px flex-1 bg-slate-200"></div>
                    </div>

                    <div class="relative">
                        <label for="teacherBorrowSearch" class="mb-1 block text-sm font-medium text-slate-700">Add equipment</label>
                        <p id="teacherBorrowSearchHint" class="mb-2 text-xs text-slate-500">Filter by room or search by name, asset tag, or serial number.</p>
                        <div class="grid grid-cols-1 gap-2 sm:grid-cols-[11.5rem_minmax(0,1fr)]">
                            <div class="relative">
                                <select
                                    id="teacherBorrowRoomFilter"
                                    aria-label="Filter equipment by room"
                                    class="h-11 w-full appearance-none rounded-xl border-0 bg-white pl-3 pr-8 text-sm font-medium text-slate-700 outline-none ring-1 ring-slate-200/90 transition focus-visible:ring-2 focus-visible:ring-[#0025cc]/40"
                                >
                                    <option value="">All rooms</option>
                                </select>
                                <i data-lucide="chevron-down" aria-hidden="true" class="pointer-events-none absolute right-2.5 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400"></i>
                            </div>
                            <div class="relative">
                                <i data-lucide="search" aria-hidden="true" class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400"></i>
                                <input
                                    type="text"
                                    id="teacherBorrowSearch"
                                    role="combobox"
                                    aria-autocomplete="list"
                                    aria-expanded="false"
                                    aria-controls="teacherBorrowSearchList"
                                    aria-describedby="teacherBorrowSearchHint"
                                    placeholder="Search name, tag, or serial"
                                    autocomplete="off"
                                    class="h-11 w-full rounded-xl border-0 bg-white pl-10 pr-3.5 text-sm text-slate-900 outline-none ring-1 ring-slate-200/90 placeholder:text-slate-400 transition focus-visible:ring-2 focus-visible:ring-[#0025cc]/40"
                                >
                            </div>
                        </div>
                        <div id="teacherBorrowSearchResults"
                             class="absolute left-0 right-0 top-[calc(100%+0.35rem)] z-40 hidden overflow-hidden rounded-xl border border-slate-200 bg-white shadow-xl">
                            <div id="teacherBorrowSearchList"
                                 role="listbox"
                                 aria-label="Available equipment"
                                 class="max-h-64 overflow-y-auto py-1"></div>
                        </div>
                        <p id="teacherBorrowLiveStatus" class="sr-only" aria-live="polite" aria-atomic="true"></p>
                        <p id="teacherBorrowPickerError" role="alert" class="mt-2 hidden text-xs font-medium text-rose-600"></p>
                    </div>

                    <div id="teacherBorrowCart" class="overflow-hidden rounded-xl bg-white ring-1 ring-slate-200/80">
                        <div id="teacherBorrowCartEmpty" class="px-4 py-7 text-center">
                            <p class="text-sm font-medium text-slate-700">No items selected yet</p>
                            <p class="mt-1 text-xs text-slate-500">Search above and click an item to add it to your request.</p>
                        </div>
                        <div id="teacherBorrowCartLines" class="hidden divide-y divide-slate-100"></div>
                    </div>
                    <p id="teacherBorrowCartError" role="alert" class="hidden text-xs font-medium text-rose-600"></p>
                </div>


                {{-- Schedule --}}
                @php
                    $officeTimeSlots = [];
                    for ($h = 9; $h <= 17; $h++) {
                        foreach ([0, 30] as $m) {
                            if ($h === 17 && $m > 0) {
                                continue;
                            }
                            $val = sprintf('%02d:%02d', $h, $m);
                            $label = \Carbon\Carbon::createFromTime($h, $m)->format('g:i A');
                            $officeTimeSlots[$val] = $label;
                        }
                    }
                @endphp
                <div class="space-y-3 rounded-2xl bg-slate-50/80 p-4 ring-1 ring-slate-200/80">
                    <div>
                        <p class="text-[11px] font-semibold uppercase tracking-wide text-slate-500">Schedule</p>
                        <p class="mt-1 text-sm text-slate-600">Equipment claiming and returns are available from <span class="font-semibold text-slate-800">9:00 AM to 5:00 PM</span> (30-min slots). Return at least 30 minutes after claim.</p>
                    </div>
                    <div id="teacherBorrowQueueHint" class="hidden rounded-xl border border-amber-200 bg-amber-50/90 px-3.5 py-2.5 text-xs font-medium text-amber-900"></div>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label for="teacherBorrowDate" class="mb-1.5 block text-sm font-medium text-slate-700">
                                Claim / borrow time <span class="text-red-500" aria-hidden="true">*</span>
                            </label>
                            <div class="grid grid-cols-[minmax(0,1fr)_7.75rem] gap-2">
                                <input
                                    id="teacherBorrowDate"
                                    type="date"
                                    required
                                    aria-label="Claim date"
                                    class="h-11 w-full rounded-xl border-0 bg-white px-3 text-sm text-slate-900 outline-none ring-1 ring-slate-200/90 transition focus-visible:ring-2 focus-visible:ring-[#0025cc]/40"
                                >
                                <select
                                    id="teacherBorrowTime"
                                    required
                                    aria-label="Claim time (9:00 AM to 5:00 PM)"
                                    class="h-11 w-full rounded-xl border-0 bg-white px-2.5 text-sm text-slate-900 outline-none ring-1 ring-slate-200/90 transition focus-visible:ring-2 focus-visible:ring-[#0025cc]/40"
                                >
                                    @foreach ($officeTimeSlots as $slotVal => $slotLabel)
                                        <option value="{{ $slotVal }}">{{ $slotLabel }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <p class="mt-1 text-xs text-slate-500">When you will claim the borrowed items (9:00 AM – 5:00 PM).</p>
                        </div>
                        <div>
                            <label for="teacherBorrowReturn" class="mb-1.5 block text-sm font-medium text-slate-700">
                                Expected return by <span class="text-red-500" aria-hidden="true">*</span>
                            </label>
                            <div class="grid grid-cols-[minmax(0,1fr)_7.75rem] gap-2">
                                <input
                                    id="teacherBorrowReturn"
                                    type="date"
                                    required
                                    aria-label="Expected return date"
                                    class="h-11 w-full rounded-xl border-0 bg-white px-3 text-sm text-slate-900 outline-none ring-1 ring-slate-200/90 transition focus-visible:ring-2 focus-visible:ring-[#0025cc]/40"
                                >
                                <select
                                    id="teacherBorrowReturnTime"
                                    required
                                    aria-label="Expected return time (9:00 AM to 5:00 PM)"
                                    class="h-11 w-full rounded-xl border-0 bg-white px-2.5 text-sm text-slate-900 outline-none ring-1 ring-slate-200/90 transition focus-visible:ring-2 focus-visible:ring-[#0025cc]/40"
                                >
                                    @foreach ($officeTimeSlots as $slotVal => $slotLabel)
                                        <option value="{{ $slotVal }}">{{ $slotLabel }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <p class="mt-1 text-xs text-slate-500">When items will be returned (9:00 AM – 5:00 PM).</p>
                        </div>
                    </div>

                    {{-- Upcoming Schedule / Reservations Preview --}}
                    <details id="tbUpcomingScheduleWrap" class="hidden rounded-xl border border-slate-200/80 bg-white px-3.5 py-2.5">
                        <summary class="flex cursor-pointer list-none items-center justify-between text-xs font-semibold text-slate-700">
                            <span class="inline-flex items-center gap-1.5">
                                <i data-lucide="calendar-clock" class="h-3.5 w-3.5 text-[#0025cc]"></i>
                                <span>Upcoming reservations &amp; schedule</span>
                            </span>
                            <span id="tbUpcomingScheduleCount" class="rounded-full bg-slate-100 px-2 py-0.5 text-[11px] font-semibold text-slate-600">0</span>
                        </summary>
                        <ul id="tbUpcomingScheduleList" class="mt-2.5 max-h-40 space-y-1.5 overflow-y-auto border-t border-slate-100 pt-2.5 text-xs"></ul>
                    </details>
                </div>

                {{-- Location --}}
                <div class="space-y-3 rounded-2xl bg-slate-50/80 p-4 ring-1 ring-slate-200/80">
                    <div>
                        <label for="teacherBorrowLocation" class="mb-1.5 block text-sm font-medium text-slate-700">
                            Location <span class="text-red-500" aria-hidden="true">*</span>
                        </label>
                        <input
                            id="teacherBorrowLocation"
                            type="text"
                            required
                            maxlength="150"
                            placeholder="Where the equipment will be used"
                            class="h-11 w-full rounded-xl border-0 bg-white px-3.5 text-sm text-slate-900 outline-none ring-1 ring-slate-200/90 placeholder:text-slate-400 transition focus-visible:ring-2 focus-visible:ring-[#0025cc]/40"
                        >
                    </div>
                </div>

                {{-- Purpose --}}
                <div class="space-y-3 rounded-2xl bg-slate-50/80 p-4 ring-1 ring-slate-200/80">
                    <div>
                        <label for="teacherBorrowPurpose" class="mb-1.5 block text-sm font-medium text-slate-700">
                            Purpose <span class="text-red-500" aria-hidden="true">*</span>
                        </label>
                        <textarea
                            id="teacherBorrowPurpose"
                            rows="2"
                            required
                            maxlength="2000"
                            placeholder="Describe why the equipment is being borrowed"
                            class="w-full resize-none rounded-xl border-0 bg-white px-3.5 py-2.5 text-sm leading-6 text-slate-900 outline-none ring-1 ring-slate-200/90 placeholder:text-slate-400 transition focus-visible:ring-2 focus-visible:ring-[#0025cc]/40"
                        ></textarea>
                    </div>
                </div>
            </div>

            <div class="flex shrink-0 flex-col gap-2 border-t border-slate-100 px-5 py-4 sm:flex-row sm:items-center sm:justify-between sm:px-6">
                <p id="teacherBorrowFormError" role="alert" class="hidden text-xs font-medium text-rose-600 sm:max-w-sm"></p>
                <div class="flex items-center justify-end gap-2 sm:ml-auto">
                    <button
                        type="button"
                        onclick="requestCloseTeacherBorrowModal()"
                        class="rounded-xl px-3.5 py-2.5 text-sm font-medium text-slate-500 transition hover:bg-slate-100 hover:text-slate-900"
                    >
                        Cancel
                    </button>
                    <button
                        type="submit"
                        id="teacherBorrowSubmitBtn"
                        class="rounded-xl bg-[#0025cc] px-4 py-2.5 text-sm font-medium text-white transition hover:bg-[#001fa8] disabled:opacity-60"
                    >
                        Submit borrow request
                    </button>
                </div>
            </div>
        </form>

        {{-- BLOCKED BORROWER NOTICE + URGENT PURPOSE REQUEST PANEL --}}
        <div id="teacherBorrowBlockedPanel" class="hidden min-h-0 flex-1 flex-col overflow-hidden">
            <div class="min-h-0 flex-1 space-y-4 overflow-y-auto px-5 py-5 sm:px-6">
                <div class="rounded-2xl border border-rose-200 bg-rose-50/90 p-4">
                    <div class="flex items-start gap-3">
                        <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-rose-100 text-rose-700">
                            <i data-lucide="ban" class="h-4 w-4"></i>
                        </span>
                        <div class="min-w-0 flex-1">
                            <p class="text-sm font-bold text-rose-950">Borrowing access restricted</p>
                            <p id="tbBlockedReason" class="mt-1 text-sm leading-relaxed text-rose-800"></p>
                            <p id="tbBlockedSince" class="mt-1.5 text-[11px] font-medium text-rose-600/90"></p>
                        </div>
                    </div>
                </div>

                <div id="tbBlockedUnreturnedWrap" class="hidden rounded-2xl border border-slate-200 bg-slate-50/80 p-4">
                    <p class="text-[11px] font-semibold uppercase tracking-wide text-slate-500">Unreturned equipment on your account</p>
                    <div id="tbBlockedUnreturnedList" class="mt-2 space-y-1.5 text-xs text-slate-700"></div>
                </div>

                <div id="tbBlockedRejectedNote" class="hidden rounded-xl border border-amber-200 bg-amber-50/80 px-4 py-3 text-xs text-amber-900"></div>

                {{-- Pending urgent request state --}}
                <div id="tbUrgentPendingBox" class="hidden rounded-2xl border border-amber-200 bg-amber-50/70 p-4">
                    <div class="flex items-start gap-2.5">
                        <span class="mt-0.5 flex h-7 w-7 shrink-0 items-center justify-center rounded-lg bg-amber-100 text-amber-700">
                            <i data-lucide="clock" class="h-4 w-4"></i>
                        </span>
                        <div class="min-w-0 flex-1">
                            <p class="text-sm font-semibold text-amber-950">Urgent borrow request pending approval</p>
                            <p class="mt-1 text-xs leading-relaxed text-amber-800">
                                Your request has been sent to the System Administrator. If approved, you’ll receive an email granting a temporary 1-hour window to submit your borrow.
                            </p>
                            <p class="mt-2 rounded-lg bg-white/80 px-3 py-2 text-xs text-slate-700 ring-1 ring-amber-200/70">
                                <span class="font-semibold text-slate-900">Submitted purpose:</span>
                                <span id="tbUrgentPendingPurpose"></span>
                            </p>
                            <div class="mt-3">
                                <button type="button"
                                        id="tbUrgentCheckStatusBtn"
                                        class="inline-flex items-center gap-1.5 rounded-xl border border-amber-300 bg-white px-3 py-1.5 text-xs font-semibold text-amber-900 transition hover:bg-amber-100/70">
                                    <i data-lucide="refresh-cw" class="h-3.5 w-3.5"></i>
                                    <span>Check approval status</span>
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                {{-- Urgent purpose request form --}}
                <form id="tbUrgentForm" class="space-y-3 rounded-2xl border border-slate-200 bg-white p-4">
                    <div>
                        <p class="text-sm font-semibold text-slate-900">Need equipment urgently?</p>
                        <p class="mt-0.5 text-xs text-slate-500">
                            Explain your urgent need below. The System Administrator can grant a temporary 1-hour borrow pass (your borrowed item will be closely monitored for on-time return).
                        </p>
                    </div>
                    <div>
                        <label for="tbUrgentPurpose" class="mb-1.5 block text-xs font-semibold text-slate-700">
                            Urgent purpose <span class="text-rose-500">*</span>
                        </label>
                        <textarea
                            id="tbUrgentPurpose"
                            name="urgent_purpose"
                            rows="3"
                            required
                            minlength="10"
                            maxlength="800"
                            placeholder="Explain why you urgently need equipment right now (e.g. Scheduled department defense / class presentation today)…"
                            class="w-full resize-none rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-2.5 text-sm text-slate-900 outline-none transition focus:border-[#0025cc] focus:bg-white"
                        ></textarea>
                    </div>
                    <p id="tbUrgentError" role="alert" class="hidden text-xs font-medium text-rose-600"></p>
                    <p id="tbUrgentSuccess" class="hidden text-xs font-medium text-emerald-700"></p>
                    <div class="flex items-center justify-end gap-2 pt-1">
                        <button
                            type="button"
                            onclick="requestCloseTeacherBorrowModal()"
                            class="rounded-xl px-3.5 py-2 text-sm font-medium text-slate-500 transition hover:bg-slate-100 hover:text-slate-900"
                        >
                            Close
                        </button>
                        <button
                            type="submit"
                            id="tbUrgentSubmitBtn"
                            class="inline-flex items-center gap-1.5 rounded-xl bg-[#0025cc] px-4 py-2 text-sm font-semibold text-white transition hover:bg-[#001fa8] disabled:opacity-60"
                        >
                            <span>Submit urgent request</span>
                        </button>
                    </div>
                </form>
            </div>

            <div id="tbBlockedFooter" class="hidden shrink-0 items-center justify-end border-t border-slate-100 px-5 py-3.5 sm:px-6">
                <button
                    type="button"
                    onclick="requestCloseTeacherBorrowModal()"
                    class="rounded-xl border border-slate-200 bg-white px-4 py-2 text-sm font-semibold text-slate-700 transition hover:bg-slate-50"
                >
                    Close
                </button>
            </div>
        </div>

        <div id="teacherBorrowStatusPanel" class="hidden min-h-0 flex-1 flex-col">
            <div class="min-h-0 flex-1 space-y-3 overflow-y-auto px-5 py-4 sm:px-6 sm:py-5">
                <div id="tbStatusCautionBanner" class="hidden rounded-xl border border-amber-200 bg-amber-50 px-3.5 py-2.5 text-xs text-amber-900"></div>
                <p id="teacherBorrowStatusLoading" class="hidden text-sm text-slate-500">Loading your requests…</p>
                <p id="teacherBorrowStatusError" class="hidden rounded-xl bg-red-50 px-3.5 py-3 text-sm text-red-700 ring-1 ring-red-100"></p>
                <p id="teacherBorrowStatusEmpty" class="hidden rounded-xl bg-slate-50 px-3.5 py-4 text-sm text-slate-600 ring-1 ring-slate-200/80">
                    No online borrow requests found for your account yet.
                </p>
                <div id="teacherBorrowStatusList" class="space-y-3"></div>
            </div>
            <div class="flex shrink-0 items-center justify-between gap-3 border-t border-slate-100 px-5 py-3.5 sm:px-6">
                <button type="button"
                        id="teacherBorrowStatusRefresh"
                        class="inline-flex h-10 items-center rounded-xl border border-slate-200 bg-white px-4 text-sm font-medium text-slate-700 transition hover:bg-slate-50">
                    Refresh
                </button>
                <button type="button"
                        id="teacherBorrowStatusBack"
                        class="inline-flex h-10 items-center rounded-xl bg-[#0025cc] px-4 text-sm font-medium text-white transition hover:bg-[#001fad]">
                    Back to borrow
                </button>
            </div>
        </div>
    </div>
</div>

<div
    id="teacherBorrowDiscardModal"
    class="fixed inset-0 z-[99999] hidden items-center justify-center bg-black/50 p-4"
    role="dialog"
    aria-modal="true"
    aria-labelledby="tbDiscardTitle"
>
    <div class="w-full max-w-sm overflow-hidden rounded-2xl border border-slate-200/90 bg-white shadow-2xl">
        <div class="flex items-start gap-3.5 px-5 pb-4 pt-5">
            <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl border border-amber-200/80 bg-amber-50 text-amber-600">
                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3Z"/>
                    <path d="M12 9v4"/>
                    <path d="M12 17h.01"/>
                </svg>
            </div>
            <div class="min-w-0 flex-1 pt-0.5">
                <h3 id="tbDiscardTitle" class="text-[15px] font-semibold tracking-tight text-slate-900">Discard changes?</h3>
                <p class="mt-1 text-[13px] leading-relaxed text-slate-500">Your unsaved borrow details will be lost.</p>
            </div>
        </div>
        <div class="flex items-center justify-end gap-2 border-t border-slate-100 bg-slate-50/60 px-5 py-3.5">
            <button
                type="button"
                id="tbDiscardKeepBtn"
                class="rounded-xl border border-slate-200 bg-white px-3.5 py-2 text-xs font-semibold text-slate-700 transition hover:bg-slate-50"
            >
                Keep editing
            </button>
            <button
                type="button"
                id="tbDiscardConfirmBtn"
                class="rounded-xl bg-rose-600 px-4 py-2 text-xs font-semibold text-white shadow-sm transition hover:bg-rose-700"
            >
                Discard
            </button>
        </div>
    </div>
</div>

{{-- Borrow QR scanner overlay (html5-qrcode, same lib as reporter form) --}}
<div
    id="teacherBorrowQrOverlay"
    class="fixed inset-0 z-[100000] hidden items-center justify-center bg-black/60 p-4"
    role="dialog"
    aria-modal="true"
    aria-labelledby="teacherBorrowQrTitle"
>
    <div class="w-full max-w-md overflow-hidden rounded-2xl bg-white shadow-2xl">
        <div class="flex items-center justify-between border-b border-slate-100 px-4 py-3">
            <h3 id="teacherBorrowQrTitle" class="text-sm font-extrabold text-slate-900">Scan equipment QR</h3>
            <button type="button" id="teacherBorrowQrClose" class="rounded-lg p-1.5 text-slate-500 hover:bg-slate-100" aria-label="Close scanner">
                <i data-lucide="x" class="h-4 w-4" aria-hidden="true"></i>
            </button>
        </div>
        <div class="space-y-3 p-4">
            <p id="teacherBorrowQrStatus" class="text-xs font-medium text-slate-500">Point your camera at the equipment QR label, or upload a QR photo.</p>
            <p id="teacherBorrowQrScanError" class="hidden text-xs font-medium text-red-600" role="alert"></p>
            <div id="teacherBorrowQrReader" class="overflow-hidden rounded-xl bg-slate-900"></div>
            <div class="flex items-center justify-between gap-2 border-t border-slate-100 pt-2.5">
                <span class="text-[11px] text-slate-400">No camera? Upload a QR image instead.</span>
                <label class="inline-flex cursor-pointer items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 transition hover:bg-slate-50">
                    <i data-lucide="image" class="h-3.5 w-3.5 text-slate-500"></i>
                    <span>Upload QR photo</span>
                    <input type="file" id="teacherBorrowQrPhotoInput" accept="image/*" class="hidden">
                </label>
            </div>
        </div>
    </div>
</div>

<script>
(function () {
    const modal = document.getElementById('teacherBorrowModal');
    const form = document.getElementById('teacherBorrowForm');
    if (!modal || !form) return;

    const csrf = () => form.querySelector('input[name="_token"]')?.value || '';
    const identityEl = document.getElementById('teacherBorrowIdentity');
    const titleEl = document.getElementById('teacherBorrowTitle');
    const statusPanel = document.getElementById('teacherBorrowStatusPanel');
    const statusLoading = document.getElementById('teacherBorrowStatusLoading');
    const statusError = document.getElementById('teacherBorrowStatusError');
    const statusEmpty = document.getElementById('teacherBorrowStatusEmpty');
    const statusList = document.getElementById('teacherBorrowStatusList');
    const statusRefresh = document.getElementById('teacherBorrowStatusRefresh');
    const statusBack = document.getElementById('teacherBorrowStatusBack');
    const searchInput = document.getElementById('teacherBorrowSearch');
    const resultsWrap = document.getElementById('teacherBorrowSearchResults');
    const resultsList = document.getElementById('teacherBorrowSearchList');
    const liveStatus = document.getElementById('teacherBorrowLiveStatus');
    const pickerError = document.getElementById('teacherBorrowPickerError');
    const cartBadge = document.getElementById('teacherBorrowCartBadge');
    const cartEmpty = document.getElementById('teacherBorrowCartEmpty');
    const cartLines = document.getElementById('teacherBorrowCartLines');
    const cartError = document.getElementById('teacherBorrowCartError');
    const formError = document.getElementById('teacherBorrowFormError');
    const submitBtn = document.getElementById('teacherBorrowSubmitBtn');
    const dateInput = document.getElementById('teacherBorrowDate');
    const timeInput = document.getElementById('teacherBorrowTime');
    const returnInput = document.getElementById('teacherBorrowReturn');
    const returnTimeInput = document.getElementById('teacherBorrowReturnTime');
    const purposeInput = document.getElementById('teacherBorrowPurpose');
    const locationInput = document.getElementById('teacherBorrowLocation');
    const qrCard = document.getElementById('teacherBorrowQrCard');
    const qrCardError = document.getElementById('teacherBorrowQrError');
    const qrOverlay = document.getElementById('teacherBorrowQrOverlay');
    const blockedPanel = document.getElementById('teacherBorrowBlockedPanel');
    const passBanner = document.getElementById('teacherBorrowPassBanner');
    const passText = document.getElementById('teacherBorrowPassText');
    const passCountdown = document.getElementById('teacherBorrowPassCountdown');
    const urgentCheckStatusBtn = document.getElementById('tbUrgentCheckStatusBtn');
    const cautionBadge = document.getElementById('teacherBorrowCautionBadge');
    const statusCautionBanner = document.getElementById('tbStatusCautionBanner');
    const editBanner = document.getElementById('teacherBorrowEditBanner');
    const editSlipNoEl = document.getElementById('teacherBorrowEditSlipNo');
    const cancelEditBtn = document.getElementById('teacherBorrowCancelEditBtn');
    let passTimerHandle = null;
    let passEndsAtMs = 0;
    let editingSlipNo = null;
    let lastSlips = [];
    let borrowModalSessionSeq = 0;
    let activeSubmissionId = null;
    let activeSubmissionSig = null;

    function submissionIdFor(sig) {
        if (!activeSubmissionId || activeSubmissionSig !== sig) {
            activeSubmissionId = (window.crypto && typeof window.crypto.randomUUID === 'function')
                ? window.crypto.randomUUID()
                : ('web-' + Date.now() + '-' + Math.random().toString(36).slice(2, 10));
            activeSubmissionSig = sig;
        }
        return activeSubmissionId;
    }

    function stopPassTimer() {
        if (passTimerHandle) {
            clearInterval(passTimerHandle);
            passTimerHandle = null;
        }
        passEndsAtMs = 0;
    }

    function formatPassRemaining(totalSec) {
        const s = Math.max(0, Math.floor(totalSec));
        const hrs = Math.floor(s / 3600);
        const mins = Math.floor((s % 3600) / 60);
        const secs = s % 60;
        const pad = (n) => String(n).padStart(2, '0');
        return hrs > 0 ? (hrs + 'h ' + pad(mins) + 'm ' + pad(secs) + 's left') : (pad(mins) + ':' + pad(secs) + ' left');
    }

    function startPassTimer(blockStatus) {
        stopPassTimer();
        let endsMs = 0;
        const remSec = Number(blockStatus.pass_remaining_seconds || 0);
        if (remSec > 0) {
            endsMs = Date.now() + remSec * 1000;
        } else if (blockStatus.pass_expires_at) {
            const parsed = Date.parse(String(blockStatus.pass_expires_at).replace(' ', 'T'));
            if (!Number.isNaN(parsed)) endsMs = parsed;
        } else if (Number(blockStatus.pass_remaining_minutes || 0) > 0) {
            endsMs = Date.now() + Number(blockStatus.pass_remaining_minutes) * 60 * 1000;
        }
        if (!endsMs || endsMs <= Date.now()) {
            if (passCountdown) passCountdown.textContent = '';
            return;
        }
        passEndsAtMs = endsMs;
        const tick = () => {
            const leftSec = Math.ceil((passEndsAtMs - Date.now()) / 1000);
            if (leftSec <= 0) {
                stopPassTimer();
                if (lastBlockStatus) {
                    lastBlockStatus = { ...lastBlockStatus, has_active_pass: false, pass_remaining_seconds: 0, pass_remaining_minutes: 0 };
                    applyBlockStatus(lastBlockStatus, lastCaution);
                    showText(formError, 'Your temporary urgent borrow pass has expired.', true);
                }
                return;
            }
            if (passCountdown) passCountdown.textContent = formatPassRemaining(leftSec);
        };
        tick();
        passTimerHandle = setInterval(tick, 1000);
    }

    if (urgentCheckStatusBtn) {
        urgentCheckStatusBtn.addEventListener('click', async () => {
            urgentCheckStatusBtn.disabled = true;
            try {
                await loadBootstrap();
            } finally {
                urgentCheckStatusBtn.disabled = false;
            }
        });
    }

    const urgentForm = document.getElementById('tbUrgentForm');
    const urgentPurposeInput = document.getElementById('tbUrgentPurpose');
    const urgentError = document.getElementById('tbUrgentError');
    const urgentSuccess = document.getElementById('tbUrgentSuccess');
    const urgentSubmitBtn = document.getElementById('tbUrgentSubmitBtn');
    const urgentPendingBox = document.getElementById('tbUrgentPendingBox');
    const urgentPendingPurpose = document.getElementById('tbUrgentPendingPurpose');
    const blockedFooter = document.getElementById('tbBlockedFooter');

    function applyBlockStatus(blockStatus, caution) {
        lastBlockStatus = blockStatus || null;
        const isBlocked = !!(blockStatus && blockStatus.blocked);
        const hasPass = !!(blockStatus && blockStatus.has_active_pass);

        if (passBanner) {
            if (isBlocked && hasPass) {
                passBanner.classList.remove('hidden');
                if (passText) {
                    passText.textContent = 'Valid until ' + (blockStatus.pass_expires_time || blockStatus.pass_expires_at || '')
                        + '. Equipment borrowed under this pass is flagged as Watched for on-time return.';
                }
                startPassTimer(blockStatus);
            } else {
                stopPassTimer();
                passBanner.classList.add('hidden');
            }
        }

        if (!blockedPanel) return;

        if (!isBlocked || hasPass) {
            blockedPanel.classList.add('hidden');
            blockedPanel.classList.remove('flex');
            form.classList.remove('hidden');
            return;
        }

        // Blocked without active pass: hide borrow form, show restricted notice + urgent purpose form.
        form.classList.add('hidden');
        blockedPanel.classList.remove('hidden');
        blockedPanel.classList.add('flex');
        if (titleEl) titleEl.textContent = 'Borrowing restricted';

        const reasonEl = document.getElementById('tbBlockedReason');
        const sinceEl = document.getElementById('tbBlockedSince');
        if (reasonEl) reasonEl.textContent = blockStatus.reason || 'Your borrowing access is currently restricted by the System Administrator.';
        if (sinceEl) sinceEl.textContent = blockStatus.blocked_at ? ('Restricted on ' + blockStatus.blocked_at) : '';

        const unretWrap = document.getElementById('tbBlockedUnreturnedWrap');
        const unretList = document.getElementById('tbBlockedUnreturnedList');
        const overdueList = Array.isArray(caution?.overdue_items)
            ? caution.overdue_items.map((it) => ({ ...it, overdue: true }))
            : [];
        const borrowedList = Array.isArray(caution?.borrowed_items)
            ? caution.borrowed_items.map((it) => ({ ...it, overdue: false }))
            : [];
        const openItems = [...overdueList, ...borrowedList];
        if (unretWrap && unretList) {
            if (openItems.length > 0) {
                unretWrap.classList.remove('hidden');
                unretList.innerHTML = openItems.slice(0, 6).map((it) => {
                    const name = String(it.name || it.equipment || 'Equipment').replace(/[<>&"]/g, '');
                    const due = String(it.expected_return_label || it.expected_return || it.days_label || '').replace(/[<>&"]/g, '');
                    const late = it.overdue ? '<span class="ml-1.5 rounded bg-rose-100 px-1.5 py-0.5 text-[10px] font-semibold text-rose-700">Overdue</span>' : '';
                    return '<div class="flex items-center justify-between gap-2 rounded-lg bg-white px-3 py-1.5 ring-1 ring-slate-200/70"><span class="font-medium text-slate-800">' + name + late + '</span><span class="text-[11px] text-slate-400">' + due + '</span></div>';
                }).join('');
            } else {
                unretWrap.classList.add('hidden');
                unretList.innerHTML = '';
            }
        }

        const rejNote = document.getElementById('tbBlockedRejectedNote');
        if (rejNote) {
            if (blockStatus.latest_rejected) {
                rejNote.classList.remove('hidden');
                rejNote.textContent = 'Previous urgent request was not approved'
                    + (blockStatus.latest_rejected.review_remarks ? ': ' + blockStatus.latest_rejected.review_remarks : '.');
            } else {
                rejNote.classList.add('hidden');
            }
        }

        if (blockStatus.pending_request) {
            if (urgentPendingBox) urgentPendingBox.classList.remove('hidden');
            if (urgentPendingPurpose) urgentPendingPurpose.textContent = blockStatus.pending_request.urgent_purpose || '';
            if (urgentForm) urgentForm.classList.add('hidden');
            if (blockedFooter) {
                blockedFooter.classList.remove('hidden');
                blockedFooter.classList.add('flex');
            }
        } else {
            if (urgentPendingBox) urgentPendingBox.classList.add('hidden');
            if (urgentForm) urgentForm.classList.remove('hidden');
            if (blockedFooter) {
                blockedFooter.classList.add('hidden');
                blockedFooter.classList.remove('flex');
            }
            if (urgentPurposeInput) {
                urgentPurposeInput.value = '';
                setTimeout(() => urgentPurposeInput.focus(), 80);
            }
            if (urgentError) urgentError.classList.add('hidden');
            if (urgentSuccess) urgentSuccess.classList.add('hidden');
        }

        if (window.lucide) window.lucide.createIcons();
    }

    if (urgentForm) {
        urgentForm.addEventListener('submit', async function (e) {
            e.preventDefault();
            if (urgentError) urgentError.classList.add('hidden');
            if (urgentSuccess) urgentSuccess.classList.add('hidden');

            const purpose = (urgentPurposeInput?.value || '').trim();
            if (purpose.length < 10) {
                if (urgentError) {
                    urgentError.textContent = 'Please explain your urgent need (at least 10 characters).';
                    urgentError.classList.remove('hidden');
                }
                return;
            }

            if (urgentSubmitBtn) urgentSubmitBtn.disabled = true;
            try {
                const res = await fetch('/reporter/borrow/urgent-request', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        Accept: 'application/json',
                        'X-CSRF-TOKEN': csrf(),
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    credentials: 'same-origin',
                    body: JSON.stringify({ urgent_purpose: purpose }),
                });
                const json = await res.json().catch(() => ({}));
                if (res.status === 401 || json.pin_required) {
                    window.closeTeacherBorrowModal({ keepSession: true });
                    if (typeof window.openBorrowModal === 'function') window.openBorrowModal();
                    return;
                }
                if (!res.ok || !json.success) {
                    throw new Error(json.message || 'Could not submit your urgent request.');
                }
                if (json.block_status) {
                    applyBlockStatus(json.block_status, lastCaution);
                } else {
                    if (urgentPendingBox) urgentPendingBox.classList.remove('hidden');
                    if (urgentPendingPurpose) urgentPendingPurpose.textContent = json.pending_request?.urgent_purpose || purpose;
                    urgentForm.classList.add('hidden');
                    if (blockedFooter) {
                        blockedFooter.classList.remove('hidden');
                        blockedFooter.classList.add('flex');
                    }
                    if (window.lucide) window.lucide.createIcons();
                }
            } catch (err) {
                if (urgentError) {
                    urgentError.textContent = err.message || 'Could not submit your urgent request.';
                    urgentError.classList.remove('hidden');
                }
            } finally {
                if (urgentSubmitBtn) urgentSubmitBtn.disabled = false;
            }
        });
    }
    const qrClose = document.getElementById('teacherBorrowQrClose');
    const qrStatus = document.getElementById('teacherBorrowQrStatus');
    const qrScanError = document.getElementById('teacherBorrowQrScanError');
    const qrReader = document.getElementById('teacherBorrowQrReader');
    const libUrl = @json(asset('vendor/html5-qrcode/html5-qrcode.min.js'));
    let qrLibPromise = null;
    let qrScanner = null;
    let qrBusy = false;
    const roomFilterSelect = document.getElementById('teacherBorrowRoomFilter');
    const cautionWrap = document.getElementById('teacherBorrowCautionWrap');
    const cautionBtn = document.getElementById('teacherBorrowCautionBtn');
    const cautionPanel = document.getElementById('teacherBorrowCautionPanel');

    let catalog = [];
    let cart = [];
    let borrower = null;
    let highlight = 0;
    let loading = false;
    let viewMode = 'form';
    let statusLoadingFlag = false;
    let defaultBorrowDate = '';
    let defaultReturnDate = '';

    function refreshIcons() {
        if (window.lucide && typeof window.lucide.createIcons === 'function') {
            window.lucide.createIcons();
        }
    }

    function showText(el, text, show) {
        if (!el) return;
        el.textContent = text || '';
        el.classList.toggle('hidden', !show || !text);
    }

    function announce(message) {
        if (!liveStatus) return;
        liveStatus.textContent = '';
        requestAnimationFrame(() => {
            liveStatus.textContent = message || '';
        });
    }

    function escapeHtml(value) {
        return String(value ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function meta(item) {
        const bits = [];
        const isBulk = String(item.tracking || '') === 'Bulk' || Number(item.available || 0) > 1;
        const onLoan = Number(item.onLoan || 0);
        const availNow = item.availableNow !== undefined ? Number(item.availableNow) : Math.max(0, Number(item.available || 0) - onLoan);
        if (isBulk) bits.push('Bulk lot');
        if (item.assetTag) bits.push(item.assetTag);
        if (item.serial) bits.push('SN ' + item.serial);
        const brandModel = [item.brand, item.model].filter(Boolean).join(' ');
        if (brandModel) bits.push(brandModel);
        if (item.room) bits.push(item.room);
        if (onLoan > 0 && availNow <= 0) {
            const retPart = item.expectedReturnLabel ? ('Expected back ' + item.expectedReturnLabel) : 'Reserve';
            bits.push(onLoan > 1 ? (onLoan + ' currently borrowed · ' + retPart) : ('Currently borrowed · ' + retPart));
        } else if (onLoan > 0 && availNow > 0) {
            bits.push(availNow + ' on shelf · ' + onLoan + ' borrowed');
        } else if (isBulk) {
            bits.push(item.available + ' available');
        }
        const pending = Number(item.pending || 0);
        if (pending > 0) {
            bits.push(pending + ' in queue');
        }
        return bits.join(' · ');
    }

    function populateRoomFilter() {
        if (!roomFilterSelect) return;
        const current = roomFilterSelect.value;
        const counts = {};
        catalog.forEach((i) => {
            if (Number(i.available) <= 0) return;
            const r = String(i.room || '').trim();
            if (!r) return;
            counts[r] = (counts[r] || 0) + 1;
        });
        const rooms = Object.keys(counts).sort((a, b) => a.localeCompare(b));
        const totalAvail = catalog.filter((i) => Number(i.available) > 0).length;
        roomFilterSelect.innerHTML = `<option value="">All rooms (${totalAvail} available)</option>`
            + rooms.map((r) => `<option value="${escapeHtml(r)}">${escapeHtml(r)} (${counts[r]} available)</option>`).join('');
        if (rooms.includes(current)) {
            roomFilterSelect.value = current;
        }
    }

    if (roomFilterSelect) {
        roomFilterSelect.addEventListener('change', () => {
            highlight = 0;
            openResults();
        });
    }

    function groupKeyFor(item) {
        const roomId = Number(item.roomId ?? item.room_id ?? 0);
        const name = String(item.name || '').trim().toLowerCase().replace(/\s+/g, ' ');
        if (String(item.tracking || '') === 'Bulk') {
            return 'bulk_' + Number(item.id || 0);
        }
        return roomId + '_' + name;
    }

    function poolForItem(item, extraSiblings) {
        const key = groupKeyFor(item);
        const seen = new Map();
        const addUnit = (u) => {
            if (!u || !u.id) return;
            const id = Number(u.id);
            if (!seen.has(id)) seen.set(id, u);
        };
        addUnit(item);
        if (Array.isArray(extraSiblings)) {
            extraSiblings.forEach(addUnit);
        }
        catalog.forEach((u) => {
            if (Number(u.available || 0) > 0 && groupKeyFor(u) === key) {
                addUnit(u);
            }
        });
        return Array.from(seen.values());
    }

    function groupedCatalog() {
        const groups = new Map();
        catalog.forEach((item) => {
            if (Number(item.available || 0) <= 0) return;
            const key = groupKeyFor(item);
            if (!groups.has(key)) {
                const itemOnLoan = Number(item.onLoan || 0);
                const itemAvailNow = item.availableNow !== undefined
                    ? Number(item.availableNow)
                    : Math.max(0, Number(item.available || 0) - itemOnLoan);
                groups.set(key, {
                    ...item,
                    groupKey: key,
                    units: [item],
                    available: Number(item.available || 0),
                    stock: Number(item.stock || item.available || 0),
                    onLoan: itemOnLoan,
                    availableNow: itemAvailNow,
                    expectedReturnAt: item.expectedReturnAt || null,
                    expectedReturnLabel: item.expectedReturnLabel || null,
                    pending: Number(item.pending || 0),
                });
            } else {
                const g = groups.get(key);
                const itemOnLoan = Number(item.onLoan || 0);
                const itemAvailNow = item.availableNow !== undefined
                    ? Number(item.availableNow)
                    : Math.max(0, Number(item.available || 0) - itemOnLoan);
                g.units.push(item);
                g.available += Number(item.available || 0);
                g.stock += Number(item.stock || item.available || 0);
                g.onLoan += itemOnLoan;
                g.availableNow += itemAvailNow;
                if (item.expectedReturnAt && (!g.expectedReturnAt || item.expectedReturnAt < g.expectedReturnAt)) {
                    g.expectedReturnAt = item.expectedReturnAt;
                    g.expectedReturnLabel = item.expectedReturnLabel || g.expectedReturnLabel;
                }
                g.pending = Math.max(g.pending, Number(item.pending || 0));
            }
        });
        return Array.from(groups.values()).map((g) => {
            if (g.units.length > 1) {
                const tags = g.units.map((u) => String(u.assetTag || '').trim()).filter(Boolean);
                g.assetTag = tags.length > 1 ? (tags[0] + ' – ' + tags[tags.length - 1]) : (tags[0] || '');
                g.serial = '';
            }
            return g;
        });
    }

    function filtered() {
        const q = String(searchInput.value || '').trim().toLowerCase();
        const roomVal = roomFilterSelect ? String(roomFilterSelect.value || '').trim() : '';
        return groupedCatalog()
            .filter((group) => group.available > 0)
            .filter((group) => !roomVal || String(group.room || '').trim() === roomVal)
            .filter((group) => {
                if (!q) return true;
                const haystack = [
                    group.name,
                    group.room,
                    group.assetTag,
                    group.brand,
                    group.model,
                    ...group.units.flatMap((u) => [u.assetTag, u.serial]),
                ]
                    .filter(Boolean)
                    .join(' ')
                    .toLowerCase();
                return haystack.includes(q);
            })
            .slice(0, 40);
    }

    function openResults() {
        resultsWrap.classList.remove('hidden');
        searchInput.setAttribute('aria-expanded', 'true');
        renderResults();
    }

    function closeResults() {
        resultsWrap.classList.add('hidden');
        searchInput.setAttribute('aria-expanded', 'false');
        searchInput.removeAttribute('aria-activedescendant');
    }

    function updateCartBadge() {
        const totalQty = cart.reduce((sum, line) => sum + (Number(line.quantity) || 0), 0);
        if (submitBtn && !submitBtn.disabled) {
            if (editingSlipNo) {
                submitBtn.textContent = cart.length ? ('Save changes (' + totalQty + ')') : 'Save changes';
            } else {
                submitBtn.textContent = cart.length ? ('Submit borrow request (' + totalQty + ')') : 'Submit borrow request';
            }
        }
        if (!cart.length) {
            cartBadge.textContent = 'No items selected';
            return;
        }
        const itemLabel = cart.length + ' item' + (cart.length === 1 ? '' : 's');
        cartBadge.textContent = totalQty > cart.length
            ? (itemLabel + ' · ' + totalQty + ' total')
            : itemLabel;

        const queueHintEl = document.getElementById('teacherBorrowQueueHint');
        if (queueHintEl) {
            const borrowedLines = cart.filter((line) => Number(line.onLoan || 0) > 0 && Number(line.availableNow ?? 0) <= 0);
            if (borrowedLines.length > 0) {
                const labels = borrowedLines
                    .map((l) => l.name + (l.expectedReturnLabel ? (' (expected back ' + l.expectedReturnLabel + ')') : ''))
                    .slice(0, 3)
                    .join(', ');
                queueHintEl.textContent = 'Queued reservation: ' + labels + '. Your request will be queued in order and approved by Property once the current borrower returns the item(s).';
                queueHintEl.classList.remove('hidden');
            } else {
                queueHintEl.textContent = '';
                queueHintEl.classList.add('hidden');
            }
        }
    }

    function renderResults() {
        const rows = filtered();
        if (!rows.length) {
            highlight = 0;
            searchInput.removeAttribute('aria-activedescendant');
            resultsList.innerHTML = '<p class="px-3.5 py-4 text-sm text-slate-500">No matching equipment available.</p>';
            return;
        }
        if (highlight >= rows.length) highlight = 0;

        resultsList.innerHTML = rows.map((item, index) => {
            const inCart = cart.find((line) => (line.groupKey || groupKeyFor(line)) === item.groupKey);
            const atMax = !!(inCart && inCart.quantity >= item.available);
            const active = index === highlight;
            const optId = 'teacherBorrowOpt-' + index;
            const isAllBorrowed = Number(item.onLoan || 0) > 0 && Number(item.availableNow ?? 0) <= 0;
            const pill = atMax
                ? '<span class="shrink-0 rounded-md bg-slate-100 px-2 py-0.5 text-[11px] font-medium text-slate-500">Max added</span>'
                : inCart
                    ? `<span class="shrink-0 rounded-md bg-emerald-50 px-2 py-0.5 text-[11px] font-semibold text-emerald-700">In list (${inCart.quantity}/${item.available}) · +1</span>`
                    : isAllBorrowed
                        ? '<span class="shrink-0 rounded-md bg-amber-50 px-2 py-0.5 text-[11px] font-semibold text-amber-800 ring-1 ring-amber-200/80">+ Reserve</span>'
                        : '<span class="shrink-0 rounded-md bg-[#0025cc]/10 px-2 py-0.5 text-[11px] font-semibold text-[#0025cc]">+ Add</span>';

            return `
                <button type="button"
                    id="${optId}"
                    role="option"
                    aria-selected="${active ? 'true' : 'false'}"
                    aria-disabled="${atMax ? 'true' : 'false'}"
                    data-equip-id="${item.id}"
                    class="flex w-full items-center gap-3 px-3 py-2.5 text-left transition ${atMax ? 'opacity-60' : ''} ${active ? 'bg-[#0025cc]/5' : 'hover:bg-slate-50'}">
                    <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-slate-100 text-slate-600">
                        <i data-lucide="package" aria-hidden="true" class="h-4 w-4"></i>
                    </span>
                    <span class="min-w-0 flex-1">
                        <span class="block truncate text-sm font-medium text-slate-900">${escapeHtml(item.name)}</span>
                        <span class="mt-0.5 block truncate text-xs text-slate-500">${escapeHtml(meta(item))}</span>
                    </span>
                    ${pill}
                </button>
            `;
        }).join('');

        const activeOptId = 'teacherBorrowOpt-' + highlight;
        searchInput.setAttribute('aria-activedescendant', activeOptId);
        const activeEl = document.getElementById(activeOptId);
        if (activeEl) {
            activeEl.scrollIntoView({ block: 'nearest' });
        }
        refreshIcons();
    }

    function addItem(item, extraSiblings) {
        showText(pickerError, '', false);
        showText(qrCardError, '', false);
        if (!item || Number(item.available || 0) < 1) {
            showText(pickerError, 'This item is not available right now.', true);
            return false;
        }
        // Keep catalog in sync with resolved QR item and its siblings.
        const incoming = [item, ...(Array.isArray(extraSiblings) ? extraSiblings : [])];
        let addedToCatalog = false;
        incoming.forEach((u) => {
            if (u && u.id && !catalog.some((row) => Number(row.id) === Number(u.id))) {
                catalog.push(u);
                addedToCatalog = true;
            }
        });
        if (addedToCatalog) {
            populateRoomFilter();
        }

        const key = item.groupKey || groupKeyFor(item);
        const pool = poolForItem(item, extraSiblings);
        const totalAvail = pool.reduce((sum, u) => sum + Math.max(0, Number(u.available || 0)), 0) || Number(item.available || 1);

        const existing = cart.find((line) => (line.groupKey || groupKeyFor(line)) === key);
        if (existing) {
            existing.available = Math.max(Number(existing.available || 1), totalAvail);
            if (existing.quantity >= existing.available) {
                showText(pickerError, 'All available units of ' + existing.name + ' (' + existing.available + ') are already added.', true);
                closeResults();
                return false;
            }
            existing.quantity += 1;
            announce('Increased ' + existing.name + ' to ' + existing.quantity + ' of ' + existing.available + '.');
        } else {
            cart.push({
                id: Number(item.id),
                groupKey: key,
                name: item.name,
                room: item.room || '',
                roomId: Number(item.roomId ?? item.room_id ?? 0),
                assetTag: pool.length > 1 ? (pool.length + ' units in room') : (item.assetTag || ''),
                serial: pool.length > 1 ? '' : (item.serial || ''),
                brand: item.brand || '',
                model: item.model || '',
                tracking: pool.length > 1 ? 'Set' : (item.tracking || 'Individual'),
                available: totalAvail,
                onLoan: pool.reduce((sum, u) => sum + Math.max(0, Number(u.onLoan || 0)), 0),
                availableNow: pool.reduce((sum, u) => sum + Math.max(0, Number(u.availableNow ?? u.available ?? 0)), 0),
                expectedReturnAt: item.expectedReturnAt || pool.map((u) => u.expectedReturnAt).filter(Boolean).sort()[0] || null,
                expectedReturnLabel: item.expectedReturnLabel || (pool.find((u) => u.expectedReturnLabel) || {}).expectedReturnLabel || null,
                pending: Number(item.pending || 0),
                quantity: 1,
            });
            announce('Added ' + item.name + ' to your request.');
        }
        searchInput.value = '';
        highlight = 0;
        closeResults();
        showText(cartError, '', false);
        showText(pickerError, '', false);
        showText(qrCardError, '', false);
        renderCart();
        return true;
    }

    function loadQrLib() {
        if (window.Html5Qrcode) return Promise.resolve();
        if (!qrLibPromise) {
            qrLibPromise = new Promise((resolve, reject) => {
                const script = document.createElement('script');
                script.src = libUrl;
                script.onload = resolve;
                script.onerror = () => {
                    qrLibPromise = null;
                    reject(new Error('load'));
                };
                document.head.appendChild(script);
            });
        }
        return qrLibPromise;
    }

    async function stopQrScanner() {
        if (!qrScanner) return;
        try {
            const running = qrScanner.isScanning && qrScanner.isScanning();
            if (running) await qrScanner.stop();
        } catch (_) {}
        try { await qrScanner.clear(); } catch (_) {}
        qrScanner = null;
    }

    async function closeQrOverlay() {
        qrBusy = true;
        await stopQrScanner();
        if (qrOverlay) {
            qrOverlay.classList.add('hidden');
            qrOverlay.classList.remove('flex');
        }
        if (qrScanError) {
            qrScanError.textContent = '';
            qrScanError.classList.add('hidden');
        }
        if (qrStatus) {
            qrStatus.textContent = 'Point your camera at the equipment QR label.';
        }
        refreshIcons();
    }

    function notifyQrAdded(eq) {
        if (!window.Swal || !eq) return;
        const name = String(eq.name || 'Equipment');
        const sub = [eq.assetTag || eq.asset_tag, eq.room].filter(Boolean).join(' · ');
        Swal.fire({
            html: `
                <div style="display:flex;align-items:center;gap:12px;text-align:left;padding:2px 0">
                    <div style="flex-shrink:0;width:36px;height:36px;border-radius:10px;background:#ecfdf5;border:1px solid #a7f3d0;display:flex;align-items:center;justify-content:center;color:#059669">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>
                    </div>
                    <div style="min-width:0;flex:1">
                        <p style="margin:0;font-size:14px;font-weight:600;color:#0f172a;letter-spacing:-0.01em">Added via QR</p>
                        <p style="margin:2px 0 0;font-size:12.5px;color:#475569;line-height:1.4;overflow:hidden;text-overflow:ellipsis">${escapeHtml(name)}${sub ? ' <span style="color:#94a3b8">·</span> ' + escapeHtml(sub) : ''}</p>
                    </div>
                </div>
            `,
            timer: 1800,
            timerProgressBar: true,
            showConfirmButton: false,
            position: 'center',
            width: 360,
            padding: '16px 18px',
            customClass: {
                popup: '!rounded-2xl !shadow-2xl !border !border-slate-200/80',
            },
        });
    }

    async function openQrOverlay() {
        showText(qrCardError, '', false);
        if (!qrOverlay || !qrReader) return;
        qrOverlay.classList.remove('hidden');
        qrOverlay.classList.add('flex');
        if (qrStatus) qrStatus.textContent = 'Starting camera…';
        refreshIcons();
        try {
            await loadQrLib();
            await stopQrScanner();
            qrScanner = new Html5Qrcode('teacherBorrowQrReader');
            qrBusy = false;
            if (qrStatus) qrStatus.textContent = 'Point your camera at the equipment QR label.';
            await qrScanner.start(
                { facingMode: 'environment' },
                { fps: 8, qrbox: { width: 220, height: 220 } },
                async (decoded) => {
                    if (qrBusy) return;
                    qrBusy = true;
                    if (qrStatus) qrStatus.textContent = 'Looking up equipment…';
                    try {
                        const code = String(decoded || '').trim();
                        const response = await fetch('/reporter/borrow/qr/' + encodeURIComponent(code), {
                            headers: {
                                Accept: 'application/json',
                                'X-Requested-With': 'XMLHttpRequest',
                            },
                            credentials: 'same-origin',
                        });
                        const data = await response.json().catch(() => ({}));
                        if (data.pin_required) {
                            await closeQrOverlay();
                            window.closeTeacherBorrowModal({ keepSession: true });
                            if (typeof window.openBorrowModal === 'function') {
                                window.openBorrowModal();
                            }
                            return;
                        }
                        if (!response.ok || !data.success || !data.equipment) {
                            throw new Error(data.message || 'Could not resolve this QR code.');
                        }
                        const ok = addItem(data.equipment, data.siblings || []);
                        await closeQrOverlay();
                        if (ok) {
                            notifyQrAdded(data.equipment);
                        } else {
                            const msg = pickerError?.textContent || data.message || 'Could not add that item.';
                            showText(pickerError, '', false);
                            showText(qrCardError, msg, true);
                        }
                    } catch (err) {
                        qrBusy = false;
                        if (qrScanError) {
                            qrScanError.textContent = err?.message || 'Could not resolve this QR code.';
                            qrScanError.classList.remove('hidden');
                        }
                        if (qrStatus) qrStatus.textContent = 'Try scanning again.';
                    }
                },
                () => {}
            );
        } catch (err) {
            if (qrScanError) {
                qrScanError.textContent = 'Camera unavailable. Allow camera access or search below.';
                qrScanError.classList.remove('hidden');
            }
            if (qrStatus) qrStatus.textContent = 'Could not start the scanner.';
        }
    }

    if (qrCard) {
        qrCard.addEventListener('click', () => { openQrOverlay(); });
    }
    if (qrClose) {
        qrClose.addEventListener('click', () => { closeQrOverlay(); });
    }
    if (qrOverlay) {
        qrOverlay.addEventListener('click', (e) => {
            if (e.target === qrOverlay) closeQrOverlay();
        });
    }
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && qrOverlay && !qrOverlay.classList.contains('hidden')) {
            e.preventDefault();
            closeQrOverlay();
        }
    });

    const qrPhotoInput = document.getElementById('teacherBorrowQrPhotoInput');
    if (qrPhotoInput) {
        qrPhotoInput.addEventListener('change', async function () {
            const file = this.files && this.files[0];
            this.value = '';
            if (!file) return;
            if (qrScanError) qrScanError.classList.add('hidden');
            if (qrStatus) qrStatus.textContent = 'Reading QR photo…';
            try {
                if (qrScanner) {
                    try { await qrScanner.stop(); } catch (_) {}
                    try { await qrScanner.clear(); } catch (_) {}
                    qrScanner = null;
                }
                if (typeof Html5Qrcode === 'undefined') {
                    throw new Error('QR library is unavailable.');
                }
                const fileScanner = new Html5Qrcode('teacherBorrowQrReader');
                const decodedText = await fileScanner.scanFile(file, true);
                try { fileScanner.clear(); } catch (_) {}
                const response = await fetch(`/reporter/borrow/qr/${encodeURIComponent(decodedText)}`, {
                    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    credentials: 'same-origin',
                });
                const data = await response.json().catch(() => ({}));
                if (data.pin_required) {
                    await closeQrOverlay();
                    window.closeTeacherBorrowModal({ keepSession: true });
                    if (typeof window.openBorrowModal === 'function') window.openBorrowModal();
                    return;
                }
                if (!response.ok || !data.success || !data.equipment) {
                    throw new Error(data.message || 'Could not resolve this QR code.');
                }
                const ok = addItem(data.equipment, data.siblings || []);
                await closeQrOverlay();
                if (ok) {
                    notifyQrAdded(data.equipment);
                } else {
                    const msg = pickerError?.textContent || data.message || 'Could not add that item.';
                    showText(pickerError, '', false);
                    showText(qrCardError, msg, true);
                }
            } catch (err) {
                if (qrScanError) {
                    qrScanError.textContent = err?.message || 'No readable QR code found in that image.';
                    qrScanError.classList.remove('hidden');
                }
                if (qrStatus) qrStatus.textContent = 'Try another QR photo or point your camera at the label.';
            }
        });
    }

    function renderCart() {
        updateCartBadge();

        if (!cart.length) {
            cartEmpty.classList.remove('hidden');
            cartLines.classList.add('hidden');
            cartLines.innerHTML = '';
            return;
        }

        cartEmpty.classList.add('hidden');
        cartLines.classList.remove('hidden');
        cartLines.innerHTML = cart.map((line, index) => {
            const safeName = escapeHtml(line.name);
            const qtyControl = line.available <= 1
                ? '<span class="inline-flex h-9 items-center rounded-lg bg-slate-100 px-3 text-xs font-medium text-slate-600">Qty 1</span>'
                : `
                    <div class="inline-flex items-center rounded-lg border border-slate-200 bg-white" role="group" aria-label="Quantity for ${safeName}">
                        <button type="button"
                            data-cart-dec="${index}"
                            ${line.quantity <= 1 ? 'disabled' : ''}
                            aria-label="Decrease quantity for ${safeName}"
                            class="flex h-9 w-8 items-center justify-center rounded-l-lg text-slate-600 transition hover:bg-slate-50 hover:text-slate-900 focus-visible:ring-2 focus-visible:ring-[#0025cc]/40 disabled:cursor-not-allowed disabled:opacity-40">
                            <i data-lucide="minus" aria-hidden="true" class="h-3.5 w-3.5"></i>
                        </button>
                        <input type="text"
                            inputmode="numeric"
                            autocomplete="off"
                            value="${line.quantity}"
                            data-cart-qty="${index}"
                            aria-label="Quantity for ${safeName} (max ${line.available})"
                            class="h-9 w-11 border-x border-slate-200 bg-white text-center text-sm font-medium text-slate-900 outline-none focus-visible:ring-2 focus-visible:ring-[#0025cc]/40">
                        <button type="button"
                            data-cart-inc="${index}"
                            ${line.quantity >= line.available ? 'disabled' : ''}
                            aria-label="Increase quantity for ${safeName}"
                            class="flex h-9 w-8 items-center justify-center rounded-r-lg text-slate-600 transition hover:bg-slate-50 hover:text-slate-900 focus-visible:ring-2 focus-visible:ring-[#0025cc]/40 disabled:cursor-not-allowed disabled:opacity-40">
                            <i data-lucide="plus" aria-hidden="true" class="h-3.5 w-3.5"></i>
                        </button>
                    </div>
                    <span class="text-xs font-medium text-slate-500">of ${line.available}</span>
                `;

            return `
                <div class="flex flex-wrap items-center gap-3 px-4 py-3" data-cart-index="${index}">
                    <div class="min-w-0 flex-1">
                        <p class="truncate text-sm font-medium text-slate-900">${safeName}</p>
                        <p class="mt-0.5 truncate text-xs text-slate-500">${escapeHtml(meta(line))}</p>
                    </div>
                    <div class="flex items-center gap-2">
                        ${qtyControl}
                        <button type="button"
                            data-cart-remove="${index}"
                            class="flex h-9 w-9 cursor-pointer items-center justify-center rounded-lg border border-slate-200 bg-white text-rose-700 transition hover:border-rose-200 hover:bg-rose-50 focus-visible:ring-2 focus-visible:ring-[#0025cc]/40"
                            aria-label="Remove ${safeName}">
                            <i data-lucide="trash-2" aria-hidden="true" class="pointer-events-none h-4 w-4"></i>
                        </button>
                    </div>
                </div>
            `;
        }).join('');
        refreshIcons();
    }

    function setIdentity(profile) {
        borrower = profile || null;
        if (!borrower) {
            identityEl.textContent = 'Verify your employee ID to continue.';
            return;
        }
        const bits = [borrower.name, borrower.employee_id, borrower.department].filter(Boolean);
        identityEl.textContent = 'Borrowing as ' + bits.join(' · ');
    }

    function closeCautionPanel() {
        if (!cautionPanel || !cautionBtn) return;
        cautionPanel.classList.add('hidden');
        cautionBtn.setAttribute('aria-expanded', 'false');
    }

    function cautionList(title, hint, items) {
        if (!items.length) return '';
        const lines = items.map(function (item) {
            const qty = Number(item.qty) > 1 ? ' ×' + Number(item.qty) : '';
            return '<li class="flex items-start justify-between gap-3 py-1.5">' +
                '<span class="min-w-0 text-sm text-slate-800">' + escapeHtml(item.name) + escapeHtml(qty) + '</span>' +
                '<span class="shrink-0 text-right text-xs text-slate-500">' + escapeHtml(item.days_label || '') + '</span>' +
                '</li>';
        }).join('');

        return '<div class="mt-3">' +
            '<p class="text-xs font-semibold text-slate-800">' + title + '</p>' +
            '<p class="mt-0.5 text-[11px] leading-4 text-slate-400">' + hint + '</p>' +
            '<ul class="mt-1 divide-y divide-slate-100">' + lines + '</ul>' +
            '</div>';
    }

    function setCaution(caution) {
        if (!cautionWrap || !cautionBtn || !cautionPanel) return;
        const overdueItems = Array.isArray(caution?.overdue_items) ? caution.overdue_items : [];
        const borrowedItems = Array.isArray(caution?.borrowed_items) ? caution.borrowed_items : [];
        closeCautionPanel();

        if (!overdueItems.length && !borrowedItems.length) {
            cautionWrap.classList.add('hidden');
            cautionPanel.innerHTML = '';
            if (cautionBadge) cautionBadge.classList.add('hidden');
            if (statusCautionBanner) statusCautionBanner.classList.add('hidden');
            return;
        }

        const totalOpen = overdueItems.length + borrowedItems.length;
        cautionWrap.classList.remove('hidden');
        if (cautionBadge) {
            cautionBadge.textContent = String(totalOpen);
            cautionBadge.classList.remove('hidden', 'bg-amber-500', 'bg-rose-600');
            cautionBadge.classList.add(overdueItems.length > 0 ? 'bg-rose-600' : 'bg-amber-500');
        }
        if (statusCautionBanner) {
            const parts = [];
            if (overdueItems.length > 0) parts.push('<strong>' + overdueItems.length + ' overdue</strong>');
            if (borrowedItems.length > 0) parts.push('<strong>' + borrowedItems.length + ' currently borrowed</strong>');
            statusCautionBanner.innerHTML = 'You have ' + parts.join(' and ') + ' item(s) still on your account. Return overdue equipment promptly.';
            statusCautionBanner.classList.remove('hidden');
        }
        cautionPanel.innerHTML =
            '<p class="text-[11px] font-semibold uppercase tracking-wide text-slate-400">Equipment you still have</p>' +
            '<p class="mt-1 text-xs leading-5 text-slate-500">You can still submit a new request.</p>' +
            cautionList('Overdue', 'Past the return date.', overdueItems) +
            cautionList('Still borrowed', 'With you, and not yet due. The count is how long you have had it.', borrowedItems);
        refreshIcons();
    }

    if (cautionBtn && cautionPanel && cautionWrap) {
        cautionBtn.addEventListener('click', function (event) {
            event.stopPropagation();
            const willOpen = cautionPanel.classList.contains('hidden');
            cautionPanel.classList.toggle('hidden', !willOpen);
            cautionBtn.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
        });
        document.addEventListener('click', function (event) {
            if (cautionWrap.classList.contains('hidden')) return;
            if (cautionWrap.contains(event.target)) return;
            closeCautionPanel();
        });
    }

    function statusTone(status) {
        switch (status) {
            case 'Pending': return 'bg-amber-50 text-amber-800 ring-amber-100';
            case 'Ready for Pickup': return 'bg-indigo-50 text-indigo-700 ring-indigo-100';
            case 'Borrowed': return 'bg-emerald-50 text-emerald-800 ring-emerald-100';
            case 'Overdue': return 'bg-orange-50 text-orange-800 ring-orange-100';
            case 'Denied': return 'bg-red-50 text-red-700 ring-red-100';
            case 'Cancelled': return 'bg-slate-100 text-slate-600 ring-slate-200';
            case 'Returned': return 'bg-slate-100 text-slate-700 ring-slate-200';
            default: return 'bg-slate-50 text-slate-700 ring-slate-200';
        }
    }

    function setEditingMode(slipNo) {
        editingSlipNo = slipNo ? String(slipNo).trim() : null;
        if (editBanner) {
            editBanner.classList.toggle('hidden', !editingSlipNo);
        }
        if (editSlipNoEl) {
            editSlipNoEl.textContent = editingSlipNo || '';
        }
        if (titleEl && viewMode === 'form') {
            titleEl.textContent = editingSlipNo ? ('Edit request ' + editingSlipNo) : 'Request equipment';
        }
        updateCartBadge();
    }

    function splitIsoToInputs(iso) {
        const raw = String(iso || '').trim();
        if (!raw) return null;
        const m = raw.match(/^(\d{4}-\d{2}-\d{2})[T\s](\d{2}:\d{2})/);
        if (m) return { date: m[1], time: clampOfficeTime(m[2]) };
        const dOnly = raw.match(/^(\d{4}-\d{2}-\d{2})$/);
        if (dOnly) return { date: dOnly[1], time: null };
        return null;
    }

    function startEditSlip(slip) {
        if (!slip || !slip.slip_no) return;
        cart = [];
        const groupedItems = new Map();
        (Array.isArray(slip.items) ? slip.items : []).forEach((it) => {
            const catMatch = catalog.find((c) => Number(c.id) === Number(it.equipment_id));
            const roomId = Number(catMatch?.roomId ?? 0);
            const room = String(it.room || catMatch?.room || '');
            const name = String(it.name || catMatch?.name || 'Equipment');
            const gKey = catMatch ? groupKeyFor(catMatch) : (roomId + '_' + name.trim().toLowerCase().replace(/\s+/g, ' '));
            const qty = Math.max(1, Number(it.qty || 1));
            if (groupedItems.has(gKey)) {
                groupedItems.get(gKey).quantity += qty;
            } else {
                const pool = catMatch ? poolForItem(catMatch) : [];
                const poolAvail = pool.reduce((s, u) => s + Math.max(0, Number(u.available || 0)), 0);
                groupedItems.set(gKey, {
                    id: Number(it.equipment_id || catMatch?.id || 0),
                    groupKey: gKey,
                    name,
                    room,
                    roomId,
                    assetTag: it.asset_tag || catMatch?.assetTag || '',
                    serial: it.serial || catMatch?.serial || '',
                    brand: catMatch?.brand || '',
                    model: catMatch?.model || '',
                    tracking: pool.length > 1 ? 'Set' : (catMatch?.tracking || 'Individual'),
                    available: Math.max(poolAvail, qty),
                    pending: Number(catMatch?.pending || 0),
                    quantity: qty,
                });
            }
        });
        cart = Array.from(groupedItems.values()).filter((l) => l.id > 0);
        cart.forEach((l) => {
            if (l.quantity > l.available) l.available = l.quantity;
        });

        const fromParts = splitIsoToInputs(slip.borrow_from_iso);
        if (fromParts) {
            dateInput.value = fromParts.date;
            if (timeInput && fromParts.time) timeInput.value = fromParts.time;
        }
        const retParts = splitIsoToInputs(slip.expected_return_iso);
        if (retParts) {
            returnInput.value = retParts.date;
            if (returnTimeInput && retParts.time) returnTimeInput.value = retParts.time;
        }
        syncReturnMin();

        if (locationInput) locationInput.value = String(slip.location || '');
        if (purposeInput) purposeInput.value = String(slip.purpose || '');
        showText(formError, '', false);
        showText(cartError, '', false);
        renderCart();
        setEditingMode(slip.slip_no);
        showBorrowView('form');
    }

    async function cancelPendingSlip(slipNo) {
        if (!slipNo) return;
        let confirmed = false;
        if (window.Swal) {
            const res = await Swal.fire({
                title: 'Cancel borrow request?',
                text: 'Cancel pending request ' + slipNo + '? This cannot be undone.',
                icon: 'warning',
                showCancelButton: true,
                reverseButtons: true,
                confirmButtonText: 'Yes, cancel request',
                cancelButtonText: 'Keep request',
                confirmButtonColor: '#dc2626',
            });
            confirmed = Boolean(res.isConfirmed);
        } else {
            confirmed = window.confirm('Cancel pending request ' + slipNo + '?');
        }
        if (!confirmed) return;

        showText(statusError, '', false);
        try {
            const response = await fetch('/reporter/borrow/' + encodeURIComponent(slipNo) + '/cancel', {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': csrf(),
                },
                credentials: 'same-origin',
                body: '{}',
            });
            const data = await response.json().catch(() => ({}));
            if (response.status === 401 || data.pin_required) {
                window.closeTeacherBorrowModal({ keepSession: true });
                if (typeof window.openBorrowModal === 'function') window.openBorrowModal();
                return;
            }
            if (!response.ok || !data.success) {
                throw new Error(data.message || 'Could not cancel this request.');
            }
            if (editingSlipNo === slipNo) {
                setEditingMode(null);
            }
            if (window.Swal) {
                Swal.fire({
                    icon: 'success',
                    title: 'Request cancelled',
                    text: data.message || ('Borrow request ' + slipNo + ' cancelled.'),
                    timer: 1800,
                    showConfirmButton: false,
                });
            }
            await loadStatus();
        } catch (err) {
            showText(statusError, err.message || 'Could not cancel this request.', true);
        }
    }

    if (cancelEditBtn) {
        cancelEditBtn.addEventListener('click', () => {
            setEditingMode(null);
            resetFormFields();
            loadBootstrap().catch(() => {});
        });
    }

    function renderStatusSlips(slips) {
        lastSlips = Array.isArray(slips) ? slips : [];
        statusList.innerHTML = '';
        if (!lastSlips.length) {
            statusEmpty.classList.remove('hidden');
            return;
        }
        statusEmpty.classList.add('hidden');

        lastSlips.forEach((slip, slipIdx) => {
            const card = document.createElement('article');
            card.className = 'rounded-2xl bg-slate-50/80 p-4 ring-1 ring-slate-200/80';
            const items = Array.isArray(slip.items) ? slip.items : [];
            const itemHtml = items.map((item) => {
                const bits = [];
                if (item.asset_tag) bits.push(String(item.asset_tag));
                if (item.serial) bits.push('SN ' + String(item.serial));
                if (item.room) bits.push(String(item.room));
                const metaText = bits.length
                    ? `<p class="mt-0.5 text-xs text-slate-500">${escapeHtml(bits.join(' · '))}</p>`
                    : '';
                const qty = Number(item.qty) || 1;
                return `
                <li class="flex items-start justify-between gap-3 text-sm text-slate-700">
                    <span class="min-w-0">
                        <span class="font-medium text-slate-800">${escapeHtml(item.name)}</span>
                        ${metaText}
                    </span>
                    <span class="shrink-0 text-slate-500">×${qty}</span>
                </li>`;
            }).join('');
            const denial = slip.status === 'Denied' && slip.denial_reason
                ? `<p class="mt-2 text-sm text-red-700"><span class="font-medium">Reason:</span> ${escapeHtml(slip.denial_reason)}</p>`
                : '';
            const extraMeta = [
                slip.location ? `<p><span class="font-medium text-slate-800">Location:</span> ${escapeHtml(slip.location)}</p>` : '',
                slip.purpose ? `<p><span class="font-medium text-slate-800">Purpose:</span> ${escapeHtml(slip.purpose)}</p>` : '',
            ].filter(Boolean).join('');
            const canEdit = Boolean(slip.can_edit);
            const canCancel = Boolean(slip.can_cancel);
            const actionsHtml = (canEdit || canCancel)
                ? `<div class="mt-3 flex flex-wrap items-center justify-end gap-2 border-t border-slate-200/80 pt-3">
                    ${canEdit ? `<button type="button" data-tb-edit-slip="${slipIdx}" class="inline-flex items-center gap-1.5 rounded-xl border border-slate-200 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 transition hover:bg-slate-50 hover:text-[#0025cc]"><i data-lucide="pencil" class="h-3.5 w-3.5"></i><span>Edit request</span></button>` : ''}
                    ${canCancel ? `<button type="button" data-tb-cancel-slip="${escapeHtml(slip.slip_no)}" class="inline-flex items-center gap-1.5 rounded-xl border border-rose-200 bg-rose-50 px-3 py-1.5 text-xs font-semibold text-rose-700 transition hover:bg-rose-100"><i data-lucide="x-circle" class="h-3.5 w-3.5"></i><span>Cancel request</span></button>` : ''}
                </div>`
                : '';

            card.innerHTML = `
                <div class="flex flex-wrap items-start justify-between gap-2">
                    <div class="min-w-0">
                        <p class="text-[11px] font-semibold uppercase tracking-wide text-slate-500">Reference #</p>
                        <p class="mt-0.5 text-base font-semibold tracking-tight text-[#0025cc]">${escapeHtml(slip.slip_no)}</p>
                    </div>
                    <span class="inline-flex items-center rounded-lg px-2.5 py-1 text-xs font-medium ring-1 ${statusTone(slip.status)}">
                        ${escapeHtml(slip.status_label || slip.status || 'Unknown')}
                    </span>
                </div>
                <div class="mt-3 grid gap-1.5 text-sm text-slate-600 sm:grid-cols-2">
                    <p><span class="font-medium text-slate-800">Borrow from:</span> ${escapeHtml(slip.borrow_from || '—')}</p>
                    <p><span class="font-medium text-slate-800">Return by:</span> ${escapeHtml(slip.expected_return || '—')}</p>
                    ${extraMeta}
                </div>
                ${denial}
                <ul class="mt-3 space-y-1.5 border-t border-slate-200/80 pt-3">${itemHtml}</ul>
                ${actionsHtml}
            `;
            statusList.appendChild(card);
        });
        refreshIcons();
    }

    statusList.addEventListener('click', (e) => {
        const editBtn = e.target.closest('[data-tb-edit-slip]');
        if (editBtn) {
            const idx = Number(editBtn.getAttribute('data-tb-edit-slip'));
            if (lastSlips[idx]) startEditSlip(lastSlips[idx]);
            return;
        }
        const cancelBtn = e.target.closest('[data-tb-cancel-slip]');
        if (cancelBtn) {
            const slipNo = cancelBtn.getAttribute('data-tb-cancel-slip');
            if (slipNo) cancelPendingSlip(slipNo);
        }
    });

    async function loadStatus() {
        if (statusLoadingFlag) return;
        const seq = borrowModalSessionSeq;
        statusLoadingFlag = true;
        showText(statusError, '', false);
        statusEmpty.classList.add('hidden');
        statusLoading.classList.remove('hidden');
        if (statusRefresh) statusRefresh.disabled = true;

        try {
            const response = await fetch('/reporter/borrow/status', {
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
                credentials: 'same-origin',
            });
            const data = await response.json().catch(() => ({}));
            if (seq !== borrowModalSessionSeq || modal.classList.contains('hidden')) {
                return;
            }
            if (response.status === 401 || data.pin_required) {
                window.closeTeacherBorrowModal({ keepSession: true });
                if (typeof window.openBorrowModal === 'function') window.openBorrowModal();
                return;
            }
            if (!response.ok || !data.success) {
                throw new Error(data.message || 'Could not load borrow status.');
            }
            if (data.borrower) setIdentity(data.borrower);
            renderStatusSlips(data.slips || []);
        } catch (err) {
            statusList.innerHTML = '';
            showText(statusError, err.message || 'Could not load borrow status.', true);
        } finally {
            statusLoadingFlag = false;
            statusLoading.classList.add('hidden');
            if (statusRefresh) statusRefresh.disabled = false;
            refreshIcons();
        }
    }

    const tbTabFormBtn = document.getElementById('tbTabFormBtn');
    const tbTabStatusBtn = document.getElementById('tbTabStatusBtn');
    const eventTypeSelect = document.getElementById('teacherBorrowEventType');
    const eventNameInput = document.getElementById('teacherBorrowEventName');
    const eventNameList = document.getElementById('teacherBorrowEventNameList');
    let lastCaution = null;
    let lastBlockStatus = null;

    function syncBorrowTabs(showingStatus) {
        if (tbTabFormBtn) {
            tbTabFormBtn.setAttribute('aria-selected', showingStatus ? 'false' : 'true');
            tbTabFormBtn.className = showingStatus
                ? 'rounded-lg px-2.5 py-1.5 text-xs font-semibold text-slate-500 transition hover:text-slate-800'
                : 'rounded-lg bg-white px-2.5 py-1.5 text-xs font-semibold text-slate-900 shadow-sm transition';
        }
        if (tbTabStatusBtn) {
            tbTabStatusBtn.setAttribute('aria-selected', showingStatus ? 'true' : 'false');
            tbTabStatusBtn.className = showingStatus
                ? 'rounded-lg bg-white px-2.5 py-1.5 text-xs font-semibold text-slate-900 shadow-sm transition'
                : 'rounded-lg px-2.5 py-1.5 text-xs font-semibold text-slate-500 transition hover:text-slate-800';
        }
    }

    if (tbTabFormBtn) {
        tbTabFormBtn.addEventListener('click', () => showBorrowView('form'));
    }
    if (tbTabStatusBtn) {
        tbTabStatusBtn.addEventListener('click', () => showBorrowView('status'));
    }

    function showBorrowView(mode) {
        viewMode = mode === 'status' ? 'status' : 'form';
        const showingStatus = viewMode === 'status';
        const isHardBlocked = Boolean(lastBlockStatus && lastBlockStatus.blocked && !lastBlockStatus.has_active_pass);

        syncBorrowTabs(showingStatus);

        if (showingStatus) {
            form.classList.add('hidden');
            if (blockedPanel) {
                blockedPanel.classList.add('hidden');
                blockedPanel.classList.remove('flex');
            }
            statusPanel.classList.remove('hidden');
            statusPanel.classList.add('flex');
            if (titleEl) titleEl.textContent = 'My borrow requests';
            loadStatus();
        } else {
            statusPanel.classList.add('hidden');
            statusPanel.classList.remove('flex');
            if (isHardBlocked && blockedPanel) {
                form.classList.add('hidden');
                blockedPanel.classList.remove('hidden');
                blockedPanel.classList.add('flex');
                if (titleEl) titleEl.textContent = 'Borrowing restricted';
            } else {
                form.classList.remove('hidden');
                if (blockedPanel) {
                    blockedPanel.classList.add('hidden');
                    blockedPanel.classList.remove('flex');
                }
                if (titleEl) titleEl.textContent = 'Request equipment';
            }
        }
        refreshIcons();
    }

    function toLocalDateValue(date) {
        const pad = (n) => String(n).padStart(2, '0');
        return date.getFullYear()
            + '-' + pad(date.getMonth() + 1)
            + '-' + pad(date.getDate());
    }

    function toLocalTimeValue(date) {
        const pad = (n) => String(n).padStart(2, '0');
        return pad(date.getHours()) + ':' + pad(date.getMinutes());
    }

    function clampOfficeTime(hm) {
        const val = String(hm || '').trim();
        if (!/^\d{2}:\d{2}$/.test(val)) return '09:00';
        if (val <= '09:00') return '09:00';
        if (val >= '17:00') return '17:00';
        const [hStr, mStr] = val.split(':');
        let h = Number(hStr);
        let m = Number(mStr);
        if (m === 0) return String(h).padStart(2, '0') + ':00';
        if (m <= 30) return String(h).padStart(2, '0') + ':30';
        h += 1;
        if (h >= 17) return '17:00';
        return String(h).padStart(2, '0') + ':00';
    }

    function isOfficeTime(hm) {
        const val = String(hm || '').trim();
        return /^\d{2}:\d{2}$/.test(val) && val >= '09:00' && val <= '17:00';
    }

    function combinedBorrowFrom() {
        if (!dateInput.value) return '';
        return dateInput.value + 'T' + (timeInput?.value || '09:00');
    }

    function combinedReturnBy() {
        if (!returnInput.value) return '';
        return returnInput.value + 'T' + (returnTimeInput?.value || '17:00');
    }

    function resetFormFields() {
        catalog = [];
        cart = [];
        highlight = 0;
        setEditingMode(null);
        searchInput.value = '';
        if (roomFilterSelect) roomFilterSelect.value = '';
        purposeInput.value = '';
        if (locationInput) locationInput.value = '';
        if (eventTypeSelect) eventTypeSelect.value = '';
        if (eventNameInput) eventNameInput.value = '';
        lastCaution = null;
        lastBlockStatus = null;
        showText(pickerError, '', false);
        showText(cartError, '', false);
        showText(formError, '', false);
        showText(statusError, '', false);
        if (liveStatus) liveStatus.textContent = '';
        statusEmpty.classList.add('hidden');
        statusList.innerHTML = '';
        setCaution(null);
        closeResults();
        renderCart();
        showBorrowView('form');

        const now = new Date();
        now.setSeconds(0, 0);
        const later = new Date(now.getTime() + (1 * 24 * 60 * 60 * 1000));
        dateInput.value = toLocalDateValue(now);
        if (timeInput) timeInput.value = clampOfficeTime(toLocalTimeValue(now));
        returnInput.value = toLocalDateValue(later);
        if (returnTimeInput) returnTimeInput.value = '17:00';
        dateInput.min = toLocalDateValue(now);
        syncReturnMin();
        defaultBorrowDate = combinedBorrowFrom();
        defaultReturnDate = combinedReturnBy();
    }

    function formHasInput() {
        if (cart.length > 0) return true;
        if (String(searchInput.value || '').trim() !== '') return true;
        if (String(purposeInput.value || '').trim() !== '') return true;
        if (locationInput && String(locationInput.value || '').trim() !== '') return true;
        if (combinedBorrowFrom() !== defaultBorrowDate) return true;
        if (combinedReturnBy() !== defaultReturnDate) return true;
        return false;
    }

    function syncReturnMin() {
        const borrowIso = combinedBorrowFrom();
        if (!borrowIso) {
            returnInput.removeAttribute('min');
            return;
        }
        const borrowAt = new Date(borrowIso);
        if (Number.isNaN(borrowAt.getTime())) {
            returnInput.min = dateInput.value;
            return;
        }
        const minReturn = new Date(borrowAt.getTime() + (30 * 60 * 1000));
        const minMins = (minReturn.getHours() * 60) + minReturn.getMinutes();
        if (minMins > 17 * 60) {
            minReturn.setDate(minReturn.getDate() + 1);
            minReturn.setHours(9, 0, 0, 0);
        } else if (minMins < 9 * 60) {
            minReturn.setHours(9, 0, 0, 0);
        }
        const minDateStr = toLocalDateValue(minReturn);
        returnInput.min = minDateStr;

        const returnIso = combinedReturnBy();
        const returnAt = returnIso ? new Date(returnIso) : null;
        if (!returnAt || Number.isNaN(returnAt.getTime()) || returnAt < minReturn) {
            returnInput.value = minDateStr;
            if (returnTimeInput) returnTimeInput.value = toLocalTimeValue(minReturn);
        }
    }

    async function loadBootstrap() {
        const seq = borrowModalSessionSeq;
        loading = true;
        submitBtn.disabled = true;
        identityEl.textContent = 'Loading your borrow form…';
        try {
            const response = await fetch('/reporter/borrow/bootstrap', {
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
                credentials: 'same-origin',
            });
            const data = await response.json().catch(() => ({}));
            if (seq !== borrowModalSessionSeq || modal.classList.contains('hidden')) {
                return;
            }
            if (response.status === 401 || data.pin_required) {
                window.closeTeacherBorrowModal({ keepSession: true });
                if (typeof window.openBorrowModal === 'function') window.openBorrowModal();
                return;
            }
            if (!response.ok || !data.success) {
                throw new Error(data.message || 'Could not load borrow form.');
            }
            catalog = Array.isArray(data.equipment) ? data.equipment : [];
            populateRoomFilter();
            const schedWrap = document.getElementById('tbUpcomingScheduleWrap');
            const schedList = document.getElementById('tbUpcomingScheduleList');
            const schedCount = document.getElementById('tbUpcomingScheduleCount');
            const upcoming = Array.isArray(data.upcoming_reservations) ? data.upcoming_reservations : [];
            if (schedWrap && schedList && schedCount) {
                schedCount.textContent = String(upcoming.length);
                if (upcoming.length > 0) {
                    schedWrap.classList.remove('hidden');
                    schedList.innerHTML = upcoming.map((r) => {
                        const badgeCls = r.status === 'Borrowed'
                            ? 'bg-sky-50 text-sky-700 ring-sky-200'
                            : (r.status === 'Approved' ? 'bg-emerald-50 text-emerald-700 ring-emerald-200' : 'bg-amber-50 text-amber-700 ring-amber-200');
                        return `<li class="flex flex-wrap items-center justify-between gap-2 rounded-lg bg-slate-50 px-2.5 py-1.5">
                            <div class="min-w-0">
                                <span class="font-semibold text-slate-800">${escapeHtml(r.equipment)}</span>
                                <span class="text-slate-400"> ×${Number(r.qty) || 1}</span>
                                <div class="text-[11px] text-slate-500">${escapeHtml(r.window)}</div>
                            </div>
                            <span class="rounded-full px-2 py-0.5 text-[10px] font-semibold ring-1 ${badgeCls}">${escapeHtml(r.status)}</span>
                        </li>`;
                    }).join('');
                } else {
                    schedWrap.classList.add('hidden');
                    schedList.innerHTML = '';
                }
            }
            if (eventTypeSelect && Array.isArray(data.event_types)) {
                eventTypeSelect.innerHTML = '<option value="">None / General use</option>' +
                    data.event_types.map((t) => `<option value="${escapeHtml(String(t))}">${escapeHtml(String(t))}</option>`).join('');
            }
            if (eventNameList && Array.isArray(data.event_names)) {
                eventNameList.innerHTML = data.event_names.map((n) => `<option value="${escapeHtml(String(n))}"></option>`).join('');
            }
            setIdentity(data.borrower);
            lastCaution = data.caution || null;
            lastBlockStatus = data.block_status || null;
            setCaution(lastCaution);
            applyBlockStatus(lastBlockStatus, lastCaution);
            if (!catalog.length && !(data.block_status && data.block_status.blocked && !data.block_status.has_active_pass)) {
                showText(formError, 'No equipment is available to borrow right now.', true);
            }
        } catch (err) {
            setIdentity(null);
            setCaution(null);
            showText(formError, err.message || 'Could not load borrow form.', true);
            throw err;
        } finally {
            loading = false;
            submitBtn.disabled = false;
            refreshIcons();
        }
    }

    window.openTeacherBorrowForm = async function () {
        borrowModalSessionSeq += 1;
        resetFormFields();
        if (typeof window.showModal === 'function') {
            window.showModal(modal);
        } else {
            modal.classList.remove('hidden');
            modal.classList.add('flex');
            document.body.classList.add('overflow-hidden', 'modal-open');
        }
        refreshIcons();
        try {
            await loadBootstrap();
        } catch (_) {
            // Keep modal open so the teacher can cancel / retry after re-verify.
        }
        if (typeof window.startTeacherBorrowIdleWatch === 'function') {
            window.startTeacherBorrowIdleWatch();
        }
    };

    if (statusBack) {
        statusBack.addEventListener('click', function () {
            showBorrowView('form');
        });
    }
    if (statusRefresh) {
        statusRefresh.addEventListener('click', function () {
            loadStatus();
        });
    }

    function confirmDiscardTeacherBorrow() {
        return new Promise(function (resolve) {
            const dlg = document.getElementById('teacherBorrowDiscardModal');
            const keepBtn = document.getElementById('tbDiscardKeepBtn');
            const confirmBtn = document.getElementById('tbDiscardConfirmBtn');
            if (!dlg || !keepBtn || !confirmBtn) {
                resolve(window.confirm('Discard changes?'));
                return;
            }
            if (dlg.parentElement !== document.body) {
                document.body.appendChild(dlg);
            }
            const finish = function (accepted) {
                dlg.classList.add('hidden');
                dlg.classList.remove('flex');
                keepBtn.removeEventListener('click', onKeep);
                confirmBtn.removeEventListener('click', onConfirm);
                dlg.removeEventListener('click', onBackdrop);
                document.removeEventListener('keydown', onKey);
                resolve(accepted);
            };
            const onKeep = function () { finish(false); };
            const onConfirm = function () { finish(true); };
            const onBackdrop = function (e) { if (e.target === dlg) finish(false); };
            const onKey = function (e) { if (e.key === 'Escape') { e.preventDefault(); finish(false); } };

            keepBtn.addEventListener('click', onKeep);
            confirmBtn.addEventListener('click', onConfirm);
            dlg.addEventListener('click', onBackdrop);
            document.addEventListener('keydown', onKey);
            dlg.classList.remove('hidden');
            dlg.classList.add('flex');
            keepBtn.focus();
        });
    }

    window.requestCloseTeacherBorrowModal = async function () {
        if (formHasInput()) {
            const discard = await confirmDiscardTeacherBorrow();
            if (!discard) return;
        }
        window.closeTeacherBorrowModal();
    };

    window.closeTeacherBorrowModal = function (options) {
        borrowModalSessionSeq += 1;
        options = options || {};
        stopPassTimer();
        if (typeof window.stopTeacherBorrowIdleWatch === 'function') {
            window.stopTeacherBorrowIdleWatch();
        }
        if (!options.keepSession) {
            fetch('/reporter/exit', {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': csrf(),
                },
                credentials: 'same-origin',
                body: '{}',
            }).catch(() => {});
        }
        if (typeof window.hideModal === 'function') {
            window.hideModal(modal);
        } else {
            modal.classList.add('hidden');
            modal.classList.remove('flex');
            document.body.classList.remove('overflow-hidden', 'modal-open');
        }
        resetFormFields();
        setIdentity(null);
        window.__pinGateIntent = 'report';
    };

    window.onTeacherBorrowVerified = function (payload) {
        // Close report/gate modal without ending the PIN session.
        if (typeof window.stopReportModalIdleWatch === 'function') {
            window.stopReportModalIdleWatch();
        }
        if (typeof window.clearReportPhase2Mark === 'function') {
            window.clearReportPhase2Mark();
        }
        if (typeof window.hideModal === 'function') {
            const reportModal = document.getElementById('reportModal');
            if (reportModal) {
                reportModal.classList.remove('is-expanded');
                window.hideModal(reportModal);
            }
        }
        if (typeof window.reporterGateResetSilent === 'function') {
            window.reporterGateResetSilent();
        }
        window.openTeacherBorrowForm();
    };

    window.returnToEmployeePortalFromBorrow = async function (event) {
        if (event) {
            event.preventDefault();
            event.stopPropagation();
        }
        if (formHasInput()) {
            const discard = await confirmDiscardTeacherBorrow();
            if (!discard) return;
        }
        const info = {
            reporter_employee_id: (borrower && borrower.employee_id) || (window.__verifiedPortalReporter && window.__verifiedPortalReporter.reporter_employee_id) || '',
            reporter_full_name: (borrower && borrower.name) || (window.__verifiedPortalReporter && window.__verifiedPortalReporter.reporter_full_name) || '',
        };
        window.closeTeacherBorrowModal({ keepSession: true });
        if (typeof window.openEmployeePortalChooser === 'function') {
            window.openEmployeePortalChooser(info);
        }
    };

    window.handoffBorrowToReport = function () {
        const empId = borrower && borrower.employee_id ? String(borrower.employee_id) : '';
        window.closeTeacherBorrowModal({ keepSession: true });
        if (typeof window.openReportFormVerified === 'function') {
            window.openReportFormVerified(empId);
        }
    };

    searchInput.addEventListener('focus', () => {
        openResults();
    });
    searchInput.addEventListener('input', () => {
        showText(pickerError, '', false);
        highlight = 0;
        openResults();
    });
    searchInput.addEventListener('keydown', (e) => {
        const isOpen = !resultsWrap.classList.contains('hidden');
        const rows = filtered();
        if (e.key === 'ArrowDown') {
            e.preventDefault();
            if (!isOpen) {
                openResults();
                return;
            }
            if (!rows.length) return;
            highlight = (highlight + 1) % rows.length;
            renderResults();
        } else if (e.key === 'ArrowUp') {
            e.preventDefault();
            if (!isOpen) {
                openResults();
                return;
            }
            if (!rows.length) return;
            highlight = (highlight - 1 + rows.length) % rows.length;
            renderResults();
        } else if (e.key === 'Enter') {
            e.preventDefault();
            if (isOpen && rows[highlight]) {
                addItem(rows[highlight]);
            }
        } else if (e.key === 'Escape' && isOpen) {
            e.preventDefault();
            e.stopPropagation();
            closeResults();
        }
    });

    resultsList.addEventListener('click', (e) => {
        const btn = e.target.closest('[data-equip-id]');
        if (!btn) return;
        const id = Number(btn.getAttribute('data-equip-id'));
        const item = catalog.find((row) => row.id === id);
        if (item) addItem(item);
    });

    document.addEventListener('click', (e) => {
        if (!resultsWrap.contains(e.target) && e.target !== searchInput) {
            closeResults();
        }
    });

    function syncLineButtons(rowEl, line) {
        if (!rowEl || !line) return;
        const decBtn = rowEl.querySelector('[data-cart-dec]');
        const incBtn = rowEl.querySelector('[data-cart-inc]');
        if (decBtn) decBtn.disabled = Number(line.quantity) <= 1;
        if (incBtn) incBtn.disabled = Number(line.quantity) >= Number(line.available);
    }

    function readCartQty(input, line, finalize) {
        const max = Math.max(1, Number(line.available) || 1);
        const digits = String(input.value || '').replace(/\D/g, '');
        if (digits === '') {
            if (finalize) {
                line.quantity = 1;
                input.value = '1';
                updateCartBadge();
                syncLineButtons(input.closest('[data-cart-index]'), line);
            }
            return;
        }
        let qty = parseInt(digits, 10);
        if (qty > max) qty = max;
        if (finalize && qty < 1) qty = 1;
        line.quantity = qty < 1 ? 1 : qty;
        input.value = String(line.quantity);
        updateCartBadge();
        syncLineButtons(input.closest('[data-cart-index]'), line);
    }

    cartLines.addEventListener('input', (e) => {
        const input = e.target.closest('[data-cart-qty]');
        if (!input) return;
        const line = cart[Number(input.getAttribute('data-cart-qty'))];
        if (!line) return;
        readCartQty(input, line, false);
    });

    cartLines.addEventListener('focusout', (e) => {
        const input = e.target.closest('[data-cart-qty]');
        if (!input) return;
        const line = cart[Number(input.getAttribute('data-cart-qty'))];
        if (!line) return;
        readCartQty(input, line, true);
    });

    cartLines.addEventListener('click', (e) => {
        const decBtn = e.target.closest('[data-cart-dec]');
        if (decBtn) {
            const index = Number(decBtn.getAttribute('data-cart-dec'));
            const line = cart[index];
            if (line && line.quantity > 1) {
                line.quantity -= 1;
                renderCart();
                announce(line.name + ' quantity set to ' + line.quantity + '.');
            }
            return;
        }
        const incBtn = e.target.closest('[data-cart-inc]');
        if (incBtn) {
            const index = Number(incBtn.getAttribute('data-cart-inc'));
            const line = cart[index];
            if (line && line.quantity < line.available) {
                line.quantity += 1;
                renderCart();
                announce(line.name + ' quantity set to ' + line.quantity + '.');
            }
            return;
        }
        const removeBtn = e.target.closest('[data-cart-remove]');
        if (!removeBtn) return;
        const index = Number(removeBtn.getAttribute('data-cart-remove'));
        if (Number.isNaN(index) || index < 0 || index >= cart.length) return;
        const removed = cart[index];
        cart.splice(index, 1);
        showText(pickerError, '', false);
        showText(qrCardError, '', false);
        showText(cartError, '', false);
        renderCart();
        renderResults();
        if (removed) {
            announce('Removed ' + removed.name + '.');
        }
    });

    dateInput.addEventListener('change', syncReturnMin);
    dateInput.addEventListener('input', syncReturnMin);
    if (timeInput) {
        timeInput.addEventListener('change', syncReturnMin);
        timeInput.addEventListener('input', syncReturnMin);
    }
    returnInput.addEventListener('change', syncReturnMin);

    form.addEventListener('submit', async function (e) {
        e.preventDefault();
        showText(formError, '', false);
        showText(cartError, '', false);

        if (!cart.length) {
            showText(cartError, 'Add at least one equipment item.', true);
            showText(formError, 'Add at least one equipment item.', true);
            searchInput.focus();
            return;
        }
        cart.forEach((line) => {
            const max = Math.max(1, Number(line.available) || 1);
            let qty = parseInt(String(line.quantity ?? '').replace(/\D/g, ''), 10);
            if (!Number.isFinite(qty) || qty < 1) qty = 1;
            if (qty > max) qty = max;
            line.quantity = qty;
        });
        renderCart();
        if (!dateInput.value || (timeInput && !timeInput.value)) {
            showText(formError, 'Enter the claim / borrow date and time.', true);
            (!dateInput.value ? dateInput : timeInput).focus();
            return;
        }
        if (timeInput && !isOfficeTime(timeInput.value)) {
            showText(formError, 'Claim / borrow time must be between 9:00 AM and 5:00 PM.', true);
            timeInput.focus();
            return;
        }
        if (!returnInput.value || (returnTimeInput && !returnTimeInput.value)) {
            showText(formError, 'Enter the expected return date and time.', true);
            (!returnInput.value ? returnInput : returnTimeInput).focus();
            return;
        }
        if (returnTimeInput && !isOfficeTime(returnTimeInput.value)) {
            showText(formError, 'Expected return time must be between 9:00 AM and 5:00 PM.', true);
            returnTimeInput.focus();
            return;
        }
        const borrowIso = combinedBorrowFrom();
        const returnIso = combinedReturnBy();
        const borrowAt = new Date(borrowIso);
        const returnAt = new Date(returnIso);
        const today = new Date();
        today.setHours(0, 0, 0, 0);
        if (Number.isNaN(borrowAt.getTime()) || Number.isNaN(returnAt.getTime())) {
            showText(formError, 'Enter a valid borrow / return date and time.', true);
            return;
        }
        if (borrowAt < today) {
            showText(formError, 'Borrow date cannot be in the past.', true);
            dateInput.focus();
            return;
        }
        if (returnAt < borrowAt) {
            showText(formError, 'Expected return must be on or after the borrow date and time.', true);
            returnInput.focus();
            return;
        }
        if (returnAt.getTime() < borrowAt.getTime() + (30 * 60 * 1000)) {
            showText(formError, 'Return must be at least 30 minutes after the claim time.', true);
            (returnTimeInput || returnInput).focus();
            return;
        }
        const maxReturn = new Date(borrowAt.getTime() + (30 * 24 * 60 * 60 * 1000));
        if (returnAt > maxReturn) {
            showText(formError, 'Expected return cannot be more than 30 days after the borrow date.', true);
            returnInput.focus();
            return;
        }
        if (locationInput && !String(locationInput.value || '').trim()) {
            showText(formError, 'Enter where the equipment will be used.', true);
            locationInput.focus();
            return;
        }
        if (!String(purposeInput.value || '').trim()) {
            showText(formError, 'Enter the purpose of this borrow.', true);
            purposeInput.focus();
            return;
        }

        const overdueCount = Array.isArray(lastCaution?.overdue_items) ? lastCaution.overdue_items.length : 0;
        if (overdueCount > 0 && window.Swal) {
            const confirmRes = await Swal.fire({
                html: `
                    <div style="text-align:left;padding:2px 0">
                        <div style="display:flex;align-items:center;gap:11px;margin-bottom:10px">
                            <div style="flex-shrink:0;width:36px;height:36px;border-radius:10px;background:#fffbeb;border:1px solid #fde68a;display:flex;align-items:center;justify-content:center;color:#d97706">
                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
                            </div>
                            <div>
                                <p style="margin:0;font-size:15px;font-weight:700;color:#0f172a;letter-spacing:-0.01em">Unreturned equipment</p>
                                <p style="margin:1px 0 0;font-size:12px;color:#b45309;font-weight:500">${overdueCount} overdue item${overdueCount === 1 ? '' : 's'} on your account</p>
                            </div>
                        </div>
                        <p style="margin:0;font-size:13px;line-height:1.55;color:#475569">
                            Please return overdue equipment promptly. Do you still want to submit this new borrow request?
                        </p>
                    </div>
                `,
                showCancelButton: true,
                reverseButtons: true,
                confirmButtonText: 'Submit anyway',
                cancelButtonText: 'Cancel',
                buttonsStyling: false,
                width: 400,
                padding: '20px 22px',
                customClass: {
                    popup: '!rounded-2xl !shadow-2xl !border !border-slate-200/80',
                    actions: '!w-full !justify-end !gap-2 !mt-4 !pt-3 !border-t !border-slate-100',
                    confirmButton: 'rounded-xl bg-[#0025cc] px-4 py-2 text-xs font-semibold text-white transition hover:bg-[#001fa8] cursor-pointer',
                    cancelButton: 'rounded-xl border border-slate-200 bg-white px-4 py-2 text-xs font-semibold text-slate-600 transition hover:bg-slate-50 hover:text-slate-900 cursor-pointer',
                },
            });
            if (!confirmRes.isConfirmed) return;
        }

        submitBtn.disabled = true;
        const originalLabel = submitBtn.textContent;
        submitBtn.textContent = 'Checking stock…';

        try {
            // Pre-submit live stock refresh (parity with mobile _refreshCatalogForSubmit)
            const stockRes = await fetch('/reporter/borrow/bootstrap', {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
            });
            const stockData = await stockRes.json().catch(() => ({}));
            if (stockRes.status === 401 || stockData.pin_required) {
                window.closeTeacherBorrowModal({ keepSession: true });
                if (typeof window.openBorrowModal === 'function') window.openBorrowModal();
                return;
            }
            if (stockRes.ok && stockData.success && Array.isArray(stockData.equipment)) {
                catalog = stockData.equipment;
                populateRoomFilter();
                const grouped = groupedCatalog();
                const byGroup = new Map(grouped.map((g) => [g.groupKey, g]));
                const byId = new Map(catalog.map((it) => [Number(it.id), it]));
                const removed = [];
                cart = cart.filter((line) => {
                    const key = line.groupKey || groupKeyFor(line);
                    const freshGroup = byGroup.get(key);
                    const freshUnit = byId.get(Number(line.id));
                    const freshAvail = freshGroup ? Number(freshGroup.available) : (freshUnit ? Number(freshUnit.available) : 0);
                    if (freshAvail <= 0 && !editingSlipNo) {
                        removed.push(line.name);
                        return false;
                    }
                    if (freshGroup) {
                        line.id = Number(freshUnit ? freshUnit.id : freshGroup.id);
                        line.available = editingSlipNo ? Math.max(freshAvail, Number(line.quantity || 1)) : freshAvail;
                    } else if (freshUnit) {
                        line.available = editingSlipNo ? Math.max(freshAvail, Number(line.quantity || 1)) : freshAvail;
                    }
                    if (!editingSlipNo && line.quantity > line.available) line.quantity = line.available;
                    return true;
                });
                if (removed.length > 0) {
                    renderCart();
                    renderResults();
                    throw new Error('Removed unavailable item(s): ' + removed.join(', ') + '. Please review your cart and submit again.');
                }
            }

            const isEdit = Boolean(editingSlipNo);
            const targetSlip = editingSlipNo;
            const submittedLocation = locationInput ? String(locationInput.value || '').trim() : '';
            const submittedPurpose = String(purposeInput.value || '').trim();
            const submittedItems = cart.map((line) => ({
                name: line.name,
                room: line.room || '',
                qty: Number(line.quantity) || 1,
            }));

            submitBtn.textContent = isEdit ? 'Saving changes…' : 'Submitting…';
            const endpoint = isEdit
                ? ('/reporter/borrow/' + encodeURIComponent(targetSlip))
                : '/reporter/borrow';
            const itemsPayload = cart.map((line) => ({
                equipment_id: line.id,
                quantity: line.quantity,
            }));
            const reqBody = {
                borrowing_date: borrowIso,
                borrowing_expected_return_date: returnIso,
                borrowing_event_location: submittedLocation,
                borrowing_event_type: eventTypeSelect ? String(eventTypeSelect.value || '').trim() : '',
                borrowing_event_name: eventNameInput ? String(eventNameInput.value || '').trim() : '',
                borrowing_purpose: submittedPurpose,
                items: itemsPayload,
            };
            if (!isEdit) {
                const sig = [
                    borrowIso,
                    returnIso,
                    submittedLocation,
                    submittedPurpose,
                    itemsPayload.map((i) => i.equipment_id + ':' + i.quantity).join(','),
                ].join('|');
                reqBody.submission_id = submissionIdFor(sig);
            }
            const response = await fetch(endpoint, {
                method: isEdit ? 'PUT' : 'POST',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': csrf(),
                },
                credentials: 'same-origin',
                body: JSON.stringify(reqBody),
            });
            const data = await response.json().catch(() => ({}));
            if (!response.ok || !data.success) {
                if (isEdit && response.status === 409) {
                    setEditingMode(null);
                    cart = [];
                    renderCart();
                    if (window.Swal) {
                        await Swal.fire({
                            icon: 'info',
                            title: 'Request already reviewed',
                            text: data.message || 'This request can no longer be edited because it was already reviewed.',
                            confirmButtonColor: '#0025cc',
                        });
                    }
                    showBorrowView('status');
                    return;
                }
                if (data.blocked && data.block_status) {
                    lastBlockStatus = data.block_status;
                    applyBlockStatus(data.block_status, lastCaution);
                    return;
                }
                if (data.pin_required) {
                    window.closeTeacherBorrowModal({ keepSession: true });
                    if (typeof window.openBorrowModal === 'function') {
                        window.openBorrowModal();
                    }
                }
                throw new Error(data.message || (isEdit ? 'Could not update the borrow request.' : 'Could not submit the borrow request.'));
            }

            activeSubmissionId = null;
            activeSubmissionSig = null;

            if (isEdit) {
                setEditingMode(null);
                cart = [];
                renderCart();
                if (window.Swal) {
                    await Swal.fire({
                        icon: 'success',
                        title: 'Request updated',
                        text: data.message || ('Borrow request ' + targetSlip + ' updated.'),
                        confirmButtonColor: '#0025cc',
                    });
                }
                showBorrowView('status');
                return;
            }

            window.closeTeacherBorrowModal({ keepSession: true });

            const formatWhen = (value) => {
                if (!value) return '—';
                const raw = String(value).trim();
                const d = new Date(/^\d{4}-\d{2}-\d{2}$/.test(raw) ? raw + 'T00:00:00' : raw.replace(' ', 'T'));
                if (Number.isNaN(d.getTime())) return raw;
                return d.toLocaleString('en-US', {
                    month: 'short',
                    day: 'numeric',
                    year: 'numeric',
                    hour: 'numeric',
                    minute: '2-digit',
                });
            };

            const slip = data.slip_no || '';
            const isPending = data.status === 'Pending';
            const statusPill = isPending
                ? '<span style="display:inline-block;padding:3px 10px;border-radius:999px;background:#fffbeb;color:#92400e;border:1px solid #fde68a;font-size:12px;font-weight:600">Pending approval</span>'
                : '<span style="display:inline-block;padding:3px 10px;border-radius:999px;background:#ecfdf5;color:#065f46;border:1px solid #a7f3d0;font-size:12px;font-weight:600">Recorded</span>';
            const nextStep = data.next_step
                || 'A confirmation was sent to your email. Wait for the property custodian to review your request — you’ll be notified by email once it’s approved for pickup.';
            const itemsSummaryHtml = submittedItems.length
                ? `<div style="margin:10px 0 0;padding-top:10px;border-top:1px solid #e2e8f0">
                        <span style="display:block;font-size:11px;font-weight:600;color:#64748b;margin-bottom:4px">Requested items</span>
                        <ul style="margin:0;padding-left:16px;font-size:13px;color:#0f172a">
                            ${submittedItems.map((it) => `<li><strong>${escapeHtml(it.name)}</strong> ×${it.qty}${it.room ? ' <span style="color:#64748b">(' + escapeHtml(it.room) + ')</span>' : ''}</li>`).join('')}
                        </ul>
                    </div>`
                : '';
            const html = `
                <div style="text-align:left;font-size:14px;line-height:1.55;color:#334155">
                    <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;flex-wrap:wrap;margin:0 0 12px">
                        <p style="margin:0;color:#475569">${escapeHtml(data.message || 'Your borrow request was submitted.')}</p>
                        ${statusPill}
                    </div>
                    <div style="margin:0 0 12px;padding:12px 14px;border-radius:12px;background:#f8fafc;border:1px solid #e2e8f0">
                        ${slip ? `<p style="margin:0 0 10px"><span style="display:block;font-size:11px;font-weight:700;letter-spacing:0.06em;text-transform:uppercase;color:#64748b">Reference #</span><span style="font-size:17px;font-weight:700;color:#0025cc;letter-spacing:0.02em">${escapeHtml(slip)}</span></p>` : ''}
                        <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px">
                            <p style="margin:0"><span style="display:block;font-size:11px;font-weight:600;color:#64748b">Borrow from</span><strong style="color:#0f172a;font-weight:600">${escapeHtml(formatWhen(data.borrow_from))}</strong></p>
                            <p style="margin:0"><span style="display:block;font-size:11px;font-weight:600;color:#64748b">Return by</span><strong style="color:#0f172a;font-weight:600">${escapeHtml(formatWhen(data.expected_return))}</strong></p>
                        </div>
                        ${submittedLocation ? `<p style="margin:8px 0 0;font-size:13px"><span style="color:#64748b;font-weight:600">Location:</span> <strong style="color:#0f172a;font-weight:600">${escapeHtml(submittedLocation)}</strong></p>` : ''}
                        ${submittedPurpose ? `<p style="margin:4px 0 0;font-size:13px"><span style="color:#64748b;font-weight:600">Purpose:</span> ${escapeHtml(submittedPurpose)}</p>` : ''}
                        ${itemsSummaryHtml}
                    </div>
                    <p style="margin:0;padding:10px 12px;border-radius:12px;background:#ffffff;border:1px solid #e2e8f0;color:#475569;font-size:13px">
                        <strong style="color:#0f172a">Next step:</strong> ${escapeHtml(nextStep)}
                    </p>
                </div>
            `;

            if (window.Swal) {
                const swRes = await Swal.fire({
                    icon: 'success',
                    title: isPending ? 'Request submitted' : 'Borrow recorded',
                    html,
                    confirmButtonText: 'Done',
                    confirmButtonColor: '#0025cc',
                    showDenyButton: true,
                    denyButtonText: 'Check status / new request',
                    denyButtonColor: '#f1f5f9',
                    customClass: { denyButton: '!text-slate-700 !border !border-slate-200' },
                    width: 460,
                });
                if (swRes.isDenied && typeof window.openBorrowModal === 'function') {
                    window.openBorrowModal();
                }
            } else {
                alert((data.message || 'Request submitted.') + (slip ? (' Reference #' + slip + '.') : '') + ' ' + nextStep);
            }
        } catch (err) {
            showText(formError, err.message || 'Could not submit the borrow request.', true);
        } finally {
            submitBtn.disabled = false;
            submitBtn.textContent = originalLabel;
        }
    });

    modal.addEventListener('click', function (e) {
        if (e.target === modal) {
            // Intentionally no backdrop close (shared terminal safety).
        }
    });
})();
</script>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Officer-in-Charge Sign In — PaAyo</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        html, body {
            font-family: 'Plus Jakarta Sans', sans-serif;
            margin: 0;
            min-height: 100%;
            color: #0f172a;
        }
        .oic-shell {
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 1.5rem 1rem;
            background:
                radial-gradient(ellipse 55% 70% at 15% 35%, rgba(196, 214, 255, 0.5) 0%, transparent 70%),
                radial-gradient(ellipse 40% 50% at 88% 20%, rgba(254, 240, 138, 0.22) 0%, transparent 65%),
                #f8fafc;
        }
    </style>
</head>
<body>
    <div class="oic-shell">
        <div class="w-full max-w-md rounded-2xl border border-slate-200 bg-white p-8 shadow-xl">
            <div class="text-center">
                <img
                    src="{{ asset('image/paayo_logo_original.png') }}"
                    alt="PaAyo"
                    class="mx-auto mb-3 h-20 w-20 object-contain"
                >
                <span class="inline-flex items-center gap-1.5 rounded-full border border-amber-200 bg-amber-50 px-3 py-1 text-[11px] font-bold uppercase tracking-wide text-amber-800">
                    Temporary Delegation Pass
                </span>
                <h1 class="mt-3 text-xl font-bold tracking-tight text-slate-900">Officer-in-Charge Sign In</h1>
            </div>

            @if (session('error'))
                <div class="mt-5 rounded-xl border border-rose-200 bg-rose-50 px-3.5 py-2.5 text-xs font-medium text-rose-700">
                    {{ session('error') }}
                </div>
            @endif

            @if (session('status'))
                <div class="mt-5 rounded-xl border border-emerald-200 bg-emerald-50 px-3.5 py-2.5 text-xs font-medium text-emerald-700">
                    {{ session('status') }}
                </div>
            @endif

            @if ($errors->any())
                <div class="mt-5 rounded-xl border border-rose-200 bg-rose-50 px-3.5 py-2.5 text-xs font-medium text-rose-700">
                    {{ $errors->first() }}
                </div>
            @endif

            <form method="POST" action="{{ route('oic.login.store') }}" class="mt-6 space-y-4">
                @csrf
                <div>
                    <label for="oicVoucherInput" class="mb-1.5 block text-xs font-semibold text-slate-700">
                        Key Pass Voucher <span class="text-rose-600">*</span>
                    </label>
                    <input
                        id="oicVoucherInput"
                        type="text"
                        name="voucher"
                        value="{{ old('voucher') }}"
                        required
                        autofocus
                        autocomplete="off"
                        spellcheck="false"
                        placeholder="Enter key pass"
                        class="h-11 w-full rounded-xl border border-slate-300 bg-slate-50 px-4 text-center font-mono text-base font-bold uppercase tracking-widest text-slate-900 outline-none transition focus:border-blue-600 focus:bg-white"
                    >
                </div>

                <button
                    type="submit"
                    class="flex h-11 w-full items-center justify-center gap-2 rounded-xl bg-[#0025cc] px-4 text-sm font-semibold text-white transition hover:bg-blue-800"
                >
                    <span>Unlock Procurement Approvals</span>
                </button>
            </form>

            <div class="mt-6 border-t border-slate-100 pt-4 text-center">
                <a href="{{ url('/') }}" class="text-xs font-semibold text-slate-500 transition hover:text-[#0025cc]">
                    ← Back to standard sign in
                </a>
            </div>
        </div>
    </div>
</body>
</html>

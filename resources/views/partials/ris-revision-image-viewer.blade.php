{{-- Full-size viewer for RIS revision proof images (see partials.ris-revision-images). Include once per page. --}}
<div id="risRevisionImageViewer" class="fixed inset-0 hidden items-center justify-center bg-slate-950/80 p-4 backdrop-blur-sm" style="z-index: 13000;" onclick="if (event.target === this) window.closeRisRevisionImage()">
    <div class="relative flex max-h-full w-full max-w-4xl flex-col items-center">
        <div class="mb-2 flex w-full items-center justify-between gap-3 text-white">
            <p id="risRevisionImageName" class="truncate text-sm font-medium"></p>
            <div class="flex shrink-0 items-center gap-2">
                <a id="risRevisionImageOpen" href="#" target="_blank" rel="noopener" class="rounded-lg bg-white/10 px-3 py-1.5 text-xs font-medium text-white transition hover:bg-white/20">Open full size</a>
                <button type="button" onclick="window.closeRisRevisionImage()" class="inline-flex h-8 w-8 items-center justify-center rounded-lg bg-white/10 text-white transition hover:bg-white/20" aria-label="Close">
                    <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
                </button>
            </div>
        </div>
        <img id="risRevisionImageFull" src="" alt="" class="max-h-[80vh] w-auto max-w-full rounded-xl bg-white object-contain shadow-2xl">
        <iframe id="risRevisionPdfFull" src="about:blank" title="Document preview" class="hidden h-[80vh] w-full rounded-xl bg-white shadow-2xl"></iframe>
        <div id="risRevisionFileCard" class="hidden w-full max-w-md flex-col items-center gap-3 rounded-xl bg-white px-6 py-8 text-center shadow-2xl">
            <div class="flex h-12 w-12 items-center justify-center rounded-xl bg-blue-50 text-[#0025cc]">
                <svg class="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6M7 3h7l5 5v13a1 1 0 01-1 1H7a1 1 0 01-1-1V4a1 1 0 011-1z"></path></svg>
            </div>
            <p id="risRevisionFileCardName" class="max-w-full break-all text-sm font-semibold text-slate-900"></p>
            <p class="text-xs text-slate-500">This file type opens in its own app. Open or download it to review.</p>
            <div class="flex items-center gap-2">
                <a id="risRevisionFileCardOpen" href="#" target="_blank" rel="noopener" class="rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 transition hover:bg-slate-50">Open</a>
                <a id="risRevisionFileCardDownload" href="#" download class="rounded-lg bg-[#0025cc] px-3 py-1.5 text-xs font-semibold text-white transition hover:bg-blue-800">Download</a>
            </div>
        </div>
    </div>
</div>
<script>
    (function () {
        var viewer = document.getElementById('risRevisionImageViewer');
        if (viewer && viewer.parentElement !== document.body) {
            document.body.appendChild(viewer);
        }

        function fileKind(src, name) {
            var probe = String(name || '') + ' ' + String(src || '').split('?')[0];
            if (/\.pdf(\s|$)/i.test(probe)) return 'pdf';
            if (/\.(docx?|xlsx?|pptx?|csv|txt|zip)(\s|$)/i.test(probe)) return 'file';
            return 'image';
        }

        window.openRisRevisionImage = function (trigger) {
            var box = document.getElementById('risRevisionImageViewer');
            if (!box || !trigger) return;
            var src = trigger.getAttribute('href') || '';
            var name = trigger.getAttribute('data-name') || '';
            var kind = trigger.getAttribute('data-kind') || fileKind(src, name);
            var full = document.getElementById('risRevisionImageFull');
            var pdf = document.getElementById('risRevisionPdfFull');
            var card = document.getElementById('risRevisionFileCard');
            var openLink = document.getElementById('risRevisionImageOpen');

            full.classList.toggle('hidden', kind !== 'image');
            pdf.classList.toggle('hidden', kind !== 'pdf');
            card.classList.toggle('hidden', kind !== 'file');
            card.classList.toggle('flex', kind === 'file');
            openLink.classList.toggle('hidden', kind === 'file');
            openLink.textContent = kind === 'pdf' ? 'Open in new tab' : 'Open full size';

            full.src = kind === 'image' ? src : '';
            full.alt = name;
            pdf.src = kind === 'pdf' ? src : 'about:blank';
            document.getElementById('risRevisionFileCardName').textContent = name;
            document.getElementById('risRevisionFileCardOpen').href = src;
            var dl = document.getElementById('risRevisionFileCardDownload');
            dl.href = src;
            dl.setAttribute('download', name || '');

            document.getElementById('risRevisionImageName').textContent = name;
            openLink.href = src;
            box.classList.remove('hidden');
            box.classList.add('flex');
        };

        window.closeRisRevisionImage = function () {
            var box = document.getElementById('risRevisionImageViewer');
            if (!box) return;
            box.classList.add('hidden');
            box.classList.remove('flex');
            document.getElementById('risRevisionImageFull').src = '';
            document.getElementById('risRevisionPdfFull').src = 'about:blank';
        };

        document.addEventListener('keydown', function (event) {
            var box = document.getElementById('risRevisionImageViewer');
            if (event.key === 'Escape' && box && !box.classList.contains('hidden')) {
                event.preventDefault();
                event.stopPropagation();
                event.stopImmediatePropagation();
                window.closeRisRevisionImage();
            }
        }, true);
    })();
</script>

{{-- Clone a form sheet out of hidden modals so browser print is never blank or clipped --}}
@include('partials.print-fit-page')
<script>
    window.purchaserPrintSheet = function (sheetId, activeClass) {
        var sheet = document.getElementById(sheetId);
        if (!sheet) return;

        document.querySelectorAll('.' + activeClass).forEach(function (el) {
            el.classList.remove(activeClass);
        });

        var existing = document.getElementById('purchaser-print-mount');
        if (existing) existing.remove();
        var oldPageStyle = document.getElementById('purchaser-print-page-style');
        if (oldPageStyle) oldPageStyle.remove();

        var isLandscape = activeClass === 'ris-print-active'
            || activeClass === 'rr-print-active'
            || activeClass === 'liq-print-active';

        var pageStyle = document.createElement('style');
        pageStyle.id = 'purchaser-print-page-style';
        pageStyle.textContent = '@media print { @page { size: A4 '
            + (isLandscape ? 'landscape' : 'portrait')
            + '; margin: '
            + (isLandscape ? '8mm' : '10mm')
            + '; } }';
        document.head.appendChild(pageStyle);

        var mount = document.createElement('div');
        mount.id = 'purchaser-print-mount';
        mount.setAttribute('aria-hidden', 'true');
        mount.className = 'purchaser-print-mount ' + (isLandscape ? 'is-landscape' : 'is-portrait');

        var clone = sheet.cloneNode(true);
        clone.removeAttribute('id');
        clone.classList.add(activeClass);
        clone.classList.add('purchaser-print-sheet');
        mount.appendChild(clone);
        document.body.appendChild(mount);

        if (window.fitPrintPage) {
            window.fitPrintPage(clone, { host: mount });
        }

        var cleaned = false;
        var cleanup = function () {
            if (cleaned) return;
            cleaned = true;
            if (mount.parentNode) mount.parentNode.removeChild(mount);
            if (pageStyle.parentNode) pageStyle.parentNode.removeChild(pageStyle);
            window.removeEventListener('afterprint', cleanup);
        };

        window.addEventListener('afterprint', cleanup);
        window.print();
        window.setTimeout(cleanup, 1500);
    };
</script>
<style>
    /* Keep full layout size off-screen so print preview measures correctly */
    #purchaser-print-mount {
        position: fixed !important;
        left: -100vw !important;
        top: 0 !important;
        width: 210mm !important;
        height: auto !important;
        overflow: visible !important;
        opacity: 0 !important;
        pointer-events: none !important;
        z-index: -1 !important;
    }

    #purchaser-print-mount.is-landscape {
        width: 281mm !important;
    }

    #purchaser-print-mount .rfc-print-sheet,
    #purchaser-print-mount .liq-print-sheet,
    #purchaser-print-mount .ris-print-sheet,
    #purchaser-print-mount .rr-print-sheet,
    #purchaser-print-mount .atp-print-sheet {
        width: 100% !important;
        min-height: 0 !important;
        height: auto !important;
    }

    @media print {
        html, body {
            height: auto !important;
            min-height: 0 !important;
            overflow: visible !important;
            margin: 0 !important;
            padding: 0 !important;
            background: #fff !important;
            -webkit-print-color-adjust: exact !important;
            print-color-adjust: exact !important;
        }

        /* Hide app chrome; keep only the cloned form (preserves flex/grid) */
        body > *:not(#purchaser-print-mount) {
            display: none !important;
        }

        #purchaser-print-mount {
            display: block !important;
            position: static !important;
            left: auto !important;
            top: auto !important;
            width: 100% !important;
            max-width: 100% !important;
            height: auto !important;
            overflow: visible !important;
            opacity: 1 !important;
            z-index: auto !important;
            background: #fff !important;
        }

        #purchaser-print-mount .purchaser-print-sheet,
        #purchaser-print-mount .atp-print-sheet,
        #purchaser-print-mount .rfc-print-sheet,
        #purchaser-print-mount .rr-print-sheet,
        #purchaser-print-mount .liq-print-sheet,
        #purchaser-print-mount .ris-print-sheet,
        #purchaser-print-mount .ris-original-form,
        #purchaser-print-mount .ris-document {
            display: block !important;
            position: static !important;
            left: auto !important;
            top: auto !important;
            width: 100% !important;
            max-width: 100% !important;
            min-height: 0 !important;
            height: auto !important;
            zoom: 1 !important;
            transform: none !important;
            margin: 0 !important;
            box-shadow: none !important;
            overflow: visible !important;
        }

        #purchaser-print-mount table {
            width: 100% !important;
            border-collapse: collapse !important;
        }

        #purchaser-print-mount thead {
            display: table-header-group !important;
        }

        #purchaser-print-mount tfoot {
            display: table-row-group !important;
        }

        #purchaser-print-mount tr,
        #purchaser-print-mount .ris-purpose-area,
        #purchaser-print-mount .ris-signatures {
            break-inside: avoid !important;
            page-break-inside: avoid !important;
        }

        #purchaser-print-mount .no-print,
        #purchaser-print-mount [data-doc-rows-editor] {
            display: none !important;
        }
    }
</style>

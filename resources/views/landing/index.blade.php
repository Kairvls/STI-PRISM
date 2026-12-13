<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>PaAyo | Campus Maintenance Platform</title>

    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="icon" type="image/x-icon" href="{{ asset('favicon.ico?v=1') }}">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <script src="https://unpkg.com/lucide@latest"></script>

    <style>
        :root {
            --blue: #0025cc;
            --blue-dark: #001ca3;
            --yellow: #fff200;
            --ink: #1a1a2e;
            --muted: #6b7280;
            --line: #e8ecf4;
            --soft: #f3f6ff;
        }

        *, *::before, *::after { box-sizing: border-box; }
        html {
            scroll-behavior: smooth;
        }

        #top, #process, #features {
            scroll-margin-top: 96px;
        }

        html, body {
            font-family: 'Plus Jakarta Sans', sans-serif;
            background: #fff;
            color: var(--ink);
            max-width: 100%;
            overflow-x: hidden;
        }

        body {
            overflow-x: hidden;
            position: relative;
        }

        body.mobile-nav-open {
            overflow: hidden;
        }

        @media (prefers-reduced-motion: reduce) {
            html { scroll-behavior: auto; }
        }

        .nav-scrolled {
            background: rgba(255,255,255,.96) !important;
            backdrop-filter: blur(14px);
            border-bottom: 1px solid var(--line);
            box-shadow: 0 6px 24px rgba(0,37,204,.06);
        }

        .nav-link {
            color: var(--ink);
            font-size: .95rem;
            font-weight: 500;
            text-decoration: none;
            transition: color .2s;
        }
        .nav-link:hover,
        .nav-link.active { color: var(--blue); }

        .btn-blue {
            background: var(--blue);
            color: #fff;
            font-weight: 600;
            border-radius: 999px;
            transition: background .22s ease, box-shadow .22s ease, transform .22s cubic-bezier(.22,1,.36,1);
            will-change: transform;
            position: relative;
            overflow: hidden;
        }
        .btn-blue::after {
            content: '';
            position: absolute;
            inset: 0;
            border-radius: inherit;
            background: rgba(255,255,255,0);
            transition: background .22s ease;
        }
        .btn-blue:hover::after { background: rgba(255,255,255,.08); }
        .btn-blue:hover {
            background: var(--blue-dark);
            box-shadow: 0 12px 28px rgba(0,37,204,.28);
            transform: translateY(-2px);
        }
        .btn-blue:active { transform: scale(.97); }

        .btn-yellow {
            background: var(--yellow);
            color: var(--ink);
            font-weight: 700;
            border-radius: 999px;
            transition: filter .22s ease, box-shadow .22s ease, transform .22s cubic-bezier(.22,1,.36,1);
            will-change: transform;
        }
        .btn-yellow:hover {
            filter: brightness(.97);
            box-shadow: 0 10px 24px rgba(255,242,0,.4);
            transform: translateY(-2px);
        }
        .btn-yellow:active { transform: scale(.97); }

        .btn-report {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            background: #eceef2;
            color: #374151;
            font-weight: 600;
            border-radius: 999px;
            border: 1px solid #e5e7eb;
            padding: 5px 16px 5px 5px;
            box-shadow: 0 1px 2px rgba(15, 23, 42, .05);
            transition: background .2s, box-shadow .2s, transform .2s;
        }
        .btn-report:hover {
            background: #e4e6eb;
            box-shadow: 0 4px 12px rgba(15, 23, 42, .08);
        }
        .btn-report-icon {
            width: 32px;
            height: 32px;
            border-radius: 999px;
            background: #ffffff;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            box-shadow: 0 1px 3px rgba(15, 23, 42, .08);
            color: #111827;
            flex-shrink: 0;
        }

        .btn-dark {
            background: #0025cc;
            color: #fff;
            font-weight: 600;
            border-radius: 10px;
            transition: background .2s;
        }
        .btn-dark:hover { background: blue; }

        /* Large soft light-blue organic wave (mockup left background) */
        .pixel-overlay {
            position: absolute;
            inset: 0;
            z-index: 0;
            pointer-events: none;
            overflow: hidden;
            background-image:
                linear-gradient(to right, rgba(216, 226, 248, .22) 1px, transparent 1px),
                linear-gradient(to bottom, rgba(216, 226, 248, .22) 1px, transparent 1px);
            background-size: 72px 72px;
            mask-image: radial-gradient(ellipse 95% 70% at 50% 0%, #000 12%, transparent 78%);
            -webkit-mask-image: radial-gradient(ellipse 95% 70% at 50% 0%, #000 12%, transparent 78%);
        }

        .pixel-mosaic {
            position: absolute;
            inset: -8% 0 auto 0;
            width: 100%;
            height: min(720px, 92vh);
            opacity: .72;
            mask-image: radial-gradient(ellipse 92% 78% at 50% 8%, #000 0%, transparent 78%);
            -webkit-mask-image: radial-gradient(ellipse 92% 78% at 50% 8%, #000 0%, transparent 78%);
        }

        .pixel-mosaic.soft {
            opacity: .48;
            height: 420px;
            mask-image: linear-gradient(180deg, transparent 0%, #000 18%, #000 58%, transparent 100%);
            -webkit-mask-image: linear-gradient(180deg, transparent 0%, #000 18%, #000 58%, transparent 100%);
        }

        .hero-wave-wrap {
            position: absolute;
            inset: 0;
            pointer-events: none;
            z-index: 0;
            overflow: hidden;
        }

        .hero-wave-svg {
            position: absolute;
            left: -18%;
            top: -6%;
            width: min(92vw, 920px);
            height: auto;
            opacity: 1;
        }

        .hero-wave-svg.back {
            left: -22%;
            top: 4%;
            width: min(80vw, 780px);
            opacity: .55;
            transform: rotate(-6deg);
        }

        .hero-wave-svg.front {
            animation: waveDrift 14s ease-in-out infinite;
        }

        @keyframes waveDrift {
            0%, 100% { transform: translate(0, 0) rotate(0deg); }
            50% { transform: translate(12px, -10px) rotate(1.5deg); }
        }

        .hero-section {
            background:
                radial-gradient(ellipse 55% 70% at 12% 45%, rgba(196, 214, 255, 0.55) 0%, transparent 70%),
                radial-gradient(ellipse 40% 50% at 88% 20%, rgba(255, 242, 0, 0.08) 0%, transparent 65%),
                #ffffff;
        }

        .ui-card {
            background: #fff;
            border-radius: 16px;
            border: 1px solid rgba(232,236,244,.9);
            box-shadow: 0 18px 50px rgba(15, 23, 42, .10);
        }

        .float-a { animation: floatA 6s ease-in-out infinite; }
        .float-b { animation: floatB 7s ease-in-out infinite; }
        .float-c { animation: floatC 5.5s ease-in-out infinite; }

        @keyframes floatA {
            0%, 100% { transform: translateY(0) rotate(-2deg); }
            50% { transform: translateY(-14px) rotate(-1deg); }
        }
        @keyframes floatB {
            0%, 100% { transform: translateY(0) rotate(3deg); }
            50% { transform: translateY(-10px) rotate(4deg); }
        }
        @keyframes floatC {
            0%, 100% { transform: translateY(0) rotate(1deg); }
            50% { transform: translateY(-16px) rotate(0deg); }
        }

        .bar {
            border-radius: 6px 6px 0 0;
            background: #dbe3ff;
        }
        .bar.on { background: var(--blue); }

        .logo-muted {
            color: #9aa3b5;
            font-weight: 700;
            font-size: .95rem;
            letter-spacing: .02em;
            opacity: .85;
            user-select: none;
        }

        .month-carousel {
            overflow-x: auto;
            overflow-y: hidden;
            width: 100%;
            cursor: grab;
            scrollbar-width: none;
            -ms-overflow-style: none;
            -webkit-overflow-scrolling: touch;
            scroll-snap-type: x mandatory;
        }

        .month-carousel::-webkit-scrollbar {
            display: none;
        }

        .month-carousel.is-dragging {
            cursor: grabbing;
            scroll-snap-type: none;
        }

        .month-track {
            display: flex;
            width: max-content;
        }

        .month-item {
            flex: 0 0 calc((min(1180px, 100vw) - 2.5rem) / 7);
            text-align: center;
            scroll-snap-align: start;
        }

        .month-item.is-current {
            color: var(--ink);
            opacity: 1;
        }

        @media (max-width: 640px) {
            .month-item {
                flex-basis: calc((100vw - 2.5rem) / 3.5);
            }
        }

        .process-num {
            font-size: clamp(5.5rem, 12vw, 8.5rem);
            font-weight: 800;
            line-height: .75;
            color: #eef1f8;
            letter-spacing: -.06em;
            user-select: none;
            pointer-events: none;
        }

        .process-track {
            position: relative;
            min-height: 340px;
        }

        .process-wave {
            filter: drop-shadow(0 10px 10px rgba(0, 37, 204, .12));
        }

        .process-orb {
            position: absolute;
            right: -80px;
            top: 40%;
            width: 220px;
            height: 220px;
            border-radius: 50%;
            background: radial-gradient(circle, rgba(196,214,255,.55) 0%, rgba(196,214,255,0) 70%);
            pointer-events: none;
        }

        .process-marker {
            width: 44px;
            height: 44px;
            border-radius: 999px;
            background: #fff;
            border: 1px solid #eef0f5;
            box-shadow: 0 8px 20px rgba(15, 23, 42, .10);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            color: #94a3b8;
            position: relative;
            z-index: 2;
        }

        .process-step {
            position: relative;
        }

        .features-wrap {
            position: relative;
            background:
                radial-gradient(ellipse 70% 40% at 50% 0%, rgba(196, 214, 255, .45), transparent 70%),
                #ffffff;
            overflow: visible;
        }

        .feature-card {
            background: #fff;
            border-radius: 16px;
            border: 0;
            box-shadow: 0 12px 32px rgba(15, 23, 42, .06);
            transition: transform .35s cubic-bezier(.22,1,.36,1), box-shadow .35s ease;
            transform-style: preserve-3d;
            perspective: 800px;
        }
        .feature-card:hover {
            box-shadow: 0 24px 50px rgba(0, 37, 204, .12);
        }

        .feature-icon {
            color: var(--blue);
            margin-bottom: 18px;
        }

        .feature-link {
            color: #0d9488;
            font-weight: 600;
            font-size: 14px;
            background: none;
            border: 0;
            padding: 0;
            cursor: pointer;
        }
        .feature-link:hover { color: #0f766e; }

        .promo-banner {
            background:
                linear-gradient(180deg, rgba(12, 18, 48, .72) 0%, rgba(0, 37, 204, .55) 100%),
                url({{ asset('image/landing_image_asset.png') }}) center/cover;
            border-radius: 22px;
            min-height: 280px;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
        }

        .btn-banner {
            background: linear-gradient(90deg, #ffb703, #fff200);
            color: #1a1a2e;
            font-weight: 700;
            border-radius: 999px;
            border: 0;
            padding: 12px 28px;
            transition: filter .2s, box-shadow .2s;
        }
        .btn-banner:hover {
            filter: brightness(.97);
            box-shadow: 0 10px 24px rgba(255, 183, 3, .35);
        }

        .btn-platform {
            background: var(--blue);
            color: #fff;
            font-weight: 600;
            border-radius: 10px;
            border: 0;
            padding: 14px 36px;
            transition: background .2s, box-shadow .2s;
        }
        .btn-platform:hover {
            background: var(--blue-dark);
            box-shadow: 0 12px 28px rgba(0, 37, 204, .28);
        }

        .btn-outline {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            background: #fff;
            color: var(--blue);
            font-weight: 700;
            border-radius: 999px;
            border: 1px solid rgba(0, 37, 204, .16);
            padding: 12px 26px;
            text-decoration: none;
            transition: background .2s ease, box-shadow .2s ease, transform .2s ease;
        }
        .btn-outline:hover {
            background: #f6f8ff;
            box-shadow: 0 10px 24px rgba(0, 37, 204, .12);
            transform: translateY(-2px);
        }

        .btn-soft {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            background: #f8faff;
            color: var(--ink);
            font-weight: 700;
            border-radius: 999px;
            border: 1px solid var(--line);
            padding: 12px 24px;
            text-decoration: none;
            transition: background .2s ease, box-shadow .2s ease, transform .2s ease;
        }
        .btn-soft:hover {
            background: #eef3ff;
            box-shadow: 0 10px 24px rgba(15, 23, 42, .08);
            transform: translateY(-2px);
        }

        .product-stage {
            display: grid;
            align-items: center;
            max-width: 1040px;
            margin: 0 auto;
            gap: 28px;
        }

        @media (min-width: 1024px) {
            .product-stage {
                grid-template-columns: minmax(280px, 390px) minmax(0, 1fr);
                gap: 0;
            }
        }

        .product-visual {
            position: relative;
            z-index: 2;
            display: flex;
            justify-content: center;
        }

        .product-panel {
            position: relative;
            z-index: 3;
            background: rgba(255, 255, 255, .86);
            backdrop-filter: blur(18px);
            -webkit-backdrop-filter: blur(18px);
            border: 1px solid rgba(255, 255, 255, .95);
            border-radius: 28px;
            padding: 28px 24px;
            box-shadow:
                0 24px 60px rgba(15, 23, 42, .10),
                0 2px 0 rgba(255, 255, 255, .7) inset;
        }

        @media (min-width: 1024px) {
            .product-panel {
                margin-left: -48px;
                padding: 36px 36px 32px;
            }
        }

        .product-kicker {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            background: var(--yellow);
            color: var(--ink);
            font-size: 11px;
            font-weight: 800;
            letter-spacing: .08em;
            text-transform: uppercase;
            border-radius: 999px;
            padding: 5px 10px;
            box-shadow: 0 8px 18px rgba(255, 242, 0, .28);
        }

        .product-icon {
            width: 40px;
            height: 40px;
            border-radius: 12px;
            background: #eef2ff;
            color: var(--blue);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }

        .product-status {
            display: flex;
            align-items: center;
            flex-wrap: wrap;
            gap: 8px;
        }

        .product-status-step {
            font-size: 11px;
            font-weight: 800;
            letter-spacing: .04em;
            text-transform: uppercase;
            padding: 6px 10px;
            border-radius: 999px;
            background: #f3f6ff;
            color: var(--blue);
            border: 1px solid #e0e7ff;
        }

        .product-status-step.is-next {
            background: #fff;
            color: #4b5563;
            border-color: var(--line);
        }

        .product-status-step.is-done {
            background: var(--yellow);
            color: var(--ink);
            border-color: transparent;
        }

        .product-status-arrow {
            color: #c5cdd8;
            flex-shrink: 0;
        }

        .product-split {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 12px;
            border-top: 1px solid rgba(232, 236, 244, .9);
            padding-top: 18px;
        }

        @media (max-width: 520px) {
            .product-split { grid-template-columns: 1fr; }
        }

        .product-mini {
            background: #fff;
            border: 1px solid var(--line);
            border-radius: 16px;
            padding: 16px;
        }

        .stories-wrap {
            position: relative;
            isolation: isolate;
            background: transparent;
        }

        .stories-wrap::before {
            content: '';
            position: absolute;
            inset: 0;
            z-index: -1;
            pointer-events: none;
            background:
                linear-gradient(90deg, rgba(205, 216, 232, .42) 0%, rgba(243, 246, 255, 0) 46%),
                linear-gradient(180deg, var(--soft) 0%, var(--soft) 58%, rgba(243, 246, 255, .35) 82%, rgba(255, 255, 255, 0) 100%);
            clip-path: polygon(0 0, 50% 88px, 100% 0, 100% calc(100% - 88px), 50% 100%, 0 calc(100% - 88px));
            -webkit-mask-image: linear-gradient(to bottom, transparent 0%, rgba(0, 0, 0, .28) 8%, #000 22%, #000 64%, rgba(0, 0, 0, .55) 82%, transparent 100%);
                    mask-image: linear-gradient(to bottom, transparent 0%, rgba(0, 0, 0, .28) 8%, #000 22%, #000 64%, rgba(0, 0, 0, .55) 82%, transparent 100%);
        }

        .stories-v-fade {
            position: absolute;
            left: -10%;
            right: -10%;
            top: -12px;
            height: 170px;
            z-index: -1;
            pointer-events: none;
            background:
                linear-gradient(90deg, rgba(205, 216, 232, .55) 0%, rgba(243, 246, 255, .9) 48%, rgba(238, 243, 250, .45) 100%);
            clip-path: polygon(0 0, 50% 100%, 100% 0);
            filter: blur(20px);
            opacity: .8;
            -webkit-mask-image: linear-gradient(to bottom, rgba(0, 0, 0, .15) 0%, rgba(0, 0, 0, .55) 42%, transparent 88%);
                    mask-image: linear-gradient(to bottom, rgba(0, 0, 0, .15) 0%, rgba(0, 0, 0, .55) 42%, transparent 88%);
        }

        .stories-wrap::after {
            content: '';
            position: absolute;
            left: -8%;
            right: -8%;
            bottom: -8px;
            height: 150px;
            z-index: -1;
            pointer-events: none;
            background:
                linear-gradient(90deg, rgba(205, 216, 232, .5) 0%, rgba(238, 243, 250, .85) 48%, rgba(247, 250, 253, .4) 100%);
            clip-path: polygon(0 0, 100% 0, 50% 100%);
            filter: blur(22px);
            opacity: .9;
            -webkit-mask-image: linear-gradient(to bottom, rgba(0, 0, 0, .55) 0%, transparent 88%);
                    mask-image: linear-gradient(to bottom, rgba(0, 0, 0, .55) 0%, transparent 88%);
        }

        @media (max-width: 767px) {
            .stories-wrap::before {
                clip-path: polygon(0 0, 50% 56px, 100% 0, 100% calc(100% - 56px), 50% 100%, 0 calc(100% - 56px));
            }
            .stories-v-fade {
                height: 120px;
            }
            .stories-wrap::after {
                height: 110px;
            }
        }

        .frame-photo {
            position: relative;
            width: min(100%, 390px);
        }
        .frame-photo .photo {
            width: 100%;
            aspect-ratio: 3/4;
            object-fit: cover;
            border-radius: 28px;
            position: relative;
            z-index: 2;
            border: 3px solid #fff;
            box-shadow: 0 28px 60px rgba(0, 37, 204, .16);
        }
        .frame-photo .shape-blue {
            position: absolute;
            width: 68%;
            height: 42%;
            right: -11%;
            top: -9%;
            background: var(--blue);
            border-radius: 28px 28px 8px 80px;
            z-index: 1;
            box-shadow: 0 18px 40px rgba(0, 37, 204, .22);
        }
        .frame-photo .shape-yellow {
            position: absolute;
            width: 52%;
            height: 34%;
            left: -10%;
            bottom: -8%;
            background: var(--yellow);
            border-radius: 80px 20px 28px 12px;
            z-index: 1;
            box-shadow: 0 14px 28px rgba(255, 242, 0, .28);
        }

        /* ── Reveal / entrance animations ── */
        .reveal {
            opacity: 0;
            transform: translateY(32px);
            transition: opacity 1.1s cubic-bezier(.22,1,.36,1), transform 1.1s cubic-bezier(.22,1,.36,1);
        }
        .reveal.visible {
            opacity: 1;
            transform: none;
        }

        /* Slide-in from left / right */
        .reveal-left {
            opacity: 0;
            transform: translateX(-40px);
            transition: opacity 1.1s cubic-bezier(.22,1,.36,1), transform 1.1s cubic-bezier(.22,1,.36,1);
        }
        .reveal-right {
            opacity: 0;
            transform: translateX(40px);
            transition: opacity 1.1s cubic-bezier(.22,1,.36,1), transform 1.1s cubic-bezier(.22,1,.36,1);
        }
        .reveal-left.visible, .reveal-right.visible {
            opacity: 1;
            transform: none;
        }

        /* Scale-in for cards */
        .reveal-scale {
            opacity: 0;
            transform: scale(.92) translateY(20px);
            transition: opacity 1s cubic-bezier(.22,1,.36,1), transform 1s cubic-bezier(.22,1,.36,1);
        }
        .reveal-scale.visible {
            opacity: 1;
            transform: none;
        }

        /* ── Scroll-progress bar ── */
        #scroll-progress {
            position: fixed;
            top: 0;
            left: 0;
            height: 3px;
            width: 0%;
            background: linear-gradient(90deg, var(--blue), #6688ff);
            z-index: 9999;
            transition: width .08s linear;
            border-radius: 0 3px 3px 0;
        }

        /* ── Hero heading gradient shimmer ── */
        .shimmer-text {
            background: linear-gradient(
                90deg,
                var(--ink) 0%,
                var(--ink) 35%,
                #4466ee 50%,
                var(--ink) 65%,
                var(--ink) 100%
            );
            background-size: 200% auto;
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
            animation: shimmerMove 4s linear infinite 1.2s;
        }
        @keyframes shimmerMove {
            0%   { background-position: 200% center; }
            100% { background-position: -200% center; }
        }

        /* ── Magnetic / lift on interactive elements ── */
        .magnetic {
            transition: transform .25s cubic-bezier(.22,1,.36,1), box-shadow .25s ease;
            will-change: transform;
        }
        .magnetic:hover { transform: translateY(-3px) scale(1.025); }
        .magnetic:active { transform: scale(.97); }

        /* ── Floating particle dots (hero) ── */
        .hero-particle {
            position: absolute;
            border-radius: 50%;
            pointer-events: none;
            animation: particleDrift linear infinite;
            opacity: 0;
        }
        @keyframes particleDrift {
            0%   { transform: translateY(0) rotate(0deg);   opacity: 0; }
            10%  { opacity: .6; }
            90%  { opacity: .4; }
            100% { transform: translateY(-120px) rotate(360deg); opacity: 0; }
        }

        /* ── Stagger helpers (JS sets --delay via inline style) ── */
        .stagger { transition-delay: var(--delay, 0s); }

        /* ── Number counter pulse ── */
        @keyframes counterPop {
            0%   { transform: scale(1); }
            40%  { transform: scale(1.18); }
            100% { transform: scale(1); }
        }
        .counter-pop { animation: counterPop .55s cubic-bezier(.22,1,.36,1) forwards; }

        /* ── Smooth underline hover on nav links ── */
        .nav-link {
            position: relative;
        }
        .nav-link::after {
            content: '';
            position: absolute;
            left: 0;
            bottom: -3px;
            width: 0;
            height: 2px;
            background: var(--blue);
            border-radius: 2px;
            transition: width .25s cubic-bezier(.22,1,.36,1);
        }
        .nav-link:hover::after,
        .nav-link.active::after { width: 100%; }

        /* Modals */
        .modal-animation { animation: modalShow .25s ease; }
        @keyframes modalShow {
            from { opacity: 0; transform: translateY(18px) scale(.97); }
            to { opacity: 1; transform: none; }
        }
        .modal-panel {
            background: #fff;
            border: 1px solid var(--line);
            box-shadow: 0 20px 48px rgba(15,23,42,.10);
        }
        .modal-input {
            width: 100%;
            background: #f7f8fb;
            border: 1px solid var(--line);
            border-radius: 12px;
            padding: 12px 14px;
            font-size: 14px;
            color: var(--ink);
            outline: none;
            transition: border-color .2s, box-shadow .2s, background .2s;
        }
        .modal-input::placeholder { color: #9aa1b5; }
        .modal-input:focus {
            border-color: #b8c8ff;
            box-shadow: 0 0 0 4px rgba(0,37,204,.08);
            background: #fff;
        }
        .modal-label {
            display: block;
            font-size: 13px;
            font-weight: 600;
            color: #5b6472;
            margin-bottom: 8px;
            letter-spacing: 0;
            text-transform: none;
        }
        .modal-close {
            position: absolute;
            top: 16px;
            right: 16px;
            width: 32px;
            height: 32px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            border: 0;
            border-radius: 999px;
            
            color: #6b7280;
            cursor: pointer;
            transition: background .2s ease, color .2s ease;
        }
        .modal-close:hover {
            background: #eef1f6;
            color: var(--ink);
        }
        .login-title {
            font-size: 1.25rem;
            font-weight: 600;
            letter-spacing: -0.02em;
            color: var(--ink);
            margin: 0 40px 4px 0;
        }
        .login-subtitle {
            font-size: .875rem;
            color: var(--muted);
            margin: 0 0 22px;
        }
        .login-choice {
            width: 100%;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
            padding: 13px 16px;
            border-radius: 14px;
            font-size: .9rem;
            font-weight: 600;
            cursor: pointer;
            border: 1px solid transparent;
            transition: background .2s ease, border-color .2s ease, color .2s ease;
        }
        .login-choice--primary {
            background: var(--blue);
            color: #fff;
            border-color: var(--blue);
        }
        .login-choice--primary:hover { background: var(--blue-dark); }
        .login-choice--accent {
            background: #fffce8;
            color: var(--ink);
            border-color: #efe7a8;
        }
        .login-choice--accent:hover { background: #fff8c6; }
        .login-choice--ghost {
            background: #fff;
            color: var(--blue);
            border-color: #d7def8;
        }
        .login-choice--ghost:hover { background: #f7f9ff; }
        .login-role {
            height: 108px;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            gap: 10px;
            border-radius: 16px;
            border: 1px solid var(--line);
            background: #fff;
            cursor: pointer;
            color: var(--ink);
            transition: border-color .2s ease, background .2s ease, box-shadow .2s ease;
        }
        .login-role:hover {
            border-color: #c9d4f5;
            background: #f8faff;
            box-shadow: 0 8px 20px rgba(15,23,42,.05);
        }
        .login-role-icon {
            width: 40px;
            height: 40px;
            border-radius: 12px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
        }
        .login-role--blue .login-role-icon {
            background: #eef3ff;
            color: var(--blue);
        }
        .login-role--yellow .login-role-icon {
            background: #fff8c6;
            color: #7c6400;
        }
        .login-back {
            width: 100%;
            padding: 12px 16px;
            border-radius: 14px;
            border: 1px solid var(--line);
            background: #fff;
            color: #5b6472;
            font-weight: 600;
            font-size: .9rem;
            cursor: pointer;
            transition: background .2s ease, border-color .2s ease;
        }
        .login-back:hover {
            background: #f7f8fb;
            border-color: #d7deee;
        }
        .login-microsoft {
            width: 100%;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
            padding: 13px 16px;
            border-radius: 14px;
            border: 1px solid #d7deee;
            background: #fff;
            color: var(--ink);
            font-weight: 700;
            font-size: .92rem;
            text-decoration: none;
            margin-bottom: 10px;
            
            transition: background .2s ease, border-color .2s ease, box-shadow .2s ease;
        }
        .login-microsoft:hover {
            background: #f7f8fb;
            border-color: #c9d3e8;
            box-shadow: 0 10px 24px rgba(15, 23, 42, .08);
        }
        .login-microsoft-hint {
            margin: 0 0 18px;
            font-size: .82rem;
            line-height: 1.45;
            color: #717171;
        }

        .modern-success-popup {
            border: 1px solid #e5e7eb !important;
            border-radius: 16px !important;
            box-shadow: 0 24px 60px rgba(15,23,42,.12) !important;
        }
        .modern-success-title {
            font-family: 'Plus Jakarta Sans', sans-serif !important;
            font-weight: 700 !important;
            color: #111827 !important;
        }
        .modern-success-content {
            font-family: 'Plus Jakarta Sans', sans-serif !important;
            color: #6b7280 !important;
        }
        .modern-success-progress { background: var(--blue) !important; height: 3px !important; }
        .swal-message { max-width: 320px; margin: 0 auto; }

        .swal2-container .swal2-popup.paayo-swal {
            font-family: 'Plus Jakarta Sans', sans-serif !important;
            width: 320px !important;
            max-width: calc(100vw - 32px) !important;
            border-radius: 12px !important;
            border: 1px solid #e5e7eb !important;
            background: #fff !important;
            box-shadow: 0 8px 24px rgba(15, 23, 42, .08) !important;
            padding: 1.25rem 1.25rem 1rem !important;
        }
        .swal2-container .swal2-popup.paayo-swal .swal2-title,
        .paayo-swal-heading {
            font-family: 'Plus Jakarta Sans', sans-serif !important;
            font-size: .95rem !important;
            font-weight: 600 !important;
            letter-spacing: -.01em !important;
            color: #111827 !important;
            line-height: 1.3 !important;
            margin: 0 0 6px !important;
            padding: 0 !important;
        }
        .swal2-container .swal2-popup.paayo-swal .swal2-html-container,
        .paayo-swal-text {
            font-family: 'Plus Jakarta Sans', sans-serif !important;
            color: #6b7280 !important;
            font-size: .8125rem !important;
            line-height: 1.45 !important;
            margin: 0 !important;
            max-width: none;
        }
        .swal2-container .swal2-popup.paayo-swal .swal2-actions {
            margin: 16px 0 0 !important;
            width: 100% !important;
        }
        .swal2-container .swal2-popup.paayo-swal .swal2-confirm,
        .paayo-swal-btn {
            background: #0025cc !important;
            color: #fff !important;
            border: 0 !important;
            border-radius: 8px !important;
            font-family: 'Plus Jakarta Sans', sans-serif !important;
            font-weight: 600 !important;
            font-size: .8125rem !important;
            padding: 8px 16px !important;
            min-width: 0 !important;
            box-shadow: none !important;
        }
        .swal2-container .swal2-popup.paayo-swal .swal2-confirm:hover,
        .paayo-swal-btn:hover {
            background: #001ca3 !important;
        }
        .swal2-container .swal2-popup.paayo-swal .swal2-cancel,
        .paayo-swal-cancel {
            background: #f1f5f9 !important;
            color: #334155 !important;
            border: 0 !important;
            border-radius: 8px !important;
            font-family: 'Plus Jakarta Sans', sans-serif !important;
            font-weight: 600 !important;
            font-size: .8125rem !important;
            padding: 8px 14px !important;
            min-width: 0 !important;
            box-shadow: none !important;
        }
        .swal2-container .swal2-popup.paayo-swal .swal2-cancel:hover,
        .paayo-swal-cancel:hover {
            background: #e2e8f0 !important;
        }
        .swal2-container .swal2-popup.paayo-swal .swal2-actions {
            display: flex !important;
            flex-wrap: wrap !important;
            justify-content: flex-end !important;
            gap: 8px !important;
        }
        .swal2-container .swal2-popup.paayo-swal .swal2-icon {
            display: none !important;
        }
        .swal2-container .swal2-popup.paayo-swal .swal2-icon.swal2-success,
        .swal2-container .swal2-popup.paayo-swal .paayo-icon-success {
            background: #0025cc !important;
            color: #fff !important;
        }
        .swal2-container .swal2-popup.paayo-swal .swal2-icon.swal2-info,
        .swal2-container .swal2-popup.paayo-swal .paayo-icon-info {
            background: #eef2ff !important;
            color: #0025cc !important;
        }
        .swal2-container .swal2-popup.paayo-swal .swal2-icon.swal2-warning,
        .swal2-container .swal2-popup.paayo-swal .paayo-icon-warning {
            background: #fff200 !important;
            color: #1a1a2e !important;
            box-shadow: 0 10px 22px rgba(255, 242, 0, .28);
        }
        .swal2-container .swal2-popup.paayo-swal .swal2-icon.swal2-error,
        .swal2-container .swal2-popup.paayo-swal .paayo-icon-error {
            background: #fef2f2 !important;
            color: #dc2626 !important;
        }
        .swal2-container .swal2-popup.paayo-swal .swal2-success-ring,
        .swal2-container .swal2-popup.paayo-swal .swal2-success-circular-line-left,
        .swal2-container .swal2-popup.paayo-swal .swal2-success-circular-line-right,
        .swal2-container .swal2-popup.paayo-swal .swal2-success-fix {
            display: none !important;
        }
        .swal2-container .swal2-popup.paayo-swal .swal2-icon svg {
            width: 26px !important;
            height: 26px !important;
        }
        .paayo-swal-in {
            animation: paayoSwalIn .28s ease;
        }
        @keyframes paayoSwalIn {
            from { opacity: 0; transform: translateY(18px) scale(.97); }
            to { opacity: 1; transform: none; }
        }
        .modern-success-title {
            font-family: 'Plus Jakarta Sans', sans-serif !important;
            font-weight: 700 !important;
            color: #111827 !important;
        }
        .modern-success-content {
            font-family: 'Plus Jakarta Sans', sans-serif !important;
            color: #6b7280 !important;
        }
        .modern-success-progress { background: var(--blue) !important; height: 3px !important; }
        .swal-message { max-width: 320px; margin: 0 auto; }

        /* ── Lower-page modern system ── */
        .proof-chip {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 10px 16px;
            border-radius: 999px;
            background: #fff;
            border: 1px solid var(--line);
            font-size: 13px;
            font-weight: 700;
            color: #334155;
            box-shadow: 0 8px 24px rgba(15,23,42,.04);
        }

        .stat-bento {
            background: #fff;
            border: 1px solid var(--line);
            border-radius: 24px;
            padding: 28px 24px;
            position: relative;
            overflow: hidden;
            transition: transform .3s ease, box-shadow .3s ease, border-color .3s ease;
        }
        .stat-bento:hover {
            transform: translateY(-4px);
            border-color: rgba(0,37,204,.18);
            box-shadow: 0 20px 48px rgba(0,37,204,.08);
        }
        .stat-bento .stat-num {
            font-size: clamp(2rem, 4vw, 2.75rem);
            font-weight: 800;
            letter-spacing: -.04em;
            line-height: 1;
            color: var(--ink);
        }

        .step-card {
            background: #fff;
            border: 1px solid var(--line);
            border-radius: 22px;
            padding: 28px 24px;
            height: 100%;
            position: relative;
            transition: transform .25s ease, box-shadow .25s ease;
        }
        .step-card:hover {
            transform: translateY(-6px);
            box-shadow: 0 24px 50px rgba(15,23,42,.08);
        }
        .step-index {
            width: 44px;
            height: 44px;
            border-radius: 14px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            background: var(--blue);
            color: #fff;
            font-weight: 800;
            font-size: 15px;
        }

        .bento-feature {
            background: #fff;
            border: 1px solid var(--line);
            border-radius: 28px;
            padding: 32px 28px;
            min-height: 280px;
            display: flex;
            flex-direction: column;
            transition: transform .3s ease, box-shadow .3s ease;
        }
        .bento-feature:hover {
            transform: translateY(-8px);
            box-shadow: 0 28px 60px rgba(0,37,204,.1);
        }
        .bento-feature.accent {
            background: linear-gradient(165deg, #0025cc 0%, #00187a 100%);
            color: #fff;
            border: 0;
        }
        .bento-feature.accent p { color: rgba(255,255,255,.78) !important; }
        .bento-feature.accent h3 { color: #fff !important; }
        .bento-feature.soft-yellow {
            background: linear-gradient(165deg, #fffce6 0%, #fff 70%);
        }

        .snapshot-panel {
            background: #0b1020;
            border-radius: 32px;
            overflow: hidden;
            color: #fff;
        }

        .cta-dark {
            background: #0b1020;
            color: #fff;
            border-radius: 28px;
        }
        .cta-light {
            background: #fff;
            border: 1px solid var(--line);
            border-radius: 28px;
            box-shadow: 0 18px 40px rgba(15,23,42,.05);
        }

        .site-footer {
            background: #ffffff;
            color: #6b7280;
        }

        ::-webkit-scrollbar { width: 6px; }
        ::-webkit-scrollbar-thumb { background: #c9cfde; border-radius: 6px; }

        /* ── Mobile navigation ── */
        #navbar {
            width: 100%;
            max-width: 100vw;
            overflow: visible;
        }

        #navbar .nav-inner {
            width: 100%;
            max-width: 1180px;
            margin-left: auto;
            margin-right: auto;
            padding-left: 1rem;
            padding-right: 1rem;
            height: 72px;
            display: grid;
            grid-template-columns: minmax(0, 1fr) auto;
            align-items: center;
            gap: 0.75rem;
        }

        @media (min-width: 1024px) {
            #navbar .nav-inner {
                grid-template-columns: auto 1fr auto;
                padding-left: 1.5rem;
                padding-right: 1.5rem;
                gap: 1rem;
            }
        }

        #navbar .nav-logo {
            min-width: 0;
            flex-shrink: 0;
            white-space: nowrap;
        }

        #navbar .nav-actions {
            display: flex;
            align-items: center;
            justify-content: flex-end;
            gap: 0.375rem;
            min-width: 0;
            flex-shrink: 0;
        }

        @media (min-width: 640px) {
            #navbar .nav-actions {
                gap: 0.5rem;
            }
        }

        #navbar .nav-signin {
            padding: 0.5rem 0.875rem;
            font-size: 0.8125rem;
            white-space: nowrap;
        }

        @media (min-width: 640px) {
            #navbar .nav-signin {
                padding: 0.625rem 1.25rem;
                font-size: 0.875rem;
            }
        }

        .mobile-menu-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 36px;
            height: 36px;
            border: 1px solid var(--line);
            border-radius: 10px;
            background: rgba(255, 255, 255, .92);
            color: var(--ink);
            cursor: pointer;
            flex-shrink: 0;
            padding: 0;
            transition: background .2s, border-color .2s;
        }

        @media (min-width: 640px) {
            .mobile-menu-btn {
                width: 40px;
                height: 40px;
                border-radius: 12px;
            }
        }

        .mobile-menu-btn:hover { background: #fff; border-color: #d7deee; }

        .mobile-nav-panel {
            position: fixed;
            left: 0;
            right: 0;
            top: 72px;
            bottom: 0;
            z-index: 55;
            width: 100%;
            max-width: 100vw;
            background: rgba(255, 255, 255, .98);
            backdrop-filter: blur(16px);
            -webkit-backdrop-filter: blur(16px);
            border-top: 1px solid var(--line);
            padding: 20px 20px 28px;
            overflow-x: hidden;
            overflow-y: auto;
            transform: translateY(-8px);
            opacity: 0;
            visibility: hidden;
            pointer-events: none;
            transition: opacity .22s ease, transform .22s ease, visibility .22s;
        }
        .mobile-nav-panel.is-open {
            transform: translateY(0);
            opacity: 1;
            visibility: visible;
            pointer-events: auto;
        }
        .mobile-nav-link {
            display: block;
            padding: 14px 4px;
            font-size: 1rem;
            font-weight: 600;
            color: var(--ink);
            text-decoration: none;
            border-bottom: 1px solid var(--line);
        }
        .mobile-nav-link:last-child { border-bottom: 0; }
        .mobile-nav-link.active { color: var(--blue); }
        .mobile-nav-actions {
            display: flex;
            flex-direction: column;
            gap: 10px;
            padding: 14px 0 4px;
        }
        .mobile-nav-cta {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 100%;
            padding: 13px 16px;
            border-radius: 12px;
            border: 0;
            font-size: .95rem;
            font-weight: 700;
            cursor: pointer;
        }
        .mobile-nav-cta--primary {
            background: var(--blue);
            color: #fff;
        }
        .mobile-nav-cta--ghost {
            background: #fff;
            color: var(--blue);
            border: 1px solid #d7def8;
        }

        /* ── Hero collage (mobile/tablet) ── */
        @media (max-width: 1023px) {
            .hero-section {
                min-height: auto !important;
                padding-top: 6.5rem;
                padding-bottom: 3rem;
            }

            .hero-section .hero-grid {
                justify-items: center;
            }

            .hero-copy {
                text-align: center;
                display: flex;
                flex-direction: column;
                align-items: center;
                width: 100%;
                max-width: 560px;
                margin-left: auto;
                margin-right: auto;
            }

            .hero-copy .hero-lead,
            .hero-copy .hero-trust {
                width: 100%;
                max-width: 480px;
                margin-left: auto;
                margin-right: auto;
            }

            .hero-trust {
                justify-content: center;
            }

            .hero-wave-wrap {
                overflow: hidden;
            }

            .hero-wave-svg {
                width: 100%;
                max-width: 100%;
                left: 0;
            }

            .hero-wave-svg.back {
                width: 90%;
                left: -5%;
            }

            .hero-collage {
                height: auto !important;
                min-height: 0;
                margin-top: 1.5rem;
                width: 100%;
                max-width: 420px;
                margin-left: auto;
                margin-right: auto;
                display: grid;
                grid-template-columns: repeat(2, minmax(0, 1fr));
                gap: 12px;
            }

            .hero-collage .hero-collage-glow {
                display: none;
            }

            .hero-collage .ui-card {
                position: relative !important;
                left: auto !important;
                right: auto !important;
                top: auto !important;
                bottom: auto !important;
                width: 100% !important;
                animation: none !important;
                transform: none !important;
            }

            .process-copy {
                text-align: center;
                display: flex;
                flex-direction: column;
                align-items: center;
            }

            .process-copy .btn-outline {
                align-self: center;
            }

            .features-head,
            .product-head {
                text-align: center;
            }
        }

        @media (max-width: 639px) {
            .hero-collage {
                grid-template-columns: 1fr;
                gap: 10px;
                max-width: 340px;
            }

            .promo-banner {
                padding: 2.5rem 1.25rem !important;
                min-height: 240px;
                overflow: visible;
            }

            .promo-banner h2 {
                font-size: clamp(1.45rem, 6vw, 2rem) !important;
                line-height: 1.2;
            }

            .product-status {
                gap: 6px !important;
                justify-content: center;
            }

            .product-status-step {
                font-size: 10px;
                padding: 5px 8px;
            }

            .social-proof-section {
                overflow: hidden;
            }
        }

        @media (max-width: 480px) {
            .hero-section h1 {
                font-size: clamp(1.85rem, 8vw, 2.35rem) !important;
            }
        }

        /* ── Report modal shell (landing host) ── */
        @media (max-width: 767px) {
            #reportModal {
                align-items: stretch !important;
                padding: 0 !important;
            }

            #reportModal > .report-modal-wrap {
                max-width: 100%;
                height: 100%;
                max-height: 100dvh;
            }
        }
    </style>
</head>

<body>

    <!-- Scroll progress bar -->
    <!--<div id="scroll-progress" aria-hidden="true"></div>-->

    <!-- NAV -->
    <nav id="navbar" class="fixed top-0 inset-x-0 z-50 transition-all duration-300 bg-transparent">
        <div class="nav-inner">
            <a href="#top" class="nav-logo text-[1.05rem] sm:text-[1.15rem] font-extrabold tracking-tight no-underline" style="color:var(--ink);">
                Pa<span style="color:var(--blue);">Ayo</span>
            </a>

            <div class="hidden lg:flex items-center justify-center gap-9">
                <a href="#top" class="nav-link active">Home</a>
                <a href="#process" class="nav-link">Process</a>
                <a href="#features" class="nav-link">Features</a>
            </div>

            <div class="nav-actions">
                @guest
                    <button type="button"
                            onclick="openEmployeePortalGate()"
                            class="btn-yellow nav-signin border-0 cursor-pointer hidden lg:inline-flex items-center"
                            aria-haspopup="dialog"
                            aria-controls="reportModal">
                        Report / Borrow
                    </button>
                    <button type="button" onclick="openLoginModal()"
                            class="btn-blue nav-signin border-0 cursor-pointer hidden lg:inline-flex items-center">
                        Log in
                    </button>
                @else
                    <a href="{{ route('dashboard') }}"
                       class="btn-blue nav-signin no-underline inline-flex whitespace-nowrap">
                        Dashboard
                    </a>
                @endguest
                <button type="button"
                        id="mobileMenuBtn"
                        class="mobile-menu-btn lg:hidden"
                        aria-label="Open navigation menu"
                        aria-expanded="false"
                        aria-controls="mobileNavPanel">
                    <i data-lucide="menu" class="w-5 h-5" id="mobileMenuIcon"></i>
                </button>
            </div>
        </div>
    </nav>

    <div id="mobileNavPanel" class="mobile-nav-panel lg:hidden" aria-hidden="true">
        <a href="#top" class="mobile-nav-link active" data-mobile-nav>Home</a>
        <a href="#process" class="mobile-nav-link" data-mobile-nav>Process</a>
        <a href="#features" class="mobile-nav-link" data-mobile-nav>Features</a>
        @guest
            <div class="mobile-nav-actions">
                <button type="button" onclick="closeMobileNav(); openEmployeePortalGate();"
                        class="mobile-nav-cta mobile-nav-cta--primary">
                    Report / Borrow
                </button>
                <p class="m-0 text-center text-xs leading-relaxed" style="color:var(--muted);">
                    Staff sign-in is available on desktop.
                </p>
            </div>
        @endguest
    </div>

    <!-- HERO -->
    <section id="top" class="hero-section relative pt-28 md:pt-36 pb-20 md:pb-28 overflow-hidden min-h-[90vh] flex items-center">

        <!-- Light-blue organic wave background (mockup-style) -->
        <div class="hero-wave-wrap" aria-hidden="true">
            <svg class="hero-wave-svg back" viewBox="0 0 800 700" xmlns="http://www.w3.org/2000/svg" preserveAspectRatio="xMidYMid slice">
                <path fill="#d7e4ff"
                      d="M120,-40 C280,-20 340,80 420,160 C520,260 620,220 700,300 C780,380 760,520 640,580 C500,650 360,620 240,560 C80,480 -40,420 -20,280 C0,140 -20,-60 120,-40 Z"/>
            </svg>
            <svg class="hero-wave-svg front" viewBox="0 0 800 700" xmlns="http://www.w3.org/2000/svg" preserveAspectRatio="xMidYMid slice">
                <defs>
                    <linearGradient id="waveFill" x1="0%" y1="0%" x2="80%" y2="100%">
                        <stop offset="0%" stop-color="#c8d9ff"/>
                        <stop offset="45%" stop-color="#dde8ff"/>
                        <stop offset="100%" stop-color="#eef3ff"/>
                    </linearGradient>
                </defs>
                <path fill="url(#waveFill)"
                      d="M40,40 C180,-30 320,20 400,110 C490,220 560,180 650,250 C760,340 790,450 700,540 C590,650 420,680 280,620 C120,550 20,480 10,340 C0,200 -60,100 40,40 Z"/>
                <!-- Soft inner curve highlight -->
                <path fill="#f4f7ff" opacity=".55"
                      d="M90,180 C200,120 300,150 360,220 C430,300 500,280 560,330 C640,400 620,480 520,520 C400,570 280,540 190,480 C80,400 20,320 90,180 Z"/>
            </svg>
            <!-- Bottom soft wave edge -->
            <svg class="absolute bottom-0 left-0 w-full h-[120px] md:h-[160px]" viewBox="0 0 1440 160" preserveAspectRatio="none" xmlns="http://www.w3.org/2000/svg">
                <path fill="#ffffff"
                      d="M0,80 C240,140 480,20 720,70 C960,120 1200,40 1440,90 L1440,160 L0,160 Z"/>
                <path fill="none" stroke="#c5d6ff" stroke-width="2" opacity=".5"
                      d="M0,78 C240,138 480,18 720,68 C960,118 1200,38 1440,88"/>
            </svg>
        </div>

        <div class="max-w-[1180px] mx-auto px-5 lg:px-6 relative z-10 w-full">
            <div class="hero-grid grid lg:grid-cols-2 gap-12 lg:gap-10 items-center">

                <div class="hero-copy reveal-left relative">
                    <p class="hero-lead text-sm font-semibold mb-4" style="color:var(--blue);">
                        Procurement and maintenance for STI College Ormoc
                    </p>

                    <h1 class="shimmer-text font-extrabold tracking-tight leading-[1.12] mb-5"
                        style="font-size:clamp(2.35rem,5vw,3.6rem);">
                        Track equipment, reports, and purchasing in one system
                    </h1>

                    <p class="hero-lead text-base leading-relaxed max-w-md mb-8" style="color:var(--muted);">
                        Staff use PaAyo to file damage reports, manage inventory with QR codes, and process purchasing documents.
                    </p>

                    <div class="hero-trust flex flex-wrap gap-6 text-sm font-medium justify-center lg:justify-start mb-2" style="color:var(--ink);">
                        <span class="inline-flex items-center gap-2">
                            <i data-lucide="check-circle-2" class="w-5 h-5" style="color:var(--blue);"></i>
                            Built for campus offices
                        </span>
                    </div>
                </div>

                <!-- Floating dashboard collage -->
                <div class="hero-collage relative h-[420px] md:h-[500px] lg:h-[500px] reveal-right" style="transition-delay:.1s;">
                    <!-- Soft glow behind cards -->
                    <div class="hero-collage-glow absolute inset-[8%] rounded-full pointer-events-none"
                         style="background:radial-gradient(circle, rgba(0,37,204,.08), transparent 70%); filter:blur(20px);"></div>

                    <!-- Main chart card -->
                    <div class="ui-card absolute left-[4%] top-[8%] w-[58%] p-4 float-a z-20">
                        <div class="flex items-center justify-between mb-3">
                            <span class="text-xs font-semibold" style="color:var(--muted);">Asset Health</span>
                            <span class="text-[10px] font-bold px-2 py-0.5 rounded-full" style="background:rgba(0,37,204,.1); color:var(--blue);">Live</span>
                        </div>
                        <svg viewBox="0 0 220 90" class="w-full h-auto" fill="none" aria-hidden="true">
                            <path d="M0 70 C30 68, 40 40, 70 45 S110 80, 140 50 S180 20, 220 28" stroke="#0025cc" stroke-width="3" stroke-linecap="round"/>
                            <path d="M0 75 C35 72, 55 58, 85 62 S130 40, 160 48 S200 70, 220 55" stroke="#fff200" stroke-width="2.5" stroke-linecap="round" opacity=".9"/>
                            <circle cx="140" cy="50" r="4" fill="#0025cc"/>
                        </svg>
                        <div class="mt-2 flex items-end justify-between">
                            <div>
                                <div class="text-xl font-extrabold">98.4%</div>
                                <div class="text-[11px]" style="color:var(--muted);">Uptime this month</div>
                            </div>
                            <div class="text-xs font-semibold" style="color:#16a34a;">+12.8%</div>
                        </div>
                    </div>

                    <!-- Bar chart card -->
                    <div class="ui-card absolute right-[2%] top-[0%] w-[42%] p-4 float-b z-10">
                        <div class="text-xs font-semibold mb-3" style="color:var(--muted);">Weekly Reports</div>
                        <div class="flex items-end gap-1.5 h-24">
                            <div class="bar flex-1 h-[35%]"></div>
                            <div class="bar flex-1 h-[55%]"></div>
                            <div class="bar on flex-1 h-[78%]"></div>
                            <div class="bar flex-1 h-[48%]"></div>
                            <div class="bar on flex-1 h-[92%]"></div>
                            <div class="bar flex-1 h-[62%]"></div>
                            <div class="bar flex-1 h-[40%]"></div>
                        </div>
                    </div>

                    <!-- Profile / amount card -->
                    <div class="ui-card absolute right-[6%] top-[38%] w-[48%] p-4 float-c z-30">
                        <div class="flex items-center gap-3 mb-3">
                            <div class="w-10 h-10 rounded-full flex items-center justify-center text-white text-sm font-bold"
                                 style="background:var(--blue);">JO</div>
                            <div>
                                <div class="text-sm font-bold">J. Ortega</div>
                                <div class="text-[11px]" style="color:var(--muted);">Maintenance Lead</div>
                            </div>
                        </div>
                        <div class="rounded-xl p-3" style="background:var(--soft);">
                            <div class="text-[11px] mb-1" style="color:var(--muted);">Resolved this week</div>
                            <div class="text-2xl font-extrabold tracking-tight">122,637</div>
                        </div>
                    </div>

                    <!-- Transaction list -->
                    <div class="ui-card absolute left-[10%] bottom-[2%] w-[55%] p-4 float-b z-20" style="animation-delay:-1.5s;">
                        <div class="text-xs font-semibold mb-3" style="color:var(--muted);">Recent Activity</div>
                        <div class="space-y-2.5">
                            <div class="flex items-center justify-between text-sm">
                                <span class="inline-flex items-center gap-2">
                                    <span class="w-2 h-2 rounded-full" style="background:var(--blue);"></span>
                                    QR Scan · Room 204
                                </span>
                                <span class="text-xs font-semibold" style="color:#16a34a;">Done</span>
                            </div>
                            <div class="flex items-center justify-between text-sm">
                                <span class="inline-flex items-center gap-2">
                                    <span class="w-2 h-2 rounded-full" style="background:var(--yellow);"></span>
                                    Purchase Request
                                </span>
                                <span class="text-xs font-semibold" style="color:#d97706;">Review</span>
                            </div>
                            <div class="flex items-center justify-between text-sm">
                                <span class="inline-flex items-center gap-2">
                                    <span class="w-2 h-2 rounded-full" style="background:#94a3b8;"></span>
                                    Damage Report
                                </span>
                                <span class="text-xs font-semibold" style="color:var(--blue);">New</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- SOCIAL PROOF -->
    <section class="social-proof-section py-14 md:py-16 border-y" style="border-color:var(--line);">
        <div class="max-w-[1180px] mx-auto px-5 lg:px-6 text-center reveal">
            <p class="text-lg md:text-2xl font-semibold mb-10" style="color:var(--ink);">
                Over <span data-count="{{ $yearlyReportTotal }}" style="color:var(--blue);">{{ $yearlyReportTotal }}</span>
                {{ $yearlyReportTotal === 1 ? 'report' : 'reports' }} submitted in
                <span class="font-extrabold">PaAyo</span>
                {{ (int) $yearlyReportYear === (int) now()->year ? 'this year' : 'in '.$yearlyReportYear }}
            </p>
            <div class="month-carousel" aria-label="Months">
                <div class="month-track">
                    @php
                        $months = ['January','February','March','April','May','June','July','August','September','October','November','December'];
                    @endphp
                    @foreach ($months as $index => $month)
                        <span class="logo-muted month-item{{ ($index + 1) === (int) now()->month ? ' is-current' : '' }}"
                              @if (($index + 1) === (int) now()->month) aria-current="date" @endif>{{ $month }}</span>
                    @endforeach
                </div>
            </div>
        </div>
    </section>

    <!-- PROCESS -->
    <section id="process" class="py-20 md:py-28 overflow-hidden relative">
        <div class="process-orb hidden lg:block" aria-hidden="true"></div>
        <div class="max-w-[1180px] mx-auto px-5 lg:px-6">
            <div class="grid lg:grid-cols-12 gap-12 lg:gap-10 items-center">
                <div class="process-copy lg:col-span-4 reveal-left">
                    <p class="text-xs font-bold tracking-[0.16em] uppercase mb-4" style="color:var(--blue);">
                        PaAyo operation across campus
                    </p>
                    <h2 class="text-3xl md:text-[2.4rem] font-extrabold leading-tight mb-5" style="color:var(--ink);">
                        One reporting flow for the actual campus process
                    </h2>
                    <p class="text-sm leading-relaxed mb-8 max-w-sm" style="color:var(--muted);">
                        The system follows the same steps your offices already do manually, but records and passes each report through the platform.
                    </p>
                    <a href="{{ route('reporter.faq') }}" class="btn-outline text-sm">
                        <i data-lucide="circle-help" class="w-4 h-4"></i>
                        Read FAQ
                    </a>
                </div>

                <div class="lg:col-span-8 process-track reveal-right" style="transition-delay:.08s;">
                    <svg class="process-wave hidden md:block absolute left-0 right-0 top-[92px] w-full h-[120px] pointer-events-none z-[1]"
                         viewBox="0 0 760 120" fill="none" aria-hidden="true" preserveAspectRatio="none">
                        <path d="M36 38 C140 38, 170 98, 250 98 S360 38, 454 38 S560 98, 640 98 S710 38, 724 38"
                              stroke="#0025cc" stroke-width="3" stroke-linecap="round"/>
                    </svg>

                    <div class="grid md:grid-cols-3 gap-10 md:gap-6 relative z-10">
                        <div class="process-step md:pt-2">
                            <div class="process-num">1</div>
                            <div class="process-marker -mt-8 mb-4">
                                <i data-lucide="phone" class="w-4 h-4"></i>
                            </div>
                            <h3 class="font-bold text-[15px] mb-2" style="color:var(--ink);">Report Submission</h3>
                            <p class="text-[13px] leading-relaxed max-w-[200px]" style="color:var(--muted);">
                                Teachers or reporters submit equipment concerns online instead of going room to room or reporting verbally in the office.
                            </p>
                        </div>

                        <div class="process-step md:pt-16">
                            <div class="process-num">2</div>
                            <div class="process-marker -mt-8 mb-4">
                                <i data-lucide="settings" class="w-4 h-4"></i>
                            </div>
                            <h3 class="font-bold text-[15px] mb-2" style="color:var(--ink);">Inspection and Decision</h3>
                            <p class="text-[13px] leading-relaxed max-w-[200px]" style="color:var(--muted);">
                                Maintenance personnel inspect the item, update the report, and decide whether it can be resolved or must be replaced.
                            </p>
                        </div>

                        <div class="process-step md:pt-2">
                            <div class="process-num">3</div>
                            <div class="process-marker -mt-8 mb-4">
                                <i data-lucide="activity" class="w-4 h-4"></i>
                            </div>
                            <h3 class="font-bold text-[15px] mb-2" style="color:var(--ink);">Procurement and Completion</h3>
                            <p class="text-[13px] leading-relaxed max-w-[200px]" style="color:var(--muted);">
                                Replacement requests move to the purchaser, then through approval, funding, receiving, liquidation, and inventory recording.
                            </p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- PROMO + FEATURES -->
    <section id="features" class="features-wrap py-16 md:py-24">
        <div class="pixel-overlay" aria-hidden="true">
            <svg class="pixel-mosaic soft" viewBox="0 0 24 10" xmlns="http://www.w3.org/2000/svg" preserveAspectRatio="xMidYMin slice">
                <rect width="24" height="10" fill="transparent"/>
                <g fill="#e7eeff">
                    <rect x="8" y="0" width="1" height="1"/><rect x="15" y="0" width="1" height="1"/>
                    <rect x="7" y="1" width="1" height="1"/><rect x="16" y="1" width="1" height="1"/>
                    <rect x="6" y="2" width="1" height="1"/><rect x="17" y="2" width="1" height="1"/>
                    <rect x="5" y="3" width="1" height="1"/><rect x="18" y="3" width="1" height="1"/>
                </g>
                <g fill="#dce6ff">
                    <rect x="9" y="1" width="1" height="1"/><rect x="14" y="1" width="1" height="1"/>
                    <rect x="10" y="0" width="1" height="1"/><rect x="13" y="0" width="1" height="1"/>
                    <rect x="8" y="2" width="1" height="1"/><rect x="15" y="2" width="1" height="1"/>
                </g>
                <g fill="#f1f3f8">
                    <rect x="11" y="0" width="1" height="1"/><rect x="12" y="0" width="1" height="1"/>
                    <rect x="4" y="4" width="1" height="1"/><rect x="19" y="4" width="1" height="1"/>
                    <rect x="9" y="3" width="1" height="1"/><rect x="14" y="3" width="1" height="1"/>
                </g>
            </svg>
        </div>
        <div class="max-w-[1180px] mx-auto px-5 lg:px-6 relative z-10">

            <div class="promo-banner reveal relative overflow-hidden px-8 py-16 md:py-20 mb-16 text-center text-white">
                <h2 class="text-3xl md:text-[2.6rem] font-extrabold mb-4 leading-tight">
                    Digitalize the reporting and replacement process.
                </h2>
                <p class="text-sm md:text-base max-w-xl mx-auto mb-8 leading-relaxed" style="color:rgba(255,255,255,.85);">
                    The platform records the report from submission up to inspection, approval, receiving, liquidation, and inventory update.
                </p>
                <a href="{{ route('reporter.helpdesk') }}" target="_blank" rel="noopener noreferrer" class="btn-banner inline-flex text-sm no-underline items-center gap-2">
                    <i data-lucide="life-buoy" class="w-4 h-4"></i>
                    Campus Helpdesk
                </a>
            </div>

            <div class="text-center max-w-2xl mx-auto mb-14 reveal features-head">
                <h2 class="text-3xl md:text-[2.4rem] font-extrabold mb-4" style="color:var(--ink);">
                    The system records each step in one platform.
                </h2>
                <p class="text-sm md:text-base leading-relaxed" style="color:var(--muted);">
                    Reports, maintenance updates, urgent purchaser requests, QR edits, and inventory records stay in the same workflow.
                </p>
            </div>

            <div class="grid md:grid-cols-3 gap-6 mb-12">
                @foreach ([
                    ['icon' => 'package', 'title' => 'Procurement and Inventory Recording', 'copy' => 'If inspection shows the item needs replacement, the request is forwarded to the purchaser and later recorded back into inventory after completion.'],
                    ['icon' => 'smartphone', 'title' => 'Digital Report Submission', 'copy' => 'Teachers and reporters can submit concerns online with details and photos instead of verbally reporting in the maintenance office.'],
                    ['icon' => 'qr-code', 'title' => 'QR Equipment Updating', 'copy' => 'Audio visual equipment and computer sets can be checked through QR so maintenance personnel can edit details and update status directly in the system.'],
                ] as $i => $card)
                    <article class="feature-card p-8 reveal-scale" style="transition-delay: {{ $i * 0.1 }}s;">
                        <i data-lucide="{{ $card['icon'] }}" class="feature-icon w-7 h-7"></i>
                        <h3 class="font-bold text-lg mb-3" style="color:#1e1b4b;">{{ $card['title'] }}</h3>
                        <p class="text-sm leading-relaxed mb-6" style="color:var(--muted);">{{ $card['copy'] }}</p>
                        <!--<button type="button" onclick="openReportModal()" class="feature-link inline-flex items-center gap-1.5">
                            View Flow
                            <i data-lucide="arrow-right" class="w-4 h-4"></i>
                        </button>-->
                    </article>
                @endforeach
            </div>
        </div>
    </section>

    <!-- FOOTER -->
    <footer class="site-footer">
        <div class="max-w-[1180px] mx-auto px-5 lg:px-6 py-10 flex flex-col lg:flex-row items-center justify-between gap-6">
            <div class="flex items-center gap-2">
                <div class="w-12 h-12 overflow-hidden flex-shrink-0">
                    <img src="{{ asset('image/paayo_logo_original.png') }}"
                         alt="PaAyo"
                         class="w-full h-full object-cover"
                         style="object-position: 22% 50%; transform: scale(1.7); transform-origin: 22% 50%;">
                </div>
                <div>
                    <div class="font-extrabold tracking-[0.08em] text-[.95rem]" style="color:var(--ink);">PAAYO</div>
                    <div class="text-[.7rem]" style="color:#6b7280;">Procurement &amp; Maintenance System</div>
                </div>
            </div>

            <p class="text-[.8rem] text-center" style="color:#6b7280;">
                © 1997 STI College Ormoc. All rights reserved.
            </p>

            <p class="text-[.8rem] text-center" style="color:#6b7280;">
                Empowering institutions through technology.
            </p>
        </div>
    </footer>


    <!-- MODALS -->
    @guest
    <div id="loginChooserModal"
         class="hidden fixed inset-0 z-50 flex items-start justify-center px-4 pt-6 sm:pt-10 bg-[#0b1220]/70 p-4">
        <div class="modal-animation modal-panel w-full max-w-[400px] rounded-lg p-6 md:p-7 relative">
            <button type="button" onclick="closeLoginChooser()" class="modal-close" aria-label="Close">
                <i data-lucide="x" class="w-4 h-4"></i>
            </button>

            <h2 class="login-title mb-5 pr-8 leading-snug">Log in</h2>
            <!--<p class="login-subtitle mb-4">
                Use your STI Office 365 account (email, password, and MFA). You’ll open your primary role first; use the portal switcher for any extra roles.
            </p>-->

            <a href="{{ route('auth.microsoft.redirect') }}" class="login-microsoft" style="margin-bottom:0;" id="msLoginPrimary">
                <img src="https://upload.wikimedia.org/wikipedia/commons/4/44/Microsoft_logo.svg" class="w-4 h-4" alt="Microsoft">
                Log in with Office 365
            </a>
        </div>
    </div>

    {{-- Post-PIN Employee Portal Chooser (parity with PaAyo_mobile EmployeePortalScreen) --}}
    <div id="employeePortalModal"
         data-no-backdrop-close
         class="hidden fixed inset-0 z-50 flex items-center justify-center bg-[#0b1220]/70 p-4 overscroll-none"
         style="background: rgba(11, 18, 32, 0.7);"
         role="dialog"
         aria-modal="true"
         aria-labelledby="employeePortalTitle">
        <div class="modal-animation relative w-full max-w-[460px] overflow-hidden rounded-2xl bg-white p-6 shadow-[0_24px_80px_rgba(15,23,42,0.28)] sm:p-7">
            <div class="flex items-center justify-between gap-3">
                <span class="inline-flex items-center rounded-full bg-[#fff200] px-3 py-1 text-[10px] font-extrabold uppercase tracking-[0.12em] text-slate-950 shadow-sm">
                    Employee Portal
                </span>
                <button type="button"
                        onclick="signOutEmployeePortal()"
                        class="inline-flex items-center gap-1.5 rounded-xl border border-slate-200 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 transition hover:bg-slate-50 hover:text-slate-950">
                    <i data-lucide="log-out" class="h-3.5 w-3.5 text-slate-500"></i>
                    <span>Sign out</span>
                </button>
            </div>

            <h2 id="employeePortalTitle" class="mt-4 text-xl font-extrabold tracking-tight text-slate-950 sm:text-2xl">
                What would you like to do?
            </h2>

            {{-- Verified identity card --}}
            <div class="mt-4 flex items-center justify-between gap-3 rounded-2xl border border-slate-200/80 bg-slate-50/90 px-4 py-3.5">
                <div class="flex min-w-0 items-center gap-3">
                    <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-[#0025cc] text-white shadow-sm">
                        <i data-lucide="shield-check" class="h-5 w-5"></i>
                    </span>
                    <div class="min-w-0">
                        <p id="employeePortalName" class="truncate text-sm font-bold text-slate-950">Verified Employee</p>
                        <p id="employeePortalId" class="truncate text-xs font-medium text-slate-500">ID · —</p>
                    </div>
                </div>
                <span class="shrink-0 rounded-full border border-emerald-200 bg-emerald-50 px-2.5 py-0.5 text-[11px] font-bold text-emerald-700">
                    Verified
                </span>
            </div>

            <p class="mt-5 text-xs font-semibold text-slate-500">Choose an option</p>

            <div class="mt-2.5 space-y-3">
                <button type="button"
                        onclick="choosePortalAction('report')"
                        class="group flex w-full items-center gap-4 rounded-2xl border border-slate-200/90 bg-white p-4 text-left shadow-sm transition hover:border-[#0025cc]/40 hover:bg-blue-50/30">
                    <span class="flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl bg-[#0025cc] text-white shadow-sm">
                        <i data-lucide="file-warning" class="h-5 w-5"></i>
                    </span>
                    <span class="min-w-0 flex-1">
                        <span class="block text-[10px] font-extrabold uppercase tracking-[0.12em] text-[#0025cc]">Report</span>
                        <span class="mt-0.5 block text-[15px] font-extrabold tracking-tight text-slate-950">Report Equipment Problem</span>
                        <span class="mt-0.5 block text-xs leading-relaxed text-slate-500">Report broken classroom gear, scan QR tags, or pick from your held equipment.</span>
                    </span>
                    <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-xl bg-slate-100 text-slate-500 transition group-hover:bg-[#0025cc] group-hover:text-white">
                        <i data-lucide="chevron-right" class="h-4 w-4"></i>
                    </span>
                </button>

                <button type="button"
                        onclick="choosePortalAction('borrow')"
                        class="group flex w-full items-center gap-4 rounded-2xl border border-slate-200/90 bg-white p-4 text-left shadow-sm transition hover:border-emerald-600/40 hover:bg-emerald-50/30">
                    <span class="flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl bg-emerald-700 text-white shadow-sm">
                        <i data-lucide="handshake" class="h-5 w-5"></i>
                    </span>
                    <span class="min-w-0 flex-1">
                        <span class="block text-[10px] font-extrabold uppercase tracking-[0.12em] text-emerald-700">Borrow</span>
                        <span class="mt-0.5 block text-[15px] font-extrabold tracking-tight text-slate-950">Borrow Equipment</span>
                        <span class="mt-0.5 block text-xs leading-relaxed text-slate-500">Browse available campus equipment, schedule a borrow request, or check your slips.</span>
                    </span>
                    <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-xl bg-slate-100 text-slate-500 transition group-hover:bg-emerald-700 group-hover:text-white">
                        <i data-lucide="chevron-right" class="h-4 w-4"></i>
                    </span>
                </button>
            </div>

            <div class="mt-4 flex items-start gap-2.5 rounded-xl bg-slate-50 px-3.5 py-2.5 text-[11px] leading-relaxed text-slate-500 ring-1 ring-slate-200/70">
                <i data-lucide="info" class="mt-0.5 h-3.5 w-3.5 shrink-0 text-slate-400"></i>
                <span>You can switch between Reporting and Borrowing without re-entering your PIN. Your session ends once you submit or sign out.</span>
            </div>
        </div>
    </div>
    @endguest

    <div id="reportModal"
         data-no-backdrop-close
         class="hidden fixed inset-0 z-50 flex items-center justify-center bg-[#0b1220]/70 overscroll-none"
         style="background: rgba(11, 18, 32, 0.7);">
        <div class="report-modal-wrap w-full max-w-[1080px] relative modal-animation min-h-0">
            @include('reporter.partials.report-form')
        </div>
    </div>

    @include('landing.partials.teacher-borrow-modal')

    <div
        id="reportIdleWarningModal"
        class="fixed inset-0 z-[60] hidden items-center justify-center bg-[#0b1220]/75 p-4 backdrop-blur-[2px]"
        role="dialog"
        aria-modal="true"
        aria-labelledby="reportIdleWarningTitle"
    >
        <div class="w-full max-w-md overflow-hidden rounded-2xl border border-slate-200/80 bg-white shadow-[0_24px_80px_rgba(15,23,42,0.25)]">
            <div class="border-b border-slate-100 px-6 py-5">
                <p class="text-[11px] font-semibold uppercase tracking-[0.16em] text-slate-400">
                    Report security
                </p>
                <h2
                    id="reportIdleWarningTitle"
                    class="mt-1 text-xl font-semibold tracking-tight text-slate-950"
                >
                    Still there?
                </h2>
                <p class="mt-1 text-sm text-slate-500">
                    No activity detected for 15 minutes. This report form will close in
                    <span id="reportIdleCountdown" class="font-semibold text-slate-900">60</span>
                    seconds to protect the shared terminal.
                </p>
            </div>
            <div class="flex flex-wrap items-center justify-end gap-2 bg-slate-50/60 px-6 py-4">
                <button
                    type="button"
                    id="reportIdleCloseNow"
                    class="rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-sm font-medium text-slate-600 transition hover:bg-slate-50 hover:text-slate-900"
                >
                    Close now
                </button>
                <button
                    type="button"
                    id="reportIdleStay"
                    class="rounded-xl bg-[#0025cc] px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-[#001fad]"
                >
                    Keep reporting
                </button>
            </div>
        </div>
    </div>


    <script>
        lucide.createIcons();

        (function () {
            const carousel = document.querySelector('.month-carousel');
            if (!carousel) return;

            const currentMonth = carousel.querySelector('.month-item.is-current');
            if (currentMonth) {
                const offset = currentMonth.offsetLeft - (carousel.clientWidth / 2) + (currentMonth.offsetWidth / 2);
                carousel.scrollLeft = Math.max(0, offset);
            }

            let isDragging = false;
            let startX = 0;
            let startScroll = 0;

            carousel.addEventListener('pointerdown', function (event) {
                isDragging = true;
                startX = event.clientX;
                startScroll = carousel.scrollLeft;
                carousel.classList.add('is-dragging');
                carousel.setPointerCapture(event.pointerId);
            });

            carousel.addEventListener('pointermove', function (event) {
                if (!isDragging) return;
                carousel.scrollLeft = startScroll - (event.clientX - startX);
            });

            const stopDrag = function () {
                isDragging = false;
                carousel.classList.remove('is-dragging');
            };

            carousel.addEventListener('pointerup', stopDrag);
            carousel.addEventListener('pointercancel', stopDrag);

            carousel.addEventListener('wheel', function (event) {
                if (Math.abs(event.deltaY) < Math.abs(event.deltaX)) return;
                event.preventDefault();
                carousel.scrollLeft += event.deltaY;
            }, { passive: false });
        })();

        /* ── Scroll-progress bar ── */
        const scrollProgress = document.getElementById('scroll-progress');
        const updateProgress = () => {
            if (!scrollProgress) return;
            const scrollTop = window.scrollY;
            const docHeight = document.documentElement.scrollHeight - window.innerHeight;
            scrollProgress.style.width = (docHeight > 0 ? (scrollTop / docHeight) * 100 : 0) + '%';
        };
        window.addEventListener('scroll', updateProgress, { passive: true });

        /* ── Navbar scroll style ── */
        const navbar = document.getElementById('navbar');
        window.addEventListener('scroll', () => {
            navbar.classList.toggle('nav-scrolled', window.scrollY > 20);
        }, { passive: true });

        /* ── Mobile navigation ── */
        const mobileMenuBtn = document.getElementById('mobileMenuBtn');
        const mobileNavPanel = document.getElementById('mobileNavPanel');
        const mobileMenuIcon = document.getElementById('mobileMenuIcon');

        function closeMobileNav() {
            if (!mobileNavPanel || !mobileMenuBtn) return;
            mobileNavPanel.classList.remove('is-open');
            mobileNavPanel.setAttribute('aria-hidden', 'true');
            mobileMenuBtn.setAttribute('aria-expanded', 'false');
            document.body.classList.remove('mobile-nav-open');
            if (mobileMenuIcon) mobileMenuIcon.setAttribute('data-lucide', 'menu');
            lucide.createIcons();
        }

        function openMobileNav() {
            if (!mobileNavPanel || !mobileMenuBtn) return;
            mobileNavPanel.classList.add('is-open');
            mobileNavPanel.setAttribute('aria-hidden', 'false');
            mobileMenuBtn.setAttribute('aria-expanded', 'true');
            document.body.classList.add('mobile-nav-open');
            if (mobileMenuIcon) mobileMenuIcon.setAttribute('data-lucide', 'x');
            lucide.createIcons();
        }

        if (mobileMenuBtn && mobileNavPanel) {
            mobileMenuBtn.addEventListener('click', () => {
                if (mobileNavPanel.classList.contains('is-open')) closeMobileNav();
                else openMobileNav();
            });

            mobileNavPanel.querySelectorAll('[data-mobile-nav]').forEach((link) => {
                link.addEventListener('click', closeMobileNav);
            });

            window.addEventListener('resize', () => {
                if (window.innerWidth >= 1024) closeMobileNav();
            }, { passive: true });
        }

        /* ── Universal reveal observer ── */
        const allReveal = document.querySelectorAll('.reveal, .reveal-left, .reveal-right, .reveal-scale');
        const revealObserver = new IntersectionObserver((entries) => {
            entries.forEach((e) => {
                if (e.isIntersecting) {
                    e.target.classList.add('visible');
                    revealObserver.unobserve(e.target);
                }
            });
        }, { threshold: 0.10, rootMargin: '0px 0px -40px 0px' });
        allReveal.forEach((el) => revealObserver.observe(el));

        /* ── Auto-stagger children of [data-stagger] ── */
        document.querySelectorAll('[data-stagger]').forEach((parent) => {
            const base = parseFloat(parent.dataset.stagger) || 0.08;
            Array.from(parent.children).forEach((child, i) => {
                child.style.setProperty('--delay', (i * base) + 's');
                child.classList.add('stagger');
            });
        });

        /* ── Animated number counters ── */
        const counters = document.querySelectorAll('[data-count]');
        const countObserver = new IntersectionObserver((entries) => {
            entries.forEach((e) => {
                if (!e.isIntersecting) return;
                countObserver.unobserve(e.target);
                const target = parseFloat(e.target.dataset.count);
                const suffix = e.target.dataset.suffix || '';
                const decimals = (String(target).split('.')[1] || '').length;
                const duration = 1400;
                const start = performance.now();
                const animate = (now) => {
                    const progress = Math.min((now - start) / duration, 1);
                    const eased = 1 - Math.pow(1 - progress, 3);
                    e.target.textContent = (target * eased).toFixed(decimals) + suffix;
                    if (progress < 1) requestAnimationFrame(animate);
                    else {
                        e.target.textContent = target + suffix;
                        e.target.classList.add('counter-pop');
                    }
                };
                requestAnimationFrame(animate);
            });
        }, { threshold: 0.5 });
        counters.forEach((c) => countObserver.observe(c));

        /* ── Hero floating particles ── */
        (function () {
            const hero = document.getElementById('top');
            if (!hero) return;
            const colors = ['#c8d9ff','#dde8ff','#fff200','#e0eaff'];
            for (let i = 0; i < 18; i++) {
                const p = document.createElement('span');
                p.className = 'hero-particle';
                const size = 4 + Math.random() * 8;
                p.style.cssText = [
                    'width:' + size + 'px',
                    'height:' + size + 'px',
                    'left:' + (5 + Math.random() * 55) + '%',
                    'top:' + (20 + Math.random() * 65) + '%',
                    'background:' + colors[Math.floor(Math.random() * colors.length)],
                    'animation-duration:' + (4 + Math.random() * 7) + 's',
                    'animation-delay:' + (Math.random() * 6) + 's',
                ].join(';');
                hero.appendChild(p);
            }
        })();

        /* ── Subtle parallax on hero collage (desktop only) ── */
        (function () {
            if (window.innerWidth < 768) return;
            const floaters = document.querySelectorAll('.float-a, .float-b, .float-c');
            window.addEventListener('scroll', () => {
                const y = window.scrollY;
                floaters.forEach((el, i) => {
                    const depth = (i % 3 === 0) ? 0.06 : (i % 3 === 1 ? 0.04 : 0.08);
                    el.style.transform = 'translateY(' + (-y * depth) + 'px)';
                });
            }, { passive: true });
        })();

        /* ── Tilt on feature cards (desktop only) ── */
        if (window.matchMedia('(pointer:fine)').matches) {
            document.querySelectorAll('.feature-card, .stat-bento, .bento-feature').forEach((card) => {
                card.addEventListener('mousemove', (e) => {
                    const rect = card.getBoundingClientRect();
                    const cx = rect.left + rect.width / 2;
                    const cy = rect.top + rect.height / 2;
                    const rx = ((e.clientY - cy) / rect.height) * 8;
                    const ry = -((e.clientX - cx) / rect.width) * 8;
                    card.style.transform = 'translateY(-6px) rotateX(' + rx + 'deg) rotateY(' + ry + 'deg)';
                    card.style.transition = 'transform .05s ease';
                });
                card.addEventListener('mouseleave', () => {
                    card.style.transform = '';
                    card.style.transition = 'transform .55s cubic-bezier(.22,1,.36,1), box-shadow .55s ease';
                });
            });
        }

        const loginChooserModal = document.getElementById('loginChooserModal');
        const employeePortalModal = document.getElementById('employeePortalModal');
        const reportModal = document.getElementById('reportModal');
        const teacherBorrowModal = document.getElementById('teacherBorrowModal');

        function closeAllModals(exceptModal) {
            if (loginChooserModal && loginChooserModal !== exceptModal) {
                loginChooserModal.classList.add('hidden');
            }
            if (employeePortalModal && employeePortalModal !== exceptModal) {
                employeePortalModal.classList.add('hidden');
            }
            if (
                teacherBorrowModal
                && teacherBorrowModal !== exceptModal
                && !teacherBorrowModal.classList.contains('hidden')
            ) {
                if (typeof window.closeTeacherBorrowModal === 'function') {
                    window.closeTeacherBorrowModal({ keepSession: true });
                } else {
                    teacherBorrowModal.classList.add('hidden');
                }
            }
            if (reportModal && reportModal !== exceptModal) {
                if (!reportModal.classList.contains('hidden')) {
                    // Hide only — do not end PIN session when handing off to Borrow.
                    if (typeof window.stopReportModalIdleWatch === 'function') {
                        window.stopReportModalIdleWatch();
                    }
                    reportModal.classList.add('hidden');
                    reportModal.classList.remove('is-expanded');
                    syncReportModalExpandUi();
                } else {
                    reportModal.classList.remove('is-expanded');
                    syncReportModalExpandUi();
                }
            }
        }

        function showModal(modal) {
            if (!modal) return;
            closeAllModals(modal);
            if (typeof closeMobileNav === 'function') closeMobileNav();
            if (typeof closeFaqChat === 'function') closeFaqChat();
            modal.classList.remove('hidden');
            document.body.classList.add('overflow-hidden', 'modal-open');
            document.documentElement.classList.add('overflow-hidden');
        }

        function hideModal(modal) {
            if (!modal) return;
            modal.classList.add('hidden');
            const otherOpen = [loginChooserModal, employeePortalModal, reportModal, teacherBorrowModal].some(function (el) {
                return el && el !== modal && !el.classList.contains('hidden');
            });
            if (!otherOpen) {
                document.body.classList.remove('overflow-hidden', 'modal-open');
                document.documentElement.classList.remove('overflow-hidden');
            }
        }

        window.showModal = showModal;
        window.hideModal = hideModal;

        function syncReportModalExpandUi() {
            if (!reportModal) return;
            const expanded = reportModal.classList.contains('is-expanded');
            const icon = document.getElementById('reportModalExpandIcon');
            const btn = document.getElementById('reportModalExpandBtn');
            if (icon) {
                icon.setAttribute('data-lucide', expanded ? 'minimize-2' : 'maximize-2');
            }
            if (btn) {
                const label = expanded ? 'Exit full screen' : 'Full screen';
                btn.setAttribute('title', label);
                btn.setAttribute('aria-label', label);
                btn.setAttribute('aria-pressed', expanded ? 'true' : 'false');
            }
            if (window.lucide && typeof window.lucide.createIcons === 'function') {
                window.lucide.createIcons();
            }
        }

        window.toggleReportModalExpand = function () {
            if (!reportModal) return;
            if (window.matchMedia('(max-width: 767px)').matches) return;
            reportModal.classList.toggle('is-expanded');
            syncReportModalExpandUi();
        };

        window.__verifiedPortalReporter = null;

        function openLoginModal() { showModal(loginChooserModal); }
        function openEmployeePortalGate() {
            openReportModal({ forPortal: true });
        }
        window.openEmployeePortalGate = openEmployeePortalGate;
        function openRequestChooser() { openEmployeePortalGate(); }
        function closeRequestChooser() { hideModal(employeePortalModal); }
        window.openRequestChooser = openRequestChooser;
        window.closeRequestChooser = closeRequestChooser;

        function openEmployeePortalChooser(payload) {
            if (payload && typeof payload === 'object') {
                const prev = window.__verifiedPortalReporter || {};
                window.__verifiedPortalReporter = {
                    reporter_employee_id: payload.reporter_employee_id || payload.employee_id || prev.reporter_employee_id || '',
                    reporter_full_name: payload.reporter_full_name || payload.name || prev.reporter_full_name || '',
                };
            }
            const info = window.__verifiedPortalReporter || {};
            const nameEl = document.getElementById('employeePortalName');
            const idEl = document.getElementById('employeePortalId');
            if (nameEl) nameEl.textContent = info.reporter_full_name || 'Verified Employee';
            if (idEl) idEl.textContent = info.reporter_employee_id ? ('ID · ' + info.reporter_employee_id) : 'Verified with PIN';

            if (teacherBorrowModal && !teacherBorrowModal.classList.contains('hidden')) {
                if (typeof window.closeTeacherBorrowModal === 'function') {
                    window.closeTeacherBorrowModal({ keepSession: true });
                } else {
                    hideModal(teacherBorrowModal);
                }
            }
            if (reportModal) {
                reportModal.classList.remove('is-expanded');
                hideModal(reportModal);
            }
            if (typeof window.reporterGateResetSilent === 'function') {
                window.reporterGateResetSilent();
            }
            showModal(employeePortalModal);
            if (window.lucide && typeof window.lucide.createIcons === 'function') {
                window.lucide.createIcons();
            }
            if (typeof window.startReportModalIdleWatch === 'function') {
                window.startReportModalIdleWatch();
            }
        }
        window.openEmployeePortalChooser = openEmployeePortalChooser;

        function choosePortalAction(action) {
            const info = window.__verifiedPortalReporter || {};
            const empId = String(info.reporter_employee_id || '').trim();
            hideModal(employeePortalModal);
            if (action === 'borrow') {
                if (typeof window.onTeacherBorrowVerified === 'function') {
                    window.onTeacherBorrowVerified(info);
                }
                return;
            }
            if (typeof window.openReportFormVerified === 'function') {
                window.openReportFormVerified(empId);
            }
        }
        window.choosePortalAction = choosePortalAction;

        function signOutEmployeePortal() {
            window.__verifiedPortalReporter = null;
            if (typeof window.stopReportModalIdleWatch === 'function') {
                window.stopReportModalIdleWatch();
            }
            const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content')
                || document.querySelector('input[name="_token"]')?.value
                || '';
            fetch('/reporter/exit', {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': csrfToken,
                },
                credentials: 'same-origin',
                body: '{}',
            }).catch(() => {});
            hideModal(employeePortalModal);
        }
        window.signOutEmployeePortal = signOutEmployeePortal;

        function openLoginChooser() { showModal(loginChooserModal); }
        function closeLoginChooser() { hideModal(loginChooserModal); }
        function openBorrowModal() {
            openReportModal({ forBorrow: true });
        }
        window.openBorrowModal = openBorrowModal;
        function openReportModal(options) {
            options = options || {};
            if (!options.resume) {
                window.__pinGateIntent = options.forPortal
                    ? 'portal'
                    : (options.forBorrow ? 'borrow' : 'report');
            }
            if (reportModal) reportModal.classList.remove('is-expanded');
            // Make Report → always phase 1. Refresh resume passes { resume: true }.
            if (!options.resume && typeof window.reporterGateReset === 'function') {
                window.reporterGateReset();
            }
            showModal(reportModal);
            syncReportModalExpandUi();
            if (typeof window.startReportModalIdleWatch === 'function') {
                window.startReportModalIdleWatch();
            }
        }
        window.openReportModal = openReportModal;
        function closeReportModal() {
            window.__pinGateIntent = 'report';
            if (typeof window.clearReportPhase2Mark === 'function') {
                window.clearReportPhase2Mark();
            } else if (typeof window.clearReportDraft === 'function') {
                window.clearReportDraft();
            }
            if (typeof window.stopReportModalIdleWatch === 'function') {
                window.stopReportModalIdleWatch();
            }
            if (typeof window.reporterGateReset === 'function') {
                window.reporterGateReset();
            }
            if (reportModal) reportModal.classList.remove('is-expanded');
            hideModal(reportModal);
            syncReportModalExpandUi();
        }

        (function setupReportModalIdleWatch() {
            const IDLE_MS = 15 * 60 * 1000;
            const WARN_MS = 60 * 1000;
            const ACTIVITY_EVENTS = [
                'mousemove',
                'mousedown',
                'keydown',
                'scroll',
                'touchstart',
                'click',
                'wheel',
            ];

            const idleModal = document.getElementById('reportIdleWarningModal');
            const countdownEl = document.getElementById('reportIdleCountdown');
            const stayBtn = document.getElementById('reportIdleStay');
            const closeNowBtn = document.getElementById('reportIdleCloseNow');

            if (!reportModal || !idleModal || !countdownEl || !stayBtn || !closeNowBtn) {
                return;
            }

            let idleTimer = null;
            let warnTimer = null;
            let countdownTimer = null;
            let secondsLeft = 60;
            let warningActive = false;
            let watching = false;

            function clearWarnTimers() {
                if (warnTimer) {
                    clearTimeout(warnTimer);
                    warnTimer = null;
                }
                if (countdownTimer) {
                    clearInterval(countdownTimer);
                    countdownTimer = null;
                }
            }

            function hideWarning() {
                warningActive = false;
                clearWarnTimers();
                idleModal.classList.add('hidden');
                idleModal.classList.remove('flex');
            }

            function forceCloseReport() {
                hideWarning();
                if (employeePortalModal && !employeePortalModal.classList.contains('hidden')) {
                    signOutEmployeePortal();
                }
                if (teacherBorrowModal && !teacherBorrowModal.classList.contains('hidden') && typeof window.closeTeacherBorrowModal === 'function') {
                    window.closeTeacherBorrowModal();
                }
                closeReportModal();
            }

            function showWarning() {
                if (warningActive || !watching) {
                    return;
                }

                warningActive = true;
                secondsLeft = 60;
                countdownEl.textContent = String(secondsLeft);
                idleModal.classList.remove('hidden');
                idleModal.classList.add('flex');

                countdownTimer = setInterval(function () {
                    secondsLeft -= 1;
                    countdownEl.textContent = String(Math.max(secondsLeft, 0));
                    if (secondsLeft <= 0) {
                        clearWarnTimers();
                        forceCloseReport();
                    }
                }, 1000);

                warnTimer = setTimeout(forceCloseReport, WARN_MS);
            }

            function resetIdleTimer() {
                if (!watching || warningActive) {
                    return;
                }

                if (idleTimer) {
                    clearTimeout(idleTimer);
                }

                idleTimer = setTimeout(showWarning, IDLE_MS);
            }

            function onActivity() {
                if (!watching || warningActive) {
                    return;
                }
                const anyPortalVisible = (reportModal && !reportModal.classList.contains('hidden'))
                    || (employeePortalModal && !employeePortalModal.classList.contains('hidden'))
                    || (teacherBorrowModal && !teacherBorrowModal.classList.contains('hidden'));
                if (!anyPortalVisible) {
                    return;
                }
                resetIdleTimer();
            }

            ACTIVITY_EVENTS.forEach(function (eventName) {
                document.addEventListener(eventName, onActivity, { passive: true });
            });

            stayBtn.addEventListener('click', function () {
                hideWarning();
                resetIdleTimer();
            });

            closeNowBtn.addEventListener('click', forceCloseReport);

            idleModal.addEventListener('click', function (e) {
                if (e.target === idleModal) {
                    hideWarning();
                    resetIdleTimer();
                }
            });

            document.addEventListener('visibilitychange', function () {
                if (document.visibilityState === 'visible' && watching && !warningActive) {
                    resetIdleTimer();
                }
            });

            window.startReportModalIdleWatch = function () {
                watching = true;
                hideWarning();
                resetIdleTimer();
            };

            window.stopReportModalIdleWatch = function () {
                watching = false;
                if (idleTimer) {
                    clearTimeout(idleTimer);
                    idleTimer = null;
                }
                hideWarning();
            };
        })();

        {{-- Phase 1 only: outside click closes. Phase 2 stays open (data-no-backdrop-close). --}}
        if (reportModal) {
            reportModal.addEventListener('click', function (e) {
                const gate = document.getElementById('reporterGate');
                const reportForm = document.getElementById('reportForm');
                const inPhase1 = !!(gate && !gate.hidden && reportForm && reportForm.hidden);
                if (!inPhase1) return;

                const card = gate.querySelector('.rf-gate-card');
                if (card && card.contains(e.target)) return;

                closeReportModal();
            });
        }

        if (loginChooserModal) {
            loginChooserModal.addEventListener('click', (e) => {
                if (e.target === loginChooserModal) closeLoginChooser();
            });
        }

        document.addEventListener('keydown', function (e) {
            if (e.key !== 'Escape') return;

            if (employeePortalModal && !employeePortalModal.classList.contains('hidden')) {
                return;
            }

            if (reportModal && !reportModal.classList.contains('hidden')) {
                if (typeof requestCloseReportModal === 'function') {
                    requestCloseReportModal();
                } else {
                    closeReportModal();
                }
                return;
            }

            closeAllModals();
            document.body.classList.remove('overflow-hidden', 'modal-open');
            document.documentElement.classList.remove('overflow-hidden');
        });

        function paayoSwal(options) {
            const tone = options.tone || 'success';
            const swalIcon = tone === 'warning' ? 'warning' : (tone === 'error' ? 'error' : (tone === 'info' ? 'info' : 'success'));
            const icons = {
                success: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/></svg>',
                info: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="8" r="4"/><path d="M4 20c1.5-3.2 4.4-5 8-5s6.5 1.8 8 5"/></svg>',
                warning: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M12 8v5"/><circle cx="12" cy="16" r=".8" fill="currentColor"/></svg>',
                error: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="m9 9 6 6M15 9l-6 6"/></svg>',
            };

            return Swal.fire({
                icon: swalIcon,
                iconHtml: icons[tone] || icons.success,
                title: options.title || '',
                text: options.html ? undefined : (options.text || ''),
                html: options.html || undefined,
                showConfirmButton: options.showConfirmButton !== false,
                showCancelButton: !!options.showCancelButton,
                confirmButtonText: options.confirmText || 'OK',
                cancelButtonText: options.cancelText || 'Cancel',
                reverseButtons: !!options.reverseButtons,
                focusCancel: !!options.focusCancel,
                buttonsStyling: false,
                backdrop: 'rgba(15, 23, 42, 0.4)',
                width: 320,
                timer: options.timer,
                timerProgressBar: !!options.timer,
                allowOutsideClick: options.allowOutsideClick !== false,
                showClass: { popup: 'swal2-show paayo-swal-in' },
                customClass: {
                    popup: 'paayo-swal',
                    title: 'paayo-swal-heading',
                    htmlContainer: 'paayo-swal-text',
                    confirmButton: 'paayo-swal-btn',
                    cancelButton: 'paayo-swal-cancel',
                    icon: 'paayo-icon-' + tone,
                    timerProgressBar: 'modern-success-progress',
                },
            });
        }

        const sections = document.querySelectorAll('section[id]');
        const navLinks = document.querySelectorAll('.nav-link, .mobile-nav-link[data-mobile-nav]');
        const prefersReducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

        document.querySelectorAll('a[href^="#"]').forEach((link) => {
            link.addEventListener('click', (event) => {
                const id = link.getAttribute('href');
                if (!id || id === '#') return;
                const target = document.querySelector(id);
                if (!target) return;
                event.preventDefault();
                target.scrollIntoView({
                    behavior: prefersReducedMotion ? 'auto' : 'smooth',
                    block: 'start',
                });
                history.pushState(null, '', id);
            });
        });

        window.addEventListener('scroll', () => {
            let current = '';
            sections.forEach((section) => {
                const top = section.offsetTop - 200;
                if (pageYOffset >= top && pageYOffset < top + section.clientHeight) {
                    current = section.getAttribute('id');
                }
            });
            navLinks.forEach((link) => {
                link.classList.toggle('active', link.getAttribute('href') === '#' + current);
            });
        });
    </script>

    @if(session('error'))
    <script>
    document.addEventListener('DOMContentLoaded', function () {
        paayoSwal({
            title: 'Sign-in failed',
            text: @json(session('error')),
            confirmText: 'OK',
            tone: 'error',
        });
    });
    </script>
    @endif

    @if(session('success'))
    <script>
    document.addEventListener('DOMContentLoaded', function () {
        paayoSwal({
            title: @json(session('success_title', 'Report submitted')),
            text: @json(session('success')),
            confirmText: 'Submit report',
            tone: 'success',
            showConfirmButton: {{ session('open_report') ? 'true' : 'false' }},
            @unless(session('open_report'))
            timer: 3000,
            @endunless
        }).then(function (result) {
            @if(session('open_report'))
            if (result.isConfirmed) {
                openReportModal();
            }
            @endif
        });
    });
    </script>
    @endif


    @include('landing.partials.faq-chatbot', ['showChatFab' => true])

    @include('partials.required-field-marker')

    <script src="{{ asset('js/modal-backdrop-close.js') }}" defer></script>

</body>
</html>

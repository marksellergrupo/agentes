{{--
    Identidade visual de marksellerangola.com aplicada ao painel Filament (modo claro e escuro).
    Títulos: Poppins · Acento: Cormorant Garamond itálico · Texto: Inter
    Laranjas #ff4502 #fe5a03 #fe7803 · Creme #f2f1ec · Tinta #1b120c
--}}
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:ital,wght@1,500;1,600&family=Inter:wght@400;500;600&family=Poppins:wght@400;500;600&display=swap">
<style>
    :root {
        --ms-o1: #ff4502; --ms-o2: #fe5a03; --ms-o3: #fe7803;
        --ms-cream: #f2f1ec; --ms-ink: #1b120c; --ms-ink-2: #241912; --ms-ink-3: #2f221a;
        --ms-grad: linear-gradient(135deg, #ff4502 0%, #fe5a03 52%, #fe7803 100%);
        --ms-head: "Poppins", system-ui, sans-serif;
        --ms-ease: cubic-bezier(.22, 1, .36, 1);
        --ms-r: 28px;
    }

    /* ---------- base ---------- */
    .fi-body { font-family: "Inter", system-ui, sans-serif; background: var(--ms-cream); }
    .dark .fi-body { background: var(--ms-ink); }
    ::selection { background: var(--ms-o2); color: #fff; }

    .fi-header-heading, .fi-section-header-heading, .fi-modal-heading, .fi-simple-header-heading,
    .fi-wi-stats-overview-stat-value, .fi-ta-header-heading, h1, h2, h3 {
        font-family: var(--ms-head); font-weight: 500 !important; letter-spacing: -.03em;
    }
    .fi-header-heading { font-size: clamp(26px, 2.6vw, 36px); }

    /* ---------- barra lateral em tinta, com grelha subtil ---------- */
    .fi-sidebar { background: var(--ms-ink) !important; }
    .fi-sidebar::before {
        content: ""; position: absolute; inset: 0; pointer-events: none;
        background-image: linear-gradient(rgba(255,255,255,.05) 1px, transparent 1px), linear-gradient(90deg, rgba(255,255,255,.05) 1px, transparent 1px);
        background-size: 44px 44px;
        -webkit-mask-image: radial-gradient(ellipse at 20% 0%, #000, transparent 55%); mask-image: radial-gradient(ellipse at 20% 0%, #000, transparent 55%);
    }
    .fi-sidebar > * { position: relative; }
    .fi-sidebar-header { background: transparent !important; box-shadow: none !important; border: 0 !important; }
    /* a barra lateral é escura nos dois modos: usar sempre o logótipo com texto claro */
    .fi-sidebar .fi-logo-light { display: none !important; }
    .fi-sidebar .fi-logo-dark { display: flex !important; }
    .fi-sidebar .fi-sidebar-item-btn { border-radius: 999px; font-family: var(--ms-head); font-weight: 500; transition: background .3s, color .3s; }
    .fi-sidebar .fi-sidebar-item-btn,
    .fi-sidebar .fi-sidebar-item-btn .fi-icon,
    .fi-sidebar .fi-sidebar-item-label { color: #e9e4df !important; }
    .fi-sidebar .fi-sidebar-item-btn:hover { background: rgba(255,255,255,.07) !important; }
    .fi-sidebar .fi-sidebar-item.fi-active > .fi-sidebar-item-btn { background: var(--ms-grad) !important; box-shadow: 0 10px 26px rgba(254,90,3,.35); }
    .fi-sidebar .fi-sidebar-item.fi-active > .fi-sidebar-item-btn * { color: #fff !important; }
    .fi-sidebar .fi-sidebar-group-label { color: #a39a92 !important; font-family: var(--ms-head); letter-spacing: .18em; text-transform: uppercase; font-size: 11px; }
    .fi-sidebar .fi-badge { border-radius: 999px; }
    .fi-sidebar .fi-icon-btn, .fi-sidebar button .fi-icon { color: #e9e4df; }

    /* ---------- barra de topo em pílula de vidro ---------- */
    .fi-topbar-ctn { padding: 14px 18px 0; background: transparent; }
    .fi-topbar {
        border-radius: 999px !important; border: 1px solid rgba(255,255,255,.9) !important;
        background: rgba(255,255,255,.86) !important; backdrop-filter: blur(20px) saturate(1.5);
        box-shadow: 0 16px 50px rgba(27,18,12,.12) !important;
    }
    .dark .fi-topbar { background: rgba(36,25,18,.82) !important; border-color: rgba(255,255,255,.08) !important; box-shadow: 0 16px 50px rgba(0,0,0,.4) !important; }

    /* ---------- botões em pílula, primário em gradiente laranja ---------- */
    .fi-btn { border-radius: 999px !important; font-family: var(--ms-head); font-weight: 500; padding-inline: 1.1rem; transition: transform .4s var(--ms-ease), box-shadow .4s, background .3s; }
    .fi-btn.fi-color-primary:not(.fi-outlined):not(.fi-link) {
        background: var(--ms-grad) !important; color: #fff !important; box-shadow: 0 12px 30px rgba(254,90,3,.32);
    }
    .fi-btn.fi-color-primary:not(.fi-outlined):not(.fi-link):hover { transform: translateY(-2px); box-shadow: 0 18px 44px rgba(254,90,3,.45); }
    .fi-btn.fi-color-primary:not(.fi-outlined):not(.fi-link) .fi-icon { color: #fff !important; }
    .fi-icon-btn { border-radius: 999px; }

    /* ---------- cartões, secções e tabelas com raio 28px ---------- */
    .fi-section, .fi-ta-ctn, .fi-wi-stats-overview-stat, .fi-fo-repeater-item, .fi-in-repeatable-item {
        border-radius: var(--ms-r) !important;
    }
    .fi-section, .fi-ta-ctn, .fi-wi-stats-overview-stat { box-shadow: 0 16px 50px rgba(27,18,12,.07) !important; }
    .dark .fi-section, .dark .fi-ta-ctn, .dark .fi-wi-stats-overview-stat {
        background: var(--ms-ink-2) !important; box-shadow: 0 16px 50px rgba(0,0,0,.35) !important;
    }
    .fi-section-header-heading { font-size: 1.05rem; }
    .fi-modal-window, .fi-dropdown-panel { border-radius: 24px !important; }
    .dark .fi-modal-window, .dark .fi-dropdown-panel { background: var(--ms-ink-2) !important; }

    /* indicadores: número em gradiente, como as estatísticas do site */
    .fi-wi-stats-overview-stat-value {
        background: var(--ms-grad); -webkit-background-clip: text; background-clip: text; color: transparent !important;
        letter-spacing: -.04em;
    }
    .fi-wi-stats-overview-stat-label { text-transform: uppercase; letter-spacing: .08em; font-size: 11.5px !important; }

    /* campos e separadores */
    .fi-input-wrp { border-radius: 16px !important; }
    .fi-input-wrp:focus-within { box-shadow: 0 0 0 4px rgba(254,90,3,.14) !important; }
    .fi-tabs { border-radius: 999px !important; }
    .fi-tabs-item { border-radius: 999px !important; font-family: var(--ms-head); font-weight: 500; }
    .fi-badge { border-radius: 999px !important; font-family: var(--ms-head); font-weight: 500; }

    /* ---------- página de login: fundo laranja com grelha, como o hero do site ---------- */
    .fi-simple-layout { background: var(--ms-grad) !important; position: relative; overflow: hidden; }
    .fi-simple-layout::before {
        content: ""; position: fixed; inset: 0; pointer-events: none;
        background: radial-gradient(ellipse at 50% 0%, rgba(255,255,255,.28), transparent 55%), radial-gradient(ellipse at 50% 115%, rgba(255,255,255,.34), transparent 55%);
    }
    .fi-simple-layout::after {
        content: ""; position: fixed; left: -5%; right: -5%; bottom: 0; height: 55%; pointer-events: none;
        background-image: linear-gradient(rgba(255,255,255,.12) 1px, transparent 1px), linear-gradient(90deg, rgba(255,255,255,.12) 1px, transparent 1px);
        background-size: 88px 88px; -webkit-mask-image: linear-gradient(0deg, #000, transparent); mask-image: linear-gradient(0deg, #000, transparent);
        transform: perspective(700px) rotateX(58deg); transform-origin: 50% 100%;
    }
    .fi-simple-main { position: relative; z-index: 1; border-radius: var(--ms-r) !important; box-shadow: 0 40px 100px rgba(80,20,0,.35) !important; }
    .dark .fi-simple-main { background: var(--ms-ink-2) !important; }

    /* ---------- portal das empresas: nome da empresa na barra lateral escura ---------- */
    .fi-sidebar .fi-tenant-menu-trigger { color: #f6efe9; border-radius: 16px; }
    .fi-sidebar .fi-tenant-menu-trigger:hover { background: rgba(255,255,255,.07); }
    .fi-sidebar .fi-tenant-menu-trigger-tenant-name { color: #fff !important; font-family: var(--ms-head); font-weight: 500; }
    .fi-sidebar .fi-tenant-menu-trigger-current-tenant-label { color: #a39a92 !important; }
    .fi-sidebar .fi-tenant-menu-trigger .fi-icon { color: #a39a92; }
</style>

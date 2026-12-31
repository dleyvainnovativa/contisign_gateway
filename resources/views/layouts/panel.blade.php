<!DOCTYPE html>
<html lang="es-MX">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'ContiSign Gateway')</title>
    <link rel="stylesheet" href="{{ asset('css/contisign.css') }}">
    {{-- FontAwesome 6 (free). For air-gapped on-prem, self-host and swap this href. --}}
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">

</head>
<body class="@yield('bodyClass', 'admin')">
<div class="shell">
    <aside class="sidebar" id="sidebar">
        <a class="brand" href="{{ auth()->user()?->isStaff() ? route('admin.dashboard') : route('portal.dashboard') }}">
            <span class="mark"><i class="fa-solid fa-power-off"></i></span>
            <span><strong>contisign<span style="color:var(--mint)">.</span></strong><small>Gateway documental</small></span>
        </a>

        @yield('nav')

        <div class="side-bottom">
            <div class="connection">
                <strong><i class="dot"></i>@yield('connection-title', 'Sistema activo')</strong>
                <p>@yield('connection-detail', 'Monitoreo en tiempo real')</p>
            </div>
            <div class="profile">
                <span class="avatar">{{ strtoupper(mb_substr(auth()->user()?->name ?? '?', 0, 2)) }}</span>
                <div style="flex:1">
                    <strong>{{ auth()->user()?->name }}</strong>
                    <small>{{ auth()->user()?->role?->label() }}</small>
                </div>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button class="btn" type="submit" title="Cerrar sesión" style="padding:7px 10px"><i class="fa-solid fa-right-from-bracket"></i></button>
                </form>
            </div>
        </div>
    </aside>
    <div class="overlay" id="overlay"></div>

    <main class="main">
        <header class="topbar">
            <button id="menu" class="mobile-toggle" aria-label="Abrir menú" aria-expanded="false"><i class="fa-solid fa-bars"></i></button>
            <div class="breadcrumbs">
                <span class="crumb-parent">Gateway</span>
                <span class="crumb-parent">/</span>
                <strong>@yield('breadcrumb', 'Panel')</strong>
            </div>
            <div class="topright">
                <span class="date">{{ now()->translatedFormat('d M Y') }}</span>
                <span class="live"><i class="dot"></i>Monitoreo activo</span>
            </div>
        </header>

        <div class="content">
            @if (session('status'))
                <div class="client-banner" role="status">
                    <div class="client-status"><span class="check"><i class="fa-solid fa-check"></i></span><b>{{ session('status') }}</b></div>
                </div>
            @endif
            @if ($errors->any())
                <div class="client-banner" style="background:#f9eae7;border-color:#e7c7c2;color:#a84d43">
                    <div class="client-status"><b>{{ $errors->first() }}</b></div>
                </div>
            @endif

            @yield('content')

            <footer class="footer">
                <span>ContiSign Gateway</span>
                <span>Servidor central · {{ config('app.env') }}</span>
            </footer>
        </div>
    </main>
</div>

<dialog id="confirmDialog">
    <h2 id="confirmTitle">Confirmar</h2>
    <p id="confirmText">¿Deseas continuar?</p>
    <div style="display:flex;gap:8px;justify-content:flex-end">
        <button class="btn" id="confirmCancel">Cancelar</button>
        <button class="btn primary" id="confirmOk">Continuar</button>
    </div>
</dialog>

<script>
    const side = document.getElementById('sidebar'), overlay = document.getElementById('overlay'), toggle = document.getElementById('menu');
    const closeMenu = () => { side.classList.remove('open'); overlay.classList.remove('show'); toggle.setAttribute('aria-expanded', 'false'); };
    toggle?.addEventListener('click', () => { const o = side.classList.toggle('open'); overlay.classList.toggle('show', o); toggle.setAttribute('aria-expanded', String(o)); });
    overlay?.addEventListener('click', closeMenu);

    // Confirm-then-submit for any form with data-confirm.
    const dialog = document.getElementById('confirmDialog');
    let pending = null;
    document.querySelectorAll('form[data-confirm]').forEach(f => f.addEventListener('submit', e => {
        if (f.dataset.confirmed) return;
        e.preventDefault(); pending = f;
        document.getElementById('confirmText').textContent = f.dataset.confirm;
        dialog.showModal();
    }));
    document.getElementById('confirmOk')?.addEventListener('click', () => { dialog.close(); if (pending) { pending.dataset.confirmed = '1'; pending.submit(); } });
    document.getElementById('confirmCancel')?.addEventListener('click', () => { dialog.close(); pending = null; });
</script>
@stack('scripts')
</body>
</html>

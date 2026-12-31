<div>
    <p class="nav-label">Mi espacio</p>
    <nav class="nav">
        <a href="{{ route('portal.dashboard') }}" class="{{ request()->routeIs('portal.dashboard') ? 'active' : '' }}"><span class="ni"><i class="fa-solid fa-gauge-high"></i></span>Resumen</a>
        <a href="{{ route('portal.documents.index') }}" class="{{ request()->routeIs('portal.documents.*') ? 'active' : '' }}"><span class="ni"><i class="fa-solid fa-file-lines"></i></span>Documentos</a>
    </nav>
</div>

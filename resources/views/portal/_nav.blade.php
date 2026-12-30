<div>
    <p class="nav-label">Mi espacio</p>
    <nav class="nav">
        <a href="{{ route('portal.dashboard') }}" class="{{ request()->routeIs('portal.dashboard') ? 'active' : '' }}"><span class="ni">▦</span>Resumen</a>
        <a href="{{ route('portal.documents.index') }}" class="{{ request()->routeIs('portal.documents.*') ? 'active' : '' }}"><span class="ni">▤</span>Documentos</a>
    </nav>
</div>

<div>
    <p class="nav-label">Operación</p>
    <nav class="nav">
        <a href="{{ route('admin.dashboard') }}" class="{{ request()->routeIs('admin.dashboard') ? 'active' : '' }}"><span class="ni">▦</span>Resumen</a>
        <a href="{{ route('admin.documents.index') }}" class="{{ request()->routeIs('admin.documents.*') ? 'active' : '' }}"><span class="ni">▤</span>Documentos</a>
        <a href="{{ route('admin.clients.index') }}" class="{{ request()->routeIs('admin.clients.*') ? 'active' : '' }}"><span class="ni">▣</span>Clientes</a>
        <a href="{{ route('admin.agents.index') }}" class="{{ request()->routeIs('admin.agents.*') ? 'active' : '' }}"><span class="ni">▣</span>Agentes</a>
        <a href="{{ route('admin.control.index') }}" class="{{ request()->routeIs('admin.control.*') ? 'active' : '' }}"><span class="ni">⊘</span>Control de procesos</a>
        <a href="{{ route('admin.audit.index') }}" class="{{ request()->routeIs('admin.audit.*') ? 'active' : '' }}"><span class="ni">☰</span>Auditoría</a>
    </nav>
</div>

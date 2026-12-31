<div>
    <p class="nav-label">Operación</p>
    <nav class="nav">
        <a href="{{ route('admin.dashboard') }}" class="{{ request()->routeIs('admin.dashboard') ? 'active' : '' }}"><span class="ni"><i class="fa-solid fa-gauge-high"></i></span>Resumen</a>
        <a href="{{ route('admin.documents.index') }}" class="{{ request()->routeIs('admin.documents.*') ? 'active' : '' }}"><span class="ni"><i class="fa-solid fa-file-lines"></i></span>Documentos</a>
        <a href="{{ route('admin.clients.index') }}" class="{{ request()->routeIs('admin.clients.*') ? 'active' : '' }}"><span class="ni"><i class="fa-solid fa-building"></i></span>Clientes</a>
        <a href="{{ route('admin.agents.index') }}" class="{{ request()->routeIs('admin.agents.*') ? 'active' : '' }}"><span class="ni"><i class="fa-solid fa-desktop"></i></span>Agentes</a>
        <a href="{{ route('admin.control.index') }}" class="{{ request()->routeIs('admin.control.*') ? 'active' : '' }}"><span class="ni"><i class="fa-solid fa-sliders"></i></span>Control de procesos</a>
        <a href="{{ route('admin.audit.index') }}" class="{{ request()->routeIs('admin.audit.*') ? 'active' : '' }}"><span class="ni"><i class="fa-solid fa-clipboard-list"></i></span>Auditoría</a>
    </nav>
</div>

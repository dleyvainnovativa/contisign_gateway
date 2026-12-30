@extends('layouts.panel')
@section('title', 'Agentes')
@section('bodyClass', 'admin')
@section('breadcrumb', 'Agentes')
@section('nav') @include('admin._nav') @endsection

@section('content')
<section class="card table-card">
    <div class="card-head" style="padding:16px 18px 0">
        <div><h2>Agentes</h2><p>Conectividad, versión y credenciales</p></div>
    </div>
    <div class="table-scroll">
        <table>
            <thead><tr><th>Agente</th><th>Cliente</th><th>Versión</th><th>Última señal</th><th>Pendientes</th><th>Disco</th><th>Estado</th><th></th></tr></thead>
            <tbody>
            @forelse ($agents as $agent)
                <tr>
                    <td>{{ $agent->name }}<span class="row-sub">{{ $agent->hostname ?? \Illuminate\Support\Str::limit($agent->uuid, 13, '') }}</span></td>
                    <td>{{ $agent->client?->name }}</td>
                    <td>{{ $agent->app_version ?? '—' }}</td>
                    <td>{{ $agent->last_heartbeat_at?->diffForHumans() ?? 'sin señal' }}</td>
                    <td>{{ number_format($agent->pending_local_files) }}</td>
                    <td>{{ $agent->available_disk_bytes ? number_format($agent->available_disk_bytes / 1073741824, 1) . ' GB' : '—' }}</td>
                    <td><span class="pill {{ $agent->status->pillClass() }}">{{ $agent->status->label() }}</span></td>
                    <td>
                        <div style="display:flex;gap:6px;justify-content:flex-end">
                            <form method="POST" action="{{ route('admin.agents.toggle', $agent) }}">@csrf<button class="btn">{{ $agent->enabled ? 'Deshabilitar' : 'Habilitar' }}</button></form>
                            <form method="POST" action="{{ route('admin.agents.revoke', $agent) }}" data-confirm="¿Revocar las credenciales de {{ $agent->name }}? El agente dejará de autenticarse.">@csrf<button class="btn danger">Revocar</button></form>
                        </div>
                    </td>
                </tr>
            @empty
                <tr><td colspan="8" style="text-align:center;color:var(--muted)">Sin agentes registrados.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div class="table-foot"><span>{{ $agents->total() }} agente(s)</span><span>{{ $agents->links('vendor.pagination.contisign') }}</span></div>
</section>
@endsection

@extends('layouts.panel')
@section('title', 'Clientes')
@section('bodyClass', 'admin')
@section('breadcrumb', 'Clientes')
@section('nav') @include('admin._nav') @endsection

@section('content')
<section class="card table-card">
    <div class="card-head" style="padding:16px 18px 0">
        <div><h2>Clientes</h2><p>Configuración, límites y agentes</p></div>
    </div>
    <div class="table-scroll">
        <table>
            <thead><tr><th>Cliente</th><th>Plantilla</th><th>Límite /min</th><th>Agentes</th><th>Registrados</th><th>Pendientes</th><th>Estado</th><th></th></tr></thead>
            <tbody>
            @foreach ($clients as $client)
                <tr>
                    <td>{{ $client->name }}<span class="row-sub">{{ $client->slug }}</span></td>
                    <td>{{ $client->settings?->assignedTemplate?->name ?? '—' }}</td>
                    <td>{{ $client->settings?->max_uploads_per_minute ?? '—' }}</td>
                    <td>{{ $client->agents_count }}</td>
                    <td>{{ number_format($client->registered_count) }}</td>
                    <td>{{ number_format($client->pending_count) }}</td>
                    <td>
                        @if (! $client->enabled)
                            <span class="pill red">Deshabilitado</span>
                        @elseif ($client->settings?->processing_paused)
                            <span class="pill amber">Pausado</span>
                        @else
                            <span class="pill green">Activo</span>
                        @endif
                    </td>
                    <td>
                        <div style="display:flex;gap:6px;justify-content:flex-end">
                            <form method="POST" action="{{ route('admin.clients.enroll', $client) }}" data-confirm="¿Generar un código de inscripción para {{ $client->name }}?">@csrf<button class="btn soft">Inscribir agente</button></form>
                            @if ($client->settings?->processing_paused)
                                <form method="POST" action="{{ route('admin.clients.resume', $client) }}">@csrf<button class="btn">Reanudar</button></form>
                            @else
                                <form method="POST" action="{{ route('admin.clients.pause', $client) }}" data-confirm="¿Pausar el procesamiento de {{ $client->name }}?">@csrf<button class="btn danger">Pausar</button></form>
                            @endif
                        </div>
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
    <p class="notice" style="padding:12px 18px">El código de inscripción se muestra una sola vez al generarse. Cópialo e ingrésalo en el instalador del agente.</p>
</section>
@endsection

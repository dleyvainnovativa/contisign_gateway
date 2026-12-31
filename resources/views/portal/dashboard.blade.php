@extends('layouts.panel')
@section('title', 'Portal del cliente')
@section('bodyClass', 'client')
@section('breadcrumb', 'Portal del cliente')
@section('connection-title', 'Conexión activa')
@section('connection-detail', 'Monitoreo en tiempo real')
@section('nav') @include('portal._nav') @endsection

@php
    $eta = $m['etaMinutes'];
    $etaLabel = $eta === null ? '—' : intdiv($eta, 60) . ' h ' . ($eta % 60) . ' min';
    $max = max(1, collect($series)->max('count'));
@endphp

@section('content')
<section>
    <div class="page-head">
        <div><h1>Portal del cliente</h1><p>Consulta el avance y resultado de tus documentos.</p></div>
        <div class="actions"><span class="field">{{ $client->name }}</span></div>
    </div>

    <div class="client-banner">
        <div class="client-status"><span class="check"><i class="fa-solid fa-check"></i></span><b>El registro de documentos está activo.</b></div>
        <span class="subtle">Servicio disponible</span>
    </div>

    <div class="metrics">
        <article class="card metric"><div class="label"><span class="mi"><i class="fa-solid fa-inbox"></i></span>Recibidos</div><div class="number">{{ number_format($m['received']) }}</div><span class="foot">Total recibido por el servidor</span></article>
        <article class="card metric ok"><div class="label"><span class="mi"><i class="fa-solid fa-circle-check"></i></span>Registrados</div><div class="number">{{ number_format($m['registered']) }}</div><span class="foot">Confirmados por ContiSign</span></article>
        <article class="card metric wait"><div class="label"><span class="mi"><i class="fa-solid fa-clock"></i></span>Pendientes</div><div class="number">{{ number_format($m['pending']) }}</div><span class="foot">En cola o enviando</span></article>
        <article class="card metric fail"><div class="label"><span class="mi"><i class="fa-solid fa-triangle-exclamation"></i></span>Con error</div><div class="number">{{ number_format($m['failed'] + $m['requiresReview']) }}</div><span class="foot">Requieren revisión</span></article>
    </div>

    <div class="workspace-grid">
        <article class="card progress-card">
            <div class="card-head"><div><h2>Avance de registro</h2><p>Confirmaciones de ContiSign</p></div><span class="subtle">{{ now()->format('H:i') }}</span></div>
            <div class="bigline"><div class="number">{{ $m['completion'] }}%</div><span class="subtle">completado</span></div>
            <div class="progress-track" role="img" aria-label="{{ $m['completion'] }}% completado"><i class="done" style="width:{{ $m['completion'] }}%"></i><i class="wait" style="flex:1"></i><i class="error"></i></div>
            <div class="progress-info"><span><strong>{{ number_format($m['registered']) }}</strong> de {{ number_format($m['received']) }}</span><span><strong>{{ number_format($m['pending']) }}</strong> pendientes</span></div>
        </article>
        <article class="card pad">
            <div class="card-head"><div><h2>Tiempo estimado</h2><p>Según el ritmo actual</p></div></div>
            <div class="queue-grid">
                <div class="queue-cell"><small>En espera</small><strong>{{ number_format($m['queued']) }}</strong></div>
                <div class="queue-cell"><small>Enviando</small><strong>{{ number_format($m['inFlight']) }}</strong></div>
                <div class="queue-cell"><small>Ritmo</small><strong>{{ $m['speed'] }}<small> / min</small></strong></div>
                <div class="queue-cell"><small>Restante</small><strong style="font-size:17px">{{ $etaLabel }}</strong></div>
            </div>
        </article>
    </div>

    <div class="layout2">
        <article class="card pad">
            <div class="card-head"><div><h2>Registros por hora</h2><p>Últimas 12 horas</p></div></div>
            <div class="chart" role="img" aria-label="Registros por hora">
                <div class="plot" style="grid-column:1/-1">
                    @foreach ($series as $i => $point)
                        <div class="bar-col"><div class="bar {{ $i === count($series) - 1 ? 'current' : '' }}" style="--h:{{ max(4, round($point['count'] / $max * 100)) }}%"></div><span>{{ $point['label'] }}</span></div>
                    @endforeach
                </div>
            </div>
            <div class="chart-legend"><i></i> Registros exitosos <b>pico {{ $max }} / hora</b></div>
        </article>
        <article class="card pad">
            <div class="card-head"><div><h2>Mis equipos</h2><p>Conexión y documentos locales</p></div><span class="subtle">{{ $agents['online'] }} activos</span></div>
            <div class="ops-list">
                @forelse ($agents['list'] as $agent)
                    <div class="agent-row">
                        <span class="ops-icon"><i class="fa-solid fa-desktop"></i></span>
                        <div><strong>{{ $agent->name }}</strong><small>{{ $agent->last_heartbeat_at?->diffForHumans() ?? 'sin señal' }} · {{ number_format($agent->pending_local_files) }} por recibir</small></div>
                        <span class="pill {{ $agent->status->pillClass() }}">{{ $agent->status->label() }}</span>
                    </div>
                @empty
                    <p class="muted" style="font-size:12px">Sin equipos conectados.</p>
                @endforelse
            </div>
            <p class="notice">Los documentos aún no recibidos en los equipos no se incluyen en el total registrado.</p>
        </article>
    </div>

    <section class="card table-card">
        <div class="card-head" style="padding:16px 18px 0"><div><h2>Actividad reciente</h2></div><a class="btn" href="{{ route('portal.documents.index') }}">Ver todos</a></div>
        <div class="table-scroll">
            <table>
                <thead><tr><th>Documento</th><th>Agente</th><th>Hora</th><th>Estado</th><th>Referencia</th></tr></thead>
                <tbody>
                @forelse ($recent as $doc)
                    <tr>
                        <td><div class="filename"><span class="file-ico"><i class="fa-regular fa-file-pdf"></i></span><span>{{ $doc->original_filename }}</span></div></td>
                        <td>{{ $doc->agent?->name ?? '—' }}</td>
                        <td>{{ $doc->created_at->format('H:i:s') }}</td>
                        <td><span class="pill {{ $doc->status->pillClass() }}">{{ $doc->status->label() }}</span></td>
                        <td>{{ $doc->external_document_id ?? ($doc->rejected_reason ?? '—') }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" style="text-align:center;color:var(--muted)">Aún no hay documentos.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </section>
</section>
@endsection

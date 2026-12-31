@extends('layouts.panel')
@section('title', 'Panel de control')
@section('bodyClass', 'admin')
@section('breadcrumb', 'Panel de control')
@section('connection-title', 'Conexión con ContiSign')
@section('connection-detail', $contisign ? 'API operativa' : 'Sin conexión a ContiSign')
@section('nav') @include('admin._nav') @endsection

@php
    $eta = $m['etaMinutes'];
    $etaLabel = $eta === null ? '—' : intdiv($eta, 60) . ' h ' . ($eta % 60) . ' min';
    $max = max(1, collect($series)->max('count'));
@endphp

@section('content')
<section>
    <div class="page-head">
        <div>
            <h1>Panel de control</h1>
            <p>Supervisa el registro documental y la operación de los agentes.</p>
        </div>
        <div class="actions">
            <span class="pill {{ $contisign ? 'green' : 'red' }}">ContiSign {{ $contisign ? 'operativo' : 'sin conexión' }}</span>
            @unless($processing)<span class="pill amber">Procesamiento pausado</span>@endunless
            @unless($reception)<span class="pill amber">Recepción pausada</span>@endunless
        </div>
    </div>

    <div class="metrics">
        <article class="card metric">
            <div class="label"><span class="mi"><i class="fa-solid fa-inbox"></i></span>Documentos recibidos</div>
            <div class="number">{{ number_format($m['received']) }}</div>
            <span class="foot">Total recibido por el servidor</span>
        </article>
        <article class="card metric ok">
            <div class="label"><span class="mi"><i class="fa-solid fa-circle-check"></i></span>Registrados</div>
            <div class="number">{{ number_format($m['registered']) }}</div>
            <span class="foot">Confirmados por ContiSign</span>
        </article>
        <article class="card metric wait">
            <div class="label"><span class="mi"><i class="fa-solid fa-clock"></i></span>Pendientes y en proceso</div>
            <div class="number">{{ number_format($m['pending']) }}</div>
            <span class="foot">En cola o enviando</span>
        </article>
        <article class="card metric fail">
            <div class="label"><span class="mi"><i class="fa-solid fa-triangle-exclamation"></i></span>Con error / revisión</div>
            <div class="number">{{ number_format($m['failed'] + $m['requiresReview']) }}</div>
            <span class="foot">{{ number_format($m['requiresReview']) }} requieren revisión</span>
        </article>
    </div>

    <div class="workspace-grid">
        <article class="card progress-card">
            <div class="card-head">
                <div><h2>Avance de registro</h2><p>Confirmaciones recibidas de ContiSign</p></div>
                <span class="subtle">{{ now()->format('H:i') }}</span>
            </div>
            <div class="bigline"><div class="number">{{ $m['completion'] }}%</div><span class="subtle">completado</span></div>
            <div class="progress-track" role="img" aria-label="{{ $m['completion'] }}% completado">
                <i class="done" style="width:{{ $m['completion'] }}%"></i>
                <i class="wait" style="flex:1"></i>
                <i class="error"></i>
            </div>
            <div class="progress-info">
                <span><strong>{{ number_format($m['registered']) }}</strong> de {{ number_format($m['received']) }} documentos</span>
                <span><strong>{{ number_format($m['pending']) }}</strong> pendientes o en proceso</span>
            </div>
        </article>

        <article class="card pad">
            <div class="card-head">
                <div><h2>Cola de procesamiento</h2><p>Estado actual</p></div>
                <span class="pill {{ $processing ? 'green' : 'amber' }}">{{ $processing ? 'Activa' : 'Pausada' }}</span>
            </div>
            <div class="queue-grid">
                <div class="queue-cell"><small><i class="dot" style="background:#d1a34c"></i>En espera</small><strong>{{ number_format($m['queued']) }}</strong></div>
                <div class="queue-cell"><small><i class="dot" style="background:#5294ad"></i>Enviando</small><strong>{{ number_format($m['inFlight']) }}</strong></div>
                <div class="queue-cell"><small>Ritmo actual</small><strong>{{ $m['speed'] }}<small> / min</small></strong></div>
                <div class="queue-cell"><small>Con error</small><strong>{{ number_format($m['failed']) }}</strong></div>
            </div>
            <div class="queue-foot"><span>Tiempo restante estimado</span><b>{{ $etaLabel }}</b></div>
        </article>
    </div>

    <div class="layout2">
        <article class="card pad">
            <div class="card-head">
                <div><h2>Registros por hora</h2><p>Documentos confirmados · Últimas 12 horas</p></div>
            </div>
            <div class="chart" role="img" aria-label="Registros por hora">
                <div class="plot" style="grid-column:1/-1">
                    @foreach ($series as $i => $point)
                        <div class="bar-col">
                            <div class="bar {{ $i === count($series) - 1 ? 'current' : '' }}" style="--h:{{ max(4, round($point['count'] / $max * 100)) }}%" title="{{ $point['count'] }}"></div>
                            <span>{{ $point['label'] }}</span>
                        </div>
                    @endforeach
                </div>
            </div>
            <div class="chart-legend"><i></i> Registros exitosos <b>pico {{ $max }} / hora</b></div>
        </article>

        <article class="card pad">
            <div class="card-head">
                <div><h2>Agentes conectados</h2><p>Última señal de actividad</p></div>
                <span class="subtle">{{ $agents['online'] }} / {{ $agents['total'] }} en línea</span>
            </div>
            <div class="ops-list">
                @forelse ($agents['list']->take(5) as $agent)
                    <div class="ops-item">
                        <span class="ops-icon"><i class="fa-solid fa-desktop"></i></span>
                        <div>
                            <strong>{{ $agent->name }}</strong>
                            <small>{{ $agent->client?->name }} · {{ $agent->last_heartbeat_at?->diffForHumans() ?? 'sin señal' }}</small>
                        </div>
                        <span class="pill {{ $agent->status->pillClass() }}">{{ $agent->status->label() }}</span>
                    </div>
                @empty
                    <p class="muted" style="font-size:12px">Sin agentes registrados todavía.</p>
                @endforelse
            </div>
        </article>
    </div>

    <section class="card table-card">
        <div class="card-head" style="padding:16px 18px 0">
            <div><h2>Actividad documental</h2><p>Últimos movimientos</p></div>
            <a class="btn" href="{{ route('admin.documents.index') }}">Ver todos</a>
        </div>
        <div class="table-scroll">
            <table>
                <thead><tr><th>Documento</th><th>Cliente</th><th>Agente</th><th>Hora</th><th>Estado</th><th>ContiSign</th></tr></thead>
                <tbody>
                @forelse ($recent as $doc)
                    <tr>
                        <td><div class="filename"><span class="file-ico"><i class="fa-regular fa-file-pdf"></i></span><span>{{ $doc->original_filename }}<span class="row-sub">{{ \Illuminate\Support\Str::limit($doc->uuid, 13, '') }}</span></span></div></td>
                        <td>{{ $doc->client?->name }}</td>
                        <td>{{ $doc->agent?->name ?? '—' }}</td>
                        <td>{{ $doc->created_at->format('H:i:s') }}</td>
                        <td><span class="pill {{ $doc->status->pillClass() }}">{{ $doc->status->label() }}</span></td>
                        <td>{{ $doc->external_document_id ?? ($doc->rejected_reason ?? '—') }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" style="text-align:center;color:var(--muted)">Aún no hay documentos.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </section>
</section>
@endsection

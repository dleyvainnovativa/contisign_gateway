@extends('layouts.panel')
@section('title', 'Documento')
@section('bodyClass', 'admin')
@section('breadcrumb', 'Detalle de documento')
@section('nav') @include('admin._nav') @endsection

@section('content')
<section>
    <div class="page-head">
        <div>
            <h1 style="font-size:24px">{{ $document->original_filename }}</h1>
            <p>{{ $document->uuid }}</p>
        </div>
        <div class="actions">
            <span class="pill {{ $document->status->pillClass() }}">{{ $document->status->label() }}</span>
            @if (in_array($document->status, [\App\Enums\DocumentStatus::Failed, \App\Enums\DocumentStatus::RequiresReview], true))
                <form method="POST" action="{{ route('admin.documents.retry', $document) }}" data-confirm="¿Reintentar este documento?">@csrf<button class="btn soft">Reintentar</button></form>
            @endif
            @if ($document->status->canTransitionTo(\App\Enums\DocumentStatus::Cancelled))
                <form method="POST" action="{{ route('admin.documents.cancel', $document) }}" data-confirm="¿Cancelar este documento?">@csrf<button class="btn danger">Cancelar</button></form>
            @endif
        </div>
    </div>

    <div class="info-grid">
        <article class="card pad">
            <div class="card-head"><div><h2>Información</h2></div></div>
            <div class="settings-grid">
                <div class="setting"><small>Cliente</small><strong>{{ $document->client?->name }}</strong></div>
                <div class="setting"><small>Agente</small><strong>{{ $document->agent?->name ?? '—' }}</strong></div>
                <div class="setting"><small>Plantilla</small><strong>{{ $document->template?->name ?? '—' }}</strong></div>
                <div class="setting"><small>Tamaño</small><strong>{{ number_format($document->file_size / 1024, 0) }} KB</strong></div>
                <div class="setting"><small>Páginas</small><strong>{{ $document->page_count ?? '—' }}</strong></div>
                <div class="setting"><small>Intentos</small><strong>{{ $document->upload_attempts }}</strong></div>
            </div>
            <div class="settings-grid path-settings" style="margin-top:12px">
                <div class="setting"><small>ID ContiSign</small><strong style="font:700 12px DM,sans-serif">{{ $document->external_document_id ?? '—' }}</strong></div>
                <div class="setting"><small>SHA-256</small><strong style="font:700 11px DM,sans-serif;overflow-wrap:anywhere">{{ $document->sha256 }}</strong></div>
            </div>
            @if ($document->last_error_message || $document->rejected_reason)
                <div class="error-item" style="margin-top:12px">
                    <div><strong>{{ $document->last_error_code ?? 'Error' }}</strong><small>{{ $document->rejected_reason ?? $document->last_error_message }}</small></div>
                </div>
            @endif
        </article>

        <article class="card pad">
            <div class="card-head"><div><h2>Intentos de envío</h2></div></div>
            <div class="ops-list">
                @forelse ($document->attempts->sortByDesc('attempt_number') as $a)
                    <div class="ops-item">
                        <span class="ops-icon">#{{ $a->attempt_number }}</span>
                        <div><strong>{{ $a->step ?? 'registro' }}</strong><small>{{ $a->started_at?->format('d M H:i:s') }} · {{ $a->duration_ms }} ms</small></div>
                        <span class="pill {{ $a->outcome === 'success' ? 'green' : ($a->outcome === 'ambiguous' ? 'amber' : 'red') }}">{{ $a->outcome ?? '—' }}</span>
                    </div>
                @empty
                    <p class="muted" style="font-size:12px">Sin intentos de ContiSign todavía.</p>
                @endforelse
            </div>
        </article>
    </div>

    <article class="card pad">
        <div class="card-head"><div><h2>Historial</h2><p>Transiciones de estado</p></div></div>
        <div class="ops-list">
            @foreach ($document->events as $e)
                <div class="ops-item">
                    <span class="ops-icon"><i class="fa-solid fa-arrow-right"></i></span>
                    <div><strong>{{ $e->from_status ? "{$e->from_status} → {$e->to_status}" : $e->to_status }}</strong><small>{{ $e->reason }} · {{ $e->actor }}</small></div>
                    <span class="subtle">{{ $e->created_at?->format('d M H:i:s') }}</span>
                </div>
            @endforeach
        </div>
    </article>
</section>
@endsection

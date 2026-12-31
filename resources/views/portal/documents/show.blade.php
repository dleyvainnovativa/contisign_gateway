@extends('layouts.panel')
@section('title', 'Documento')
@section('bodyClass', 'client')
@section('breadcrumb', 'Detalle de documento')
@section('nav') @include('portal._nav') @endsection

@section('content')
<section>
    <div class="page-head">
        <div><h1 style="font-size:24px">{{ $document->original_filename }}</h1><p>Recibido {{ $document->created_at->format('d M Y H:i') }}</p></div>
        <div class="actions"><span class="pill {{ $document->status->pillClass() }}">{{ $document->status->label() }}</span></div>
    </div>

    <article class="card pad">
        <div class="settings-grid">
            <div class="setting"><small>Agente</small><strong>{{ $document->agent?->name ?? '—' }}</strong></div>
            <div class="setting"><small>Páginas</small><strong>{{ $document->page_count ?? '—' }}</strong></div>
            <div class="setting"><small>Referencia ContiSign</small><strong style="font:700 12px DM,sans-serif">{{ $document->external_document_id ?? '—' }}</strong></div>
        </div>
        @if ($document->rejected_reason)
            <div class="error-item" style="margin-top:12px"><div><strong>Incidencia</strong><small>{{ $document->rejected_reason }}</small></div></div>
        @endif
    </article>

    <article class="card pad">
        <div class="card-head"><div><h2>Historial</h2></div></div>
        <div class="ops-list">
            @foreach ($document->events as $e)
                <div class="ops-item">
                    <span class="ops-icon"><i class="fa-solid fa-arrow-right"></i></span>
                    <div><strong>{{ \App\Enums\DocumentStatus::tryFrom($e->to_status)?->label() ?? $e->to_status }}</strong><small>{{ $e->reason }}</small></div>
                    <span class="subtle">{{ $e->created_at?->format('d M H:i') }}</span>
                </div>
            @endforeach
        </div>
    </article>
</section>
@endsection

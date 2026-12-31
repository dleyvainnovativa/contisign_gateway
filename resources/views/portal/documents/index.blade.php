@extends('layouts.panel')
@section('title', 'Mis documentos')
@section('bodyClass', 'client')
@section('breadcrumb', 'Documentos')
@section('nav') @include('portal._nav') @endsection

@section('content')
<section class="card table-card">
    <div class="card-head" style="padding:16px 18px 0"><div><h2>Mis documentos</h2><p>Avance y resultado</p></div></div>

    <form method="GET" class="mini-filters" style="padding:0 18px 14px">
        <input class="field" type="search" name="q" value="{{ request('q') }}" placeholder="Nombre o referencia ContiSign">
        <select class="field" name="status">
            <option value="">Todos los estados</option>
            @foreach ($statuses as $s)
                <option value="{{ $s->value }}" @selected(request('status') === $s->value)>{{ $s->label() }}</option>
            @endforeach
        </select>
        <button class="btn primary" type="submit">Filtrar</button>
        <a class="btn" href="{{ route('portal.documents.index') }}">Limpiar</a>
    </form>

    <div class="table-scroll">
        <table>
            <thead><tr><th>Documento</th><th>Agente</th><th>Recibido</th><th>Estado</th><th>Referencia / detalle</th><th></th></tr></thead>
            <tbody>
            @forelse ($documents as $doc)
                <tr>
                    <td><div class="filename"><span class="file-ico"><i class="fa-regular fa-file-pdf"></i></span><span>{{ $doc->original_filename }}</span></div></td>
                    <td>{{ $doc->agent?->name ?? '—' }}</td>
                    <td>{{ $doc->created_at->format('d M H:i') }}</td>
                    <td><span class="pill {{ $doc->status->pillClass() }}">{{ $doc->status->label() }}</span></td>
                    <td>{{ $doc->external_document_id ?? ($doc->rejected_reason ?? '—') }}</td>
                    <td><a class="btn" href="{{ route('portal.documents.show', $doc) }}">Ver</a></td>
                </tr>
            @empty
                <tr><td colspan="6" style="text-align:center;color:var(--muted)">Sin resultados.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div class="table-foot"><span>{{ $documents->total() }} documento(s)</span><span>{{ $documents->links('vendor.pagination.contisign') }}</span></div>
</section>
@endsection

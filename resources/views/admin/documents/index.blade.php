@extends('layouts.panel')
@section('title', 'Documentos')
@section('bodyClass', 'admin')
@section('breadcrumb', 'Documentos')
@section('nav') @include('admin._nav') @endsection

@section('content')
<section class="card table-card">
    <div class="card-head" style="padding:16px 18px 0">
        <div><h2>Documentos</h2><p>Búsqueda y seguimiento de registros</p></div>
    </div>

    <form method="GET" class="mini-filters" style="padding:0 18px 14px">
        <input class="field" type="search" name="q" value="{{ request('q') }}" placeholder="Nombre, UUID o ID ContiSign">
        <select class="field" name="status">
            <option value="">Todos los estados</option>
            @foreach ($statuses as $s)
                <option value="{{ $s->value }}" @selected(request('status') === $s->value)>{{ $s->label() }}</option>
            @endforeach
        </select>
        <select class="field" name="client_id">
            <option value="">Todos los clientes</option>
            @foreach ($clients as $c)
                <option value="{{ $c->id }}" @selected(request('client_id') == $c->id)>{{ $c->name }}</option>
            @endforeach
        </select>
        <input class="field" type="date" name="date" value="{{ request('date') }}">
        <button class="btn primary" type="submit">Filtrar</button>
        <a class="btn" href="{{ route('admin.documents.index') }}">Limpiar</a>
    </form>

    <div class="table-scroll">
        <table>
            <thead><tr><th>Documento</th><th>Cliente</th><th>Agente</th><th>Recibido</th><th>Estado</th><th>ContiSign / error</th><th></th></tr></thead>
            <tbody>
            @forelse ($documents as $doc)
                <tr>
                    <td><div class="filename"><span class="file-ico"><i class="fa-regular fa-file-pdf"></i></span><span>{{ $doc->original_filename }}<span class="row-sub">{{ \Illuminate\Support\Str::limit($doc->uuid, 18, '') }}</span></span></div></td>
                    <td>{{ $doc->client?->name }}</td>
                    <td>{{ $doc->agent?->name ?? '—' }}</td>
                    <td>{{ $doc->created_at->format('d M H:i') }}</td>
                    <td><span class="pill {{ $doc->status->pillClass() }}">{{ $doc->status->label() }}</span></td>
                    <td>{{ $doc->external_document_id ?? ($doc->rejected_reason ?? $doc->last_error_message ?? '—') }}</td>
                    <td><a class="btn" href="{{ route('admin.documents.show', $doc) }}">Ver</a></td>
                </tr>
            @empty
                <tr><td colspan="7" style="text-align:center;color:var(--muted)">Sin resultados.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>

    <div class="table-foot">
        <span>{{ $documents->total() }} documento(s)</span>
        <span>{{ $documents->links('vendor.pagination.contisign') }}</span>
    </div>
</section>
@endsection

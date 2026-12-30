@extends('layouts.panel')
@section('title', 'Auditoría')
@section('bodyClass', 'admin')
@section('breadcrumb', 'Auditoría')
@section('nav') @include('admin._nav') @endsection

@section('content')
<section class="card table-card">
    <div class="card-head" style="padding:16px 18px 0">
        <div><h2>Registro de auditoría</h2><p>Acciones administrativas y del sistema</p></div>
    </div>
    <div class="table-scroll">
        <table>
            <thead><tr><th>Fecha</th><th>Usuario</th><th>Acción</th><th>Sujeto</th><th>IP</th></tr></thead>
            <tbody>
            @forelse ($logs as $log)
                <tr>
                    <td>{{ $log->created_at?->format('d M Y H:i:s') }}</td>
                    <td>{{ $log->user?->name ?? 'Sistema' }}</td>
                    <td><span class="pill">{{ $log->action }}</span></td>
                    <td>{{ $log->subject_type ? class_basename($log->subject_type) . ' #' . $log->subject_id : '—' }}</td>
                    <td>{{ $log->ip_address ?? '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="5" style="text-align:center;color:var(--muted)">Sin registros.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div class="table-foot"><span>{{ $logs->total() }} registro(s)</span><span>{{ $logs->links('vendor.pagination.contisign') }}</span></div>
</section>
@endsection

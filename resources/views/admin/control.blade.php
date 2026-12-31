@extends('layouts.panel')
@section('title', 'Control de procesos')
@section('bodyClass', 'admin')
@section('breadcrumb', 'Control de procesos')
@section('nav') @include('admin._nav') @endsection

@section('content')
<section>
    <div class="section-title">
        <div><h2>Control de procesos</h2><p>Gestiona la operación sin perder documentos.</p></div>
        <div class="actions">
            <span class="pill {{ $processing ? 'green' : 'amber' }}">Procesamiento {{ $processing ? 'activo' : 'pausado' }}</span>
            <span class="pill {{ $reception ? 'green' : 'amber' }}">Recepción {{ $reception ? 'activa' : 'pausada' }}</span>
            @if ($emergencyStop)<span class="pill red">Paro de emergencia</span>@endif
        </div>
    </div>

    <div class="control-grid">
        <article class="card control-card {{ $emergencyStop ? '' : 'alert' }}">
            <span class="control-ico"><i class="fa-solid fa-circle-stop"></i></span>
            <h3>Paro de emergencia</h3>
            <p>Detiene de inmediato todos los envíos a ContiSign. El trabajo en vuelo se deja terminar.</p>
            @if ($emergencyStop)
                <form method="POST" action="{{ route('admin.control.action', 'emergency-clear') }}">@csrf<button class="btn">Reanudar operación</button></form>
            @else
                <form method="POST" action="{{ route('admin.control.action', 'emergency-stop') }}" data-confirm="¿Activar el paro de emergencia? Se detienen todos los envíos.">@csrf<button class="btn danger">Activar paro</button></form>
            @endif
        </article>

        <article class="card control-card">
            <span class="control-ico"><i class="fa-solid fa-pause"></i></span>
            <h3>Procesamiento global</h3>
            <p>Pausa el envío de documentos a ContiSign sin detener la recepción.</p>
            @if ($processing)
                <form method="POST" action="{{ route('admin.control.action', 'global-pause') }}" data-confirm="¿Pausar el procesamiento global?">@csrf<button class="btn danger">Pausar procesamiento</button></form>
            @else
                <form method="POST" action="{{ route('admin.control.action', 'global-resume') }}">@csrf<button class="btn soft">Reanudar procesamiento</button></form>
            @endif
        </article>

        <article class="card control-card">
            <span class="control-ico"><i class="fa-solid fa-arrow-down-long"></i></span>
            <h3>Recepción de archivos</h3>
            <p>Controla si el servidor acepta nuevas cargas de los agentes.</p>
            @if ($reception)
                <form method="POST" action="{{ route('admin.control.action', 'reception-pause') }}" data-confirm="¿Pausar la recepción de documentos?">@csrf<button class="btn danger">Pausar recepción</button></form>
            @else
                <form method="POST" action="{{ route('admin.control.action', 'reception-resume') }}">@csrf<button class="btn soft">Reanudar recepción</button></form>
            @endif
        </article>
    </div>

    <article class="card pad">
        <div class="card-head"><div><h2>Cola</h2><p>Instantánea actual</p></div></div>
        <div class="queue-grid">
            <div class="queue-cell"><small>En cola</small><strong>{{ number_format($m['queued']) }}</strong></div>
            <div class="queue-cell"><small>Enviando</small><strong>{{ number_format($m['inFlight']) }}</strong></div>
            <div class="queue-cell"><small>Requieren revisión</small><strong>{{ number_format($m['requiresReview']) }}</strong></div>
            <div class="queue-cell"><small>Con error</small><strong>{{ number_format($m['failed']) }}</strong></div>
        </div>
    </article>
</section>
@endsection
